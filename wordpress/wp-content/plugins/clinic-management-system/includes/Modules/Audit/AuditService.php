<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Audit;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Security\Roles;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Append-only security & clinical audit logging (stores salted IP hash, never raw IP or PHI payloads).
 */
final class AuditService
{
    /**
     * @param array<string, mixed> $metadata
     */
    public static function log(
        ?\WP_User $actor,
        string $action,
        string $entity_type,
        ?string $entity_id = null,
        array $metadata = []
    ): void {
        global $wpdb;
        $tbl = Database::table('audit_logs');
        if (!Database::table_exists($tbl)) {
            return;
        }

        $salt = self::salt();
        $ip_hash = Helpers::hash_client_ip((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), $salt);

        $wpdb->insert(
            $tbl,
            [
                'actor_user_id' => ($actor && $actor->exists()) ? (int) $actor->ID : null,
                'actor_email'   => ($actor && $actor->exists()) ? (string) $actor->user_email : 'anonymous',
                'actor_role'    => Roles::user_clinic_role($actor),
                'action'        => substr(strtoupper(trim($action)), 0, 80),
                'entity_type'   => substr(strtolower(trim($entity_type)), 0, 60),
                'entity_id'     => $entity_id !== null ? substr($entity_id, 0, 64) : null,
                'metadata_json' => Helpers::json_encode_safe($metadata),
                'ip_hash'       => $ip_hash,
                'created_at'    => Database::now_utc(),
            ]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recent(?\WP_User $actor, int $limit = 100): array
    {
        if (Roles::user_clinic_role($actor) !== 'super_admin') {
            return [];
        }
        global $wpdb;
        $tbl = Database::table('audit_logs');
        $safe_limit = max(1, min(500, $limit));
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM `{$tbl}` ORDER BY created_at DESC, id DESC LIMIT %d", $safe_limit),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }

    private static function salt(): string
    {
        $salt = (string) get_option('cms_audit_salt', '');
        if (strlen($salt) < 32) {
            $salt = bin2hex(random_bytes(32));
            update_option('cms_audit_salt', $salt, false);
        }
        return $salt;
    }
}
