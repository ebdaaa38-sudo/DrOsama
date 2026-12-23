<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Consents;

use ClinicCMS\Core\Config;
use ClinicCMS\Core\Database;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Security\AccessControl;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Granular patient consent management preserving all 5 P0 categories.
 * Optional consents (electronic_communication, medical_document_uploads) are NEVER auto-assumed.
 */
final class ConsentService
{
    public const CONSENT_TYPES = [
        'personal_data_processing',
        'medical_record_storage',
        'electronic_communication',
        'medical_document_uploads',
        'privacy_policy_acknowledgment',
    ];

    public const REQUIRED_REGISTRATION = [
        'personal_data_processing',
        'medical_record_storage',
        'privacy_policy_acknowledgment',
    ];

    public static function has_active(int $patient_id, string $consent_type): bool
    {
        if ($patient_id <= 0 || !in_array($consent_type, self::CONSENT_TYPES, true)) {
            return false;
        }
        global $wpdb;
        $tbl = Database::table('patient_consents');
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT accepted, revoked_at FROM `{$tbl}`
                 WHERE patient_id = %d AND consent_type = %s
                 ORDER BY created_at DESC, id DESC LIMIT 1",
                $patient_id,
                $consent_type
            ),
            ARRAY_A
        );
        if (!$row) {
            return false;
        }
        return ((int) $row['accepted'] === 1) && ($row['revoked_at'] === null);
    }

    /**
     * Validates that all 3 mandatory registration consents are explicitly true.
     *
     * @param array<string, bool> $submitted
     */
    public static function missing_required_registration_consent(array $submitted): ?string
    {
        foreach (self::REQUIRED_REGISTRATION as $key) {
            if (empty($submitted[$key])) {
                return $key;
            }
        }
        return null;
    }

    /**
     * Persists explicit consent rows for all 5 types on registration (defaulting omitted optional items to false).
     *
     * @param array<string, bool> $submitted
     */
    public static function record_registration_consents(?\WP_User $actor, int $patient_id, array $submitted, string $source = 'patient_portal'): void
    {
        global $wpdb;
        $tbl = Database::table('patient_consents');
        $now = Database::now_utc();
        $version = Config::consent_version();
        $accepted_keys = [];

        foreach (self::CONSENT_TYPES as $type) {
            $accepted = !empty($submitted[$type]);
            if ($accepted) {
                $accepted_keys[] = $type;
            }
            $wpdb->insert($tbl, [
                'patient_id'      => $patient_id,
                'consent_type'    => $type,
                'consent_version' => $version,
                'accepted'        => $accepted ? 1 : 0,
                'accepted_at'     => $accepted ? $now : null,
                'revoked_at'      => null,
                'source'          => substr($source, 0, 40),
                'created_at'      => $now,
            ]);
        }

        AuditService::log($actor, 'RECORD_REGISTRATION_CONSENTS', 'patient_consent', (string) $patient_id, [
            'version'  => $version,
            'accepted' => $accepted_keys,
            'source'   => $source,
        ]);
    }

    /**
     * @param array<string, mixed> $patient_row
     * @return array{ok: bool, error?: string, id?: int}
     */
    public static function update_consent(?\WP_User $actor, array $patient_row, string $consent_type, bool $accepted, string $source = 'patient_portal'): array
    {
        if (!in_array($consent_type, self::CONSENT_TYPES, true)) {
            return ['ok' => false, 'error' => 'Invalid consent category.'];
        }
        $role = \ClinicCMS\Security\Roles::user_clinic_role($actor);
        if ($role === 'patient') {
            if (!AccessControl::can_access_patient($actor, $patient_row, AccessControl::INTENT_BASIC_DEMOGRAPHICS)) {
                return ['ok' => false, 'error' => 'Access denied.'];
            }
        } elseif (!AccessControl::can_access_patient($actor, $patient_row, AccessControl::INTENT_CLINICAL_WRITE)) {
            return ['ok' => false, 'error' => 'Access denied.'];
        }

        global $wpdb;
        $tbl = Database::table('patient_consents');
        $now = Database::now_utc();
        $version = Config::consent_version();

        $wpdb->insert($tbl, [
            'patient_id'      => (int) $patient_row['id'],
            'consent_type'    => $consent_type,
            'consent_version' => $version,
            'accepted'        => $accepted ? 1 : 0,
            'accepted_at'     => $accepted ? $now : null,
            'revoked_at'      => $accepted ? null : $now,
            'source'          => in_array($source, ['patient_portal', 'staff_registration', 'public_booking'], true) ? $source : 'patient_portal',
            'created_at'      => $now,
        ]);
        $id = (int) $wpdb->insert_id;

        AuditService::log(
            $actor,
            $accepted ? 'GRANT_PATIENT_CONSENT' : 'REVOKE_PATIENT_CONSENT',
            'patient_consent',
            (string) $id,
            ['patient_id' => (int) $patient_row['id'], 'consent_type' => $consent_type, 'version' => $version]
        );

        return ['ok' => true, 'id' => $id];
    }

    /**
     * @param array<string, mixed> $patient_row
     * @return array{ok: bool, error?: string, version?: string, current?: array<int, array<string, mixed>>, history?: array<int, array<string, mixed>>}
     */
    public static function get_for_patient(?\WP_User $actor, array $patient_row): array
    {
        if (!AccessControl::can_access_patient($actor, $patient_row, AccessControl::INTENT_CLINICAL_READ)) {
            return ['ok' => false, 'error' => 'Access denied to patient consent records.'];
        }
        global $wpdb;
        $tbl = Database::table('patient_consents');
        $history = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `{$tbl}` WHERE patient_id = %d ORDER BY created_at DESC, id DESC",
                (int) $patient_row['id']
            ),
            ARRAY_A
        ) ?: [];

        $latest = [];
        foreach ($history as $row) {
            $t = (string) $row['consent_type'];
            if (!isset($latest[$t])) {
                $latest[$t] = $row;
            }
        }

        $current = [];
        foreach (self::CONSENT_TYPES as $t) {
            $rec = $latest[$t] ?? null;
            $current[] = [
                'consent_type'    => $t,
                'consent_version' => $rec['consent_version'] ?? Config::consent_version(),
                'accepted'        => $rec ? (((int) $rec['accepted'] === 1) && $rec['revoked_at'] === null) : false,
                'accepted_at'     => $rec['accepted_at'] ?? null,
                'revoked_at'      => $rec['revoked_at'] ?? null,
                'source'          => $rec['source'] ?? null,
            ];
        }

        return ['ok' => true, 'version' => Config::consent_version(), 'current' => $current, 'history' => $history];
    }
}
