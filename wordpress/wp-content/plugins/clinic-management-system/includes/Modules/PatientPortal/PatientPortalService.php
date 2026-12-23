<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\PatientPortal;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Appointments\AppointmentService;
use ClinicCMS\Modules\Attachments\AttachmentService;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Modules\Branches\BranchService;
use ClinicCMS\Modules\Consents\ConsentService;
use ClinicCMS\Modules\Doctors\DoctorService;
use ClinicCMS\Modules\Emr\EmrService;
use ClinicCMS\Modules\FollowUps\FollowUpService;
use ClinicCMS\Modules\Labs\LabService;
use ClinicCMS\Modules\Messaging\MessagingService;
use ClinicCMS\Modules\Notifications\NotificationService;
use ClinicCMS\Modules\Patients\PatientService;
use ClinicCMS\Modules\Prescriptions\PrescriptionService;
use ClinicCMS\Security\AccessControl;
use ClinicCMS\Security\RateLimiter;
use ClinicCMS\Security\Roles;
use ClinicCMS\Security\StorageGuard;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Phase 6 Patient Portal Service — strict 1:1 ownership, server-side redaction,
 * consent gating, fail-closed attachments, and manual-refresh messaging.
 *
 * SECURITY INVARIANTS:
 * - Resolves patient identity STRICTLY from the authenticated WordPress user (`wp_user_id`).
 * - NEVER trusts browser-supplied `patient_id`, `visit_id`, `appointment_id`, `attachment_id`, or `conversation_id`.
 * - Denies unlinked (0 matches), ambiguous (>1 matches), and inactive/archived patient accounts.
 * - Strips private `doctor_notes`, confidential follow-up `notes`, internal `reception_notes`,
 *   diagnosis internal notes, `additional_notes`, `authorUserId`, `stored_filename`,
 *   `storage_provider`, `storage_mode`, and `sha256` before returning any patient payload.
 * - Enforces granular consents (`medical_record_storage`, `electronic_communication`, `medical_document_uploads`).
 * - Manual refresh ONLY — zero polling, timers, WebSockets, or EventSource.
 */
final class PatientPortalService
{
    public const PORTAL_TABS = [
        'overview',
        'profile',
        'appointments',
        'history',
        'visits',
        'prescriptions',
        'labs',
        'follow_ups',
        'attachments',
        'messages',
        'consents',
        'account',
    ];

    public const ALLOWED_PROFILE_UPDATE_FIELDS = [
        'phone',
        'email',
        'address',
        'emergency_contact_name',
        'emergency_contact_phone',
    ];

    public const CLINICAL_READ_TABS = [
        'history',
        'visits',
        'prescriptions',
        'labs',
        'follow_ups',
    ];

    /**
     * Pure deterministic gate for Patient Portal access (unit-testable without WP/DB).
     *
     * @param array{user_id: int, role: string, is_active: bool} $actor_ctx
     * @param array<string, mixed>|null $patient_row
     * @return array{ok: bool, reason: string}
     */
    public static function evaluate_patient_portal_access(array $actor_ctx, ?array $patient_row, int $match_count): array
    {
        if (empty($actor_ctx['is_active']) || (int) ($actor_ctx['user_id'] ?? 0) <= 0) {
            return ['ok' => false, 'reason' => 'inactive_user'];
        }
        if ((string) ($actor_ctx['role'] ?? 'none') !== 'patient') {
            return ['ok' => false, 'reason' => 'invalid_role'];
        }
        if ($match_count === 0 || $patient_row === null) {
            return ['ok' => false, 'reason' => 'unlinked'];
        }
        if ($match_count !== 1) {
            return ['ok' => false, 'reason' => 'ambiguous_link'];
        }
        $owner_wp_id = isset($patient_row['wp_user_id']) ? (int) $patient_row['wp_user_id'] : 0;
        if ($owner_wp_id <= 0 || $owner_wp_id !== (int) $actor_ctx['user_id']) {
            return ['ok' => false, 'reason' => 'ownership_mismatch'];
        }
        if ((string) ($patient_row['account_status'] ?? '') !== 'active') {
            return ['ok' => false, 'reason' => 'inactive_patient'];
        }
        return ['ok' => true, 'reason' => 'ok'];
    }

    /**
     * Allowlists ONLY safe demographic fields a patient may self-update.
     * Drops immutable/admin fields (full_name, classification, account_status, primary_doctor_id, branch_id, wp_user_id, etc.).
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function allowed_profile_update_fields(array $input): array
    {
        $safe = [];
        foreach (self::ALLOWED_PROFILE_UPDATE_FIELDS as $field) {
            if (array_key_exists($field, $input)) {
                $safe[$field] = (string) $input[$field];
            }
        }
        return $safe;
    }

    /**
     * Redacts patient row to safe patient-facing profile fields only.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed>|null $doctor
     * @param array<string, mixed>|null $branch
     * @return array<string, mixed>
     */
    public static function sanitize_profile_for_patient(array $row, ?array $doctor = null, ?array $branch = null): array
    {
        return [
            'patient_code'            => (string) ($row['patient_code'] ?? ''),
            'full_name'               => (string) ($row['full_name'] ?? ''),
            'date_of_birth'           => $row['date_of_birth'] ?? null,
            'gender'                  => (string) ($row['gender'] ?? 'unspecified'),
            'phone'                   => (string) ($row['phone'] ?? ''),
            'email'                   => (string) ($row['email'] ?? ''),
            'address'                 => (string) ($row['address'] ?? ''),
            'emergency_contact_name'  => (string) ($row['emergency_contact_name'] ?? ''),
            'emergency_contact_phone' => (string) ($row['emergency_contact_phone'] ?? ''),
            'classification'          => (string) ($row['classification'] ?? 'new'),
            'account_status'          => (string) ($row['account_status'] ?? 'active'),
            'registered_at'           => (string) ($row['registered_at'] ?? ''),
            'doctor_name_ar'          => $doctor ? (string) ($doctor['full_name_ar'] ?? '') : '',
            'doctor_name_en'          => $doctor ? (string) ($doctor['full_name_en'] ?? '') : '',
            'doctor_specialty_ar'     => $doctor ? (string) ($doctor['specialty_ar'] ?? '') : '',
            'doctor_specialty_en'     => $doctor ? (string) ($doctor['specialty_en'] ?? '') : '',
            'branch_name_ar'          => $branch ? (string) ($branch['name_ar'] ?? '') : '',
            'branch_name_en'          => $branch ? (string) ($branch['name_en'] ?? '') : '',
            'branch_address_ar'       => $branch ? (string) ($branch['address_ar'] ?? '') : '',
            'branch_address_en'       => $branch ? (string) ($branch['address_en'] ?? '') : '',
            'branch_phone'            => $branch ? (string) ($branch['phone'] ?? '') : '',
        ];
    }

    /**
     * Strips private `doctor_notes` and internal identifiers from a visit record.
     *
     * @param array<string, mixed> $visit
     * @param array<int, array<string, mixed>> $diagnoses
     * @param array<int, array<string, mixed>> $vitals
     * @return array<string, mixed>
     */
    public static function sanitize_visit_for_patient(array $visit, array $diagnoses = [], array $vitals = []): array
    {
        $raw_addendums = is_array($visit['addendums_json'] ?? null)
            ? $visit['addendums_json']
            : self::decode_json_list($visit['addendums_json'] ?? null);

        $clean_addendums = [];
        foreach ($raw_addendums as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $clean_addendums[] = [
                'id'         => (string) ($entry['id'] ?? ''),
                'note'       => (string) ($entry['note'] ?? ''),
                'reason'     => isset($entry['reason']) && $entry['reason'] !== null ? (string) $entry['reason'] : null,
                'authorName' => (string) ($entry['authorName'] ?? ''),
                'createdAt'  => (string) ($entry['createdAt'] ?? ''),
            ];
        }

        $clean_dx = [];
        foreach ($diagnoses as $dx) {
            if (!is_array($dx)) {
                continue;
            }
            $clean_dx[] = [
                'icd_code'     => isset($dx['icd_code']) && $dx['icd_code'] !== null ? (string) $dx['icd_code'] : null,
                'title'        => (string) ($dx['title'] ?? ''),
                'severity'     => isset($dx['severity']) && $dx['severity'] !== null ? (string) $dx['severity'] : null,
                'status'       => (string) ($dx['status'] ?? 'active'),
                'diagnosed_at' => (string) ($dx['diagnosed_at'] ?? ''),
            ];
        }

        $clean_vitals = [];
        foreach ($vitals as $v) {
            if (!is_array($v)) {
                continue;
            }
            $clean_vitals[] = [
                'blood_pressure_systolic'  => $v['blood_pressure_systolic'] ?? null,
                'blood_pressure_diastolic' => $v['blood_pressure_diastolic'] ?? null,
                'heart_rate'               => $v['heart_rate'] ?? null,
                'temperature_c'            => $v['temperature_c'] ?? null,
                'respiratory_rate'         => $v['respiratory_rate'] ?? null,
                'oxygen_saturation'        => $v['oxygen_saturation'] ?? null,
                'weight_kg'                => $v['weight_kg'] ?? null,
                'height_cm'                => $v['height_cm'] ?? null,
                'bmi'                      => $v['bmi'] ?? null,
                'recorded_at'              => (string) ($v['recorded_at'] ?? ''),
            ];
        }

        return [
            'visit_code'           => (string) ($visit['visit_code'] ?? ''),
            'visit_date'           => (string) ($visit['visit_date'] ?? ''),
            'chief_complaint'      => (string) ($visit['chief_complaint'] ?? ''),
            'symptoms'             => $visit['symptoms'] ?? null,
            'clinical_examination' => $visit['clinical_examination'] ?? null,
            'treatment_plan'       => $visit['treatment_plan'] ?? null,
            'follow_up_date'       => $visit['follow_up_date'] ?? null,
            'is_locked'            => !empty($visit['is_locked']),
            'addendums'            => $clean_addendums,
            'diagnoses'            => $clean_dx,
            'vitals'               => $clean_vitals,
        ];
    }

    /**
     * @param array<string, mixed>|null $history
     * @return array<string, mixed>|null
     */
    public static function sanitize_medical_history_for_patient(?array $history): ?array
    {
        if (!$history) {
            return null;
        }
        return [
            'previous_diseases'   => $history['previous_diseases'] ?? null,
            'chronic_conditions'  => $history['chronic_conditions'] ?? null,
            'previous_surgeries'  => $history['previous_surgeries'] ?? null,
            'family_history'      => $history['family_history'] ?? null,
            'allergies'           => $history['allergies'] ?? null,
            'current_medications' => $history['current_medications'] ?? null,
            'smoking_status'      => $history['smoking_status'] ?? null,
            'updated_at'          => $history['updated_at'] ?? null,
        ];
    }

    /**
     * Strips confidential `reception_notes` and internal IDs from appointment rows.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function sanitize_appointment_for_patient(array $row): array
    {
        $status = (string) ($row['status'] ?? 'pending');
        return [
            'id'               => (int) ($row['id'] ?? 0),
            'booking_code'     => (string) ($row['booking_code'] ?? ''),
            'appointment_date' => (string) ($row['appointment_date'] ?? ''),
            'start_time'       => (string) ($row['start_time'] ?? ''),
            'end_time'         => (string) ($row['end_time'] ?? ''),
            'duration_minutes' => (int) ($row['duration_minutes'] ?? 30),
            'visit_type'       => (string) ($row['visit_type'] ?? 'consultation'),
            'status'           => $status,
            'is_waiting_list'  => !empty($row['is_waiting_list']),
            'reason'           => $row['reason'] ?? null,
            'can_cancel'       => in_array($status, ['pending', 'confirmed'], true),
        ];
    }

    /**
     * @param array<string, mixed> $rx
     * @return array<string, mixed>
     */
    public static function sanitize_prescription_for_patient(array $rx): array
    {
        $items = [];
        foreach (($rx['items'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $items[] = [
                'medication_name' => (string) ($item['medication_name'] ?? ''),
                'dosage'          => (string) ($item['dosage'] ?? ''),
                'frequency'       => (string) ($item['frequency'] ?? ''),
                'duration'        => (string) ($item['duration'] ?? ''),
                'instructions'    => $item['instructions'] ?? null,
            ];
        }
        return [
            'id'                   => (int) ($rx['id'] ?? 0),
            'prescription_code'    => (string) ($rx['prescription_code'] ?? ''),
            'prescribed_at'        => (string) ($rx['prescribed_at'] ?? ''),
            'general_instructions' => $rx['general_instructions'] ?? null,
            'items'                => $items,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function sanitize_lab_order_for_patient(array $row): array
    {
        return [
            'test_name'    => (string) ($row['test_name'] ?? ''),
            'priority'     => (string) ($row['priority'] ?? 'routine'),
            'status'       => (string) ($row['status'] ?? 'requested'),
            'requested_at' => (string) ($row['requested_at'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function sanitize_lab_result_for_patient(array $row): array
    {
        return [
            'test_name'       => (string) ($row['test_name'] ?? ''),
            'result_value'    => (string) ($row['result_value'] ?? ''),
            'unit'            => $row['unit'] ?? null,
            'reference_range' => $row['reference_range'] ?? null,
            'flag'            => (string) ($row['flag'] ?? 'normal'),
            'result_date'     => (string) ($row['result_date'] ?? ''),
            'doctor_comments' => $row['doctor_comments'] ?? null,
            'reviewed_at'     => $row['reviewed_at'] ?? null,
        ];
    }

    /**
     * Strips confidential doctor-only `notes` from follow-up rows.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function sanitize_follow_up_for_patient(array $row): array
    {
        return [
            'due_date'   => (string) ($row['due_date'] ?? ''),
            'reason'     => (string) ($row['reason'] ?? ''),
            'status'     => (string) ($row['status'] ?? 'scheduled'),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /**
     * Strips internal storage fields (`stored_filename`, `storage_provider`, `storage_mode`, `sha256`).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function sanitize_attachment_for_patient(array $row): array
    {
        return [
            'id'            => (int) ($row['id'] ?? 0),
            'public_id'     => (string) ($row['public_id'] ?? ''),
            'original_name' => (string) ($row['original_name'] ?? ''),
            'mime_type'     => (string) ($row['mime_type'] ?? ''),
            'size_bytes'    => (int) ($row['size_bytes'] ?? 0),
            'category'      => (string) ($row['category'] ?? 'medical_document'),
            'created_at'    => (string) ($row['created_at'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function sanitize_message_for_patient(array $row, int $actor_user_id): array
    {
        return [
            'id'                   => (int) ($row['id'] ?? 0),
            'body'                 => (string) ($row['body'] ?? ''),
            'is_from_patient'      => (int) ($row['sender_user_id'] ?? 0) === $actor_user_id,
            'created_at'           => (string) ($row['created_at'] ?? ''),
            'attachment_public_id' => isset($row['attachment_public_id']) && $row['attachment_public_id'] !== null ? (string) $row['attachment_public_id'] : null,
            'attachment_name'      => isset($row['attachment_name']) && $row['attachment_name'] !== null ? (string) $row['attachment_name'] : null,
            'attachment_mime'      => isset($row['attachment_mime']) && $row['attachment_mime'] !== null ? (string) $row['attachment_mime'] : null,
        ];
    }

    /**
     * Live server-side verified 1:1 patient identity resolver.
     *
     * @return array{ok: bool, reason: string, error?: string, patient: array<string, mixed>|null}
     */
    public static function resolve_verified_patient(?\WP_User $actor): array
    {
        if (!$actor || !$actor->exists()) {
            return ['ok' => false, 'reason' => 'unauthenticated', 'error' => 'Authentication required.', 'patient' => null];
        }
        $active_meta = get_user_meta($actor->ID, 'cms_account_active', true);
        if ($active_meta === '0') {
            return ['ok' => false, 'reason' => 'inactive_user', 'error' => 'Your account is currently deactivated.', 'patient' => null];
        }
        if (Roles::user_clinic_role($actor) !== 'patient') {
            return ['ok' => false, 'reason' => 'invalid_role', 'error' => 'Patient role required.', 'patient' => null];
        }

        $resolved = PatientService::resolve_unique_by_wp_user((int) $actor->ID);
        if (!$resolved['ok'] || !$resolved['patient']) {
            $reason = (string) ($resolved['reason'] ?? 'unlinked');
            $messages = [
                'unlinked'         => 'Your WordPress account is not yet linked to a clinic patient profile. Please contact reception.',
                'ambiguous_link'   => 'Your account link requires administrative verification before medical records can be accessed.',
                'inactive_patient' => 'Your patient record is not active. Please contact reception.',
            ];
            return [
                'ok'      => false,
                'reason'  => $reason,
                'error'   => $messages[$reason] ?? 'Unable to verify patient account.',
                'patient' => null,
            ];
        }

        $pat = $resolved['patient'];
        if (!AccessControl::can_access_patient($actor, $pat, AccessControl::INTENT_CLINICAL_READ)) {
            return ['ok' => false, 'reason' => 'ownership_mismatch', 'error' => 'Access denied to patient record.', 'patient' => null];
        }

        return ['ok' => true, 'reason' => 'ok', 'patient' => $pat];
    }

    /**
     * Server-authorized read model for all Phase 6 Patient Portal tabs.
     * Ignores any browser-submitted `patient_id` completely.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function get_portal_context(?\WP_User $actor, string $tab, array $query = []): array
    {
        if (!$actor || !$actor->exists() || Roles::user_clinic_role($actor) !== 'patient') {
            return ['allowed' => false];
        }

        $active_tab = in_array($tab, self::PORTAL_TABS, true) ? $tab : 'overview';
        $resolved = self::resolve_verified_patient($actor);

        if (!$resolved['ok'] || !$resolved['patient']) {
            return [
                'allowed'       => true,
                'role'          => 'patient',
                'tab'           => $active_tab,
                'linked'        => false,
                'link_reason'   => $resolved['reason'],
                'link_error'    => (string) ($resolved['error'] ?? ''),
                'display_name'  => (string) $actor->display_name,
                'user_email'    => (string) $actor->user_email,
                'unread_messages' => 0,
            ];
        }

        $pat = $resolved['patient'];
        $pid = (int) $pat['id'];
        $doctor = !empty($pat['primary_doctor_id']) ? DoctorService::get((int) $pat['primary_doctor_id']) : null;
        $branch = !empty($pat['branch_id']) ? BranchService::get((int) $pat['branch_id']) : null;
        $profile = self::sanitize_profile_for_patient($pat, $doctor, $branch);

        // Granular consent states
        $has_medical_storage = ConsentService::has_active($pid, 'medical_record_storage');
        $has_electronic_comm = ConsentService::has_active($pid, 'electronic_communication');
        $has_doc_uploads     = ConsentService::has_active($pid, 'medical_document_uploads');
        $storage_verified    = StorageGuard::is_verified_private();

        $today = gmdate('Y-m-d');
        $upcoming_appts = [];
        $past_appts = [];
        if (in_array($active_tab, ['overview', 'appointments'], true)) {
            $raw_appts = AppointmentService::list_for_actor($actor, []);
            foreach ($raw_appts as $a) {
                $clean_a = self::sanitize_appointment_for_patient($a);
                if ($clean_a['appointment_date'] >= $today && $clean_a['status'] !== 'cancelled') {
                    $upcoming_appts[] = $clean_a;
                } else {
                    $past_appts[] = $clean_a;
                }
            }
            usort($past_appts, static fn(array $x, array $y): int => strcmp($y['appointment_date'] . $y['start_time'], $x['appointment_date'] . $x['start_time']));
        }

        // PERF-P7-01: Load full conversation list only on messages tab; keep badge count lightweight elsewhere.
        $conversations = [];
        $unread_messages = 0;
        if ($active_tab === 'messages') {
            $conversations = MessagingService::list_conversations($actor);
            foreach ($conversations as $cv) {
                $unread_messages += (int) ($cv['unread_count'] ?? 0);
            }
        } else {
            $unread_messages = MessagingService::unread_count_for_patient($actor, $pid);
        }

        $notifications = ($active_tab === 'overview') ? NotificationService::list_for_user((int) $actor->ID, 20) : [];
        $unread_notifications = NotificationService::unread_count((int) $actor->ID);

        $prescriptions = [];
        $lab_orders = [];
        $lab_results = [];
        $follow_ups = [];
        $medical_history = null;
        $visits = [];
        $attachments = [];
        $consent_data = ['ok' => false, 'current' => [], 'history' => []];
        $active_conv = null;
        $active_messages = [];
        $messages_error = '';

        // Load lightweight KPI counts for overview (respecting medical_record_storage consent)
        if ($active_tab === 'overview') {
            if ($has_medical_storage) {
                $prescriptions = array_map([self::class, 'sanitize_prescription_for_patient'], PrescriptionService::list_for_patient($actor, $pid));
                $raw_labs = LabService::list_for_patient($actor, $pid);
                $lab_results = array_map([self::class, 'sanitize_lab_result_for_patient'], $raw_labs['results'] ?? []);
                $follow_ups = array_map([self::class, 'sanitize_follow_up_for_patient'], FollowUpService::list_for_patient($actor, $pid));
            }
        }

        // Load clinical tabs strictly when medical_record_storage consent is active
        if ($has_medical_storage && in_array($active_tab, ['history', 'visits'], true)) {
            $timeline = EmrService::get_patient_timeline($actor, $pid);
            if (!empty($timeline['ok']) && is_array($timeline['bundle'] ?? null)) {
                $bundle = $timeline['bundle'];
                $medical_history = self::sanitize_medical_history_for_patient($bundle['medical_history'] ?? null);

                $dx_by_visit = [];
                foreach (($bundle['diagnoses'] ?? []) as $dx) {
                    $vid = (int) ($dx['visit_id'] ?? 0);
                    $dx_by_visit[$vid][] = $dx;
                }
                $vitals_by_visit = [];
                foreach (($bundle['vital_signs'] ?? []) as $vt) {
                    $vid = (int) ($vt['visit_id'] ?? 0);
                    if ($vid > 0) {
                        $vitals_by_visit[$vid][] = $vt;
                    }
                }
                foreach (($bundle['visits'] ?? []) as $v) {
                    $vid = (int) ($v['id'] ?? 0);
                    $visits[] = self::sanitize_visit_for_patient($v, $dx_by_visit[$vid] ?? [], $vitals_by_visit[$vid] ?? []);
                }
            }
        }

        if ($has_medical_storage && $active_tab === 'prescriptions') {
            $prescriptions = array_map([self::class, 'sanitize_prescription_for_patient'], PrescriptionService::list_for_patient($actor, $pid));
        }

        if ($has_medical_storage && $active_tab === 'labs') {
            $raw_labs = LabService::list_for_patient($actor, $pid);
            $lab_orders = array_map([self::class, 'sanitize_lab_order_for_patient'], $raw_labs['orders'] ?? []);
            $lab_results = array_map([self::class, 'sanitize_lab_result_for_patient'], $raw_labs['results'] ?? []);
        }

        if ($has_medical_storage && $active_tab === 'follow_ups') {
            $follow_ups = array_map([self::class, 'sanitize_follow_up_for_patient'], FollowUpService::list_for_patient($actor, $pid));
        }

        if (in_array($active_tab, ['attachments', 'messages'], true)) {
            $attachments = array_map([self::class, 'sanitize_attachment_for_patient'], AttachmentService::list_for_patient($actor, $pid));
        }

        if ($active_tab === 'consents') {
            $raw_consents = ConsentService::get_for_patient($actor, $pat);
            if (!empty($raw_consents['ok'])) {
                $clean_hist = [];
                foreach (($raw_consents['history'] ?? []) as $hr) {
                    $clean_hist[] = [
                        'consent_type'    => (string) ($hr['consent_type'] ?? ''),
                        'consent_version' => (string) ($hr['consent_version'] ?? ''),
                        'accepted'        => ((int) ($hr['accepted'] ?? 0) === 1) && ($hr['revoked_at'] ?? null) === null,
                        'accepted_at'     => $hr['accepted_at'] ?? null,
                        'revoked_at'      => $hr['revoked_at'] ?? null,
                        'source'          => (string) ($hr['source'] ?? ''),
                    ];
                }
                $consent_data = [
                    'ok'      => true,
                    'version' => (string) ($raw_consents['version'] ?? ''),
                    'current' => $raw_consents['current'] ?? [],
                    'history' => $clean_hist,
                ];
            }
        }

        if ($active_tab === 'messages') {
            $requested_conv = isset($query['conv_id']) ? (int) $query['conv_id'] : 0;
            if (!empty($conversations)) {
                if ($requested_conv > 0) {
                    foreach ($conversations as $cv) {
                        if ((int) ($cv['id'] ?? 0) === $requested_conv && (int) ($cv['patient_id'] ?? 0) === $pid) {
                            $active_conv = $cv;
                            break;
                        }
                    }
                    if (!$active_conv) {
                        $messages_error = 'Conversation not found or unauthorized.';
                    }
                } else {
                    $active_conv = $conversations[0];
                }

                if ($active_conv) {
                    $mres = MessagingService::get_messages($actor, (int) $active_conv['id']);
                    if (!empty($mres['ok'])) {
                        $active_messages = array_map(
                            static fn(array $m): array => self::sanitize_message_for_patient($m, (int) $actor->ID),
                            $mres['messages'] ?? []
                        );
                    } else {
                        $messages_error = (string) ($mres['error'] ?? 'Unable to load conversation messages.');
                    }
                }
            }
        }

        // Audit sensitive patient portal section views
        if (in_array($active_tab, self::CLINICAL_READ_TABS, true) || in_array($active_tab, ['attachments', 'consents'], true)) {
            AuditService::log($actor, 'PATIENT_VIEW_PORTAL_SECTION', 'patient', (string) $pid, [
                'section' => $active_tab,
                'consent' => $has_medical_storage,
            ]);
        }

        return [
            'allowed'              => true,
            'role'                 => 'patient',
            'tab'                  => $active_tab,
            'linked'               => true,
            'link_reason'          => 'ok',
            'link_error'           => '',
            'display_name'         => (string) $actor->display_name,
            'user_email'           => (string) $actor->user_email,
            'profile'              => $profile,
            'consents_flags'       => [
                'medical_record_storage'   => $has_medical_storage,
                'electronic_communication' => $has_electronic_comm,
                'medical_document_uploads' => $has_doc_uploads,
            ],
            'storage_verified'     => $storage_verified,
            'storage_status'       => StorageGuard::status(),
            'kpis'                 => [
                'upcoming_appointments' => count($upcoming_appts),
                'active_prescriptions'  => count($prescriptions),
                'lab_results'           => count($lab_results),
                'unread_messages'       => $unread_messages,
            ],
            'upcoming_appointments' => $upcoming_appts,
            'past_appointments'     => $past_appts,
            'medical_history'       => $medical_history,
            'visits'                => $visits,
            'prescriptions'         => $prescriptions,
            'lab_orders'            => $lab_orders,
            'lab_results'           => $lab_results,
            'follow_ups'            => $follow_ups,
            'attachments'           => $attachments,
            'conversations'         => array_map(static fn(array $cv): array => [
                'id'              => (int) ($cv['id'] ?? 0),
                'subject'         => (string) ($cv['subject'] ?? ''),
                'status'          => (string) ($cv['status'] ?? 'open'),
                'last_message_at' => (string) ($cv['last_message_at'] ?? ''),
                'unread_count'    => (int) ($cv['unread_count'] ?? 0),
            ], $conversations),
            'active_conv'           => $active_conv ? [
                'id'              => (int) ($active_conv['id'] ?? 0),
                'subject'         => (string) ($active_conv['subject'] ?? ''),
                'status'          => (string) ($active_conv['status'] ?? 'open'),
                'last_message_at' => (string) ($active_conv['last_message_at'] ?? ''),
            ] : null,
            'active_messages'       => $active_messages,
            'messages_error'        => $messages_error,
            'unread_messages'       => $unread_messages,
            'consent_data'          => $consent_data,
            'notifications'         => $notifications,
            'unread_notifications'  => $unread_notifications,
        ];
    }

    /**
     * Allows the authenticated patient to update ONLY safe demographic contact fields on their own record.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string}
     */
    public static function update_own_profile(?\WP_User $actor, array $input): array
    {
        $resolved = self::resolve_verified_patient($actor);
        if (!$resolved['ok'] || !$resolved['patient']) {
            return ['ok' => false, 'error' => $resolved['error'] ?? 'Access denied.'];
        }
        if (!RateLimiter::check('patient_profile', 'u:' . (int) $actor->ID, 15, 60)) {
            return ['ok' => false, 'error' => 'Too many updates. Please wait a moment.'];
        }

        $safe = self::allowed_profile_update_fields($input);
        if (isset($safe['phone'])) {
            $clean_phone = Helpers::sanitize_phone($safe['phone']);
            if (strlen($clean_phone) < 7) {
                return ['ok' => false, 'error' => 'Please enter a valid phone number.'];
            }
            $safe['phone'] = $clean_phone;
        }
        if (isset($safe['email']) && trim($safe['email']) !== '' && !is_email($safe['email'])) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.'];
        }

        $res = PatientService::update($actor, (int) $resolved['patient']['id'], $safe);
        if (!empty($res['ok'])) {
            AuditService::log($actor, 'PATIENT_SELF_UPDATE_PROFILE', 'patient', (string) $resolved['patient']['id'], [
                'fields' => array_keys($safe),
            ]);
        }
        return $res;
    }

    /**
     * Cancels ONLY the authenticated patient's own pending or confirmed appointment.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function cancel_own_appointment(?\WP_User $actor, int $appointment_id): array
    {
        $resolved = self::resolve_verified_patient($actor);
        if (!$resolved['ok'] || !$resolved['patient']) {
            return ['ok' => false, 'error' => $resolved['error'] ?? 'Access denied.'];
        }
        if ($appointment_id <= 0) {
            return ['ok' => false, 'error' => 'Invalid appointment ID.'];
        }
        return AppointmentService::cancel_by_patient($actor, $appointment_id);
    }

    /**
     * Updates one of the 5 granular privacy consents strictly for the authenticated patient.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function update_own_consent(?\WP_User $actor, string $consent_type, bool $accepted): array
    {
        $resolved = self::resolve_verified_patient($actor);
        if (!$resolved['ok'] || !$resolved['patient']) {
            return ['ok' => false, 'error' => $resolved['error'] ?? 'Access denied.'];
        }
        return ConsentService::update_consent($actor, $resolved['patient'], $consent_type, $accepted, 'patient_portal');
    }

    /**
     * Fail-closed upload strictly scoped to the authenticated patient.
     *
     * @param array<string, mixed> $file_entry
     * @return array{ok: bool, error?: string, attachment?: array<string, mixed>}
     */
    public static function upload_own_attachment(
        ?\WP_User $actor,
        array $file_entry,
        string $category,
        ?int $visit_id = null,
        ?int $lab_result_id = null
    ): array {
        $resolved = self::resolve_verified_patient($actor);
        if (!$resolved['ok'] || !$resolved['patient']) {
            return ['ok' => false, 'error' => $resolved['error'] ?? 'Access denied.'];
        }
        $pid = (int) $resolved['patient']['id'];
        return AttachmentService::store_upload($actor, $file_entry, $pid, $category, $visit_id, $lab_result_id);
    }

    /**
     * Opens or fetches the patient's private thread with their assigned doctor (requires consent).
     *
     * @return array{ok: bool, error?: string, conversation_id?: int}
     */
    public static function open_own_conversation(?\WP_User $actor, string $subject = ''): array
    {
        $resolved = self::resolve_verified_patient($actor);
        if (!$resolved['ok'] || !$resolved['patient']) {
            return ['ok' => false, 'error' => $resolved['error'] ?? 'Access denied.'];
        }
        $pid = (int) $resolved['patient']['id'];
        if (!ConsentService::has_active($pid, 'electronic_communication')) {
            return [
                'ok'    => false,
                'error' => 'Electronic communication consent is required before starting a conversation. Enable it in the Consents tab.',
            ];
        }
        return MessagingService::open_or_get($actor, $pid, $subject);
    }

    /**
     * Sends a message ONLY inside a conversation owned by the authenticated patient.
     * Rejects cross-patient `conversation_id` or `attachment_id` tampering.
     *
     * @return array{ok: bool, error?: string, message_id?: int}
     */
    public static function send_own_message(?\WP_User $actor, int $conversation_id, string $body, ?int $attachment_id = null): array
    {
        $resolved = self::resolve_verified_patient($actor);
        if (!$resolved['ok'] || !$resolved['patient']) {
            return ['ok' => false, 'error' => $resolved['error'] ?? 'Access denied.'];
        }
        $pid = (int) $resolved['patient']['id'];
        if (!ConsentService::has_active($pid, 'electronic_communication')) {
            return [
                'ok'    => false,
                'error' => 'Electronic communication consent is required before sending messages. Enable it in the Consents tab.',
            ];
        }

        // Strict server-side conversation ownership verification
        $conversations = MessagingService::list_conversations($actor);
        $owns_conv = false;
        foreach ($conversations as $cv) {
            if ((int) ($cv['id'] ?? 0) === $conversation_id && (int) ($cv['patient_id'] ?? 0) === $pid) {
                $owns_conv = true;
                break;
            }
        }
        if (!$owns_conv) {
            return ['ok' => false, 'error' => 'Conversation not found or access denied.'];
        }

        return MessagingService::send_message($actor, $conversation_id, $body, $attachment_id);
    }

    /**
     * Safe JSON decoder working both under WordPress and standalone CLI PHP tests.
     *
     * @return array<int, mixed>
     */
    private static function decode_json_list(mixed $raw): array
    {
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
