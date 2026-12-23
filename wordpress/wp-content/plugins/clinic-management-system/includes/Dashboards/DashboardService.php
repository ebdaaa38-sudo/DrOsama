<?php

declare(strict_types=1);

namespace ClinicCMS\Dashboards;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Database\Migrator;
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
use ClinicCMS\Modules\PatientPortal\PatientPortalService;
use ClinicCMS\Modules\Patients\PatientService;
use ClinicCMS\Modules\Prescriptions\PrescriptionService;
use ClinicCMS\Modules\Reception\ReceptionService;
use ClinicCMS\Modules\Settings\SettingsService;
use ClinicCMS\Security\AccessControl;
use ClinicCMS\Security\Roles;
use ClinicCMS\Security\StorageGuard;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Server-authorized read models and administrative mutations for Phase 4 dashboards.
 *
 * SECURITY INVARIANTS:
 * - Built-in WordPress `administrator` without `cms_super_admin` is DENIED everywhere.
 * - Receptionists have ZERO access to diagnoses, clinical notes, prescriptions, labs,
 *   medical history, private attachments, conversations, follow-ups, or consents.
 * - Doctors are strictly scoped to their linked doctor_id and branch_id.
 * - Patient Portal is served strictly through PatientPortalService (1:1 wp_user_id, zero private doctor notes).
 */
final class DashboardService
{
    public const DOCTOR_TABS = ['overview', 'appointments', 'schedule', 'patients', 'patient_view', 'follow_ups', 'inbox', 'notifications'];
    public const DOCTOR_EMR_SECTIONS = ['history', 'visits', 'vitals', 'diagnoses', 'prescriptions', 'labs', 'follow_ups', 'attachments', 'messages', 'consents'];
    public const RECEPTIONIST_TABS = ['today', 'book', 'waiting_list', 'patients', 'inquiries'];
    public const ADMIN_TABS = ['overview', 'users', 'doctors', 'branches', 'settings', 'inquiries', 'audit', 'system'];
    public const PATIENT_TABS = PatientPortalService::PORTAL_TABS;

    /**
     * Strict server-side allowlist of tabs per explicit clinic role.
     *
     * @return array<int, string>
     */
    public static function allowed_tabs_for_role(string $role): array
    {
        return match ($role) {
            'doctor'       => self::DOCTOR_TABS,
            'receptionist' => self::RECEPTIONIST_TABS,
            'super_admin'  => self::ADMIN_TABS,
            'patient'      => self::PATIENT_TABS,
            default        => [],
        };
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function doctor_context(?\WP_User $actor, string $tab, array $query = []): array
    {
        if (Roles::user_clinic_role($actor) !== 'doctor' || !$actor) {
            return ['allowed' => false];
        }

        $scope = AccessControl::doctor_scope_for_user((int) $actor->ID);
        $today = gmdate('Y-m-d');
        $all_appts = AppointmentService::list_for_actor($actor, ['from' => $today]);
        $today_appts = array_values(array_filter($all_appts, static fn(array $a): bool => (string) ($a['appointment_date'] ?? '') === $today));
        $upcoming_appts = array_values(array_filter($all_appts, static fn(array $a): bool => (string) ($a['appointment_date'] ?? '') > $today));

        $follow_ups = FollowUpService::list_for_actor($actor);
        $due_follow_ups = array_values(array_filter($follow_ups, static function (array $f) use ($today): bool {
            $status = (string) ($f['status'] ?? '');
            return $status === 'missed' || ($status === 'scheduled' && (string) ($f['due_date'] ?? '') <= gmdate('Y-m-d', time() + (7 * 86400)));
        }));

        $notifications = NotificationService::list_for_user((int) $actor->ID, 30);
        $unread_count = NotificationService::unread_count((int) $actor->ID);

        $conversations = MessagingService::list_conversations($actor);
        $unread_messages = 0;
        foreach ($conversations as $cv) {
            $unread_messages += (int) ($cv['unread_count'] ?? 0);
        }

        $search_q = sanitize_text_field((string) ($query['q'] ?? ''));
        $search_cls = sanitize_text_field((string) ($query['cls'] ?? ''));
        $patients = [];
        if (in_array($tab, ['patients', 'overview', 'follow_ups', 'inbox'], true)) {
            $patients = PatientService::search($actor, $search_q, $search_cls);
        }

        $selected_patient = null;
        $patient_appts = [];
        $patient_error = '';
        $emr_section = sanitize_key((string) ($query['section'] ?? 'history'));
        if (!in_array($emr_section, self::DOCTOR_EMR_SECTIONS, true)) {
            $emr_section = 'history';
        }
        $emr_bundle = null;
        $prescriptions = [];
        $labs = ['orders' => [], 'results' => []];
        $patient_follow_ups = [];
        $attachments = [];
        $consent_status = ['ok' => false, 'current' => []];
        $visit_comparison = null;
        $compare_left = isset($query['compare_left']) ? (int) $query['compare_left'] : 0;
        $compare_right = isset($query['compare_right']) ? (int) $query['compare_right'] : 0;
        $patient_conv_id = 0;
        $patient_messages = [];

        if ($tab === 'patient_view') {
            $pid = isset($query['patient_id']) ? (int) $query['patient_id'] : 0;
            $auth = PatientService::get_authorized($actor, $pid, AccessControl::INTENT_CLINICAL_READ);
            if (!empty($auth['ok'])) {
                $selected_patient = $auth['patient'];
                $patient_appts = AppointmentService::list_for_actor($actor, ['patient_id' => $pid]);
                $timeline = EmrService::get_patient_timeline($actor, $pid);
                if (!empty($timeline['ok'])) {
                    $emr_bundle = $timeline['bundle'];
                }
                $prescriptions = PrescriptionService::list_for_patient($actor, $pid);
                $labs = LabService::list_for_patient($actor, $pid);
                $patient_follow_ups = FollowUpService::list_for_patient($actor, $pid);
                $attachments = AttachmentService::list_for_patient($actor, $pid);
                $consent_status = ConsentService::get_for_patient($actor, $selected_patient);

                if ($compare_left > 0 && $compare_right > 0 && $compare_left !== $compare_right) {
                    $cmp = EmrService::compare_visits($actor, $pid, $compare_left, $compare_right);
                    if (!empty($cmp['ok'])) {
                        $visit_comparison = $cmp;
                    }
                }

                foreach ($conversations as $cv) {
                    if ((int) ($cv['patient_id'] ?? 0) === $pid) {
                        $patient_conv_id = (int) $cv['id'];
                        break;
                    }
                }
                if ($patient_conv_id > 0 && $emr_section === 'messages') {
                    $mres = MessagingService::get_messages($actor, $patient_conv_id);
                    if (!empty($mres['ok'])) {
                        $patient_messages = $mres['messages'] ?? [];
                    }
                }
            } else {
                $patient_error = (string) ($auth['error'] ?? 'Access denied to this patient record.');
            }
        }

        // Async Private Inbox (manual refresh only — zero polling/WebSockets)
        $active_conv = null;
        $active_conv_messages = [];
        $active_conv_attachments = [];
        $inbox_error = '';
        if ($tab === 'inbox') {
            $req_conv_id = isset($query['conv_id']) ? (int) $query['conv_id'] : 0;
            if ($req_conv_id > 0) {
                foreach ($conversations as $cv) {
                    if ((int) $cv['id'] === $req_conv_id) {
                        $active_conv = $cv;
                        break;
                    }
                }
                if ($active_conv) {
                    $mres = MessagingService::get_messages($actor, $req_conv_id);
                    if (!empty($mres['ok'])) {
                        $active_conv_messages = $mres['messages'] ?? [];
                        $active_conv_attachments = AttachmentService::list_for_patient($actor, (int) $active_conv['patient_id']);
                    } else {
                        $inbox_error = (string) ($mres['error'] ?? 'Access denied to this conversation.');
                    }
                } else {
                    $inbox_error = 'Conversation not found or outside your authorized scope.';
                }
            }
        }

        $sched_date = sanitize_text_field((string) ($query['date'] ?? $today));
        if (!Helpers::is_valid_date($sched_date)) {
            $sched_date = $today;
        }
        $day_schedule = ($tab === 'schedule') ? AppointmentService::list_for_actor($actor, ['from' => $sched_date, 'to' => $sched_date]) : [];

        return [
            'allowed'                 => true,
            'role'                    => 'doctor',
            'tab'                     => in_array($tab, self::DOCTOR_TABS, true) ? $tab : 'overview',
            'linked'                  => $scope['linked'],
            'doctor_id'               => $scope['doctor_id'],
            'branch_id'               => $scope['branch_id'],
            'today'                   => $today,
            'sched_date'              => $sched_date,
            'search_q'                => $search_q,
            'search_cls'              => $search_cls,
            'kpis'                    => [
                'today_appointments'    => count($today_appts),
                'pending_confirmations' => count(array_filter($all_appts, static fn(array $a): bool => (string) ($a['status'] ?? '') === 'pending')),
                'upcoming_appointments' => count($upcoming_appts),
                'due_follow_ups'        => count($due_follow_ups),
                'unread_notifications'  => $unread_count,
                'unread_messages'       => $unread_messages,
                'authorized_patients'   => count($patients),
            ],
            'today_appointments'      => $today_appts,
            'upcoming_appointments'   => $upcoming_appts,
            'day_schedule'            => $day_schedule,
            'patients'                => $patients,
            'selected_patient'        => $selected_patient,
            'patient_appointments'    => $patient_appts,
            'patient_error'           => $patient_error,
            'emr_section'             => $emr_section,
            'emr_bundle'              => $emr_bundle,
            'prescriptions'           => $prescriptions,
            'labs'                    => $labs,
            'patient_follow_ups'      => $patient_follow_ups,
            'attachments'             => $attachments,
            'storage_verified'        => StorageGuard::is_verified_private(),
            'storage_status'          => StorageGuard::status(),
            'consent_status'          => $consent_status,
            'visit_comparison'        => $visit_comparison,
            'compare_left'            => $compare_left,
            'compare_right'           => $compare_right,
            'patient_conv_id'         => $patient_conv_id,
            'patient_messages'        => $patient_messages,
            'conversations'           => $conversations,
            'active_conv'             => $active_conv,
            'active_conv_messages'    => $active_conv_messages,
            'active_conv_attachments' => $active_conv_attachments,
            'inbox_error'             => $inbox_error,
            'unread_messages'         => $unread_messages,
            'follow_ups'              => $follow_ups,
            'due_follow_ups'          => $due_follow_ups,
            'notifications'           => $notifications,
            'unread_notifications'    => $unread_count,
        ];
    }

    /**
     * Receptionist workspace context — STRICTLY basic operational & demographic data ONLY.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function receptionist_context(?\WP_User $actor, string $tab, array $query = []): array
    {
        if (Roles::user_clinic_role($actor) !== 'receptionist' || !$actor) {
            return ['allowed' => false];
        }

        $today = gmdate('Y-m-d');
        $selected_date = sanitize_text_field((string) ($query['date'] ?? $today));
        if (!Helpers::is_valid_date($selected_date)) {
            $selected_date = $today;
        }

        $day_appts = AppointmentService::list_for_actor($actor, ['from' => $selected_date, 'to' => $selected_date]);
        $all_upcoming = AppointmentService::list_for_actor($actor, ['from' => $today]);
        $waiting_list = array_values(array_filter($all_upcoming, static fn(array $a): bool => (int) ($a['is_waiting_list'] ?? 0) === 1 && (string) ($a['status'] ?? '') !== 'cancelled'));

        $search_q = sanitize_text_field((string) ($query['q'] ?? ''));
        $patients = ($tab === 'patients' || $tab === 'book') ? PatientService::search($actor, $search_q) : [];

        $dup_phone = sanitize_text_field((string) ($query['dup_phone'] ?? ''));
        $dup_email = sanitize_email((string) ($query['dup_email'] ?? ''));
        $dup_nat4 = sanitize_text_field((string) ($query['dup_nat4'] ?? ''));
        $duplicates = [];
        if ($tab === 'patients' && ($dup_phone !== '' || $dup_email !== '' || $dup_nat4 !== '')) {
            $duplicates = PatientService::check_duplicates($actor, $dup_phone, $dup_email, $dup_nat4);
        }

        $slots_payload = ['closed' => false, 'slots' => [], 'duration_minutes' => 30];
        $active_doctors = DoctorService::list_active();
        $active_branches = BranchService::list_active();
        if ($tab === 'book') {
            $doc_id = isset($query['doctor_id']) ? (int) $query['doctor_id'] : (isset($active_doctors[0]['id']) ? (int) $active_doctors[0]['id'] : null);
            $br_id = isset($query['branch_id']) ? (int) $query['branch_id'] : (isset($active_branches[0]['id']) ? (int) $active_branches[0]['id'] : null);
            $slots_payload = AppointmentService::available_slots($selected_date, $doc_id, $br_id);
        }

        $inquiries = ($tab === 'inquiries' || $tab === 'today') ? ReceptionService::list_inquiries($actor) : [];

        return [
            'allowed'          => true,
            'role'             => 'receptionist',
            'tab'              => in_array($tab, self::RECEPTIONIST_TABS, true) ? $tab : 'today',
            'today'            => $today,
            'selected_date'    => $selected_date,
            'search_q'         => $search_q,
            'dup_phone'        => $dup_phone,
            'dup_email'        => $dup_email,
            'dup_nat4'         => $dup_nat4,
            'duplicates'       => $duplicates,
            'day_appointments' => $day_appts,
            'waiting_list'     => $waiting_list,
            'patients'         => $patients,
            'doctors'          => $active_doctors,
            'branches'         => $active_branches,
            'slots'            => $slots_payload['slots'],
            'slots_closed'     => $slots_payload['closed'],
            'inquiries'        => $inquiries,
            'kpis'             => [
                'today_count'   => count($day_appts),
                'waiting_count' => count($waiting_list),
                'new_inquiries' => count(array_filter($inquiries, static fn(array $i): bool => (string) ($i['status'] ?? '') === 'new')),
            ],
        ];
    }

    /**
     * Super Admin workspace context — requires explicit `cms_super_admin` role.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function admin_context(?\WP_User $actor, string $tab, array $query = []): array
    {
        if (Roles::user_clinic_role($actor) !== 'super_admin' || !$actor) {
            return ['allowed' => false];
        }

        $wp_users = [];
        if (in_array($tab, ['users', 'doctors', 'overview'], true)) {
            $raw_users = get_users(['number' => 200, 'orderby' => 'ID', 'order' => 'ASC']);
            foreach ($raw_users as $u) {
                if ($u instanceof \WP_User) {
                    $wp_users[] = [
                        'id'           => (int) $u->ID,
                        'display_name' => (string) $u->display_name,
                        'email'        => (string) $u->user_email,
                        'wp_roles'     => implode(', ', (array) $u->roles),
                        'clinic_role'  => Roles::user_clinic_role($u),
                        'is_active'    => get_user_meta($u->ID, 'cms_account_active', true) !== '0',
                    ];
                }
            }
        }

        $doctors = DoctorService::list_active();
        $branches = BranchService::list_active();
        $settings = SettingsService::get_general();
        $inquiries = in_array($tab, ['inquiries', 'overview'], true) ? ReceptionService::list_inquiries($actor) : [];
        $audit_logs = in_array($tab, ['audit', 'overview'], true) ? AuditService::recent($actor, $tab === 'overview' ? 8 : 120) : [];

        $storage_dir = StorageGuard::ensure_directory();
        $storage_info = [
            'status'          => StorageGuard::status(),
            'verified'        => StorageGuard::is_verified_private(),
            'outside_webroot' => $storage_dir['outside_webroot'],
        ];
        $migration_status = Migrator::status();

        return [
            'allowed'          => true,
            'role'             => 'super_admin',
            'tab'              => in_array($tab, self::ADMIN_TABS, true) ? $tab : 'overview',
            'wp_users'         => $wp_users,
            'doctors'          => $doctors,
            'branches'         => $branches,
            'settings'         => $settings,
            'inquiries'        => $inquiries,
            'audit_logs'       => $audit_logs,
            'storage_info'     => $storage_info,
            'migration_status' => $migration_status,
            'kpis'             => [
                'users_count'     => count($wp_users),
                'doctors_count'   => count($doctors),
                'branches_count'  => count($branches),
                'new_inquiries'   => count(array_filter($inquiries, static fn(array $i): bool => (string) ($i['status'] ?? '') === 'new')),
            ],
        ];
    }

    /**
     * Phase 6 Patient Portal context — delegates strictly to PatientPortalService
     * which enforces 1:1 wp_user_id ownership, redaction, consent gates, and audit logging.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function patient_context(?\WP_User $actor, string $tab, array $query = []): array
    {
        return PatientPortalService::get_portal_context($actor, $tab, $query);
    }

    /**
     * Updates a WordPress user's explicit clinic role & active status (Super Admin only, audited).
     *
     * @return array{ok: bool, error?: string}
     */
    public static function admin_update_user_role(?\WP_User $actor, int $target_user_id, string $clinic_role, bool $is_active): array
    {
        if (Roles::user_clinic_role($actor) !== 'super_admin' || !$actor) {
            return ['ok' => false, 'error' => 'Only clinic super administrators can manage user roles.'];
        }
        if ($target_user_id <= 0 || !get_userdata($target_user_id)) {
            return ['ok' => false, 'error' => 'Target user not found.'];
        }
        // Prevent self-lockout from super_admin role
        if ($target_user_id === (int) $actor->ID && ($clinic_role !== 'super_admin' || !$is_active)) {
            return ['ok' => false, 'error' => 'You cannot remove your own Super Admin role or deactivate your own account.'];
        }

        if ($clinic_role === 'none') {
            $u = get_userdata($target_user_id);
            if ($u) {
                foreach (array_keys(Roles::definitions()) as $slug) {
                    $u->remove_role($slug);
                }
            }
        } elseif (!Roles::assign_clinic_role($target_user_id, $clinic_role)) {
            return ['ok' => false, 'error' => 'Invalid clinic role.'];
        }

        update_user_meta($target_user_id, 'cms_account_active', $is_active ? '1' : '0');

        AuditService::log($actor, 'UPDATE_USER_CLINIC_ROLE', 'user', (string) $target_user_id, [
            'clinic_role' => $clinic_role,
            'is_active'   => $is_active,
        ]);
        return ['ok' => true];
    }

    /**
     * Creates a new WordPress user with an explicit clinic role (Super Admin only, audited).
     *
     * @return array{ok: bool, error?: string, user_id?: int}
     */
    public static function admin_create_staff_user(?\WP_User $actor, string $username, string $email, string $display_name, string $clinic_role): array
    {
        if (Roles::user_clinic_role($actor) !== 'super_admin' || !$actor) {
            return ['ok' => false, 'error' => 'Only clinic super administrators can create staff accounts.'];
        }
        $clean_user = sanitize_user($username, true);
        $clean_email = sanitize_email($email);
        $clean_name = sanitize_text_field($display_name);

        if (strlen($clean_user) < 3 || !is_email($clean_email) || strlen($clean_name) < 2) {
            return ['ok' => false, 'error' => 'Please enter a valid username, email, and display name.'];
        }
        if (!in_array($clinic_role, ['super_admin', 'doctor', 'receptionist', 'patient'], true)) {
            return ['ok' => false, 'error' => 'Invalid clinic role selected.'];
        }
        if (username_exists($clean_user) || email_exists($clean_email)) {
            return ['ok' => false, 'error' => 'A user with that username or email already exists.'];
        }

        $temp_password = wp_generate_password(24, true, true);
        $user_id = wp_insert_user([
            'user_login'   => $clean_user,
            'user_email'   => $clean_email,
            'display_name' => $clean_name,
            'user_pass'    => $temp_password,
            'role'         => 'subscriber',
        ]);
        if (is_wp_error($user_id)) {
            return ['ok' => false, 'error' => $user_id->get_error_message()];
        }

        $u = get_userdata((int) $user_id);
        if ($u) {
            $u->remove_role('subscriber');
        }
        Roles::assign_clinic_role((int) $user_id, $clinic_role);
        update_user_meta((int) $user_id, 'cms_account_active', '1');

        AuditService::log($actor, 'CREATE_CLINIC_USER', 'user', (string) $user_id, [
            'clinic_role' => $clinic_role,
        ]);
        return ['ok' => true, 'user_id' => (int) $user_id];
    }

    /**
     * Updates branch details including working hours JSON safely.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string}
     */
    public static function admin_update_branch(?\WP_User $actor, int $branch_id, array $input): array
    {
        if (Roles::user_clinic_role($actor) !== 'super_admin' || !$actor) {
            return ['ok' => false, 'error' => 'Access denied.'];
        }
        $payload = [];
        foreach (['name_ar', 'name_en', 'address_ar', 'address_en', 'phone', 'whatsapp', 'maps_embed_placeholder'] as $field) {
            if (array_key_exists($field, $input)) {
                $payload[$field] = sanitize_text_field((string) $input[$field]);
            }
        }
        if (isset($input['working_hours']) && is_array($input['working_hours'])) {
            $days = ['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'];
            $clean_hours = [];
            foreach ($days as $day) {
                $entry = $input['working_hours'][$day] ?? [];
                $open = isset($entry['open']) && Helpers::is_valid_time((string) $entry['open']) ? (string) $entry['open'] : '16:00';
                $close = isset($entry['close']) && Helpers::is_valid_time((string) $entry['close']) ? (string) $entry['close'] : '21:00';
                $clean_hours[$day] = [
                    'open'   => $open,
                    'close'  => $close,
                    'closed' => !empty($entry['closed']),
                ];
            }
            $payload['working_hours'] = $clean_hours;
        }
        return BranchService::update($actor, $branch_id, $payload);
    }

    /**
     * Updates clinic & public website settings preserving structured service definitions.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string}
     */
    public static function admin_save_settings(?\WP_User $actor, array $input): array
    {
        if (Roles::user_clinic_role($actor) !== 'super_admin' || !$actor) {
            return ['ok' => false, 'error' => 'Access denied.'];
        }
        $current = SettingsService::get_general();
        $slot_duration = isset($input['slotDurationMinutes']) ? max(10, min(120, (int) $input['slotDurationMinutes'])) : (int) ($current['slotDurationMinutes'] ?? 30);

        $services = $current['services'] ?? [];
        if (isset($input['services']) && is_array($input['services'])) {
            $clean_services = [];
            foreach ($input['services'] as $svc) {
                if (!is_array($svc)) {
                    continue;
                }
                $title_ar = sanitize_text_field((string) ($svc['titleAr'] ?? ''));
                $title_en = sanitize_text_field((string) ($svc['titleEn'] ?? ''));
                if ($title_ar === '' && $title_en === '') {
                    continue;
                }
                $clean_services[] = [
                    'id'      => sanitize_title((string) ($svc['id'] ?? $title_en ?: 'service')),
                    'titleAr' => $title_ar,
                    'titleEn' => $title_en,
                    'descAr'  => sanitize_textarea_field((string) ($svc['descAr'] ?? '')),
                    'descEn'  => sanitize_textarea_field((string) ($svc['descEn'] ?? '')),
                ];
            }
            $services = $clean_services;
        }

        $next = array_merge($current, [
            'clinicNameAr'        => sanitize_text_field((string) ($input['clinicNameAr'] ?? ($current['clinicNameAr'] ?? ''))),
            'clinicNameEn'        => sanitize_text_field((string) ($input['clinicNameEn'] ?? ($current['clinicNameEn'] ?? ''))),
            'specialtyAr'         => sanitize_text_field((string) ($input['specialtyAr'] ?? ($current['specialtyAr'] ?? ''))),
            'specialtyEn'         => sanitize_text_field((string) ($input['specialtyEn'] ?? ($current['specialtyEn'] ?? ''))),
            'slotDurationMinutes' => $slot_duration,
            'emergencyNoticeAr'   => sanitize_textarea_field((string) ($input['emergencyNoticeAr'] ?? ($current['emergencyNoticeAr'] ?? ''))),
            'emergencyNoticeEn'   => sanitize_textarea_field((string) ($input['emergencyNoticeEn'] ?? ($current['emergencyNoticeEn'] ?? ''))),
            'services'            => $services,
        ]);

        return SettingsService::save_general($actor, $next);
    }

    /**
     * Scoped patient registration helper for authorized staff (doctor or receptionist).
     * Doctors are strictly auto-scoped to their own linked doctor_id / branch_id.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, patient_id?: int, patient_code?: string}
     */
    public static function staff_register_patient(?\WP_User $actor, array $input): array
    {
        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'doctor', 'receptionist'], true) || !$actor) {
            return ['ok' => false, 'error' => 'Access denied.'];
        }
        if ($role === 'doctor') {
            $scope = AccessControl::doctor_scope_for_user((int) $actor->ID);
            if (!$scope['linked']) {
                return ['ok' => false, 'error' => 'Your doctor account is not linked to an active physician profile yet.'];
            }
            $input['primary_doctor_id'] = $scope['doctor_id'];
            $input['branch_id'] = $scope['branch_id'];
        }
        $input['is_synthetic_demo'] = 1;
        return PatientService::create($actor, $input);
    }

    /**
     * Helper exposing Database stats strictly for Super Admin system diagnostics.
     *
     * @return array<string, int>
     */
    public static function system_table_counts(?\WP_User $actor): array
    {
        if (Roles::user_clinic_role($actor) !== 'super_admin') {
            return [];
        }
        global $wpdb;
        $tables = ['branches', 'doctors', 'patients', 'appointments', 'contact_inquiries', 'audit_logs'];
        $counts = [];
        foreach ($tables as $t) {
            $full = Database::table($t);
            $counts[$t] = Database::table_exists($full) ? (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$full}`") : 0;
        }
        return $counts;
    }
}
