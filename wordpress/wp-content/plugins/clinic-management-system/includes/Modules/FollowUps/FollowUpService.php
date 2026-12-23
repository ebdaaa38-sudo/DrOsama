<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\FollowUps;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Modules\Patients\PatientService;
use ClinicCMS\Security\AccessControl;
use ClinicCMS\Security\Roles;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Follow-up scheduling & on-demand due detection (no background cron dependency on InfinityFree).
 */
final class FollowUpService
{
    public const STATUSES = ['scheduled', 'completed', 'missed', 'cancelled'];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_for_actor(?\WP_User $actor, ?string $status = null): array
    {
        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'doctor', 'patient'], true)) {
            return [];
        }

        global $wpdb;
        $f_tbl = Database::table('follow_ups');
        $p_tbl = Database::table('patients');
        $where = ['1=1'];
        $params = [];

        if ($role === 'patient') {
            $pat = PatientService::get_by_wp_user((int) $actor->ID);
            if (!$pat) {
                return [];
            }
            $where[] = 'f.patient_id = %d';
            $params[] = (int) $pat['id'];
        } elseif ($role === 'doctor') {
            $scope = AccessControl::doctor_scope_for_user((int) $actor->ID);
            if (!$scope['linked']) {
                return [];
            }
            $where[] = '(p.primary_doctor_id = %d OR p.branch_id = %d)';
            $params[] = (int) $scope['doctor_id'];
            $params[] = (int) $scope['branch_id'];
        }

        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $where[] = 'f.status = %s';
            $params[] = $status;
        }

        $sql = "SELECT f.*, p.full_name AS patient_name, p.patient_code, p.phone AS patient_phone
                FROM `{$f_tbl}` f
                INNER JOIN `{$p_tbl}` p ON f.patient_id = p.id
                WHERE " . implode(' AND ', $where) . '
                ORDER BY f.due_date ASC, f.id DESC LIMIT 200';

        $prepared = empty($params) ? $sql : $wpdb->prepare($sql, ...$params);
        return $wpdb->get_results($prepared, ARRAY_A) ?: [];
    }

    /**
     * Authorized per-patient follow-ups list (clinical read; receptionists strictly denied).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function list_for_patient(?\WP_User $actor, int $patient_id): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_READ);
        if (!$auth['ok']) {
            return [];
        }
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM `' . Database::table('follow_ups') . '` WHERE patient_id = %d ORDER BY due_date DESC, id DESC',
                $patient_id
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public static function create(?\WP_User $actor, int $patient_id, string $due_date, string $reason, ?int $prev_visit_id = null, string $notes = ''): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_WRITE);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }
        if (!Helpers::is_valid_date($due_date) || trim($reason) === '') {
            return ['ok' => false, 'error' => 'Valid due date and reason are required.'];
        }
        global $wpdb;
        if ($prev_visit_id !== null && $prev_visit_id > 0) {
            $v_pat = $wpdb->get_var(
                $wpdb->prepare('SELECT patient_id FROM `' . Database::table('visits') . '` WHERE id = %d LIMIT 1', $prev_visit_id)
            );
            if ($v_pat === null || (int) $v_pat !== $patient_id) {
                return ['ok' => false, 'error' => 'Referenced visit does not belong to this patient.'];
            }
        } else {
            $prev_visit_id = null;
        }
        $scope = AccessControl::actor_context($actor);
        $now = Database::now_utc();
        $wpdb->insert(Database::table('follow_ups'), [
            'patient_id'        => $patient_id,
            'doctor_id'         => $scope['doctor_id'],
            'previous_visit_id' => $prev_visit_id,
            'due_date'          => $due_date,
            'reason'            => sanitize_textarea_field($reason),
            'status'            => 'scheduled',
            'reminder_sent'     => 0,
            'notes'             => sanitize_textarea_field($notes) ?: null,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
        AuditService::log($actor, 'CREATE_FOLLOW_UP', 'follow_up', (string) $wpdb->insert_id, ['patient_id' => $patient_id]);
        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public static function update_status(?\WP_User $actor, int $follow_up_id, string $status, ?string $notes = null): array
    {
        if (!in_array($status, self::STATUSES, true)) {
            return ['ok' => false, 'error' => 'Invalid status.'];
        }
        global $wpdb;
        $tbl = Database::table('follow_ups');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$tbl}` WHERE id = %d LIMIT 1", $follow_up_id), ARRAY_A);
        if (!$row) {
            return ['ok' => false, 'error' => 'Follow-up not found.'];
        }
        $auth = PatientService::get_authorized($actor, (int) $row['patient_id'], AccessControl::INTENT_CLINICAL_WRITE);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }
        $updates = ['status' => $status, 'updated_at' => Database::now_utc()];
        if ($notes !== null) {
            $updates['notes'] = sanitize_textarea_field($notes) ?: null;
        }
        $wpdb->update($tbl, $updates, ['id' => $follow_up_id]);
        AuditService::log($actor, 'UPDATE_FOLLOW_UP', 'follow_up', (string) $follow_up_id, ['status' => $status]);
        return ['ok' => true];
    }
}
