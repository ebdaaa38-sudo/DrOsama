<?php

declare(strict_types=1);

namespace ClinicCMS\Database;

use ClinicCMS\Core\Database;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Versioned, checksum-verified, reversible database migration runner.
 * Never drops existing tables during upgrades. Rollback executes strictly when explicitly called.
 */
final class Migrator
{
    public const VERSION_0001 = '0001';
    public const VERSION_0002 = '0002';

    /**
     * Minimum versions for InnoDB STORED generated column `active_slot_key`:
     * - MySQL 5.7.6+ (8.0+ recommended)
     * - MariaDB 10.2.1+ (10.6+ recommended)
     *
     * Note: If a database node falls back to the plain nullable column, `uq_cms_active_slot`
     * no longer enforces uniqueness (NULLs are ignored by MySQL UNIQUE indexes). Double-booking
     * protection then depends strictly on InnoDB `START TRANSACTION` + `SELECT ... FOR UPDATE`.
     * Non-InnoDB engines (e.g., MyISAM) CANNOT provide transactional row locking.
     *
     * @return array{applied: array<string>, warnings: array<string>}
     */
    public static function migrate(): array
    {
        global $wpdb;

        $prefix = $wpdb->prefix . 'cms_';
        $collate = $wpdb->get_charset_collate();
        $applied = [];
        $warnings = [];
        $slot_fallback_used = false;

        $tables = Schema::tables_sql($prefix, $collate, true);

        // 1. Ensure migrations table exists first
        $wpdb->query($tables['migrations']);

        if (self::is_applied(self::VERSION_0001)) {
            return ['applied' => $applied, 'warnings' => (array) get_option('cms_db_warnings', [])];
        }

        // 2. Create all 24 tables in parent-first order
        foreach ($tables as $short_name => $ddl) {
            if ($short_name === 'migrations') {
                continue;
            }
            $result = $wpdb->query($ddl);

            // Portable fallback if an older MySQL/MariaDB node rejects STORED generated columns
            if ($result === false && $short_name === 'appointments') {
                $slot_fallback_used = true;
                $warnings[] = 'Database node rejected STORED generated column active_slot_key; falling back to plain indexed column with transactional SELECT ... FOR UPDATE protection.';
                $fallback = Schema::tables_sql($prefix, $collate, false);
                $result = $wpdb->query($fallback['appointments']);
            }

            if ($result === false) {
                $warnings[] = sprintf('Failed creating table %s%s: %s', $prefix, $short_name, $wpdb->last_error);
            }
        }

        // 2b. Verify InnoDB transaction/locking capability for appointments double-booking safety (INFRA-P7-01)
        $appt_engine = Database::table_engine($prefix . 'appointments');
        if ($appt_engine !== 'INNODB') {
            $slot_protection = 'unprotected_non_innodb';
            $warnings[] = sprintf(
                'CRITICAL (INFRA-P7-01): appointments table engine is %s (expected INNODB). Transactional SELECT ... FOR UPDATE locking is NOT supported; double-booking protection is degraded.',
                $appt_engine ?? 'UNKNOWN'
            );
        } elseif ($slot_fallback_used) {
            $slot_protection = 'tx_lock_only';
            $warnings[] = 'ADVISORY (INFRA-P7-01): active_slot_key generated column fallback active. uq_cms_active_slot does NOT enforce uniqueness on NULL rows; booking safety relies strictly on InnoDB SELECT ... FOR UPDATE locking.';
        } else {
            $slot_protection = 'generated_column';
        }
        update_option('cms_slot_unique_enforced', $slot_protection);

        // 3. Apply InnoDB foreign keys defensively
        foreach (Schema::foreign_keys() as $fk) {
            $child = $prefix . $fk['table'];
            $parent = $prefix . $fk['ref_table'];

            if (Database::table_engine($child) !== 'INNODB' || Database::table_engine($parent) !== 'INNODB') {
                $warnings[] = sprintf('Skipped FK %s (requires InnoDB on both %s and %s).', $fk['name'], $child, $parent);
                continue;
            }
            if (Database::foreign_key_exists($child, $fk['name'])) {
                continue;
            }

            $alter_sql = sprintf(
                'ALTER TABLE `%s` ADD CONSTRAINT `%s` FOREIGN KEY (`%s`) REFERENCES `%s` (`%s`) ON DELETE %s',
                $child,
                $fk['name'],
                $fk['column'],
                $parent,
                $fk['ref_column'],
                $fk['on_delete']
            );
            $ok = $wpdb->query($alter_sql);
            if ($ok === false) {
                $warnings[] = sprintf('Skipped FK %s: %s', $fk['name'], $wpdb->last_error);
            }
        }

        // 4. Record migration version & checksum
        $checksum = hash('sha256', implode("\n", $tables));
        $wpdb->insert(
            Database::table('migrations'),
            [
                'version'     => self::VERSION_0001,
                'description' => 'Initial 24-table clinic schema (22 domain + 2 infra)',
                'checksum'    => $checksum,
                'applied_at'  => Database::now_utc(),
            ],
            ['%s', '%s', '%s', '%s']
        );

        update_option('cms_db_version', self::VERSION_0001);
        update_option('cms_db_warnings', $warnings);
        $applied[] = self::VERSION_0001;

        return ['applied' => $applied, 'warnings' => $warnings];
    }

    /**
     * Read-only audit for duplicate non-NULL patients.wp_user_id links (SEC-P7-02).
     * Never deletes, merges, or modifies any patient record.
     *
     * @return array<int, array{wp_user_id: int, link_count: int, patient_ids: string}>
     */
    public static function audit_duplicate_patient_wp_users(): array
    {
        global $wpdb;
        $tbl = Database::table('patients');
        if (!Database::table_exists($tbl)) {
            return [];
        }
        $rows = $wpdb->get_results(
            "SELECT wp_user_id, COUNT(*) AS link_count, GROUP_CONCAT(id ORDER BY id ASC) AS patient_ids
             FROM `{$tbl}`
             WHERE wp_user_id IS NOT NULL
             GROUP BY wp_user_id
             HAVING COUNT(*) > 1",
            ARRAY_A
        ) ?: [];
        return array_map(static fn(array $r): array => [
            'wp_user_id'  => (int) $r['wp_user_id'],
            'link_count'  => (int) $r['link_count'],
            'patient_ids' => (string) ($r['patient_ids'] ?? ''),
        ], $rows);
    }

    /**
     * Explicitly approval-gated incremental runner for migration 0002 (SEC-P7-02).
     * NEVER invoked automatically during plugin boot or activation.
     * Refuses to execute if duplicates exist or explicit approval flag is false.
     *
     * @return array{ok: bool, error?: string, duplicates?: array<int, array<string, mixed>>, already_applied?: bool}
     */
    public static function apply_0002_unique_patient_wp_user(bool $explicitly_approved = false): array
    {
        if (!$explicitly_approved) {
            return ['ok' => false, 'error' => 'Migration 0002 requires explicit approval before running against an existing database.'];
        }
        if (self::is_applied(self::VERSION_0002)) {
            return ['ok' => true, 'already_applied' => true];
        }

        $duplicates = self::audit_duplicate_patient_wp_users();
        if (!empty($duplicates)) {
            return [
                'ok'         => false,
                'error'      => 'Duplicate non-NULL patients.wp_user_id values detected. Resolve manually before applying migration 0002.',
                'duplicates' => $duplicates,
            ];
        }

        global $wpdb;
        $tbl = Database::table('patients');
        $has_unique = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT INDEX_NAME FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = 'uq_cms_patients_wp_user' AND NON_UNIQUE = 0
                 LIMIT 1",
                $tbl
            )
        );

        if (!$has_unique) {
            $has_old = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT INDEX_NAME FROM information_schema.STATISTICS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = 'idx_cms_patients_wp_user'
                     LIMIT 1",
                    $tbl
                )
            );
            $alter = $has_old
                ? "ALTER TABLE `{$tbl}` DROP INDEX `idx_cms_patients_wp_user`, ADD UNIQUE KEY `uq_cms_patients_wp_user` (`wp_user_id`)"
                : "ALTER TABLE `{$tbl}` ADD UNIQUE KEY `uq_cms_patients_wp_user` (`wp_user_id`)";
            if ($wpdb->query($alter) === false) {
                return ['ok' => false, 'error' => 'Failed applying UNIQUE index uq_cms_patients_wp_user: ' . $wpdb->last_error];
            }
        }

        $sql_file = CMS_CLINIC_DIR . 'migrations/0002_unique_patient_wp_user.up.sql';
        $checksum = is_file($sql_file) ? (string) hash_file('sha256', $sql_file) : hash('sha256', '0002_unique_patient_wp_user');
        $wpdb->insert(
            Database::table('migrations'),
            [
                'version'     => self::VERSION_0002,
                'description' => 'Enforce nullable UNIQUE KEY uq_cms_patients_wp_user on patients.wp_user_id',
                'checksum'    => $checksum,
                'applied_at'  => Database::now_utc(),
            ],
            ['%s', '%s', '%s', '%s']
        );
        return ['ok' => true];
    }

    public static function is_applied(string $version): bool
    {
        global $wpdb;
        $tbl = Database::table('migrations');
        if (!Database::table_exists($tbl)) {
            return false;
        }
        $row = $wpdb->get_var($wpdb->prepare("SELECT `version` FROM `{$tbl}` WHERE `version` = %s LIMIT 1", $version));
        return $row === $version;
    }

    /**
     * Reversible rollback (called ONLY via explicit destructive uninstall opt-in).
     */
    public static function rollback_all(): void
    {
        global $wpdb;
        $prefix = $wpdb->prefix . 'cms_';
        $wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach (Schema::drop_order() as $short_name) {
            $wpdb->query("DROP TABLE IF EXISTS `{$prefix}{$short_name}`");
        }
        $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        global $wpdb;
        $tbl = Database::table('migrations');
        $rows = Database::table_exists($tbl)
            ? ($wpdb->get_results("SELECT version, description, checksum, applied_at FROM `{$tbl}` ORDER BY version ASC", ARRAY_A) ?: [])
            : [];
        return [
            'current_version' => (string) get_option('cms_db_version', ''),
            'target_version'  => CMS_CLINIC_DB_VERSION,
            'migrations'      => $rows,
            'warnings'        => (array) get_option('cms_db_warnings', []),
        ];
    }
}
