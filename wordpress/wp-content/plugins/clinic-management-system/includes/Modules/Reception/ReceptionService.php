<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Reception;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Security\Auth;
use ClinicCMS\Security\RateLimiter;
use ClinicCMS\Security\Roles;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reception desk module (public inquiries & non-clinical workflow helpers).
 */
final class ReceptionService
{
    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, inquiry_id?: int}
     */
    public static function submit_inquiry(array $input): array
    {
        $ip = Auth::client_ip();
        if (!RateLimiter::check('contact_inquiry', 'ip:' . $ip, 10, 60)) {
            return ['ok' => false, 'error' => 'Too many inquiries submitted. Please wait a minute before trying again.'];
        }

        $name = sanitize_text_field((string) ($input['full_name'] ?? ''));
        $phone = Helpers::sanitize_phone((string) ($input['phone'] ?? ''));
        $email = sanitize_email((string) ($input['email'] ?? ''));
        $message = sanitize_textarea_field((string) ($input['message'] ?? ''));

        if (strlen($name) < 2 || strlen($phone) < 7 || strlen($message) < 5) {
            return ['ok' => false, 'error' => 'Please complete all required fields properly.'];
        }

        global $wpdb;
        $wpdb->insert(Database::table('contact_inquiries'), [
            'full_name'  => substr($name, 0, 191),
            'phone'      => $phone,
            'email'      => $email !== '' ? $email : null,
            'message'    => substr($message, 0, 1500),
            'status'     => 'new',
            'created_at' => Database::now_utc(),
        ]);

        return ['ok' => true, 'inquiry_id' => (int) $wpdb->insert_id];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_inquiries(?\WP_User $actor): array
    {
        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'receptionist'], true)) {
            return [];
        }
        global $wpdb;
        $tbl = Database::table('contact_inquiries');
        return $wpdb->get_results("SELECT * FROM `{$tbl}` ORDER BY created_at DESC, id DESC LIMIT 100", ARRAY_A) ?: [];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public static function update_inquiry_status(?\WP_User $actor, int $inquiry_id, string $status): array
    {
        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'receptionist'], true)) {
            return ['ok' => false, 'error' => 'Access denied.'];
        }
        if (!in_array($status, ['new', 'reviewed', 'resolved'], true)) {
            return ['ok' => false, 'error' => 'Invalid inquiry status.'];
        }
        global $wpdb;
        $wpdb->update(Database::table('contact_inquiries'), ['status' => $status], ['id' => $inquiry_id]);
        AuditService::log($actor, 'UPDATE_INQUIRY_STATUS', 'contact_inquiry', (string) $inquiry_id, ['status' => $status]);
        return ['ok' => true];
    }
}
