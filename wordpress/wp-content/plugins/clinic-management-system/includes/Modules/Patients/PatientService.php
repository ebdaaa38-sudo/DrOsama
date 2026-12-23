<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Patients;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Modules\Branches\BranchService;
use ClinicCMS\Modules\Doctors\DoctorService;
use ClinicCMS\Security\AccessControl;
use ClinicCMS\Security\Roles;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Patient registration, scoped search, duplicate detection, and safe archival.
 */
final class PatientService
{
    /**
     * @return array<string, mixed>|null
     */
    public static function get_raw(int $patient_id): ?array
    {
        global $wpdb;
        $tbl = Database::table('patients');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$tbl}` WHERE id = %d LIMIT 1", $patient_id), ARRAY_A);
        return $row ?: null;
    }

    /**
     * Strict 1:1 verified patient lookup for a WordPress user account.
     * Denies unlinked (0 rows), ambiguous (>1 rows), and non-active patient records.
     *
     * @return array{ok: bool, reason: string, patient: array<string, mixed>|null}
     */
    public static function resolve_unique_by_wp_user(int $wp_user_id): array
    {
        if ($wp_user_id <= 0) {
            return ['ok' => false, 'reason' => 'unauthenticated', 'patient' => null];
        }
        global $wpdb;
        $tbl = Database::table('patients');
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM `{$tbl}` WHERE wp_user_id = %d LIMIT 2", $wp_user_id),
            ARRAY_A
        );
        if (!is_array($rows) || count($rows) === 0) {
            return ['ok' => false, 'reason' => 'unlinked', 'patient' => null];
        }
        if (count($rows) > 1) {
            return ['ok' => false, 'reason' => 'ambiguous_link', 'patient' => null];
        }
        $pat = $rows[0];
        if ((string) ($pat['account_status'] ?? '') !== 'active') {
            return ['ok' => false, 'reason' => 'inactive_patient', 'patient' => null];
        }
        return ['ok' => true, 'reason' => 'ok', 'patient' => $pat];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get_by_wp_user(int $wp_user_id): ?array
    {
        $resolved = self::resolve_unique_by_wp_user($wp_user_id);
        return $resolved['ok'] ? $resolved['patient'] : null;
    }

    /**
     * @return array{ok: bool, error?: string, patient?: array<string, mixed>}
     */
    public static function get_authorized(?\WP_User $actor, int $patient_id, string $intent = AccessControl::INTENT_BASIC_DEMOGRAPHICS): array
    {
        $row = self::get_raw($patient_id);
        if (!$row) {
            return ['ok' => false, 'error' => 'Patient not found.'];
        }
        if (!AccessControl::can_access_patient($actor, $row, $intent)) {
            return ['ok' => false, 'error' => 'Access denied to this patient record.'];
        }
        return ['ok' => true, 'patient' => $row];
    }

    /**
     * Role- and doctor/branch-scoped patient directory search.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function search(?\WP_User $actor, string $query = '', string $classification = ''): array
    {
        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'doctor', 'receptionist'], true)) {
            return [];
        }

        global $wpdb;
        $tbl = Database::table('patients');
        $where = ["account_status <> 'archived'"];
        $params = [];

        if ($role === 'doctor') {
            $scope = AccessControl::doctor_scope_for_user((int) $actor->ID);
            if (!$scope['linked']) {
                return [];
            }
            $scope_parts = [];
            if ($scope['doctor_id']) {
                $scope_parts[] = 'primary_doctor_id = %d';
                $params[] = $scope['doctor_id'];
            }
            if ($scope['branch_id']) {
                $scope_parts[] = 'branch_id = %d';
                $params[] = $scope['branch_id'];
            }
            if (empty($scope_parts)) {
                return [];
            }
            $where[] = '(' . implode(' OR ', $scope_parts) . ')';
        }

        $q = trim($query);
        if ($q !== '') {
            $like = '%' . $wpdb->esc_like($q) . '%';
            $where[] = '(full_name LIKE %s OR phone LIKE %s OR patient_code LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (in_array($classification, ['new', 'returning', 'active', 'inactive'], true)) {
            $where[] = 'classification = %s';
            $params[] = $classification;
        }

        $sql = "SELECT id, patient_code, full_name, date_of_birth, gender, phone, email, address,
                       emergency_contact_name, emergency_contact_phone, classification, account_status,
                       primary_doctor_id, branch_id, is_synthetic_demo, registered_at
                FROM `{$tbl}`
                WHERE " . implode(' AND ', $where) . '
                ORDER BY registered_at DESC, id DESC LIMIT 200';

        $prepared = empty($params) ? $sql : $wpdb->prepare($sql, ...$params);
        $rows = $wpdb->get_results($prepared, ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    /**
     * Duplicate patient detection using phone, email, or national ID last 4 (never name alone).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function check_duplicates(?\WP_User $actor, string $phone = '', string $email = '', string $nat_last4 = ''): array
    {
        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'doctor', 'receptionist'], true)) {
            return [];
        }

        global $wpdb;
        $tbl = Database::table('patients');
        $conds = [];
        $params = [];

        $clean_phone = Helpers::sanitize_phone($phone);
        if (strlen($clean_phone) >= 7) {
            $conds[] = 'phone = %s';
            $params[] = $clean_phone;
        }
        $clean_email = sanitize_email($email);
        if ($clean_email !== '' && is_email($clean_email)) {
            $conds[] = 'email = %s';
            $params[] = $clean_email;
        }
        $clean_last4 = preg_replace('/\D/', '', $nat_last4) ?? '';
        if (strlen($clean_last4) === 4) {
            $conds[] = 'national_id_last4 = %s';
            $params[] = $clean_last4;
        }

        if (empty($conds)) {
            return [];
        }

        $sql = "SELECT id, patient_code, full_name, phone, email, date_of_birth, classification
                FROM `{$tbl}`
                WHERE account_status <> 'archived' AND (" . implode(' OR ', $conds) . ') LIMIT 10';
        return $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) ?: [];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, patient_id?: int, patient_code?: string}
     */
    public static function create(?\WP_User $actor, array $input, ?int $linked_wp_user_id = null): array
    {
        // SEC-P7-07: Enforce staff authorization & capability internally (never rely solely on callers).
        if (!$actor || !$actor->exists()) {
            return ['ok' => false, 'error' => 'Authentication required to register patients.'];
        }
        if (get_user_meta($actor->ID, 'cms_account_active', true) === '0') {
            return ['ok' => false, 'error' => 'Account is deactivated.'];
        }
        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'doctor', 'receptionist'], true) || !$actor->has_cap(Roles::CAP_REGISTER_PATIENTS)) {
            return ['ok' => false, 'error' => 'Access denied. Authorized staff role required to register patients.'];
        }

        $doctor_scope = null;
        if ($role === 'doctor') {
            $doctor_scope = AccessControl::doctor_scope_for_user((int) $actor->ID);
            if (!$doctor_scope['linked'] || !$doctor_scope['doctor_id']) {
                return ['ok' => false, 'error' => 'Doctor account is not linked to an active profile.'];
            }
        }

        // Only super_admin may bind a WP user identity directly during creation
        if ($linked_wp_user_id !== null && $role !== 'super_admin') {
            return ['ok' => false, 'error' => 'Only super administrators can link WordPress accounts during registration.'];
        }

        $full_name = sanitize_text_field((string) ($input['full_name'] ?? ''));
        $phone = Helpers::sanitize_phone((string) ($input['phone'] ?? ''));
        if (strlen($full_name) < 2 || strlen($phone) < 7) {
            return ['ok' => false, 'error' => 'Full name and valid phone number are required.'];
        }

        $dob = trim((string) ($input['date_of_birth'] ?? ''));
        if ($dob !== '' && !Helpers::is_valid_date($dob)) {
            return ['ok' => false, 'error' => 'Invalid date of birth format (YYYY-MM-DD).'];
        }

        $gender = in_array($input['gender'] ?? '', ['male', 'female', 'unspecified'], true)
            ? (string) $input['gender']
            : 'unspecified';
        $classification = in_array($input['classification'] ?? '', ['new', 'returning', 'active', 'inactive'], true)
            ? (string) $input['classification']
            : 'new';

        $doctor_id = isset($input['primary_doctor_id']) && (int) $input['primary_doctor_id'] > 0
            ? (int) $input['primary_doctor_id']
            : ($role === 'doctor' && $doctor_scope ? (int) $doctor_scope['doctor_id'] : DoctorService::primary_id());
        $branch_id = isset($input['branch_id']) && (int) $input['branch_id'] > 0
            ? (int) $input['branch_id']
            : ($role === 'doctor' && !empty($doctor_scope['branch_id']) ? (int) $doctor_scope['branch_id'] : BranchService::primary_id());

        if ($role === 'doctor' && $doctor_scope) {
            $same_doc = ($doctor_id && (int) $doctor_id === (int) $doctor_scope['doctor_id']);
            $same_branch = (!empty($doctor_scope['branch_id']) && $branch_id && (int) $branch_id === (int) $doctor_scope['branch_id']);
            if (!$same_doc && !$same_branch) {
                return ['ok' => false, 'error' => 'Access denied. Cannot register a patient outside your authorized doctor or branch scope.'];
            }
        }

        $code = Helpers::make_code('CLN');
        $now = Database::now_utc();
        $nat4 = preg_replace('/\D/', '', (string) ($input['national_id_last4'] ?? '')) ?? '';

        global $wpdb;
        $inserted = $wpdb->insert(Database::table('patients'), [
            'patient_code'            => $code,
            'wp_user_id'              => $linked_wp_user_id,
            'primary_doctor_id'       => $doctor_id,
            'branch_id'               => $branch_id,
            'full_name'               => substr($full_name, 0, 191),
            'date_of_birth'           => $dob !== '' ? $dob : null,
            'gender'                  => $gender,
            'phone'                   => $phone,
            'email'                   => sanitize_email((string) ($input['email'] ?? '')) ?: null,
            'address'                 => sanitize_textarea_field((string) ($input['address'] ?? '')) ?: null,
            'emergency_contact_name'  => sanitize_text_field((string) ($input['emergency_contact_name'] ?? '')) ?: null,
            'emergency_contact_phone' => Helpers::sanitize_phone((string) ($input['emergency_contact_phone'] ?? '')) ?: null,
            'national_id_last4'       => strlen($nat4) === 4 ? $nat4 : null,
            'classification'          => $classification,
            'account_status'          => 'active',
            'is_synthetic_demo'       => !empty($input['is_synthetic_demo']) ? 1 : 0,
            'registered_at'           => $now,
            'updated_at'              => $now,
        ]);

        if ($inserted === false) {
            return ['ok' => false, 'error' => 'Unable to save patient record.'];
        }
        $pid = (int) $wpdb->insert_id;

        // Ensure 1:1 medical history container row exists
        $wpdb->insert(Database::table('medical_histories'), [
            'patient_id' => $pid,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        AuditService::log($actor, 'CREATE_PATIENT', 'patient', (string) $pid, ['patient_code' => $code]);
        return ['ok' => true, 'patient_id' => $pid, 'patient_code' => $code];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string}
     */
    public static function update(?\WP_User $actor, int $patient_id, array $input): array
    {
        $row = self::get_raw($patient_id);
        if (!$row) {
            return ['ok' => false, 'error' => 'Patient not found.'];
        }
        if (!AccessControl::can_access_patient($actor, $row, AccessControl::INTENT_BASIC_DEMOGRAPHICS)) {
            return ['ok' => false, 'error' => 'Access denied.'];
        }

        $updates = ['updated_at' => Database::now_utc()];
        if (isset($input['full_name'])) {
            $updates['full_name'] = sanitize_text_field((string) $input['full_name']);
        }
        if (isset($input['phone'])) {
            $updates['phone'] = Helpers::sanitize_phone((string) $input['phone']);
        }
        if (array_key_exists('email', $input)) {
            $updates['email'] = sanitize_email((string) $input['email']) ?: null;
        }
        if (array_key_exists('address', $input)) {
            $updates['address'] = sanitize_textarea_field((string) $input['address']) ?: null;
        }
        if (array_key_exists('emergency_contact_name', $input)) {
            $updates['emergency_contact_name'] = sanitize_text_field((string) $input['emergency_contact_name']) ?: null;
        }
        if (array_key_exists('emergency_contact_phone', $input)) {
            $updates['emergency_contact_phone'] = Helpers::sanitize_phone((string) $input['emergency_contact_phone']) ?: null;
        }
        if (isset($input['classification']) && in_array($input['classification'], ['new', 'returning', 'active', 'inactive'], true)) {
            $updates['classification'] = (string) $input['classification'];
        }

        if (isset($input['account_status']) && in_array($input['account_status'], ['active', 'inactive', 'archived'], true)) {
            if ($input['account_status'] === 'archived') {
                if (!AccessControl::can_access_patient($actor, $row, AccessControl::INTENT_ARCHIVE)) {
                    return ['ok' => false, 'error' => 'Only authorized doctors or administrators can archive patient records.'];
                }
                $updates['archived_at'] = Database::now_utc();
            }
            $updates['account_status'] = (string) $input['account_status'];
        }

        global $wpdb;
        $wpdb->update(Database::table('patients'), $updates, ['id' => $patient_id]);
        AuditService::log($actor, 'UPDATE_PATIENT', 'patient', (string) $patient_id, ['fields' => array_keys($updates)]);
        return ['ok' => true];
    }
}
