<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Appointments;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Modules\Branches\BranchService;
use ClinicCMS\Modules\Doctors\DoctorService;
use ClinicCMS\Modules\Patients\PatientService;
use ClinicCMS\Security\AccessControl;
use ClinicCMS\Security\Roles;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Appointment slot generator, booking, rescheduling, cancellation, and double-booking prevention.
 * Combines InnoDB transaction (`SELECT ... FOR UPDATE`) with MySQL `uq_cms_active_slot` generated column.
 */
final class AppointmentService
{
    public const STATUSES = ['pending', 'confirmed', 'checked_in', 'in_progress', 'completed', 'cancelled', 'no_show'];
    public const VISIT_TYPES = ['consultation', 'follow_up', 'chronic_care'];

    /**
     * Pure deterministic slot validator against working hours and consultation interval (CLI unit-testable).
     *
     * @param array<string, mixed>|null $day_hours
     * @return array{ok: bool, error?: string, end_time?: string}
     */
    public static function validate_slot_against_hours(
        string $date,
        string $start_time,
        ?array $day_hours,
        int $duration_minutes,
        bool $reject_past = true
    ): array {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ['ok' => false, 'error' => 'Invalid appointment date format.'];
        }
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        if (!checkdate($m, $d, $y)) {
            return ['ok' => false, 'error' => 'Invalid calendar date.'];
        }
        if ($reject_past && $date < gmdate('Y-m-d')) {
            return ['ok' => false, 'error' => 'Appointment date cannot be in the past.'];
        }
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $start_time)) {
            return ['ok' => false, 'error' => 'Invalid time slot format.'];
        }
        if (!$day_hours || !empty($day_hours['closed'])) {
            return ['ok' => false, 'error' => 'Clinic is closed on the selected date.'];
        }

        $open_str = (string) ($day_hours['open'] ?? '');
        $close_str = (string) ($day_hours['close'] ?? '');
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $open_str) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $close_str)) {
            return ['ok' => false, 'error' => 'Clinic working hours are not configured properly for this date.'];
        }

        $duration = max(10, $duration_minutes);
        [$open_h, $open_m] = array_map('intval', explode(':', $open_str));
        [$close_h, $close_m] = array_map('intval', explode(':', $close_str));
        [$start_h, $start_m] = array_map('intval', explode(':', $start_time));

        $open_min = $open_h * 60 + $open_m;
        $close_min = $close_h * 60 + $close_m;
        $start_min = $start_h * 60 + $start_m;

        if ($start_min < $open_min || ($start_min + $duration) > $close_min) {
            return ['ok' => false, 'error' => 'Selected time slot is outside clinic working hours.'];
        }
        if (($start_min - $open_min) % $duration !== 0) {
            return ['ok' => false, 'error' => 'Selected time slot does not match clinic appointment intervals.'];
        }

        $end_min = $start_min + $duration;
        $end_time = sprintf('%02d:%02d', intdiv($end_min, 60) % 24, $end_min % 60);
        return ['ok' => true, 'end_time' => $end_time];
    }

    /**
     * Live server-side check ensuring active doctor, active branch, valid doctor-branch assignment,
     * open weekday, and exact interval alignment.
     *
     * @return array{ok: bool, error?: string, doctor?: array<string, mixed>, branch?: array<string, mixed>, duration_minutes?: int, end_time?: string}
     */
    public static function validate_slot_against_schedule(
        string $date,
        string $start_time,
        int $doctor_id,
        int $branch_id,
        bool $reject_past = true
    ): array {
        $doc = DoctorService::get($doctor_id);
        if (!$doc || empty($doc['is_active'])) {
            return ['ok' => false, 'error' => 'Selected doctor is not available.'];
        }
        $branch = BranchService::get($branch_id);
        if (!$branch || empty($branch['is_active'])) {
            return ['ok' => false, 'error' => 'Selected clinic branch is not available.'];
        }
        if (!empty($doc['branch_id']) && (int) $doc['branch_id'] !== $branch_id) {
            return ['ok' => false, 'error' => 'Selected doctor is not assigned to this clinic branch.'];
        }

        $day_key = Helpers::weekday_key($date);
        $hours = $branch['working_hours'][$day_key] ?? ['open' => '16:00', 'close' => '21:00', 'closed' => ($day_key === 'friday')];
        $duration = max(10, (int) $doc['consultation_duration_minutes']);

        $slot_check = self::validate_slot_against_hours($date, $start_time, is_array($hours) ? $hours : null, $duration, $reject_past);
        if (!$slot_check['ok']) {
            return $slot_check;
        }

        return [
            'ok'               => true,
            'doctor'           => $doc,
            'branch'           => $branch,
            'duration_minutes' => $duration,
            'end_time'         => $slot_check['end_time'],
        ];
    }

    /**
     * @return array{closed: bool, duration_minutes: int, slots: array<int, array{start_time: string, end_time: string, available: bool}>}
     */
    public static function available_slots(string $date, ?int $doctor_id = null, ?int $branch_id = null): array
    {
        if (!Helpers::is_valid_date($date)) {
            return ['closed' => true, 'duration_minutes' => 30, 'slots' => []];
        }
        $doc_id = $doctor_id ?: DoctorService::primary_id();
        $doc = $doc_id ? DoctorService::get($doc_id) : null;
        if (!$doc || empty($doc['is_active'])) {
            return ['closed' => true, 'duration_minutes' => 30, 'slots' => []];
        }
        $duration = max(10, (int) $doc['consultation_duration_minutes']);

        $br_id = $branch_id ?: (!empty($doc['branch_id']) ? (int) $doc['branch_id'] : BranchService::primary_id());
        $branch = $br_id ? BranchService::get($br_id) : null;
        if (!$branch || empty($branch['is_active'])) {
            return ['closed' => true, 'duration_minutes' => $duration, 'slots' => []];
        }
        if (!empty($doc['branch_id']) && (int) $doc['branch_id'] !== (int) $br_id) {
            return ['closed' => true, 'duration_minutes' => $duration, 'slots' => []];
        }
        $day_key = Helpers::weekday_key($date);
        $hours = $branch['working_hours'][$day_key] ?? ['open' => '16:00', 'close' => '21:00', 'closed' => ($day_key === 'friday')];

        if (!empty($hours['closed'])) {
            return ['closed' => true, 'duration_minutes' => $duration, 'slots' => []];
        }

        global $wpdb;
        $tbl = Database::table('appointments');
        $booked_rows = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT start_time FROM `{$tbl}`
                 WHERE doctor_id = %d AND appointment_date = %s AND is_waiting_list = 0 AND status <> 'cancelled'",
                (int) $doc_id,
                $date
            )
        ) ?: [];
        $booked_set = array_flip(array_map('strval', $booked_rows));

        [$open_h, $open_m] = array_map('intval', explode(':', (string) $hours['open']));
        [$close_h, $close_m] = array_map('intval', explode(':', (string) $hours['close']));
        $cursor = $open_h * 60 + $open_m;
        $limit = $close_h * 60 + $close_m;
        $slots = [];

        while ($cursor + $duration <= $limit) {
            $start = sprintf('%02d:%02d', intdiv($cursor, 60), $cursor % 60);
            $slots[] = [
                'start_time' => $start,
                'end_time'   => Helpers::add_minutes_to_time($start, $duration),
                'available'  => !isset($booked_set[$start]),
            ];
            $cursor += $duration;
        }

        return ['closed' => false, 'duration_minutes' => $duration, 'slots' => $slots];
    }

    /**
     * Transactional booking with conflict protection (`SELECT ... FOR UPDATE` + DB unique constraint),
     * internal staff authorization (SEC-P7-03), and server-side schedule validation (SEC-P7-04).
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, conflict?: bool, error?: string, appointment_id?: int, booking_code?: string, is_waiting_list?: bool}
     */
    public static function book(?\WP_User $actor, array $input, bool $allow_public = false): array
    {
        $role = 'none';
        $doctor_scope = null;

        // SEC-P7-03: Enforce explicit staff authorization internally when not using the public pathway.
        if (!$allow_public) {
            if (!$actor || !$actor->exists()) {
                return ['ok' => false, 'error' => 'Authentication required.'];
            }
            if (get_user_meta($actor->ID, 'cms_account_active', true) === '0') {
                return ['ok' => false, 'error' => 'Account is deactivated.'];
            }
            $role = Roles::user_clinic_role($actor);
            if (!in_array($role, ['super_admin', 'doctor', 'receptionist'], true)) {
                return ['ok' => false, 'error' => 'Access denied. Authorized clinic staff role required.'];
            }
            if ($role === 'doctor') {
                $doctor_scope = AccessControl::doctor_scope_for_user((int) $actor->ID);
                if (!$doctor_scope['linked'] || !$doctor_scope['doctor_id']) {
                    return ['ok' => false, 'error' => 'Doctor account is not linked to an active profile.'];
                }
            }
        }

        $name = sanitize_text_field((string) ($input['patient_name'] ?? ''));
        $phone = Helpers::sanitize_phone((string) ($input['patient_phone'] ?? ''));
        $date = trim((string) ($input['appointment_date'] ?? ''));
        $start = trim((string) ($input['start_time'] ?? ''));
        if (strlen($name) < 2 || strlen($phone) < 7 || !Helpers::is_valid_date($date) || !Helpers::is_valid_time($start)) {
            return ['ok' => false, 'error' => 'Please provide valid name, phone, date, and time slot.'];
        }

        $doctor_id = isset($input['doctor_id']) && (int) $input['doctor_id'] > 0
            ? (int) $input['doctor_id']
            : ($role === 'doctor' && $doctor_scope ? (int) $doctor_scope['doctor_id'] : DoctorService::primary_id());
        if (!$doctor_id) {
            return ['ok' => false, 'error' => 'No active doctor configured.'];
        }
        $doc = DoctorService::get($doctor_id);
        if (!$doc || empty($doc['is_active'])) {
            return ['ok' => false, 'error' => 'Selected doctor is not available.'];
        }
        $duration = max(10, (int) $doc['consultation_duration_minutes']);
        $branch_id = isset($input['branch_id']) && (int) $input['branch_id'] > 0
            ? (int) $input['branch_id']
            : (!empty($doc['branch_id']) ? (int) $doc['branch_id'] : BranchService::primary_id());
        if (!$branch_id) {
            return ['ok' => false, 'error' => 'No active clinic branch configured.'];
        }

        // Doctor scope enforcement (cannot book for an unrelated doctor outside their branch)
        if (!$allow_public && $role === 'doctor' && $doctor_scope) {
            $same_doc = ((int) $doctor_id === (int) $doctor_scope['doctor_id']);
            $same_branch = (!empty($doctor_scope['branch_id']) && (int) $branch_id === (int) $doctor_scope['branch_id']);
            if (!$same_doc && !$same_branch) {
                return ['ok' => false, 'error' => 'Access denied. Cannot book appointments outside your authorized doctor or branch scope.'];
            }
        }

        // Public bookings can NEVER attach to an existing patient_id or force confirmed status
        $patient_id = null;
        if (!$allow_public && isset($input['patient_id']) && (int) $input['patient_id'] > 0) {
            $patient_id = (int) $input['patient_id'];
            $pat_auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_BASIC_DEMOGRAPHICS);
            if (empty($pat_auth['ok'])) {
                return ['ok' => false, 'error' => $pat_auth['error'] ?? 'Access denied to this patient record.'];
            }
        }

        // SEC-P7-04: Validate branch, doctor assignment, open day, and slot interval server-side
        $schedule_check = self::validate_slot_against_schedule($date, $start, (int) $doctor_id, (int) $branch_id, $allow_public);
        if (!$schedule_check['ok']) {
            return ['ok' => false, 'error' => (string) ($schedule_check['error'] ?? 'Selected time slot is invalid.')];
        }

        $visit_type = in_array($input['visit_type'] ?? '', self::VISIT_TYPES, true) ? (string) $input['visit_type'] : 'consultation';
        $allow_waitlist = !empty($input['allow_waiting_list']);
        $force_waitlist = !$allow_public && !empty($input['is_waiting_list']);
        $status = (!$allow_public && ($input['status'] ?? '') === 'confirmed') ? 'confirmed' : 'pending';

        global $wpdb;
        $tbl = Database::table('appointments');
        $booking_code = Helpers::make_code('BK');
        $now = Database::now_utc();

        try {
            return Database::transaction(static function () use (
                $wpdb,
                $tbl,
                $actor,
                $allow_public,
                $doctor_id,
                $branch_id,
                $patient_id,
                $name,
                $phone,
                $input,
                $date,
                $start,
                $duration,
                $visit_type,
                $status,
                $allow_waitlist,
                $force_waitlist,
                $booking_code,
                $now
            ): array {
                // Re-verify schedule rules inside the transaction before acquiring slot lock (SEC-P7-04)
                $recheck = self::validate_slot_against_schedule($date, $start, (int) $doctor_id, (int) $branch_id, $allow_public);
                if (!$recheck['ok']) {
                    return ['ok' => false, 'error' => (string) ($recheck['error'] ?? 'Selected time slot is no longer available.')];
                }
                $duration = (int) ($recheck['duration_minutes'] ?? $duration);

                $existing_id = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT id FROM `{$tbl}`
                         WHERE doctor_id = %d AND appointment_date = %s AND start_time = %s
                           AND is_waiting_list = 0 AND status <> 'cancelled'
                         LIMIT 1 FOR UPDATE",
                        $doctor_id,
                        $date,
                        $start
                    )
                );

                $is_waitlist = $force_waitlist;
                if ($existing_id && !$force_waitlist) {
                    if (!$allow_waitlist) {
                        return ['ok' => false, 'conflict' => true, 'error' => 'Selected time slot is already booked.'];
                    }
                    $is_waitlist = true;
                }

                $ok = $wpdb->insert($tbl, [
                    'booking_code'           => $booking_code,
                    'patient_id'             => $patient_id,
                    'doctor_id'              => $doctor_id,
                    'branch_id'              => $branch_id,
                    'patient_name_snapshot'  => substr($name, 0, 191),
                    'patient_phone_snapshot' => $phone,
                    'patient_email_snapshot' => sanitize_email((string) ($input['patient_email'] ?? '')) ?: null,
                    'appointment_date'       => $date,
                    'start_time'             => $start,
                    'end_time'               => Helpers::add_minutes_to_time($start, $duration),
                    'duration_minutes'       => $duration,
                    'visit_type'             => $visit_type,
                    'status'                 => $status,
                    'is_waiting_list'        => $is_waitlist ? 1 : 0,
                    'reason'                 => sanitize_textarea_field((string) ($input['reason'] ?? '')) ?: null,
                    'reception_notes'        => $allow_public ? null : (sanitize_textarea_field((string) ($input['reception_notes'] ?? '')) ?: null),
                    'created_by_user_id'     => ($actor && $actor->exists()) ? (int) $actor->ID : null,
                    'created_at'             => $now,
                    'updated_at'             => $now,
                ]);

                if ($ok === false) {
                    if (Database::is_duplicate_entry($wpdb->last_error)) {
                        return ['ok' => false, 'conflict' => true, 'error' => 'Selected time slot was just booked. Please choose another time.'];
                    }
                    return ['ok' => false, 'error' => 'Unable to save appointment.'];
                }

                $id = (int) $wpdb->insert_id;
                AuditService::log($actor, 'BOOK_APPOINTMENT', 'appointment', (string) $id, [
                    'booking_code' => $booking_code,
                    'date'         => $date,
                    'start_time'   => $start,
                    'waitlist'     => $is_waitlist,
                    'public'       => $allow_public,
                ]);

                return [
                    'ok'              => true,
                    'appointment_id'  => $id,
                    'booking_code'    => $booking_code,
                    'is_waiting_list' => $is_waitlist,
                ];
            });
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Unable to process booking request.'];
        }
    }

    /**
     * Role- and branch-filtered appointment list.
     *
     * @param array{from?: string, to?: string, status?: string, doctor_id?: int, branch_id?: int, patient_id?: int} $filters
     * @return array<int, array<string, mixed>>
     */
    public static function list_for_actor(?\WP_User $actor, array $filters = []): array
    {
        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'doctor', 'receptionist', 'patient'], true)) {
            return [];
        }

        global $wpdb;
        $tbl = Database::table('appointments');
        $where = ['1=1'];
        $params = [];

        if ($role === 'patient') {
            $pat = \ClinicCMS\Modules\Patients\PatientService::get_by_wp_user((int) $actor->ID);
            if (!$pat) {
                return [];
            }
            $where[] = 'patient_id = %d';
            $params[] = (int) $pat['id'];
        } elseif ($role === 'doctor') {
            $scope = AccessControl::doctor_scope_for_user((int) $actor->ID);
            if (!$scope['linked']) {
                return [];
            }
            $where[] = '(doctor_id = %d OR branch_id = %d)';
            $params[] = (int) $scope['doctor_id'];
            $params[] = (int) $scope['branch_id'];
        } elseif (!empty($filters['patient_id'])) {
            $where[] = 'patient_id = %d';
            $params[] = (int) $filters['patient_id'];
        }

        if (!empty($filters['doctor_id'])) {
            $where[] = 'doctor_id = %d';
            $params[] = (int) $filters['doctor_id'];
        }
        if (!empty($filters['branch_id'])) {
            $where[] = 'branch_id = %d';
            $params[] = (int) $filters['branch_id'];
        }
        if (!empty($filters['from']) && Helpers::is_valid_date($filters['from'])) {
            $where[] = 'appointment_date >= %s';
            $params[] = $filters['from'];
        }
        if (!empty($filters['to']) && Helpers::is_valid_date($filters['to'])) {
            $where[] = 'appointment_date <= %s';
            $params[] = $filters['to'];
        }
        if (!empty($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
            $where[] = 'status = %s';
            $params[] = $filters['status'];
        }

        $sql = "SELECT * FROM `{$tbl}` WHERE " . implode(' AND ', $where) . ' ORDER BY appointment_date ASC, start_time ASC LIMIT 300';
        $prepared = empty($params) ? $sql : $wpdb->prepare($sql, ...$params);
        return $wpdb->get_results($prepared, ARRAY_A) ?: [];
    }

    /**
     * @param array<string, mixed> $changes
     * @return array{ok: bool, conflict?: bool, error?: string}
     */
    public static function update(?\WP_User $actor, int $appointment_id, array $changes): array
    {
        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'doctor', 'receptionist'], true)) {
            return ['ok' => false, 'error' => 'Access denied.'];
        }

        global $wpdb;
        $tbl = Database::table('appointments');
        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$tbl}` WHERE id = %d LIMIT 1", $appointment_id), ARRAY_A);
        if (!$existing) {
            return ['ok' => false, 'error' => 'Appointment not found.'];
        }

        if ($role === 'doctor') {
            $scope = AccessControl::doctor_scope_for_user((int) $actor->ID);
            if (!$scope['linked'] || ((int) $existing['doctor_id'] !== (int) $scope['doctor_id'] && (int) $existing['branch_id'] !== (int) $scope['branch_id'])) {
                return ['ok' => false, 'error' => 'Access denied to this appointment.'];
            }
        }

        $updates = ['updated_at' => Database::now_utc()];
        $target_date = (string) $existing['appointment_date'];
        $target_start = (string) $existing['start_time'];
        $target_wait = (int) $existing['is_waiting_list'];
        $target_status = (string) $existing['status'];

        if (isset($changes['status']) && in_array($changes['status'], self::STATUSES, true)) {
            $target_status = (string) $changes['status'];
            $updates['status'] = $target_status;
        }
        if (isset($changes['appointment_date']) && Helpers::is_valid_date((string) $changes['appointment_date'])) {
            $target_date = (string) $changes['appointment_date'];
            $updates['appointment_date'] = $target_date;
        }
        if (isset($changes['start_time']) && Helpers::is_valid_time((string) $changes['start_time'])) {
            $target_start = (string) $changes['start_time'];
            $updates['start_time'] = $target_start;
            $updates['end_time'] = Helpers::add_minutes_to_time($target_start, (int) $existing['duration_minutes']);
        }
        if (array_key_exists('is_waiting_list', $changes)) {
            $target_wait = !empty($changes['is_waiting_list']) ? 1 : 0;
            $updates['is_waiting_list'] = $target_wait;
        }
        if (array_key_exists('reception_notes', $changes)) {
            $updates['reception_notes'] = sanitize_textarea_field((string) $changes['reception_notes']) ?: null;
        }

        if ($target_wait === 0 && $target_status !== 'cancelled') {
            $conflict = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM `{$tbl}`
                     WHERE id <> %d AND doctor_id = %d AND appointment_date = %s AND start_time = %s
                       AND is_waiting_list = 0 AND status <> 'cancelled' LIMIT 1",
                    $appointment_id,
                    (int) $existing['doctor_id'],
                    $target_date,
                    $target_start
                )
            );
            if ($conflict) {
                return ['ok' => false, 'conflict' => true, 'error' => 'Cannot reschedule: target slot is already occupied.'];
            }
        }

        $res = $wpdb->update($tbl, $updates, ['id' => $appointment_id]);
        if ($res === false) {
            if (Database::is_duplicate_entry($wpdb->last_error)) {
                return ['ok' => false, 'conflict' => true, 'error' => 'Cannot reschedule: target slot is already occupied.'];
            }
            return ['ok' => false, 'error' => 'Unable to update appointment.'];
        }

        AuditService::log($actor, 'UPDATE_APPOINTMENT', 'appointment', (string) $appointment_id, [
            'status' => $target_status,
            'date'   => $target_date,
            'start'  => $target_start,
        ]);
        return ['ok' => true];
    }

    /**
     * Allows a patient to cancel ONLY their own pending/confirmed appointment.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function cancel_by_patient(?\WP_User $actor, int $appointment_id): array
    {
        if (Roles::user_clinic_role($actor) !== 'patient') {
            return ['ok' => false, 'error' => 'Access denied.'];
        }
        $pat = \ClinicCMS\Modules\Patients\PatientService::get_by_wp_user((int) $actor->ID);
        if (!$pat) {
            return ['ok' => false, 'error' => 'Patient profile not found.'];
        }
        global $wpdb;
        $tbl = Database::table('appointments');
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE `{$tbl}`
                 SET status = 'cancelled', updated_at = %s
                 WHERE id = %d AND patient_id = %d AND status IN ('pending', 'confirmed')",
                Database::now_utc(),
                $appointment_id,
                (int) $pat['id']
            )
        );
        if (!$updated) {
            return ['ok' => false, 'error' => 'Appointment not found or cannot be cancelled in its current status.'];
        }
        AuditService::log($actor, 'PATIENT_CANCEL_APPOINTMENT', 'appointment', (string) $appointment_id, []);
        return ['ok' => true];
    }
}
