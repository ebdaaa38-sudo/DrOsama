<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Branches;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Security\Roles;

if (!defined('ABSPATH')) {
    exit;
}

final class BranchService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_active(): array
    {
        global $wpdb;
        $tbl = Database::table('branches');
        $rows = $wpdb->get_results("SELECT * FROM `{$tbl}` WHERE is_active = 1 ORDER BY is_primary DESC, id ASC", ARRAY_A) ?: [];
        foreach ($rows as &$row) {
            $row['working_hours'] = Helpers::json_decode_array($row['working_hours_json'] ?? null);
        }
        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(int $branch_id): ?array
    {
        global $wpdb;
        $tbl = Database::table('branches');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$tbl}` WHERE id = %d LIMIT 1", $branch_id), ARRAY_A);
        if (!$row) {
            return null;
        }
        $row['working_hours'] = Helpers::json_decode_array($row['working_hours_json'] ?? null);
        return $row;
    }

    public static function primary_id(): ?int
    {
        global $wpdb;
        $tbl = Database::table('branches');
        $id = $wpdb->get_var("SELECT id FROM `{$tbl}` WHERE is_active = 1 ORDER BY is_primary DESC, id ASC LIMIT 1");
        return $id ? (int) $id : null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, error?: string}
     */
    public static function update(?\WP_User $actor, int $branch_id, array $data): array
    {
        if (Roles::user_clinic_role($actor) !== 'super_admin') {
            return ['ok' => false, 'error' => 'Only super administrators can update branches.'];
        }
        global $wpdb;
        $tbl = Database::table('branches');
        $updates = [];
        foreach (['name_ar', 'name_en', 'address_ar', 'address_en', 'phone', 'whatsapp', 'maps_embed_placeholder'] as $field) {
            if (array_key_exists($field, $data)) {
                $updates[$field] = sanitize_text_field((string) $data[$field]);
            }
        }
        if (isset($data['working_hours']) && is_array($data['working_hours'])) {
            $updates['working_hours_json'] = Helpers::json_encode_safe($data['working_hours']);
        }
        if (empty($updates)) {
            return ['ok' => false, 'error' => 'No valid fields provided.'];
        }
        $wpdb->update($tbl, $updates, ['id' => $branch_id]);
        AuditService::log($actor, 'UPDATE_BRANCH', 'branch', (string) $branch_id, ['fields' => array_keys($updates)]);
        return ['ok' => true];
    }
}
