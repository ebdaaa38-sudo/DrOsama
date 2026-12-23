<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Emr;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Modules\Doctors\DoctorService;
use ClinicCMS\Modules\Patients\PatientService;
use ClinicCMS\Security\AccessControl;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Electronic Medical Records (EMR) service:
 * - Immutable locked visits with append-only addendums
 * - Medical history, vital signs (server-side BMI), diagnoses
 * - Chronological timeline & side-by-side two-visit comparison
 * - Strictly enforces `clinical_read` / `clinical_write` via AccessControl (receptionists blocked)
 */
final class EmrService
{
    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string}
     */
    public static function save_medical_history(?\WP_User $actor, int $patient_id, array $input): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_WRITE);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }

        $smoking = in_array($input['smoking_status'] ?? '', ['never', 'former', 'current', 'not_collected'], true)
            ? (string) $input['smoking_status']
            : null;

        global $wpdb;
        $tbl = Database::table('medical_histories');
        $now = Database::now_utc();
        $data = [
            'previous_diseases'   => sanitize_textarea_field((string) ($input['previous_diseases'] ?? '')) ?: null,
            'chronic_conditions'  => sanitize_textarea_field((string) ($input['chronic_conditions'] ?? '')) ?: null,
            'previous_surgeries'  => sanitize_textarea_field((string) ($input['previous_surgeries'] ?? '')) ?: null,
            'family_history'      => sanitize_textarea_field((string) ($input['family_history'] ?? '')) ?: null,
            'allergies'           => sanitize_textarea_field((string) ($input['allergies'] ?? '')) ?: null,
            'current_medications' => sanitize_textarea_field((string) ($input['current_medications'] ?? '')) ?: null,
            'smoking_status'      => $smoking,
            'additional_notes'    => sanitize_textarea_field((string) ($input['additional_notes'] ?? '')) ?: null,
            'updated_by_user_id'  => $actor ? (int) $actor->ID : null,
            'updated_at'          => $now,
        ];

        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM `{$tbl}` WHERE patient_id = %d LIMIT 1", $patient_id));
        if ($existing) {
            $wpdb->update($tbl, $data, ['patient_id' => $patient_id]);
        } else {
            $data['patient_id'] = $patient_id;
            $data['created_at'] = $now;
            $wpdb->insert($tbl, $data);
        }

        AuditService::log($actor, 'UPDATE_MEDICAL_HISTORY', 'medical_history', (string) $patient_id, []);
        return ['ok' => true];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, vital_id?: int}
     */
    public static function record_vitals(?\WP_User $actor, int $patient_id, array $input, ?int $visit_id = null): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_WRITE);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }

        $weight = isset($input['weight_kg']) && $input['weight_kg'] !== '' ? (float) $input['weight_kg'] : null;
        $height = isset($input['height_cm']) && $input['height_cm'] !== '' ? (float) $input['height_cm'] : null;
        $bmi = Helpers::calculate_bmi($weight, $height);

        global $wpdb;
        if ($visit_id !== null && $visit_id > 0) {
            if (!self::visit_belongs_to_patient($visit_id, $patient_id)) {
                return ['ok' => false, 'error' => 'Referenced visit does not belong to this patient.'];
            }
        } else {
            $visit_id = null;
        }
        $wpdb->insert(Database::table('vital_signs'), [
            'patient_id'               => $patient_id,
            'visit_id'                 => $visit_id,
            'blood_pressure_systolic'  => isset($input['blood_pressure_systolic']) && $input['blood_pressure_systolic'] !== '' ? max(40, min(300, (int) $input['blood_pressure_systolic'])) : null,
            'blood_pressure_diastolic' => isset($input['blood_pressure_diastolic']) && $input['blood_pressure_diastolic'] !== '' ? max(20, min(200, (int) $input['blood_pressure_diastolic'])) : null,
            'heart_rate'               => isset($input['heart_rate']) && $input['heart_rate'] !== '' ? max(20, min(250, (int) $input['heart_rate'])) : null,
            'temperature_c'            => isset($input['temperature_c']) && $input['temperature_c'] !== '' ? max(30.0, min(45.0, (float) $input['temperature_c'])) : null,
            'respiratory_rate'         => isset($input['respiratory_rate']) && $input['respiratory_rate'] !== '' ? max(5, min(80, (int) $input['respiratory_rate'])) : null,
            'oxygen_saturation'        => isset($input['oxygen_saturation']) && $input['oxygen_saturation'] !== '' ? max(50, min(100, (int) $input['oxygen_saturation'])) : null,
            'weight_kg'                => $weight !== null ? max(1.0, min(350.0, $weight)) : null,
            'height_cm'                => $height !== null ? max(30.0, min(260.0, $height)) : null,
            'bmi'                      => $bmi,
            'recorded_by_user_id'      => $actor ? (int) $actor->ID : null,
            'recorded_at'              => Database::now_utc(),
        ]);
        $vid = (int) $wpdb->insert_id;

        AuditService::log($actor, 'RECORD_VITALS', 'vital_signs', (string) $vid, ['patient_id' => $patient_id]);
        return ['ok' => true, 'vital_id' => $vid];
    }

    /**
     * Creates a new immutable clinical visit (never overwrites previous visits).
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, visit_id?: int, visit_code?: string}
     */
    public static function create_visit(?\WP_User $actor, int $patient_id, array $input): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_WRITE);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }

        $chief = sanitize_textarea_field((string) ($input['chief_complaint'] ?? ''));
        if (strlen($chief) < 2) {
            return ['ok' => false, 'error' => 'Chief complaint is required.'];
        }

        $scope = AccessControl::actor_context($actor);
        $doctor_id = $scope['doctor_id'] ?: DoctorService::primary_id();
        if (!$doctor_id) {
            return ['ok' => false, 'error' => 'No active doctor linked.'];
        }

        $follow_up_date = trim((string) ($input['follow_up_date'] ?? ''));
        if ($follow_up_date !== '' && !Helpers::is_valid_date($follow_up_date)) {
            $follow_up_date = '';
        }

        $raw_appt_id = $input['appointment_id'] ?? null;
        $appt_id = null;
        if ($raw_appt_id !== null && $raw_appt_id !== '' && $raw_appt_id !== 0 && $raw_appt_id !== '0') {
            $appt_id = is_numeric($raw_appt_id) ? (int) $raw_appt_id : 0;
            if ($appt_id <= 0) {
                return ['ok' => false, 'error' => 'Invalid appointment reference.'];
            }
        }
        $visit_code = Helpers::make_code('VST');
        $now = Database::now_utc();

        global $wpdb;
        if ($appt_id !== null) {
            $appt_pat = $wpdb->get_var(
                $wpdb->prepare('SELECT patient_id FROM `' . Database::table('appointments') . '` WHERE id = %d LIMIT 1', $appt_id)
            );
            if ($appt_pat === null || (int) $appt_pat !== $patient_id) {
                return ['ok' => false, 'error' => 'Referenced appointment does not exist or does not belong to this patient.'];
            }
        }
        $wpdb->insert(Database::table('visits'), [
            'visit_code'           => $visit_code,
            'patient_id'           => $patient_id,
            'doctor_id'            => $doctor_id,
            'appointment_id'       => $appt_id,
            'visit_date'           => $now,
            'chief_complaint'      => $chief,
            'symptoms'             => sanitize_textarea_field((string) ($input['symptoms'] ?? '')) ?: null,
            'clinical_examination' => sanitize_textarea_field((string) ($input['clinical_examination'] ?? '')) ?: null,
            'treatment_plan'       => sanitize_textarea_field((string) ($input['treatment_plan'] ?? '')) ?: null,
            'doctor_notes'         => sanitize_textarea_field((string) ($input['doctor_notes'] ?? '')) ?: null,
            'addendums_json'       => '[]',
            'follow_up_date'       => $follow_up_date !== '' ? $follow_up_date : null,
            'is_locked'            => 1,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
        $visit_id = (int) $wpdb->insert_id;

        // Classify patient as returning safely without altering prior visits
        $wpdb->update(
            Database::table('patients'),
            ['classification' => 'returning', 'updated_at' => $now],
            ['id' => $patient_id]
        );

        if (!empty($input['vitals']) && is_array($input['vitals'])) {
            self::record_vitals($actor, $patient_id, $input['vitals'], $visit_id);
        }

        $dx_title = sanitize_text_field((string) ($input['diagnosis_title'] ?? ''));
        if ($dx_title !== '') {
            $wpdb->insert(Database::table('diagnoses'), [
                'patient_id'   => $patient_id,
                'visit_id'     => $visit_id,
                'doctor_id'    => $doctor_id,
                'icd_code'     => sanitize_text_field((string) ($input['diagnosis_icd'] ?? '')) ?: null,
                'title'        => substr($dx_title, 0, 255),
                'status'       => 'active',
                'diagnosed_at' => $now,
            ]);
        }

        if ($follow_up_date !== '') {
            $wpdb->insert(Database::table('follow_ups'), [
                'patient_id'        => $patient_id,
                'doctor_id'         => $doctor_id,
                'previous_visit_id' => $visit_id,
                'due_date'          => $follow_up_date,
                'reason'            => 'Follow-up for visit ' . $visit_code,
                'status'            => 'scheduled',
                'reminder_sent'     => 0,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
        }

        if ($appt_id !== null) {
            $wpdb->update(
                Database::table('appointments'),
                ['status' => 'completed', 'updated_at' => $now],
                ['id' => $appt_id, 'patient_id' => $patient_id]
            );
        }

        AuditService::log($actor, 'CREATE_VISIT', 'visit', (string) $visit_id, ['patient_id' => $patient_id, 'visit_code' => $visit_code]);
        return ['ok' => true, 'visit_id' => $visit_id, 'visit_code' => $visit_code];
    }

    /**
     * Records a standalone diagnosis linked to an existing visit belonging to the authorized patient.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, diagnosis_id?: int}
     */
    public static function create_diagnosis(?\WP_User $actor, int $patient_id, int $visit_id, array $input): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_WRITE);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }
        if ($visit_id <= 0 || !self::visit_belongs_to_patient($visit_id, $patient_id)) {
            return ['ok' => false, 'error' => 'Valid visit belonging to this patient is required for a diagnosis.'];
        }
        $title = sanitize_text_field((string) ($input['title'] ?? ''));
        if (strlen($title) < 2) {
            return ['ok' => false, 'error' => 'Diagnosis title is required.'];
        }
        $scope = AccessControl::actor_context($actor);
        $doctor_id = $scope['doctor_id'] ?: DoctorService::primary_id();
        if (!$doctor_id) {
            return ['ok' => false, 'error' => 'No active doctor linked.'];
        }
        $severity = in_array($input['severity'] ?? '', ['mild', 'moderate', 'severe', 'critical'], true)
            ? (string) $input['severity']
            : null;
        $status = in_array($input['status'] ?? '', ['active', 'resolved', 'chronic', 'ruled_out'], true)
            ? (string) $input['status']
            : 'active';

        global $wpdb;
        $wpdb->insert(Database::table('diagnoses'), [
            'patient_id'   => $patient_id,
            'visit_id'     => $visit_id,
            'doctor_id'    => $doctor_id,
            'icd_code'     => sanitize_text_field((string) ($input['icd_code'] ?? '')) ?: null,
            'title'        => substr($title, 0, 255),
            'severity'     => $severity,
            'status'       => $status,
            'notes'        => sanitize_textarea_field((string) ($input['notes'] ?? '')) ?: null,
            'diagnosed_at' => Database::now_utc(),
        ]);
        $dx_id = (int) $wpdb->insert_id;

        AuditService::log($actor, 'CREATE_DIAGNOSIS', 'diagnosis', (string) $dx_id, [
            'patient_id' => $patient_id,
            'visit_id'   => $visit_id,
            'status'     => $status,
        ]);
        return ['ok' => true, 'diagnosis_id' => $dx_id];
    }

    /**
     * Appends an immutable addendum without overwriting the original clinical note.
     *
     * @return array{ok: bool, error?: string, addendum_id?: string}
     */
    public static function add_addendum(?\WP_User $actor, int $visit_id, string $note, string $reason = ''): array
    {
        if ($visit_id <= 0) {
            return ['ok' => false, 'error' => 'Invalid visit ID.'];
        }
        $clean = sanitize_textarea_field($note);
        if (strlen($clean) < 2) {
            return ['ok' => false, 'error' => 'Addendum note is required.'];
        }

        global $wpdb;
        $tbl = Database::table('visits');
        $clean_reason = sanitize_text_field($reason);

        try {
            $result = Database::transaction(static function () use ($wpdb, $tbl, $actor, $visit_id, $clean, $clean_reason): array {
                // Lock target visit row atomically to prevent concurrent addendum lost updates.
                $visit = $wpdb->get_row(
                    $wpdb->prepare("SELECT id, patient_id, doctor_id, addendums_json FROM `{$tbl}` WHERE id = %d LIMIT 1 FOR UPDATE", $visit_id),
                    ARRAY_A
                );
                if (!$visit) {
                    return ['ok' => false, 'error' => 'Visit not found.'];
                }

                $auth = PatientService::get_authorized($actor, (int) $visit['patient_id'], AccessControl::INTENT_CLINICAL_WRITE);
                if (!$auth['ok']) {
                    return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
                }

                $raw_json = $visit['addendums_json'] ?? null;
                if (is_string($raw_json) && trim($raw_json) !== '') {
                    $decoded = json_decode($raw_json, true);
                    if (!is_array($decoded)) {
                        throw new \RuntimeException('Existing addendum history could not be parsed safely.');
                    }
                    $addendums = $decoded;
                } else {
                    $addendums = [];
                }

                $scope = AccessControl::actor_context($actor);
                $entry = self::build_addendum_entry(
                    $clean,
                    $clean_reason,
                    $actor ? (int) $actor->ID : null,
                    $scope['doctor_id'],
                    $actor ? (string) $actor->display_name : 'Unknown'
                );
                $addendums[] = $entry;

                // Strictly update ONLY addendums_json and updated_at — original visit fields remain immutable.
                $updated = $wpdb->update(
                    $tbl,
                    ['addendums_json' => Helpers::json_encode_safe($addendums), 'updated_at' => Database::now_utc()],
                    ['id' => $visit_id]
                );
                if ($updated === false) {
                    throw new \RuntimeException('Failed to persist visit addendum.');
                }

                return [
                    'ok'          => true,
                    'addendum_id' => $entry['id'],
                    'patient_id'  => (int) $visit['patient_id'],
                    'doctor_id'   => $scope['doctor_id'],
                ];
            });
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Unable to save visit addendum.'];
        }

        if (empty($result['ok'])) {
            return ['ok' => false, 'error' => (string) ($result['error'] ?? 'Unable to save visit addendum.')];
        }

        AuditService::log($actor, 'ADD_VISIT_ADDENDUM', 'visit', (string) $visit_id, [
            'patient_id'  => (int) $result['patient_id'],
            'addendum_id' => (string) $result['addendum_id'],
            'doctor_id'   => $result['doctor_id'],
        ]);
        return ['ok' => true, 'addendum_id' => (string) $result['addendum_id']];
    }

    /**
     * Pure helper constructing an immutable append-only addendum payload.
     *
     * @return array<string, mixed>
     */
    public static function build_addendum_entry(
        string $note,
        string $reason,
        ?int $author_user_id,
        ?int $doctor_id,
        string $author_name
    ): array {
        return [
            'id'           => Helpers::uuidv4(),
            'note'         => $note,
            'reason'       => $reason !== '' ? $reason : null,
            'doctorId'     => $doctor_id,
            'authorUserId' => $author_user_id,
            'authorName'   => $author_name,
            'createdAt'    => gmdate('c'),
        ];
    }

    /**
     * Chronological EMR bundle for authorized doctors, super admins, or owning patient.
     *
     * @return array{ok: bool, error?: string, bundle?: array<string, mixed>}
     */
    public static function get_patient_timeline(?\WP_User $actor, int $patient_id): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_READ);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }

        global $wpdb;
        $history = $wpdb->get_row($wpdb->prepare('SELECT * FROM `' . Database::table('medical_histories') . '` WHERE patient_id = %d LIMIT 1', $patient_id), ARRAY_A);
        $visits = $wpdb->get_results($wpdb->prepare('SELECT * FROM `' . Database::table('visits') . '` WHERE patient_id = %d ORDER BY visit_date DESC, id DESC', $patient_id), ARRAY_A) ?: [];
        $vitals = $wpdb->get_results($wpdb->prepare('SELECT * FROM `' . Database::table('vital_signs') . '` WHERE patient_id = %d ORDER BY recorded_at DESC, id DESC', $patient_id), ARRAY_A) ?: [];
        $diagnoses = $wpdb->get_results($wpdb->prepare('SELECT * FROM `' . Database::table('diagnoses') . '` WHERE patient_id = %d ORDER BY diagnosed_at DESC, id DESC', $patient_id), ARRAY_A) ?: [];

        AuditService::log($actor, 'VIEW_PATIENT_EMR', 'patient', (string) $patient_id, [
            'visit_count' => count($visits),
        ]);

        return [
            'ok'     => true,
            'bundle' => [
                'patient'         => $auth['patient'],
                'medical_history' => $history,
                'visits'          => $visits,
                'vital_signs'     => $vitals,
                'diagnoses'       => $diagnoses,
            ],
        ];
    }

    /**
     * Pure vital-signs delta calculator between two snapshots (NO automatic medical diagnoses).
     *
     * @param array<string, mixed>|null $left_vitals
     * @param array<string, mixed>|null $right_vitals
     * @return array{deltas: array<string, float|null>, rows: array<int, array<string, mixed>>}
     */
    public static function compute_vitals_delta(?array $left_vitals, ?array $right_vitals): array
    {
        $specs = [
            'blood_pressure_systolic'  => ['ar' => 'ضغط الدم الانقباضي', 'en' => 'Systolic BP', 'unit' => 'mmHg'],
            'blood_pressure_diastolic' => ['ar' => 'ضغط الدم الانبساطي', 'en' => 'Diastolic BP', 'unit' => 'mmHg'],
            'heart_rate'               => ['ar' => 'معدل النبض', 'en' => 'Heart Rate', 'unit' => 'bpm'],
            'temperature_c'            => ['ar' => 'درجة الحرارة', 'en' => 'Temperature', 'unit' => '°C'],
            'respiratory_rate'         => ['ar' => 'معدل التنفس', 'en' => 'Respiratory Rate', 'unit' => 'br/min'],
            'oxygen_saturation'        => ['ar' => 'تشبع الأكسجين', 'en' => 'SpO2', 'unit' => '%'],
            'weight_kg'                => ['ar' => 'الوزن', 'en' => 'Weight', 'unit' => 'kg'],
            'height_cm'                => ['ar' => 'الطول', 'en' => 'Height', 'unit' => 'cm'],
            'bmi'                      => ['ar' => 'مؤشر كتلة الجسم', 'en' => 'BMI', 'unit' => 'kg/m²'],
        ];

        $deltas = [];
        $rows = [];
        foreach ($specs as $metric => $meta) {
            $l_raw = ($left_vitals && array_key_exists($metric, $left_vitals) && $left_vitals[$metric] !== null && $left_vitals[$metric] !== '')
                ? (float) $left_vitals[$metric]
                : null;
            $r_raw = ($right_vitals && array_key_exists($metric, $right_vitals) && $right_vitals[$metric] !== null && $right_vitals[$metric] !== '')
                ? (float) $right_vitals[$metric]
                : null;
            $diff = ($l_raw !== null && $r_raw !== null) ? round($r_raw - $l_raw, 1) : null;
            $deltas[$metric] = $diff;
            $rows[] = [
                'metric'   => $metric,
                'label_ar' => $meta['ar'],
                'label_en' => $meta['en'],
                'unit'     => $meta['unit'],
                'left'     => $l_raw,
                'right'    => $r_raw,
                'delta'    => $diff,
            ];
        }

        return ['deltas' => $deltas, 'rows' => $rows];
    }

    /**
     * Side-by-side comparison of two clinical visits belonging to the same authorized patient.
     * Displays previous vs current values, differences, dates, and units — NO automatic diagnoses.
     *
     * @return array{ok: bool, error?: string, left?: array<string, mixed>, right?: array<string, mixed>, vitals_delta?: array<string, float|null>, comparison_rows?: array<int, array<string, mixed>>}
     */
    public static function compare_visits(?\WP_User $actor, int $patient_id, int $visit_a_id, int $visit_b_id): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_READ);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }
        $left = self::load_visit_snapshot($patient_id, $visit_a_id);
        $right = self::load_visit_snapshot($patient_id, $visit_b_id);
        if (!$left || !$right) {
            return ['ok' => false, 'error' => 'One or both visits could not be found for this patient.'];
        }

        $calc = self::compute_vitals_delta($left['vitals'], $right['vitals']);

        AuditService::log($actor, 'COMPARE_VISITS', 'patient', (string) $patient_id, [
            'visit_left_id'  => $visit_a_id,
            'visit_right_id' => $visit_b_id,
        ]);

        return [
            'ok'              => true,
            'left'            => $left,
            'right'           => $right,
            'vitals_delta'    => $calc['deltas'],
            'comparison_rows' => $calc['rows'],
        ];
    }

    public static function visit_belongs_to_patient(int $visit_id, int $patient_id): bool
    {
        global $wpdb;
        $owner = $wpdb->get_var(
            $wpdb->prepare('SELECT patient_id FROM `' . Database::table('visits') . '` WHERE id = %d LIMIT 1', $visit_id)
        );
        return $owner !== null && (int) $owner === $patient_id;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function load_visit_snapshot(int $patient_id, int $visit_id): ?array
    {
        global $wpdb;
        $visit = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM `' . Database::table('visits') . '` WHERE id = %d AND patient_id = %d LIMIT 1', $visit_id, $patient_id),
            ARRAY_A
        );
        if (!$visit) {
            return null;
        }
        $vitals = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM `' . Database::table('vital_signs') . '` WHERE visit_id = %d AND patient_id = %d ORDER BY id DESC LIMIT 1', $visit_id, $patient_id),
            ARRAY_A
        );
        $dx = $wpdb->get_results(
            $wpdb->prepare('SELECT * FROM `' . Database::table('diagnoses') . '` WHERE visit_id = %d AND patient_id = %d', $visit_id, $patient_id),
            ARRAY_A
        ) ?: [];
        $rx = $wpdb->get_results(
            $wpdb->prepare('SELECT * FROM `' . Database::table('prescriptions') . '` WHERE visit_id = %d AND patient_id = %d', $visit_id, $patient_id),
            ARRAY_A
        ) ?: [];
        $labs = $wpdb->get_results(
            $wpdb->prepare('SELECT * FROM `' . Database::table('lab_results') . '` WHERE visit_id = %d AND patient_id = %d', $visit_id, $patient_id),
            ARRAY_A
        ) ?: [];

        return [
            'visit'         => $visit,
            'vitals'        => $vitals ?: null,
            'diagnoses'     => $dx,
            'prescriptions' => $rx,
            'lab_results'   => $labs,
        ];
    }
}
