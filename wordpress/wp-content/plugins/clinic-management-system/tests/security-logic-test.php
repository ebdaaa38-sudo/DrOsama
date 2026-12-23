<?php

declare(strict_types=1);

/**
 * Standalone PHP 8.1+ unit & security-policy test suite for the
 * Dr. Osama El-Gebaly Clinic Management System WordPress plugin.
 *
 * Requires NO WordPress bootstrap, NO MySQL, and NO PHPUnit.
 * Run with:
 *   php wordpress/wp-content/plugins/clinic-management-system/tests/security-logic-test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$plugin_dir = dirname(__DIR__);
require_once $plugin_dir . '/includes/Core/Config.php';
require_once $plugin_dir . '/includes/Core/Helpers.php';
require_once $plugin_dir . '/includes/Security/UploadValidator.php';
require_once $plugin_dir . '/includes/Security/AccessControl.php';
require_once $plugin_dir . '/includes/Modules/Consents/ConsentService.php';
require_once $plugin_dir . '/includes/Modules/Emr/EmrService.php';
require_once $plugin_dir . '/includes/Modules/Labs/LabService.php';
require_once $plugin_dir . '/includes/Modules/PatientPortal/PatientPortalService.php';
require_once $plugin_dir . '/includes/Modules/Appointments/AppointmentService.php';
require_once $plugin_dir . '/includes/Modules/Attachments/AttachmentService.php';

use ClinicCMS\Core\Config;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Appointments\AppointmentService;
use ClinicCMS\Modules\Attachments\AttachmentService;
use ClinicCMS\Modules\Consents\ConsentService;
use ClinicCMS\Modules\Emr\EmrService;
use ClinicCMS\Modules\Labs\LabService;
use ClinicCMS\Modules\PatientPortal\PatientPortalService;
use ClinicCMS\Security\AccessControl;
use ClinicCMS\Security\UploadValidator;

$passed = 0;
$failed = 0;

function check(string $label, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

echo "=== Clinic Management System — Standalone PHP Security & Logic Tests ===\n\n";

// -------------------------------------------------------------------------
// 1. Config invariants (InfinityFree 5 MB cap)
// -------------------------------------------------------------------------
echo "[1] Config invariants\n";
check('Max upload bytes is <= 5 MB (5242880)', Config::max_upload_bytes() <= 5242880 && Config::max_upload_bytes() === 5242880);
check('Default language is Arabic (ar)', Config::DEFAULT_LANG === 'ar');
check('Demo mode enabled by default for synthetic data', Config::is_demo_mode() === true);

// -------------------------------------------------------------------------
// 2. AccessControl — RBAC, Patient Ownership, Doctor/Branch Isolation
// -------------------------------------------------------------------------
echo "\n[2] AccessControl::evaluate_patient_access\n";

$patient_a = ['id' => 10, 'wp_user_id' => 101, 'primary_doctor_id' => 1, 'branch_id' => 1];
$patient_b = ['id' => 11, 'wp_user_id' => 102, 'primary_doctor_id' => 2, 'branch_id' => 2];

$super_admin = ['user_id' => 1, 'role' => 'super_admin', 'is_active' => true];
$wp_admin_only = ['user_id' => 2, 'role' => 'none', 'is_active' => true];
$inactive_super = ['user_id' => 3, 'role' => 'super_admin', 'is_active' => false];
$receptionist = ['user_id' => 4, 'role' => 'receptionist', 'is_active' => true];
$doc_assigned = ['user_id' => 5, 'role' => 'doctor', 'is_active' => true, 'doctor_id' => 1, 'doctor_branch_id' => 1];
$doc_same_branch = ['user_id' => 6, 'role' => 'doctor', 'is_active' => true, 'doctor_id' => 99, 'doctor_branch_id' => 1];
$doc_other_branch = ['user_id' => 7, 'role' => 'doctor', 'is_active' => true, 'doctor_id' => 2, 'doctor_branch_id' => 2];
$doc_unlinked = ['user_id' => 8, 'role' => 'doctor', 'is_active' => true, 'doctor_id' => null, 'doctor_branch_id' => null];
$actor_pat_a = ['user_id' => 101, 'role' => 'patient', 'is_active' => true];
$actor_pat_b = ['user_id' => 102, 'role' => 'patient', 'is_active' => true];

check('Super Admin can read clinical EMR', AccessControl::evaluate_patient_access($super_admin, $patient_a, AccessControl::INTENT_CLINICAL_READ));
check('Super Admin can write clinical EMR', AccessControl::evaluate_patient_access($super_admin, $patient_a, AccessControl::INTENT_CLINICAL_WRITE));
check('Super Admin can archive patient', AccessControl::evaluate_patient_access($super_admin, $patient_a, AccessControl::INTENT_ARCHIVE));
check('Plain WP admin (role=none) DENIED basic demographics', !AccessControl::evaluate_patient_access($wp_admin_only, $patient_a, AccessControl::INTENT_BASIC_DEMOGRAPHICS));
check('Plain WP admin (role=none) DENIED clinical read', !AccessControl::evaluate_patient_access($wp_admin_only, $patient_a, AccessControl::INTENT_CLINICAL_READ));
check('Inactive Super Admin DENIED clinical read', !AccessControl::evaluate_patient_access($inactive_super, $patient_a, AccessControl::INTENT_CLINICAL_READ));

check('Receptionist CAN view basic demographics', AccessControl::evaluate_patient_access($receptionist, $patient_a, AccessControl::INTENT_BASIC_DEMOGRAPHICS));
check('Receptionist DENIED clinical read', !AccessControl::evaluate_patient_access($receptionist, $patient_a, AccessControl::INTENT_CLINICAL_READ));
check('Receptionist DENIED clinical write', !AccessControl::evaluate_patient_access($receptionist, $patient_a, AccessControl::INTENT_CLINICAL_WRITE));
check('Receptionist DENIED archive', !AccessControl::evaluate_patient_access($receptionist, $patient_a, AccessControl::INTENT_ARCHIVE));

check('Assigned Doctor CAN read & write Patient A', AccessControl::evaluate_patient_access($doc_assigned, $patient_a, AccessControl::INTENT_CLINICAL_WRITE));
check('Same-branch Doctor CAN access Patient A', AccessControl::evaluate_patient_access($doc_same_branch, $patient_a, AccessControl::INTENT_CLINICAL_READ));
check('Other-branch Doctor DENIED Patient A', !AccessControl::evaluate_patient_access($doc_other_branch, $patient_a, AccessControl::INTENT_CLINICAL_READ));
check('Unlinked Doctor DENIED Patient A', !AccessControl::evaluate_patient_access($doc_unlinked, $patient_a, AccessControl::INTENT_BASIC_DEMOGRAPHICS));

check('Patient A CAN read own clinical record', AccessControl::evaluate_patient_access($actor_pat_a, $patient_a, AccessControl::INTENT_CLINICAL_READ));
check('Patient A DENIED writing own clinical record', !AccessControl::evaluate_patient_access($actor_pat_a, $patient_a, AccessControl::INTENT_CLINICAL_WRITE));
check('Patient A DENIED archiving own record', !AccessControl::evaluate_patient_access($actor_pat_a, $patient_a, AccessControl::INTENT_ARCHIVE));
check('Patient A DENIED reading Patient B record', !AccessControl::evaluate_patient_access($actor_pat_a, $patient_b, AccessControl::INTENT_CLINICAL_READ));
check('Patient B CAN read own Patient B record', AccessControl::evaluate_patient_access($actor_pat_b, $patient_b, AccessControl::INTENT_CLINICAL_READ));

// -------------------------------------------------------------------------
// 3. AccessControl — Conversation Access
// -------------------------------------------------------------------------
echo "\n[3] AccessControl::evaluate_conversation_access\n";
check('Receptionist DENIED private conversation', !AccessControl::evaluate_conversation_access($receptionist, $patient_a, [4, 5, 101]));
check('Plain WP admin (role=none) DENIED conversation', !AccessControl::evaluate_conversation_access($wp_admin_only, $patient_a, [2]));
check('Patient A CAN view own conversation', AccessControl::evaluate_conversation_access($actor_pat_a, $patient_a, [5, 101]));
check('Patient B DENIED Patient A conversation even if listed', !AccessControl::evaluate_conversation_access($actor_pat_b, $patient_a, [5, 101, 102]));
check('Assigned Doctor CAN view conversation', AccessControl::evaluate_conversation_access($doc_assigned, $patient_a, [5, 101]));
check('Other-branch Doctor DENIED non-participant conversation', !AccessControl::evaluate_conversation_access($doc_other_branch, $patient_a, [5, 101]));
check('Explicitly enrolled Doctor CAN view conversation', AccessControl::evaluate_conversation_access($doc_other_branch, $patient_a, [7, 101]));
check('Super Admin CAN view conversation', AccessControl::evaluate_conversation_access($super_admin, $patient_a, [5, 101]));

// -------------------------------------------------------------------------
// 4. UploadValidator — 5 MB limit, extensions, MIME, magic bytes
// -------------------------------------------------------------------------
echo "\n[4] UploadValidator\n";
check('Valid PDF under 5 MB accepted', UploadValidator::validate_metadata('lab.pdf', 'application/pdf', 102400) === null);
check('Valid JPEG exactly 5 MB accepted', UploadValidator::validate_metadata('scan.jpeg', 'image/jpeg', 5242880) === null);
check('File over 5 MB rejected', UploadValidator::validate_metadata('huge.pdf', 'application/pdf', 5242881) !== null);
check('Zero-byte file rejected', UploadValidator::validate_metadata('empty.png', 'image/png', 0) !== null);
check('PHP extension rejected even with PDF MIME', UploadValidator::validate_metadata('shell.php', 'application/pdf', 1024) !== null);
check('Double extension .pdf.php rejected', UploadValidator::validate_metadata('report.pdf.php', 'application/pdf', 1024) !== null);
check('HTML MIME rejected', UploadValidator::validate_metadata('xss.html', 'text/html', 1024) !== null);
check('SVG MIME rejected', UploadValidator::validate_metadata('xss.svg', 'image/svg+xml', 1024) !== null);

check('PDF magic bytes valid', UploadValidator::has_valid_magic_bytes('%PDF-1.7 sample', 'application/pdf'));
check('JPEG magic bytes valid', UploadValidator::has_valid_magic_bytes("\xff\xd8\xff\xe0JFIF", 'image/jpeg'));
check('PNG magic bytes valid', UploadValidator::has_valid_magic_bytes("\x89PNG\r\n\x1a\n", 'image/png'));
check('WEBP magic bytes valid', UploadValidator::has_valid_magic_bytes("RIFF\x24\x00\x00\x00WEBP", 'image/webp'));
check('Spoofed HTML disguised as PDF rejected', !UploadValidator::has_valid_magic_bytes('<html><script>alert(1)</script></html>', 'application/pdf'));
check('Spoofed PHP disguised as PNG rejected', !UploadValidator::has_valid_magic_bytes('<?php echo 1; ?>', 'image/png'));
check('Short buffer rejected', !UploadValidator::has_valid_magic_bytes('RI', 'image/webp'));

// -------------------------------------------------------------------------
// 5. ConsentService pure rules (5 P0 categories, 3 mandatory)
// -------------------------------------------------------------------------
echo "\n[5] ConsentService pure rules\n";
check('All 5 granular consent categories defined', count(ConsentService::CONSENT_TYPES) === 5);
check('3 mandatory registration consents defined', count(ConsentService::REQUIRED_REGISTRATION) === 3);
check(
    'Optional consents NOT required on registration',
    ConsentService::missing_required_registration_consent([
        'personal_data_processing'      => true,
        'medical_record_storage'        => true,
        'privacy_policy_acknowledgment' => true,
        'electronic_communication'      => false,
        'medical_document_uploads'      => false,
    ]) === null
);
check(
    'Missing privacy_policy_acknowledgment rejected',
    ConsentService::missing_required_registration_consent([
        'personal_data_processing' => true,
        'medical_record_storage'   => true,
    ]) === 'privacy_policy_acknowledgment'
);

// -------------------------------------------------------------------------
// 6. Helpers
// -------------------------------------------------------------------------
echo "\n[6] Helpers\n";
check('BMI calculation (80 kg, 180 cm -> 24.7)', Helpers::calculate_bmi(80.0, 180.0) === 24.7);
check('BMI null on zero height', Helpers::calculate_bmi(80.0, 0.0) === null);
check('add_minutes_to_time (16:30 + 30 -> 17:00)', Helpers::add_minutes_to_time('16:30', 30) === '17:00');
check('add_minutes_to_time wraps midnight', Helpers::add_minutes_to_time('23:45', 30) === '00:15');
check('is_valid_date accepts leap day 2024-02-29', Helpers::is_valid_date('2024-02-29'));
check('is_valid_date rejects 2023-02-29', !Helpers::is_valid_date('2023-02-29'));
check('is_valid_time accepts 09:05 and rejects 25:00', Helpers::is_valid_time('09:05') && !Helpers::is_valid_time('25:00'));
check('weekday_key Friday detection (2025-01-03)', Helpers::weekday_key('2025-01-03') === 'friday');
check('make_code matches prefix format', (bool) preg_match('/^PT-\d{4}-\d{4}[A-F0-9]{3}$/', Helpers::make_code('PT')));
check('uuidv4 format valid', (bool) preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/', Helpers::uuidv4()));
check('hash_client_ip is deterministic salted SHA-256 and hides raw IP',
    Helpers::hash_client_ip('197.55.10.2', 'salt-1') === Helpers::hash_client_ip('197.55.10.2', 'salt-1')
    && !str_contains(Helpers::hash_client_ip('197.55.10.2', 'salt-1'), '197.55.10.2')
    && Helpers::hash_client_ip('197.55.10.2', 'salt-1') !== Helpers::hash_client_ip('197.55.10.2', 'salt-2')
);

// -------------------------------------------------------------------------
// 7. Phase 5 Clinical Logic (Addendum Integrity, Vitals Delta, Lab Flags)
// -------------------------------------------------------------------------
echo "\n[7] Phase 5 Clinical Logic\n";
$addendum = EmrService::build_addendum_entry('Updated blood pressure reading', 'Clarification', 5, 1, 'Dr. Osama');
check('Addendum generates UUID v4 id', (bool) preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/', (string) ($addendum['id'] ?? '')));
check('Addendum records doctorId, authorUserId, reason, and UTC createdAt',
    $addendum['doctorId'] === 1
    && $addendum['authorUserId'] === 5
    && $addendum['reason'] === 'Clarification'
    && is_string($addendum['createdAt'])
    && str_contains($addendum['createdAt'], 'T')
);

$cmp = EmrService::compute_vitals_delta(
    ['blood_pressure_systolic' => 140, 'blood_pressure_diastolic' => 90, 'heart_rate' => 82, 'temperature_c' => 37.2, 'respiratory_rate' => 18, 'oxygen_saturation' => 97, 'weight_kg' => 84.5, 'height_cm' => 180, 'bmi' => 26.1],
    ['blood_pressure_systolic' => 128, 'blood_pressure_diastolic' => 82, 'heart_rate' => 76, 'temperature_c' => 36.8, 'respiratory_rate' => 16, 'oxygen_saturation' => 99, 'weight_kg' => 82.0, 'height_cm' => 180, 'bmi' => 25.3]
);
check('Vitals delta computes exact signed differences (BP sys -12, weight -2.5, BMI -0.8)',
    $cmp['deltas']['blood_pressure_systolic'] === -12.0
    && $cmp['deltas']['blood_pressure_diastolic'] === -8.0
    && $cmp['deltas']['heart_rate'] === -6.0
    && $cmp['deltas']['temperature_c'] === -0.4
    && $cmp['deltas']['respiratory_rate'] === -2.0
    && $cmp['deltas']['oxygen_saturation'] === 2.0
    && $cmp['deltas']['weight_kg'] === -2.5
    && $cmp['deltas']['height_cm'] === 0.0
    && $cmp['deltas']['bmi'] === -0.8
);
check('Vitals comparison returns 9 structured rows with units and NO auto-diagnosis keys',
    count($cmp['rows']) === 9
    && !array_key_exists('diagnosis', $cmp)
    && !array_key_exists('auto_diagnosis', $cmp)
    && !array_key_exists('diagnosis', $cmp['rows'][0])
);
$cmp_null = EmrService::compute_vitals_delta(['heart_rate' => 80], null);
check('Vitals delta safely yields null when one visit lacks vitals', $cmp_null['deltas']['heart_rate'] === null);

check('Lab flag normalization accepts valid flags and falls back to normal',
    LabService::normalize_flag('high') === 'high'
    && LabService::normalize_flag('CRITICAL') === 'critical'
    && LabService::normalize_flag('low') === 'low'
    && LabService::normalize_flag('invalid_value') === 'normal'
);

// -------------------------------------------------------------------------
// 8. Phase 6 Patient Portal Ownership, Redaction & Self-Update Allowlist
// -------------------------------------------------------------------------
echo "\n[8] Phase 6 Patient Portal Security & Redaction\n";
$pt_row_active = ['id' => 10, 'wp_user_id' => 101, 'account_status' => 'active'];
$pt_row_inactive = ['id' => 10, 'wp_user_id' => 101, 'account_status' => 'inactive'];
$pt_row_other = ['id' => 11, 'wp_user_id' => 102, 'account_status' => 'active'];

check('Patient Portal allows verified 1:1 active linked patient',
    PatientPortalService::evaluate_patient_portal_access($actor_pat_a, $pt_row_active, 1)['ok'] === true
);
check('Patient Portal DENIES unlinked patient (0 matches)',
    PatientPortalService::evaluate_patient_portal_access($actor_pat_a, null, 0)['reason'] === 'unlinked'
);
check('Patient Portal DENIES ambiguous multi-record link (2 matches)',
    PatientPortalService::evaluate_patient_portal_access($actor_pat_a, $pt_row_active, 2)['reason'] === 'ambiguous_link'
);
check('Patient Portal DENIES inactive WP user account',
    PatientPortalService::evaluate_patient_portal_access(['user_id' => 101, 'role' => 'patient', 'is_active' => false], $pt_row_active, 1)['reason'] === 'inactive_user'
);
check('Patient Portal DENIES inactive/archived patient record',
    PatientPortalService::evaluate_patient_portal_access($actor_pat_a, $pt_row_inactive, 1)['reason'] === 'inactive_patient'
);
check('Patient Portal DENIES Patient A accessing Patient B row',
    PatientPortalService::evaluate_patient_portal_access($actor_pat_a, $pt_row_other, 1)['reason'] === 'ownership_mismatch'
);
check('Patient Portal DENIES plain WP admin (role=none) and receptionist',
    PatientPortalService::evaluate_patient_portal_access($wp_admin_only, $pt_row_active, 1)['reason'] === 'invalid_role'
    && PatientPortalService::evaluate_patient_portal_access($receptionist, $pt_row_active, 1)['reason'] === 'invalid_role'
);

$safe_visit = PatientPortalService::sanitize_visit_for_patient(
    [
        'id'                   => 55,
        'patient_id'           => 10,
        'doctor_id'            => 1,
        'visit_code'           => 'VST-2026-0001ABC',
        'visit_date'           => '2026-01-15 17:00:00',
        'chief_complaint'      => 'Fatigue',
        'symptoms'             => 'Mild dizziness',
        'clinical_examination' => 'BP 130/85',
        'treatment_plan'       => 'Low salt diet',
        'doctor_notes'         => 'CONFIDENTIAL INTERNAL NOTE',
        'follow_up_date'       => '2026-02-15',
        'is_locked'            => 1,
        'addendums_json'       => json_encode([['id' => 'a1', 'note' => 'Clarified dose', 'reason' => 'Follow-up', 'authorUserId' => 5, 'doctorId' => 1, 'authorName' => 'Dr. Osama', 'createdAt' => '2026-01-16T10:00:00Z']]),
    ],
    [['icd_code' => 'I10', 'title' => 'Hypertension', 'severity' => 'mild', 'status' => 'active', 'notes' => 'SECRET DX NOTE', 'diagnosed_at' => '2026-01-15']],
    [['blood_pressure_systolic' => 130, 'recorded_by_user_id' => 5, 'recorded_at' => '2026-01-15']]
);
check('sanitize_visit_for_patient strips doctor_notes, authorUserId, internal IDs, and secret dx notes',
    !array_key_exists('doctor_notes', $safe_visit)
    && !array_key_exists('patient_id', $safe_visit)
    && !array_key_exists('doctor_id', $safe_visit)
    && !array_key_exists('authorUserId', $safe_visit['addendums'][0])
    && !array_key_exists('doctorId', $safe_visit['addendums'][0])
    && !array_key_exists('notes', $safe_visit['diagnoses'][0])
    && $safe_visit['treatment_plan'] === 'Low salt diet'
    && $safe_visit['addendums'][0]['note'] === 'Clarified dose'
);

$safe_fu = PatientPortalService::sanitize_follow_up_for_patient([
    'id' => 9, 'patient_id' => 10, 'doctor_id' => 1, 'due_date' => '2026-03-01',
    'reason' => 'Routine check', 'status' => 'scheduled', 'notes' => 'DOCTOR ONLY NOTE', 'updated_at' => '2026-01-15',
]);
check('sanitize_follow_up_for_patient strips confidential doctor notes',
    !array_key_exists('notes', $safe_fu) && !array_key_exists('doctor_id', $safe_fu) && $safe_fu['reason'] === 'Routine check'
);

$safe_att = PatientPortalService::sanitize_attachment_for_patient([
    'id' => 7, 'public_id' => '11111111-1111-4111-8111-111111111111', 'original_name' => 'cbc.pdf',
    'stored_filename' => 'secret-uuid.pdf', 'storage_provider' => 'local_protected',
    'storage_mode' => 'verified_private', 'sha256' => 'deadbeef', 'mime_type' => 'application/pdf',
    'size_bytes' => 1024, 'category' => 'lab_report', 'created_at' => '2026-01-15',
]);
check('sanitize_attachment_for_patient strips stored_filename, storage_provider, storage_mode, sha256',
    !array_key_exists('stored_filename', $safe_att)
    && !array_key_exists('storage_provider', $safe_att)
    && !array_key_exists('storage_mode', $safe_att)
    && !array_key_exists('sha256', $safe_att)
    && $safe_att['original_name'] === 'cbc.pdf'
);

$safe_upd = PatientPortalService::allowed_profile_update_fields([
    'phone' => '01012345678',
    'email' => 'patient@example.invalid',
    'address' => 'Cairo',
    'emergency_contact_name' => 'Ali',
    'emergency_contact_phone' => '01099999999',
    'full_name' => 'Tampered Name',
    'classification' => 'vip',
    'account_status' => 'archived',
    'primary_doctor_id' => 99,
    'branch_id' => 99,
    'wp_user_id' => 999,
    'patient_code' => 'HACK-001',
]);
check('allowed_profile_update_fields drops privileged/identity fields and retains only 5 safe fields',
    count($safe_upd) === 5
    && !array_key_exists('full_name', $safe_upd)
    && !array_key_exists('classification', $safe_upd)
    && !array_key_exists('account_status', $safe_upd)
    && !array_key_exists('primary_doctor_id', $safe_upd)
    && !array_key_exists('branch_id', $safe_upd)
    && !array_key_exists('wp_user_id', $safe_upd)
    && !array_key_exists('patient_code', $safe_upd)
);

// -------------------------------------------------------------------------
// 9. Phase 7.1 Remediation Unit Tests (Slot Validation & SHA-256 Integrity)
// -------------------------------------------------------------------------
echo "\n[9] Phase 7.1 Slot Validation & Attachment Integrity\n";
$future_date = gmdate('Y-m-d', time() + 7 * 86400);
$past_date   = gmdate('Y-m-d', time() - 2 * 86400);
$open_hours  = ['open' => '16:00', 'close' => '21:00', 'closed' => false];
$closed_hours = ['open' => '16:00', 'close' => '21:00', 'closed' => true];

check('Valid future slot on 30-min interval accepted',
    AppointmentService::validate_slot_against_hours($future_date, '16:30', $open_hours, 30, true)['ok'] === true
);
check('Closed day rejected',
    AppointmentService::validate_slot_against_hours($future_date, '16:30', $closed_hours, 30, true)['ok'] === false
);
check('Off-interval slot (16:17) rejected',
    AppointmentService::validate_slot_against_hours($future_date, '16:17', $open_hours, 30, true)['ok'] === false
);
check('Out-of-hours slot (20:45 for 30-min visit) rejected',
    AppointmentService::validate_slot_against_hours($future_date, '20:45', $open_hours, 30, true)['ok'] === false
);
check('Past date rejected when reject_past=true',
    AppointmentService::validate_slot_against_hours($past_date, '16:30', $open_hours, 30, true)['ok'] === false
);

$tmp_att = tempnam(sys_get_temp_dir(), 'cms_att_test_');
if ($tmp_att !== false) {
    $valid_bytes = '%PDF-1.7 synthetic integrity test';
    file_put_contents($tmp_att, $valid_bytes);
    $good_hash = hash('sha256', $valid_bytes);

    check('Valid attachment passes SHA-256 integrity verification',
        AttachmentService::verify_file_integrity($tmp_att, $good_hash)['ok'] === true
    );
    check('Modified attachment fails SHA-256 integrity verification',
        AttachmentService::verify_file_integrity($tmp_att, str_repeat('a', 64))['reason'] === 'sha256_mismatch'
    );
    file_put_contents($tmp_att, $valid_bytes . ' TAMPERED');
    check('Tampered file bytes rejected against original SHA-256',
        AttachmentService::verify_file_integrity($tmp_att, $good_hash)['reason'] === 'sha256_mismatch'
    );
    check('Malformed expected hash rejected',
        AttachmentService::verify_file_integrity($tmp_att, 'not-a-hash')['reason'] === 'invalid_expected_hash'
    );
    @unlink($tmp_att);
    check('Missing attachment rejected cleanly without disclosing path',
        AttachmentService::verify_file_integrity($tmp_att, $good_hash)['reason'] === 'file_missing_or_unreadable'
    );
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
