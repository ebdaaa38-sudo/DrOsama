<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Settings;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Security\Roles;

if (!defined('ABSPATH')) {
    exit;
}

final class SettingsService
{
    /**
     * @return array<string, mixed>
     */
    public static function get_general(): array
    {
        global $wpdb;
        $tbl = Database::table('clinic_settings');
        $raw = $wpdb->get_var($wpdb->prepare("SELECT value_json FROM `{$tbl}` WHERE setting_key = %s LIMIT 1", 'general'));
        return Helpers::json_decode_array(is_string($raw) ? $raw : null);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{ok: bool, error?: string}
     */
    public static function save_general(?\WP_User $actor, array $settings): array
    {
        if (Roles::user_clinic_role($actor) !== 'super_admin') {
            return ['ok' => false, 'error' => 'Only clinic super administrators can update settings.'];
        }
        global $wpdb;
        $tbl = Database::table('clinic_settings');
        $json = Helpers::json_encode_safe($settings);
        $now = Database::now_utc();
        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM `{$tbl}` WHERE setting_key = %s LIMIT 1", 'general'));

        if ($existing) {
            $wpdb->update(
                $tbl,
                ['value_json' => $json, 'updated_by_user_id' => $actor ? (int) $actor->ID : null, 'updated_at' => $now],
                ['setting_key' => 'general']
            );
        } else {
            $wpdb->insert($tbl, [
                'setting_key'        => 'general',
                'value_json'         => $json,
                'updated_by_user_id' => $actor ? (int) $actor->ID : null,
                'updated_at'         => $now,
            ]);
        }
        AuditService::log($actor, 'UPDATE_CLINIC_SETTINGS', 'clinic_settings', 'general', []);
        return ['ok' => true];
    }
}
