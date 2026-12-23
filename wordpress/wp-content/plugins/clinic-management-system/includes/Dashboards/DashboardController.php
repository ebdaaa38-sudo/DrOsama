<?php

declare(strict_types=1);

namespace ClinicCMS\Dashboards;

use ClinicCMS\Core\I18n;
use ClinicCMS\Modules\Appointments\AppointmentService;
use ClinicCMS\Modules\Attachments\AttachmentService;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Modules\Doctors\DoctorService;
use ClinicCMS\Modules\Emr\EmrService;
use ClinicCMS\Modules\FollowUps\FollowUpService;
use ClinicCMS\Modules\Labs\LabService;
use ClinicCMS\Modules\Messaging\MessagingService;
use ClinicCMS\Modules\Notifications\NotificationService;
use ClinicCMS\Modules\PatientPortal\PatientPortalService;
use ClinicCMS\Modules\Prescriptions\PrescriptionService;
use ClinicCMS\Modules\Reception\ReceptionService;
use ClinicCMS\PublicSite\PublicSiteService;
use ClinicCMS\Security\Auth;
use ClinicCMS\Security\Nonce;
use ClinicCMS\Security\RateLimiter;
use ClinicCMS\Security\Roles;
use ClinicCMS\Security\StorageGuard;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Coordinates the `[clinic_workspace]` shortcode, authenticated `admin-post.php` actions,
 * non-cacheable portal headers, and safe theme-template delegation for Phase 4 dashboards.
 */
final class DashboardController
{
    public const FLASH_TTL = 300; // 5 minutes

    public const PATIENT_ALLOWED_ACTIONS = [
        'patient_update_profile',
        'patient_cancel_appointment',
        'patient_update_consent',
        'patient_upload_attachment',
        'patient_open_conversation',
        'patient_send_message',
        'patient_mark_notification_read',
    ];

    public static function register_hooks(): void
    {
        add_shortcode('clinic_workspace', [self::class, 'render_workspace']);
        add_action('admin_post_cms_dash_action', [self::class, 'handle_action']);
        add_action('template_redirect', [self::class, 'send_nocache_headers']);
    }

    /**
     * Prevents browsers/proxies from caching role-based workspace pages.
     */
    public static function send_nocache_headers(): void
    {
        if (is_page('portal') || is_page_template('page-portal.php')) {
            if (!defined('DONOTCACHEPAGE')) {
                define('DONOTCACHEPAGE', true);
            }
            Auth::send_security_headers(true);
        }
    }

    /**
     * Idempotently ensures `/portal/` page exists using the `page-portal.php` template.
     */
    public static function ensure_portal_page(): void
    {
        $existing = get_page_by_path('portal', OBJECT, 'page');
        if ($existing instanceof \WP_Post) {
            return;
        }
        $id = wp_insert_post([
            'post_title'   => 'بوابة العيادة / Clinic Workspace',
            'post_name'    => 'portal',
            'post_content' => '[clinic_workspace]',
            'post_status'  => 'publish',
            'post_type'    => 'page',
        ]);
        if (!is_wp_error($id) && $id > 0) {
            update_post_meta((int) $id, '_wp_page_template', 'page-portal.php');
        }
    }

    /**
     * Centralized CSRF-protected POST dispatcher for Doctor, Receptionist, and Super Admin forms.
     */
    public static function handle_action(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_safe_redirect(PublicSiteService::page_url('portal'));
            exit;
        }

        $actor = Auth::current_actor();
        if (!$actor || !$actor->exists()) {
            wp_safe_redirect(wp_login_url(PublicSiteService::page_url('portal')));
            exit;
        }

        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'doctor', 'receptionist', 'patient'], true)) {
            wp_die('Access denied. Your account does not have an authorized clinic workspace role.', 403);
        }

        $dash_action = isset($_POST['dash_action']) ? sanitize_key(wp_unslash((string) $_POST['dash_action'])) : '';
        if ($dash_action === '' || !Nonce::verify_request('dash_' . $dash_action)) {
            wp_die('Invalid or expired security token (CSRF verification failed).', 403);
        }

        // Strict deny-by-default allowlist for patients — NEVER allow staff/admin/doctor actions
        if ($role === 'patient' && !in_array($dash_action, self::PATIENT_ALLOWED_ACTIONS, true)) {
            wp_die('Access denied. Patients cannot perform staff or administrative actions.', 403);
        }

        if (!RateLimiter::check('dash_action', 'u:' . $actor->ID, 60, 60)) {
            self::redirect_flash(PublicSiteService::page_url('portal'), 'error', [
                'ar' => 'تم تنفيذ عدد كبير من العمليات. يرجى الانتظار لحظة والمحاولة مجدداً.',
                'en' => 'Too many actions submitted. Please wait a moment and try again.',
            ]);
        }

        $redirect = self::safe_portal_redirect();
        $res = ['ok' => false, 'error' => 'Unsupported workspace action.'];

        switch ($dash_action) {
            // ── Appointments (doctor, receptionist, super_admin) ─────────────
            case 'update_appointment':
                $appt_id = isset($_POST['appointment_id']) ? (int) $_POST['appointment_id'] : 0;
                $changes = [
                    'status' => isset($_POST['status']) ? sanitize_text_field(wp_unslash((string) $_POST['status'])) : '',
                ];
                if (isset($_POST['appointment_date'])) {
                    $changes['appointment_date'] = sanitize_text_field(wp_unslash((string) $_POST['appointment_date']));
                }
                if (isset($_POST['start_time'])) {
                    $changes['start_time'] = sanitize_text_field(wp_unslash((string) $_POST['start_time']));
                }
                if (isset($_POST['is_waiting_list'])) {
                    $changes['is_waiting_list'] = !empty($_POST['is_waiting_list']) ? 1 : 0;
                }
                if (isset($_POST['reception_notes'])) {
                    $changes['reception_notes'] = sanitize_textarea_field(wp_unslash((string) $_POST['reception_notes']));
                }
                $res = AppointmentService::update($actor, $appt_id, $changes);
                break;

            case 'book_appointment':
                $input = [
                    'patient_id'         => isset($_POST['patient_id']) ? (int) $_POST['patient_id'] : null,
                    'patient_name'       => isset($_POST['patient_name']) ? sanitize_text_field(wp_unslash((string) $_POST['patient_name'])) : '',
                    'patient_phone'      => isset($_POST['patient_phone']) ? sanitize_text_field(wp_unslash((string) $_POST['patient_phone'])) : '',
                    'patient_email'      => isset($_POST['patient_email']) ? sanitize_email(wp_unslash((string) $_POST['patient_email'])) : '',
                    'appointment_date'   => isset($_POST['appointment_date']) ? sanitize_text_field(wp_unslash((string) $_POST['appointment_date'])) : '',
                    'start_time'         => isset($_POST['start_time']) ? sanitize_text_field(wp_unslash((string) $_POST['start_time'])) : '',
                    'visit_type'         => isset($_POST['visit_type']) ? sanitize_text_field(wp_unslash((string) $_POST['visit_type'])) : 'consultation',
                    'reason'             => isset($_POST['reason']) ? sanitize_textarea_field(wp_unslash((string) $_POST['reason'])) : '',
                    'doctor_id'          => isset($_POST['doctor_id']) ? (int) $_POST['doctor_id'] : null,
                    'branch_id'          => isset($_POST['branch_id']) ? (int) $_POST['branch_id'] : null,
                    'status'             => isset($_POST['status']) ? sanitize_text_field(wp_unslash((string) $_POST['status'])) : 'confirmed',
                    'allow_waiting_list' => !empty($_POST['allow_waiting_list']),
                    'is_waiting_list'    => !empty($_POST['is_waiting_list']),
                ];
                $res = AppointmentService::book($actor, $input, false);
                break;

            // ── Patient registration (demographics only) ─────────────────────
            case 'register_patient':
                $input = [
                    'full_name'               => isset($_POST['full_name']) ? sanitize_text_field(wp_unslash((string) $_POST['full_name'])) : '',
                    'phone'                   => isset($_POST['phone']) ? sanitize_text_field(wp_unslash((string) $_POST['phone'])) : '',
                    'email'                   => isset($_POST['email']) ? sanitize_email(wp_unslash((string) $_POST['email'])) : '',
                    'date_of_birth'           => isset($_POST['date_of_birth']) ? sanitize_text_field(wp_unslash((string) $_POST['date_of_birth'])) : '',
                    'gender'                  => isset($_POST['gender']) ? sanitize_text_field(wp_unslash((string) $_POST['gender'])) : 'unspecified',
                    'address'                 => isset($_POST['address']) ? sanitize_textarea_field(wp_unslash((string) $_POST['address'])) : '',
                    'emergency_contact_name'  => isset($_POST['emergency_contact_name']) ? sanitize_text_field(wp_unslash((string) $_POST['emergency_contact_name'])) : '',
                    'emergency_contact_phone' => isset($_POST['emergency_contact_phone']) ? sanitize_text_field(wp_unslash((string) $_POST['emergency_contact_phone'])) : '',
                    'national_id_last4'       => isset($_POST['national_id_last4']) ? sanitize_text_field(wp_unslash((string) $_POST['national_id_last4'])) : '',
                    'classification'          => isset($_POST['classification']) ? sanitize_text_field(wp_unslash((string) $_POST['classification'])) : 'new',
                ];
                $res = DashboardService::staff_register_patient($actor, $input);
                break;

            // ── Doctor-only clinical workflow actions ────────────────────────
            case 'save_medical_history':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $pid = isset($_POST['patient_id']) ? (int) $_POST['patient_id'] : 0;
                $res = EmrService::save_medical_history($actor, $pid, [
                    'previous_diseases'   => isset($_POST['previous_diseases']) ? (string) wp_unslash($_POST['previous_diseases']) : '',
                    'chronic_conditions'  => isset($_POST['chronic_conditions']) ? (string) wp_unslash($_POST['chronic_conditions']) : '',
                    'previous_surgeries'  => isset($_POST['previous_surgeries']) ? (string) wp_unslash($_POST['previous_surgeries']) : '',
                    'family_history'      => isset($_POST['family_history']) ? (string) wp_unslash($_POST['family_history']) : '',
                    'allergies'           => isset($_POST['allergies']) ? (string) wp_unslash($_POST['allergies']) : '',
                    'current_medications' => isset($_POST['current_medications']) ? (string) wp_unslash($_POST['current_medications']) : '',
                    'smoking_status'      => isset($_POST['smoking_status']) ? sanitize_text_field(wp_unslash((string) $_POST['smoking_status'])) : '',
                    'additional_notes'    => isset($_POST['additional_notes']) ? (string) wp_unslash($_POST['additional_notes']) : '',
                ]);
                break;

            case 'create_visit':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $pid = isset($_POST['patient_id']) ? (int) $_POST['patient_id'] : 0;
                $vitals_input = isset($_POST['vitals']) && is_array($_POST['vitals']) ? wp_unslash($_POST['vitals']) : [];
                $has_any_vital = false;
                foreach ($vitals_input as $vv) {
                    if (trim((string) $vv) !== '') {
                        $has_any_vital = true;
                        break;
                    }
                }
                $res = EmrService::create_visit($actor, $pid, [
                    'appointment_id'       => isset($_POST['appointment_id']) && (int) $_POST['appointment_id'] > 0 ? (int) $_POST['appointment_id'] : null,
                    'chief_complaint'      => isset($_POST['chief_complaint']) ? (string) wp_unslash($_POST['chief_complaint']) : '',
                    'symptoms'             => isset($_POST['symptoms']) ? (string) wp_unslash($_POST['symptoms']) : '',
                    'clinical_examination' => isset($_POST['clinical_examination']) ? (string) wp_unslash($_POST['clinical_examination']) : '',
                    'treatment_plan'       => isset($_POST['treatment_plan']) ? (string) wp_unslash($_POST['treatment_plan']) : '',
                    'doctor_notes'         => isset($_POST['doctor_notes']) ? (string) wp_unslash($_POST['doctor_notes']) : '',
                    'follow_up_date'       => isset($_POST['follow_up_date']) ? sanitize_text_field(wp_unslash((string) $_POST['follow_up_date'])) : '',
                    'diagnosis_title'      => isset($_POST['diagnosis_title']) ? (string) wp_unslash($_POST['diagnosis_title']) : '',
                    'diagnosis_icd'        => isset($_POST['diagnosis_icd']) ? (string) wp_unslash($_POST['diagnosis_icd']) : '',
                    'vitals'               => $has_any_vital ? $vitals_input : [],
                ]);
                break;

            case 'add_visit_addendum':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $vid = isset($_POST['visit_id']) ? (int) $_POST['visit_id'] : 0;
                $note = isset($_POST['note']) ? (string) wp_unslash($_POST['note']) : '';
                $reason = isset($_POST['reason']) ? (string) wp_unslash($_POST['reason']) : '';
                $res = EmrService::add_addendum($actor, $vid, $note, $reason);
                break;

            case 'record_vitals':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $pid = isset($_POST['patient_id']) ? (int) $_POST['patient_id'] : 0;
                $vid = isset($_POST['visit_id']) && (int) $_POST['visit_id'] > 0 ? (int) $_POST['visit_id'] : null;
                $res = EmrService::record_vitals($actor, $pid, [
                    'blood_pressure_systolic'  => isset($_POST['blood_pressure_systolic']) ? sanitize_text_field(wp_unslash((string) $_POST['blood_pressure_systolic'])) : '',
                    'blood_pressure_diastolic' => isset($_POST['blood_pressure_diastolic']) ? sanitize_text_field(wp_unslash((string) $_POST['blood_pressure_diastolic'])) : '',
                    'heart_rate'               => isset($_POST['heart_rate']) ? sanitize_text_field(wp_unslash((string) $_POST['heart_rate'])) : '',
                    'temperature_c'            => isset($_POST['temperature_c']) ? sanitize_text_field(wp_unslash((string) $_POST['temperature_c'])) : '',
                    'respiratory_rate'         => isset($_POST['respiratory_rate']) ? sanitize_text_field(wp_unslash((string) $_POST['respiratory_rate'])) : '',
                    'oxygen_saturation'        => isset($_POST['oxygen_saturation']) ? sanitize_text_field(wp_unslash((string) $_POST['oxygen_saturation'])) : '',
                    'weight_kg'                => isset($_POST['weight_kg']) ? sanitize_text_field(wp_unslash((string) $_POST['weight_kg'])) : '',
                    'height_cm'                => isset($_POST['height_cm']) ? sanitize_text_field(wp_unslash((string) $_POST['height_cm'])) : '',
                ], $vid);
                break;

            case 'create_diagnosis':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $pid = isset($_POST['patient_id']) ? (int) $_POST['patient_id'] : 0;
                $vid = isset($_POST['visit_id']) ? (int) $_POST['visit_id'] : 0;
                $res = EmrService::create_diagnosis($actor, $pid, $vid, [
                    'icd_code' => isset($_POST['icd_code']) ? (string) wp_unslash($_POST['icd_code']) : '',
                    'title'    => isset($_POST['title']) ? (string) wp_unslash($_POST['title']) : '',
                    'severity' => isset($_POST['severity']) ? sanitize_text_field(wp_unslash((string) $_POST['severity'])) : '',
                    'status'   => isset($_POST['status']) ? sanitize_text_field(wp_unslash((string) $_POST['status'])) : 'active',
                    'notes'    => isset($_POST['notes']) ? (string) wp_unslash($_POST['notes']) : '',
                ]);
                break;

            case 'create_prescription':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $pid = isset($_POST['patient_id']) ? (int) $_POST['patient_id'] : 0;
                $vid = isset($_POST['visit_id']) && (int) $_POST['visit_id'] > 0 ? (int) $_POST['visit_id'] : null;
                $items = isset($_POST['items']) && is_array($_POST['items']) ? wp_unslash($_POST['items']) : [];
                $instructions = isset($_POST['general_instructions']) ? (string) wp_unslash($_POST['general_instructions']) : '';
                $res = PrescriptionService::create($actor, $pid, $items, $vid, $instructions);
                break;

            case 'create_lab_order':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $pid = isset($_POST['patient_id']) ? (int) $_POST['patient_id'] : 0;
                $vid = isset($_POST['visit_id']) && (int) $_POST['visit_id'] > 0 ? (int) $_POST['visit_id'] : null;
                $res = LabService::create_order(
                    $actor,
                    $pid,
                    isset($_POST['test_name']) ? (string) wp_unslash($_POST['test_name']) : '',
                    isset($_POST['priority']) ? sanitize_text_field(wp_unslash((string) $_POST['priority'])) : 'routine',
                    $vid,
                    isset($_POST['notes']) ? (string) wp_unslash($_POST['notes']) : ''
                );
                break;

            case 'record_lab_result':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $pid = isset($_POST['patient_id']) ? (int) $_POST['patient_id'] : 0;
                $res = LabService::add_result($actor, $pid, [
                    'lab_order_id'    => isset($_POST['lab_order_id']) && (int) $_POST['lab_order_id'] > 0 ? (int) $_POST['lab_order_id'] : null,
                    'visit_id'        => isset($_POST['visit_id']) && (int) $_POST['visit_id'] > 0 ? (int) $_POST['visit_id'] : null,
                    'test_name'       => isset($_POST['test_name']) ? (string) wp_unslash($_POST['test_name']) : '',
                    'result_value'    => isset($_POST['result_value']) ? (string) wp_unslash($_POST['result_value']) : '',
                    'unit'            => isset($_POST['unit']) ? (string) wp_unslash($_POST['unit']) : '',
                    'reference_range' => isset($_POST['reference_range']) ? (string) wp_unslash($_POST['reference_range']) : '',
                    'flag'            => isset($_POST['flag']) ? sanitize_text_field(wp_unslash((string) $_POST['flag'])) : 'normal',
                    'result_date'     => isset($_POST['result_date']) ? sanitize_text_field(wp_unslash((string) $_POST['result_date'])) : gmdate('Y-m-d'),
                    'doctor_comments' => isset($_POST['doctor_comments']) ? (string) wp_unslash($_POST['doctor_comments']) : '',
                ]);
                break;

            case 'review_lab_result':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $rid = isset($_POST['lab_result_id']) ? (int) $_POST['lab_result_id'] : 0;
                $flag = isset($_POST['flag']) ? sanitize_text_field(wp_unslash((string) $_POST['flag'])) : null;
                $comments = isset($_POST['doctor_comments']) ? (string) wp_unslash($_POST['doctor_comments']) : '';
                $res = LabService::review_result($actor, $rid, $comments, $flag);
                break;

            case 'create_follow_up':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $pid = isset($_POST['patient_id']) ? (int) $_POST['patient_id'] : 0;
                $vid = isset($_POST['previous_visit_id']) && (int) $_POST['previous_visit_id'] > 0 ? (int) $_POST['previous_visit_id'] : null;
                $res = FollowUpService::create(
                    $actor,
                    $pid,
                    isset($_POST['due_date']) ? sanitize_text_field(wp_unslash((string) $_POST['due_date'])) : '',
                    isset($_POST['reason']) ? (string) wp_unslash($_POST['reason']) : '',
                    $vid,
                    isset($_POST['notes']) ? (string) wp_unslash($_POST['notes']) : ''
                );
                break;

            case 'update_follow_up':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $fid = isset($_POST['follow_up_id']) ? (int) $_POST['follow_up_id'] : 0;
                $status = isset($_POST['status']) ? sanitize_text_field(wp_unslash((string) $_POST['status'])) : '';
                $notes = isset($_POST['notes']) ? (string) wp_unslash($_POST['notes']) : null;
                $res = FollowUpService::update_status($actor, $fid, $status, $notes);
                break;

            case 'upload_attachment':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $pid = isset($_POST['patient_id']) ? (int) $_POST['patient_id'] : 0;
                $cat = isset($_POST['category']) ? sanitize_text_field(wp_unslash((string) $_POST['category'])) : 'medical_document';
                $vid = isset($_POST['visit_id']) && (int) $_POST['visit_id'] > 0 ? (int) $_POST['visit_id'] : null;
                $lid = isset($_POST['lab_result_id']) && (int) $_POST['lab_result_id'] > 0 ? (int) $_POST['lab_result_id'] : null;
                $file_entry = isset($_FILES['attachment_file']) && is_array($_FILES['attachment_file']) ? $_FILES['attachment_file'] : [];
                $res = AttachmentService::store_upload($actor, $file_entry, $pid, $cat, $vid, $lid);
                break;

            case 'open_conversation':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $pid = isset($_POST['patient_id']) ? (int) $_POST['patient_id'] : 0;
                $subject = isset($_POST['subject']) ? (string) wp_unslash($_POST['subject']) : '';
                $res = MessagingService::open_or_get($actor, $pid, $subject);
                if (!empty($res['ok']) && !empty($res['conversation_id']) && str_contains($redirect, 'tab=inbox')) {
                    $redirect = add_query_arg('conv_id', (int) $res['conversation_id'], $redirect);
                }
                break;

            case 'send_message':
                if ($role !== 'doctor' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $conv_id = isset($_POST['conversation_id']) ? (int) $_POST['conversation_id'] : 0;
                $body = isset($_POST['body']) ? (string) wp_unslash($_POST['body']) : '';
                $att_id = isset($_POST['attachment_id']) && (int) $_POST['attachment_id'] > 0 ? (int) $_POST['attachment_id'] : null;
                $res = MessagingService::send_message($actor, $conv_id, $body, $att_id);
                break;

            case 'mark_notification_read':
                $nid = isset($_POST['notification_id']) ? (int) $_POST['notification_id'] : 0;
                $ok = NotificationService::mark_read((int) $actor->ID, $nid);
                $res = $ok ? ['ok' => true] : ['ok' => false, 'error' => 'Notification not found.'];
                break;

            // ── Contact inquiries (receptionist, super_admin) ────────────────
            case 'update_inquiry':
                if ($role !== 'receptionist' && $role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $inq_id = isset($_POST['inquiry_id']) ? (int) $_POST['inquiry_id'] : 0;
                $status = isset($_POST['status']) ? sanitize_text_field(wp_unslash((string) $_POST['status'])) : '';
                $res = ReceptionService::update_inquiry_status($actor, $inq_id, $status);
                break;

            // ── Super Admin ONLY actions ─────────────────────────────────────
            case 'admin_update_user_role':
                if ($role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $uid = isset($_POST['target_user_id']) ? (int) $_POST['target_user_id'] : 0;
                $new_role = isset($_POST['clinic_role']) ? sanitize_text_field(wp_unslash((string) $_POST['clinic_role'])) : 'none';
                $is_active = !empty($_POST['is_active']);
                $res = DashboardService::admin_update_user_role($actor, $uid, $new_role, $is_active);
                break;

            case 'admin_create_user':
                if ($role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $res = DashboardService::admin_create_staff_user(
                    $actor,
                    isset($_POST['username']) ? (string) wp_unslash($_POST['username']) : '',
                    isset($_POST['email']) ? (string) wp_unslash($_POST['email']) : '',
                    isset($_POST['display_name']) ? (string) wp_unslash($_POST['display_name']) : '',
                    isset($_POST['clinic_role']) ? sanitize_text_field(wp_unslash((string) $_POST['clinic_role'])) : ''
                );
                break;

            case 'admin_update_doctor':
                if ($role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $did = isset($_POST['doctor_id']) ? (int) $_POST['doctor_id'] : 0;
                $res = DoctorService::update($actor, $did, [
                    'full_name_ar'                  => isset($_POST['full_name_ar']) ? (string) wp_unslash($_POST['full_name_ar']) : '',
                    'full_name_en'                  => isset($_POST['full_name_en']) ? (string) wp_unslash($_POST['full_name_en']) : '',
                    'specialty_ar'                  => isset($_POST['specialty_ar']) ? (string) wp_unslash($_POST['specialty_ar']) : '',
                    'specialty_en'                  => isset($_POST['specialty_en']) ? (string) wp_unslash($_POST['specialty_en']) : '',
                    'bio_ar'                        => isset($_POST['bio_ar']) ? (string) wp_unslash($_POST['bio_ar']) : '',
                    'bio_en'                        => isset($_POST['bio_en']) ? (string) wp_unslash($_POST['bio_en']) : '',
                    'experience_placeholder'        => isset($_POST['experience_placeholder']) ? (string) wp_unslash($_POST['experience_placeholder']) : '',
                    'consultation_duration_minutes' => isset($_POST['consultation_duration_minutes']) ? (int) $_POST['consultation_duration_minutes'] : 30,
                    'branch_id'                     => isset($_POST['branch_id']) && (int) $_POST['branch_id'] > 0 ? (int) $_POST['branch_id'] : null,
                    'wp_user_id'                    => isset($_POST['wp_user_id']) && (int) $_POST['wp_user_id'] > 0 ? (int) $_POST['wp_user_id'] : null,
                ]);
                break;

            case 'admin_update_branch':
                if ($role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $bid = isset($_POST['branch_id']) ? (int) $_POST['branch_id'] : 0;
                $hours = isset($_POST['working_hours']) && is_array($_POST['working_hours']) ? wp_unslash($_POST['working_hours']) : [];
                $res = DashboardService::admin_update_branch($actor, $bid, [
                    'name_ar'                => isset($_POST['name_ar']) ? (string) wp_unslash($_POST['name_ar']) : '',
                    'name_en'                => isset($_POST['name_en']) ? (string) wp_unslash($_POST['name_en']) : '',
                    'address_ar'             => isset($_POST['address_ar']) ? (string) wp_unslash($_POST['address_ar']) : '',
                    'address_en'             => isset($_POST['address_en']) ? (string) wp_unslash($_POST['address_en']) : '',
                    'phone'                  => isset($_POST['phone']) ? (string) wp_unslash($_POST['phone']) : '',
                    'whatsapp'               => isset($_POST['whatsapp']) ? (string) wp_unslash($_POST['whatsapp']) : '',
                    'maps_embed_placeholder' => isset($_POST['maps_embed_placeholder']) ? (string) wp_unslash($_POST['maps_embed_placeholder']) : '',
                    'working_hours'          => $hours,
                ]);
                break;

            case 'admin_save_settings':
                if ($role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $services_raw = isset($_POST['services']) && is_array($_POST['services']) ? wp_unslash($_POST['services']) : [];
                $res = DashboardService::admin_save_settings($actor, [
                    'clinicNameAr'        => isset($_POST['clinicNameAr']) ? (string) wp_unslash($_POST['clinicNameAr']) : '',
                    'clinicNameEn'        => isset($_POST['clinicNameEn']) ? (string) wp_unslash($_POST['clinicNameEn']) : '',
                    'specialtyAr'         => isset($_POST['specialtyAr']) ? (string) wp_unslash($_POST['specialtyAr']) : '',
                    'specialtyEn'         => isset($_POST['specialtyEn']) ? (string) wp_unslash($_POST['specialtyEn']) : '',
                    'slotDurationMinutes' => isset($_POST['slotDurationMinutes']) ? (int) $_POST['slotDurationMinutes'] : 30,
                    'emergencyNoticeAr'   => isset($_POST['emergencyNoticeAr']) ? (string) wp_unslash($_POST['emergencyNoticeAr']) : '',
                    'emergencyNoticeEn'   => isset($_POST['emergencyNoticeEn']) ? (string) wp_unslash($_POST['emergencyNoticeEn']) : '',
                    'services'            => $services_raw,
                ]);
                break;

            case 'admin_verify_storage':
                if ($role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                $probe = StorageGuard::verify_http_denial();
                AuditService::log($actor, 'RUN_STORAGE_PROBE', 'storage', null, ['status' => $probe['status']]);
                self::redirect_flash($redirect, 'success', [
                    'ar' => 'تم فحص حماية مجلد المرفقات. الحالة: ' . $probe['status'],
                    'en' => $probe['message'],
                ]);
                break;

            case 'admin_confirm_storage':
                if ($role !== 'super_admin') {
                    wp_die('Access denied.', 403);
                }
                StorageGuard::record_manual_denial_confirmation((int) $actor->ID);
                AuditService::log($actor, 'MANUAL_CONFIRM_STORAGE_DENIED', 'storage', null, []);
                $res = ['ok' => true];
                break;

            // ── Phase 6 Patient Portal actions (server-resolved ownership ONLY) ──
            case 'patient_update_profile':
                if ($role !== 'patient') {
                    wp_die('Access denied.', 403);
                }
                $res = PatientPortalService::update_own_profile($actor, [
                    'phone'                   => isset($_POST['phone']) ? sanitize_text_field(wp_unslash((string) $_POST['phone'])) : '',
                    'email'                   => isset($_POST['email']) ? sanitize_email(wp_unslash((string) $_POST['email'])) : '',
                    'address'                 => isset($_POST['address']) ? sanitize_textarea_field(wp_unslash((string) $_POST['address'])) : '',
                    'emergency_contact_name'  => isset($_POST['emergency_contact_name']) ? sanitize_text_field(wp_unslash((string) $_POST['emergency_contact_name'])) : '',
                    'emergency_contact_phone' => isset($_POST['emergency_contact_phone']) ? sanitize_text_field(wp_unslash((string) $_POST['emergency_contact_phone'])) : '',
                ]);
                break;

            case 'patient_cancel_appointment':
                if ($role !== 'patient') {
                    wp_die('Access denied.', 403);
                }
                $appt_id = isset($_POST['appointment_id']) ? (int) $_POST['appointment_id'] : 0;
                $res = PatientPortalService::cancel_own_appointment($actor, $appt_id);
                break;

            case 'patient_update_consent':
                if ($role !== 'patient') {
                    wp_die('Access denied.', 403);
                }
                $c_type = isset($_POST['consent_type']) ? sanitize_key(wp_unslash((string) $_POST['consent_type'])) : '';
                $accepted = isset($_POST['accepted']) && (string) wp_unslash($_POST['accepted']) === '1';
                $res = PatientPortalService::update_own_consent($actor, $c_type, $accepted);
                break;

            case 'patient_upload_attachment':
                if ($role !== 'patient') {
                    wp_die('Access denied.', 403);
                }
                $cat = isset($_POST['category']) ? sanitize_key(wp_unslash((string) $_POST['category'])) : 'medical_document';
                $file_entry = isset($_FILES['attachment_file']) && is_array($_FILES['attachment_file']) ? $_FILES['attachment_file'] : [];
                $res = PatientPortalService::upload_own_attachment($actor, $file_entry, $cat);
                break;

            case 'patient_open_conversation':
                if ($role !== 'patient') {
                    wp_die('Access denied.', 403);
                }
                $subject = isset($_POST['subject']) ? sanitize_text_field(wp_unslash((string) $_POST['subject'])) : '';
                $res = PatientPortalService::open_own_conversation($actor, $subject);
                if (!empty($res['ok']) && !empty($res['conversation_id'])) {
                    $redirect = add_query_arg(['tab' => 'messages', 'conv_id' => (int) $res['conversation_id']], PublicSiteService::page_url('portal'));
                }
                break;

            case 'patient_send_message':
                if ($role !== 'patient') {
                    wp_die('Access denied.', 403);
                }
                $conv_id = isset($_POST['conversation_id']) ? (int) $_POST['conversation_id'] : 0;
                $body = isset($_POST['body']) ? (string) wp_unslash($_POST['body']) : '';
                $att_id = isset($_POST['attachment_id']) && (int) $_POST['attachment_id'] > 0 ? (int) $_POST['attachment_id'] : null;
                $res = PatientPortalService::send_own_message($actor, $conv_id, $body, $att_id);
                break;

            case 'patient_mark_notification_read':
                if ($role !== 'patient') {
                    wp_die('Access denied.', 403);
                }
                $nid = isset($_POST['notification_id']) ? (int) $_POST['notification_id'] : 0;
                $ok = NotificationService::mark_read((int) $actor->ID, $nid);
                $res = $ok ? ['ok' => true] : ['ok' => false, 'error' => 'Notification not found.'];
                break;
        }

        if (!empty($res['ok'])) {
            $suffix = '';
            foreach (['patient_code', 'booking_code', 'visit_code', 'prescription_code'] as $code_key) {
                if (!empty($res[$code_key])) {
                    $suffix = ' (' . (string) $res[$code_key] . ')';
                    break;
                }
            }
            self::redirect_flash($redirect, 'success', [
                'ar' => 'تم حفظ التغييرات بنجاح' . $suffix,
                'en' => 'Saved successfully' . $suffix,
            ]);
        }

        self::redirect_flash($redirect, 'error', [
            'ar' => (string) ($res['error'] ?? 'تعذر تنفيذ العملية.'),
            'en' => (string) ($res['error'] ?? 'Action could not be completed.'),
        ]);
    }

    /**
     * Renders the authorized workspace strictly matching the logged-in user's explicit clinic role.
     */
    public static function render_workspace(): string
    {
        $lang = I18n::current_lang();
        $is_ar = $lang === 'ar';
        $portal_url = PublicSiteService::page_url('portal');

        if (!is_user_logged_in()) {
            $login_url = wp_login_url($portal_url);
            ob_start();
            ?>
            <section class="cms-section">
                <div class="cms-container cms-container-narrow">
                    <div class="cms-card cms-confirmation-card">
                        <h1 class="cms-section-title"><?php echo esc_html(I18n::tr('تسجيل الدخول إلى بوابة العيادة', 'Sign In to Clinic Workspace', $lang)); ?></h1>
                        <p class="cms-section-lead" style="margin:12px auto 24px;">
                            <?php echo esc_html(I18n::tr(
                                'هذه الصفحة مخصصة لأعضاء الطاقم الطبي والإداري والمرضى المسجلين فقط.',
                                'This workspace is restricted to authorized clinic staff and registered patients.'
                            )); ?>
                        </p>
                        <a class="cms-btn cms-btn-primary" href="<?php echo esc_url($login_url); ?>">
                            <?php echo esc_html(I18n::tr('تسجيل الدخول', 'Sign In', $lang)); ?>
                        </a>
                    </div>
                </div>
            </section>
            <?php
            return (string) ob_get_clean();
        }

        $actor = Auth::current_actor();
        $role = Roles::user_clinic_role($actor);
        $active_meta = $actor ? get_user_meta($actor->ID, 'cms_account_active', true) : '0';

        // Plain WordPress admins or inactive users are strictly DENIED clinical workspaces!
        if ($role === 'none' || $active_meta === '0' || !$actor) {
            ob_start();
            ?>
            <section class="cms-section">
                <div class="cms-container cms-container-narrow">
                    <div class="cms-alert cms-alert-error" role="alert">
                        <strong><?php echo esc_html(I18n::tr('غير مصرح بالدخول (403)', 'Access Denied (403)', $lang)); ?></strong> —
                        <?php echo esc_html(I18n::tr(
                            'حسابك لا يمتلك دوراً معتمداً داخل نظام العيادة. صلاحية مدير ووردبريس لا تمنح تلقائياً صلاحية الوصول للسجلات الطبية.',
                            'Your account does not hold an authorized clinic role. WordPress Administrator status does not automatically grant access to clinic workspaces or medical records.'
                        )); ?>
                    </div>
                </div>
            </section>
            <?php
            return (string) ob_get_clean();
        }

        $allowed_tabs = DashboardService::allowed_tabs_for_role($role);
        $requested_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash((string) $_GET['tab'])) : $allowed_tabs[0];
        $active_tab = in_array($requested_tab, $allowed_tabs, true) ? $requested_tab : $allowed_tabs[0];

        $query = [];
        foreach (['q', 'cls', 'date', 'patient_id', 'section', 'compare_left', 'compare_right', 'conv_id', 'dup_phone', 'dup_email', 'dup_nat4', 'doctor_id', 'branch_id'] as $k) {
            if (isset($_GET[$k])) {
                $query[$k] = sanitize_text_field(wp_unslash((string) $_GET[$k]));
            }
        }

        $data = match ($role) {
            'doctor'       => DashboardService::doctor_context($actor, $active_tab, $query),
            'receptionist' => DashboardService::receptionist_context($actor, $active_tab, $query),
            'super_admin'  => DashboardService::admin_context($actor, $active_tab, $query),
            'patient'      => DashboardService::patient_context($actor, $active_tab, $query),
            default        => ['allowed' => false],
        };

        if (empty($data['allowed'])) {
            return '<div class="cms-alert cms-alert-error">Access denied.</div>';
        }

        $flash = PublicSiteService::consume_flash('cms_dash_flash', 'cms_df_');
        $status_labels = I18n::status_labels();
        $role_labels = I18n::role_labels();

        $ctx = [
            'lang'           => $lang,
            'is_ar'          => $is_ar,
            'role'           => $role,
            'role_label'     => I18n::tr((string) ($role_labels[$role]['ar'] ?? $role), (string) ($role_labels[$role]['en'] ?? $role), $lang),
            'user_name'      => (string) $actor->display_name,
            'active_tab'     => $active_tab,
            'portal_url'     => $portal_url,
            'booking_url'    => PublicSiteService::page_url('booking'),
            'lang_url_ar'    => add_query_arg(['tab' => $active_tab, 'lang' => 'ar'], $portal_url),
            'lang_url_en'    => add_query_arg(['tab' => $active_tab, 'lang' => 'en'], $portal_url),
            'action_url'     => admin_url('admin-post.php'),
            'logout_url'     => wp_logout_url(PublicSiteService::page_url('home')),
            'flash'          => $flash,
            'status_labels'  => $status_labels,
            'consent_labels' => I18n::consent_labels(),
            'data'           => $data,
            'table_counts'   => ($role === 'super_admin' && $active_tab === 'system') ? DashboardService::system_table_counts($actor) : [],
        ];

        $template_name = match ($role) {
            'doctor'       => 'doctor',
            'receptionist' => 'receptionist',
            'super_admin'  => 'super-admin',
            'patient'      => 'patient-portal',
            default        => '',
        };

        $theme_shell = locate_template('template-parts/dashboards/layout-shell.php', false, false);
        $theme_view = locate_template('template-parts/dashboards/' . $template_name . '.php', false, false);

        if (is_string($theme_shell) && $theme_shell !== '' && is_string($theme_view) && $theme_view !== '') {
            ob_start();
            $cms_dash = $ctx;
            $cms_dash_view_file = $theme_view;
            include $theme_shell;
            return (string) ob_get_clean();
        }

        // Minimal portable fallback if clinic theme is switched out
        return '<div class="cms-container"><p>' . esc_html(I18n::tr('يرجى تفعيل قالب العيادة لعرض واجهة لوحة التحكم.', 'Please activate the companion clinic theme to render the workspace dashboard.', $lang)) . '</p></div>';
    }

    private static function safe_portal_redirect(): string
    {
        $fallback = PublicSiteService::page_url('portal');
        $candidate = isset($_POST['redirect_to']) ? esc_url_raw(wp_unslash((string) $_POST['redirect_to'])) : '';
        if ($candidate !== '') {
            $validated = wp_validate_redirect($candidate, $fallback);
            if ($validated !== '') {
                return remove_query_arg('cms_dash_flash', $validated);
            }
        }
        return $fallback;
    }

    /**
     * @param array{ar: string, en: string} $messages
     */
    private static function redirect_flash(string $redirect, string $level, array $messages): void
    {
        $token = bin2hex(random_bytes(16));
        set_transient('cms_df_' . $token, ['level' => $level, 'ar' => $messages['ar'], 'en' => $messages['en']], self::FLASH_TTL);
        wp_safe_redirect(add_query_arg('cms_dash_flash', $token, $redirect));
        exit;
    }
}
