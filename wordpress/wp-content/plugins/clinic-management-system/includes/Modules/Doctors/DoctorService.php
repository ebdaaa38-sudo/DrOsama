<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Doctors;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Security\Roles;

if (!defined('ABSPATH')) {
    exit;
}

final class DoctorService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_active(): array
    {
        global $wpdb;
        $tbl = Database::table('doctors');
        $rows = $wpdb->get_results(
            "SELECT id, branch_id, full_name_ar, full_name_en, specialty_ar, specialty_en, bio_ar, bio_en,
                    qualifications_placeholder, experience_placeholder, achievements_placeholder,
                    consultation_duration_minutes, is_default, is_active
             FROM `{$tbl}` WHERE is_active = 1 ORDER BY is_default DESC, id ASC",
            ARRAY_A
        ) ?: [];
        foreach ($rows as &$r) {
            $r['qualifications'] = Helpers::json_decode_array($r['qualifications_placeholder'] ?? null);
            $r['achievements'] = Helpers::json_decode_array($r['achievements_placeholder'] ?? null);
        }
        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(int $doctor_id): ?array
    {
        global $wpdb;
        $tbl = Database::table('doctors');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$tbl}` WHERE id = %d LIMIT 1", $doctor_id), ARRAY_A);
        return $row ?: null;
    }

    public static function primary_id(): ?int
    {
        global $wpdb;
        $tbl = Database::table('doctors');
        $id = $wpdb->get_var("SELECT id FROM `{$tbl}` WHERE is_active = 1 ORDER BY is_default DESC, id ASC LIMIT 1");
        return $id ? (int) $id : null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, error?: string}
     */
    public static function update(?\WP_User $actor, int $doctor_id, array $data): array
    {
        if (Roles::user_clinic_role($actor) !== 'super_admin') {
            return ['ok' => false, 'error' => 'Only super administrators can update doctors.'];
        }
        global $wpdb;
        $updates = ['updated_at' => Database::now_utc()];
        foreach (['full_name_ar', 'full_name_en', 'specialty_ar', 'specialty_en', 'experience_placeholder'] as $f) {
            if (array_key_exists($f, $data)) {
                $updates[$f] = sanitize_text_field((string) $data[$f]);
            }
        }
        foreach (['bio_ar', 'bio_en'] as $f) {
            if (array_key_exists($f, $data)) {
                $updates[$f] = sanitize_textarea_field((string) $data[$f]);
            }
        }
        if (isset($data['consultation_duration_minutes'])) {
            $dur = (int) $data['consultation_duration_minutes'];
            $updates['consultation_duration_minutes'] = max(10, min(120, $dur));
        }
        if (array_key_exists('wp_user_id', $data)) {
            $updates['wp_user_id'] = $data['wp_user_id'] ? (int) $data['wp_user_id'] : null;
        }
        if (array_key_exists('branch_id', $data)) {
            $updates['branch_id'] = $data['branch_id'] ? (int) $data['branch_id'] : null;
        }
        $wpdb->update(Database::table('doctors'), $updates, ['id' => $doctor_id]);
        AuditService::log($actor, 'UPDATE_DOCTOR', 'doctor', (string) $doctor_id, ['fields' => array_keys($updates)]);
        return ['ok' => true];
    }
}
