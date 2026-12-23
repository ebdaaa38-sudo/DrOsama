<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Labs;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Modules\Doctors\DoctorService;
use ClinicCMS\Modules\Patients\PatientService;
use ClinicCMS\Security\AccessControl;
use ClinicCMS\Security\Roles;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

final class LabService
{
    public const VALID_FLAGS = ['normal', 'high', 'low', 'critical'];

    public static function normalize_flag(string $flag): string
    {
        $lower = strtolower(trim($flag));
        return in_array($lower, self::VALID_FLAGS, true) ? $lower : 'normal';
    }

    /**
     * @return array{ok: bool, error?: string, order_id?: int}
     */
    public static function create_order(?\WP_User $actor, int $patient_id, string $test_name, string $priority = 'routine', ?int $visit_id = null, string $notes = ''): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_WRITE);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }
        $clean = sanitize_text_field($test_name);
        if (strlen($clean) < 2) {
            return ['ok' => false, 'error' => 'Test name is required.'];
        }

        global $wpdb;
        if ($visit_id !== null && $visit_id > 0) {
            $v_pat = $wpdb->get_var(
                $wpdb->prepare('SELECT patient_id FROM `' . Database::table('visits') . '` WHERE id = %d LIMIT 1', $visit_id)
            );
            if ($v_pat === null || (int) $v_pat !== $patient_id) {
                return ['ok' => false, 'error' => 'Referenced visit does not belong to this patient.'];
            }
        } else {
            $visit_id = null;
        }

        $scope = AccessControl::actor_context($actor);
        $doctor_id = $scope['doctor_id'] ?: DoctorService::primary_id();

        $wpdb->insert(Database::table('lab_orders'), [
            'patient_id'   => $patient_id,
            'visit_id'     => $visit_id,
            'doctor_id'    => $doctor_id,
            'test_name'    => substr($clean, 0, 200),
            'priority'     => in_array($priority, ['routine', 'urgent'], true) ? $priority : 'routine',
            'status'       => 'requested',
            'requested_at' => Database::now_utc(),
            'notes'        => sanitize_textarea_field($notes) ?: null,
        ]);
        $id = (int) $wpdb->insert_id;
        AuditService::log($actor, 'CREATE_LAB_ORDER', 'lab_order', (string) $id, ['patient_id' => $patient_id, 'visit_id' => $visit_id]);
        return ['ok' => true, 'order_id' => $id];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, result_id?: int}
     */
    public static function add_result(?\WP_User $actor, int $patient_id, array $input): array
    {
        $role = Roles::user_clinic_role($actor);
        if ($role === 'receptionist') {
            return ['ok' => false, 'error' => 'Receptionists cannot record laboratory results.'];
        }
        $intent = ($role === 'patient') ? AccessControl::INTENT_BASIC_DEMOGRAPHICS : AccessControl::INTENT_CLINICAL_WRITE;
        $auth = PatientService::get_authorized($actor, $patient_id, $intent);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }

        $test = sanitize_text_field((string) ($input['test_name'] ?? ''));
        $value = sanitize_text_field((string) ($input['result_value'] ?? ''));
        $date = trim((string) ($input['result_date'] ?? gmdate('Y-m-d')));
        if (strlen($test) < 2 || $value === '' || !Helpers::is_valid_date($date)) {
            return ['ok' => false, 'error' => 'Valid test name, result value, and date are required.'];
        }

        $is_doctor = in_array($role, ['super_admin', 'doctor'], true);
        $scope = AccessControl::actor_context($actor);
        $doctor_id = $is_doctor ? ($scope['doctor_id'] ?: DoctorService::primary_id()) : null;
        $order_id = isset($input['lab_order_id']) && (int) $input['lab_order_id'] > 0 ? (int) $input['lab_order_id'] : null;
        $visit_id = isset($input['visit_id']) && (int) $input['visit_id'] > 0 ? (int) $input['visit_id'] : null;
        $flag = self::normalize_flag((string) ($input['flag'] ?? 'normal'));
        $now = Database::now_utc();

        global $wpdb;
        if ($order_id !== null) {
            $ord_pat = $wpdb->get_var(
                $wpdb->prepare('SELECT patient_id FROM `' . Database::table('lab_orders') . '` WHERE id = %d LIMIT 1', $order_id)
            );
            if ($ord_pat === null || (int) $ord_pat !== $patient_id) {
                return ['ok' => false, 'error' => 'Referenced lab order does not belong to this patient.'];
            }
        }
        if ($visit_id !== null) {
            $v_pat = $wpdb->get_var(
                $wpdb->prepare('SELECT patient_id FROM `' . Database::table('visits') . '` WHERE id = %d LIMIT 1', $visit_id)
            );
            if ($v_pat === null || (int) $v_pat !== $patient_id) {
                return ['ok' => false, 'error' => 'Referenced visit does not belong to this patient.'];
            }
        }

        $wpdb->insert(Database::table('lab_results'), [
            'patient_id'            => $patient_id,
            'lab_order_id'          => $order_id,
            'visit_id'              => $visit_id,
            'test_name'             => substr($test, 0, 200),
            'result_value'          => substr($value, 0, 120),
            'unit'                  => sanitize_text_field((string) ($input['unit'] ?? '')) ?: null,
            'reference_range'       => sanitize_text_field((string) ($input['reference_range'] ?? '')) ?: null,
            'flag'                  => $flag,
            'result_date'           => $date,
            'doctor_comments'       => $is_doctor ? (sanitize_textarea_field((string) ($input['doctor_comments'] ?? '')) ?: null) : null,
            'reviewed_by_doctor_id' => $doctor_id,
            'reviewed_at'           => $is_doctor ? $now : null,
            'uploaded_by_user_id'   => $actor ? (int) $actor->ID : null,
            'created_at'            => $now,
        ]);
        $id = (int) $wpdb->insert_id;

        if ($order_id !== null) {
            $wpdb->update(
                Database::table('lab_orders'),
                ['status' => $is_doctor ? 'reviewed' : 'completed'],
                ['id' => $order_id, 'patient_id' => $patient_id]
            );
        }

        AuditService::log($actor, 'ADD_LAB_RESULT', 'lab_result', (string) $id, [
            'patient_id' => $patient_id,
            'flag'       => $flag,
        ]);
        return ['ok' => true, 'result_id' => $id];
    }

    /**
     * Records an authorized doctor's clinical review & comment on an existing lab result.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function review_result(?\WP_User $actor, int $result_id, string $comments, ?string $flag = null): array
    {
        if ($result_id <= 0) {
            return ['ok' => false, 'error' => 'Invalid lab result ID.'];
        }
        global $wpdb;
        $tbl = Database::table('lab_results');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$tbl}` WHERE id = %d LIMIT 1", $result_id), ARRAY_A);
        if (!$row) {
            return ['ok' => false, 'error' => 'Lab result not found.'];
        }

        $auth = PatientService::get_authorized($actor, (int) $row['patient_id'], AccessControl::INTENT_CLINICAL_WRITE);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }

        $scope = AccessControl::actor_context($actor);
        $doctor_id = $scope['doctor_id'] ?: DoctorService::primary_id();
        $now = Database::now_utc();
        $updates = [
            'doctor_comments'       => sanitize_textarea_field($comments) ?: null,
            'reviewed_by_doctor_id' => $doctor_id,
            'reviewed_at'           => $now,
        ];
        if ($flag !== null && $flag !== '') {
            $updates['flag'] = self::normalize_flag($flag);
        }

        $wpdb->update($tbl, $updates, ['id' => $result_id]);

        if (!empty($row['lab_order_id'])) {
            $wpdb->update(
                Database::table('lab_orders'),
                ['status' => 'reviewed'],
                ['id' => (int) $row['lab_order_id'], 'patient_id' => (int) $row['patient_id']]
            );
        }

        AuditService::log($actor, 'REVIEW_LAB_RESULT', 'lab_result', (string) $result_id, [
            'patient_id' => (int) $row['patient_id'],
            'flag'       => $updates['flag'] ?? $row['flag'],
        ]);
        return ['ok' => true];
    }

    /**
     * @return array{orders: array<int, array<string, mixed>>, results: array<int, array<string, mixed>>}
     */
    public static function list_for_patient(?\WP_User $actor, int $patient_id): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_READ);
        if (!$auth['ok']) {
            return ['orders' => [], 'results' => []];
        }
        global $wpdb;
        $orders = $wpdb->get_results(
            $wpdb->prepare('SELECT * FROM `' . Database::table('lab_orders') . '` WHERE patient_id = %d ORDER BY requested_at DESC, id DESC', $patient_id),
            ARRAY_A
        ) ?: [];
        $results = $wpdb->get_results(
            $wpdb->prepare('SELECT * FROM `' . Database::table('lab_results') . '` WHERE patient_id = %d ORDER BY result_date DESC, id DESC', $patient_id),
            ARRAY_A
        ) ?: [];
        return ['orders' => $orders, 'results' => $results];
    }
}
