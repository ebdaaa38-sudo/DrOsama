<?php

declare(strict_types=1);

namespace ClinicCMS\PublicSite;

use ClinicCMS\Core\Helpers;
use ClinicCMS\Core\I18n;
use ClinicCMS\Modules\Appointments\AppointmentService;
use ClinicCMS\Modules\Branches\BranchService;
use ClinicCMS\Modules\Doctors\DoctorService;
use ClinicCMS\Modules\Reception\ReceptionService;
use ClinicCMS\Modules\Settings\SettingsService;
use ClinicCMS\Security\Auth;
use ClinicCMS\Security\Nonce;
use ClinicCMS\Security\RateLimiter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Public-facing WordPress site coordinator (Phase 3).
 *
 * Strictly exposes NON-CONFIDENTIAL clinic data only (settings, branch hours,
 * doctor placeholder profile, and open/closed appointment slot times).
 * Never exposes patient records, medical history, prescriptions, or PII.
 */
final class PublicSiteService
{
    public const TRANSIENT_TTL = 600; // 10 minutes

    public static function register_hooks(): void
    {
        add_action('init', [self::class, 'handle_language_switch'], 5);
        add_action('admin_post_cms_public_book', [self::class, 'handle_public_booking']);
        add_action('admin_post_nopriv_cms_public_book', [self::class, 'handle_public_booking']);
        add_action('admin_post_cms_public_contact', [self::class, 'handle_public_contact']);
        add_action('admin_post_nopriv_cms_public_contact', [self::class, 'handle_public_contact']);
    }

    /**
     * Persists ?lang=ar|en cookie/user_meta cleanly before headers are sent.
     */
    public static function handle_language_switch(): void
    {
        if (!isset($_GET['lang'])) {
            return;
        }
        $requested = strtolower(sanitize_text_field(wp_unslash((string) $_GET['lang'])));
        if (in_array($requested, ['ar', 'en'], true)) {
            I18n::persist_lang($requested);
        }
    }

    /**
     * Non-confidential clinic settings, branch, and doctor summary safe for public templates.
     *
     * @return array{
     *   settings: array<string, mixed>,
     *   branch: array<string, mixed>|null,
     *   doctor: array<string, mixed>|null,
     *   services: array<int, array<string, mixed>>
     * }
     */
    public static function get_public_clinic_data(): array
    {
        $settings = SettingsService::get_general();
        $branch_id = BranchService::primary_id();
        $branch = $branch_id ? BranchService::get($branch_id) : null;

        $doctors = DoctorService::list_active();
        $doctor = $doctors[0] ?? null;

        $services = [];
        if (isset($settings['services']) && is_array($settings['services'])) {
            foreach ($settings['services'] as $svc) {
                if (is_array($svc)) {
                    $services[] = $svc;
                }
            }
        }

        // Fallback to exact baseline services if settings table is empty
        if (empty($services)) {
            $services = [
                [
                    'id'      => 'general-internal',
                    'titleAr' => 'كشف الباطنة العامة',
                    'titleEn' => 'General Internal Medicine',
                    'descAr'  => 'تقييم وتشخيص حالات الباطنة العامة مع خطة متابعة واضحة.',
                    'descEn'  => 'Clinical evaluation and follow-up planning for general adult medicine.',
                ],
                [
                    'id'      => 'chronic-followup',
                    'titleAr' => 'متابعة الأمراض المزمنة',
                    'titleEn' => 'Chronic Condition Follow-Up',
                    'descAr'  => 'متابعة دورية لمرضى الضغط والسكر والغدة الدرقية وفق السجل الطبي.',
                    'descEn'  => 'Longitudinal monitoring for chronic internal medicine conditions.',
                ],
            ];
        }

        return [
            'settings' => $settings,
            'branch'   => $branch,
            'doctor'   => $doctor,
            'services' => $services,
        ];
    }

    /**
     * Resolves a safe public page URL by slug, falling back to home_url().
     */
    public static function page_url(string $slug): string
    {
        $slug = sanitize_title($slug);
        if ($slug === '' || $slug === 'home') {
            return home_url('/');
        }
        $page = get_page_by_path($slug, OBJECT, 'page');
        if ($page instanceof \WP_Post) {
            $permalink = get_permalink($page);
            if (is_string($permalink) && $permalink !== '') {
                return $permalink;
            }
        }
        return home_url('/' . $slug . '/');
    }

    /**
     * Builds a URL that toggles between Arabic (ar-EG) and English (en) while preserving current query args.
     */
    public static function language_switch_url(string $target_lang): string
    {
        $target = in_array($target_lang, ['ar', 'en'], true) ? $target_lang : 'ar';
        $current = self::current_request_url();
        $clean = remove_query_arg(['cms_bk', 'cms_bk_err', 'cms_ct', 'cms_ct_err', 'lang'], $current);
        return add_query_arg('lang', $target, $clean);
    }

    /**
     * Public appointment booking form handler (admin-post.php — works on InfinityFree without REST/AJAX).
     */
    public static function handle_public_booking(): void
    {
        $fallback = self::page_url('booking');
        $redirect = self::safe_redirect_target($fallback);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_safe_redirect($redirect);
            exit;
        }

        if (!Nonce::verify_request('public_booking')) {
            self::redirect_with_flash($redirect, 'cms_bk_err', [
                'ar' => 'انتهت صلاحية الجلسة. يرجى تحديث الصفحة والمحاولة مرة أخرى.',
                'en' => 'Your form session expired. Please refresh the page and try again.',
            ]);
        }

        // Silent honeypot check against automated bots
        $hp = isset($_POST['clinic_website']) ? trim((string) wp_unslash($_POST['clinic_website'])) : '';
        if ($hp !== '') {
            self::redirect_with_flash($redirect, 'cms_bk_err', [
                'ar' => 'تعذر معالجة الطلب.',
                'en' => 'Unable to process request.',
            ]);
        }

        $ip = Auth::client_ip();
        if (!RateLimiter::check('public_booking', 'ip:' . $ip, 10, 60)) {
            self::redirect_with_flash($redirect, 'cms_bk_err', [
                'ar' => 'تم إرسال عدد كبير من الطلبات. يرجى الانتظار دقيقة والمحاولة مرة أخرى.',
                'en' => 'Too many booking attempts. Please wait a minute before trying again.',
            ]);
        }

        $visit_type = isset($_POST['visit_type']) ? sanitize_text_field(wp_unslash((string) $_POST['visit_type'])) : 'consultation';
        if (!in_array($visit_type, AppointmentService::VISIT_TYPES, true)) {
            $visit_type = 'consultation';
        }

        $appointment_date = isset($_POST['appointment_date']) ? sanitize_text_field(wp_unslash((string) $_POST['appointment_date'])) : '';
        $start_time = isset($_POST['start_time']) ? sanitize_text_field(wp_unslash((string) $_POST['start_time'])) : '';

        if (!Helpers::is_valid_date($appointment_date) || $appointment_date < gmdate('Y-m-d')) {
            self::redirect_with_flash($redirect, 'cms_bk_err', [
                'ar' => 'يرجى اختيار تاريخ صحيح للموعد (اليوم أو تاريخ قادم).',
                'en' => 'Please choose a valid appointment date (today or later).',
            ]);
        }

        if (!Helpers::is_valid_time($start_time)) {
            self::redirect_with_flash($redirect, 'cms_bk_err', [
                'ar' => 'يرجى اختيار وقت مناسب من المواعيد المتاحة.',
                'en' => 'Please select an available time slot.',
            ]);
        }

        $doctor_id = isset($_POST['doctor_id']) && (int) $_POST['doctor_id'] > 0
            ? (int) $_POST['doctor_id']
            : (int) (DoctorService::primary_id() ?? 0);
        $branch_id = isset($_POST['branch_id']) && (int) $_POST['branch_id'] > 0
            ? (int) $_POST['branch_id']
            : (int) (BranchService::primary_id() ?? 0);
        $allow_waiting_list = !empty($_POST['allow_waiting_list']);

        if ($doctor_id <= 0 || $branch_id <= 0) {
            self::redirect_with_flash($redirect, 'cms_bk_err', [
                'ar' => 'الطبيب أو الفرع المحدد غير متاح حالياً.',
                'en' => 'The selected doctor or branch is not currently available.',
            ]);
        }

        // SEC-P7-04: Validate branch, doctor assignment, working hours, closed days & slot interval server-side.
        $schedule_check = AppointmentService::validate_slot_against_schedule($appointment_date, $start_time, $doctor_id, $branch_id, true);
        if (empty($schedule_check['ok'])) {
            self::redirect_with_flash($redirect, 'cms_bk_err', [
                'ar' => 'الموعد المختار خارج ساعات العمل أو غير متاح للطبيب/الفرع المحدد.',
                'en' => (string) ($schedule_check['error'] ?? 'Selected time slot is invalid for the chosen doctor and branch.'),
            ]);
        }

        $slots_info = AppointmentService::available_slots($appointment_date, $doctor_id, $branch_id);
        if (!empty($slots_info['closed'])) {
            self::redirect_with_flash($redirect, 'cms_bk_err', [
                'ar' => 'العيادة مغلقة في اليوم المختار. يرجى اختيار يوم عمل آخر.',
                'en' => 'The clinic is closed on the selected date. Please pick another day.',
            ]);
        }

        $slot_match = null;
        foreach ($slots_info['slots'] as $slot) {
            if (($slot['start_time'] ?? '') === $start_time) {
                $slot_match = $slot;
                break;
            }
        }
        if ($slot_match === null) {
            self::redirect_with_flash($redirect, 'cms_bk_err', [
                'ar' => 'الوقت المختار لا يتطابق مع فترات المواعيد المعتمدة.',
                'en' => 'The selected time does not match configured clinic appointment intervals.',
            ]);
        }
        if (empty($slot_match['available']) && !$allow_waiting_list) {
            self::redirect_with_flash($redirect, 'cms_bk_err', [
                'ar' => 'هذا الموعد محجوز بالفعل. يرجى اختيار وقت آخر أو تفعيل قائمة الانتظار.',
                'en' => 'Selected time slot is already booked. Please choose another time or join the waiting list.',
            ]);
        }

        $input = [
            'patient_name'       => isset($_POST['patient_name']) ? sanitize_text_field(wp_unslash((string) $_POST['patient_name'])) : '',
            'patient_phone'      => isset($_POST['patient_phone']) ? sanitize_text_field(wp_unslash((string) $_POST['patient_phone'])) : '',
            'patient_email'      => isset($_POST['patient_email']) ? sanitize_email(wp_unslash((string) $_POST['patient_email'])) : '',
            'appointment_date'   => $appointment_date,
            'start_time'         => $start_time,
            'visit_type'         => $visit_type,
            'reason'             => isset($_POST['reason']) ? sanitize_textarea_field(wp_unslash((string) $_POST['reason'])) : '',
            'doctor_id'          => $doctor_id,
            'branch_id'          => $branch_id,
            'allow_waiting_list' => $allow_waiting_list,
        ];

        $result = AppointmentService::book(Auth::current_actor(), $input, true);

        if (empty($result['ok'])) {
            $err_msg = (string) ($result['error'] ?? 'Unable to complete booking request.');
            $ar_msg = !empty($result['conflict'])
                ? 'هذا الموعد محجوز بالفعل. يرجى اختيار وقت آخر أو تفعيل قائمة الانتظار.'
                : 'تعذر إتمام طلب الحجز. يرجى التأكد من صحة البيانات المدخلة.';
            self::redirect_with_flash($redirect, 'cms_bk_err', [
                'ar' => $ar_msg,
                'en' => $err_msg,
            ]);
        }

        // Store ONLY non-sensitive booking confirmation summary under an opaque token
        $token = bin2hex(random_bytes(16));
        set_transient('cms_bk_ok_' . $token, [
            'booking_code'     => (string) ($result['booking_code'] ?? ''),
            'appointment_date' => $appointment_date,
            'start_time'       => $start_time,
            'is_waiting_list'  => !empty($result['is_waiting_list']),
        ], self::TRANSIENT_TTL);

        $target = remove_query_arg(['cms_bk', 'cms_bk_err'], $redirect);
        wp_safe_redirect(add_query_arg('cms_bk', $token, $target));
        exit;
    }

    /**
     * Public contact inquiry form handler (delegates strictly to ReceptionService::submit_inquiry()).
     */
    public static function handle_public_contact(): void
    {
        $fallback = self::page_url('contact');
        $redirect = self::safe_redirect_target($fallback);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_safe_redirect($redirect);
            exit;
        }

        if (!Nonce::verify_request('public_contact')) {
            self::redirect_with_flash($redirect, 'cms_ct_err', [
                'ar' => 'انتهت صلاحية الجلسة. يرجى تحديث الصفحة والمحاولة مرة أخرى.',
                'en' => 'Your form session expired. Please refresh the page and try again.',
            ]);
        }

        // Silent honeypot
        $hp = isset($_POST['clinic_website']) ? trim((string) wp_unslash($_POST['clinic_website'])) : '';
        if ($hp !== '') {
            self::redirect_with_flash($redirect, 'cms_ct_err', [
                'ar' => 'تعذر إرسال الرسالة.',
                'en' => 'Unable to submit inquiry.',
            ]);
        }

        $input = [
            'full_name' => isset($_POST['full_name']) ? sanitize_text_field(wp_unslash((string) $_POST['full_name'])) : '',
            'phone'     => isset($_POST['phone']) ? sanitize_text_field(wp_unslash((string) $_POST['phone'])) : '',
            'email'     => isset($_POST['email']) ? sanitize_email(wp_unslash((string) $_POST['email'])) : '',
            'message'   => isset($_POST['message']) ? sanitize_textarea_field(wp_unslash((string) $_POST['message'])) : '',
        ];

        $result = ReceptionService::submit_inquiry($input);
        if (empty($result['ok'])) {
            self::redirect_with_flash($redirect, 'cms_ct_err', [
                'ar' => 'تعذر إرسال الاستفسار. يرجى استكمال الاسم ورقم الهاتف ونص الرسالة بشكل صحيح.',
                'en' => (string) ($result['error'] ?? 'Please complete all required fields properly.'),
            ]);
        }

        $target = remove_query_arg(['cms_ct', 'cms_ct_err'], $redirect);
        wp_safe_redirect(add_query_arg('cms_ct', 'sent', $target));
        exit;
    }

    /**
     * Reads and immediately deletes a one-time opaque flash payload (never leaks across users).
     *
     * @return array<string, mixed>|null
     */
    public static function consume_flash(string $query_param, string $transient_prefix): ?array
    {
        if (!isset($_GET[$query_param])) {
            return null;
        }
        $token = sanitize_text_field(wp_unslash((string) $_GET[$query_param]));
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $key = $transient_prefix . $token;
        $payload = get_transient($key);
        if (!is_array($payload)) {
            return null;
        }
        delete_transient($key);
        return $payload;
    }

    /**
     * Idempotently creates the 5 public WordPress pages with plugin shortcodes if absent.
     */
    public static function ensure_public_pages(): void
    {
        $pages = [
            'home' => [
                'title'   => 'الرئيسية / Home',
                'content' => "[clinic_hero]\n[clinic_doctor_intro]\n[clinic_services mode=\"compact\"]",
            ],
            'about' => [
                'title'    => 'عن الطبيب / About the Doctor',
                'content'  => '[clinic_doctor_intro mode="full"]',
                'template' => 'page-about.php',
            ],
            'services' => [
                'title'    => 'الخدمات الطبية / Medical Services',
                'content'  => '[clinic_services mode="full"]',
                'template' => 'page-services.php',
            ],
            'booking' => [
                'title'    => 'حجز موعد / Online Appointment Booking',
                'content'  => '[clinic_booking_form]',
                'template' => 'page-booking.php',
            ],
            'contact' => [
                'title'    => 'تواصل معنا / Contact Us',
                'content'  => '[clinic_contact]',
                'template' => 'page-contact.php',
            ],
        ];

        $home_id = 0;
        foreach ($pages as $slug => $meta) {
            $existing = get_page_by_path($slug, OBJECT, 'page');
            if ($existing instanceof \WP_Post) {
                if ($slug === 'home') {
                    $home_id = (int) $existing->ID;
                }
                continue;
            }
            $id = wp_insert_post([
                'post_title'   => $meta['title'],
                'post_name'    => $slug,
                'post_content' => $meta['content'],
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ]);
            if (!is_wp_error($id) && $id > 0) {
                if (!empty($meta['template'])) {
                    update_post_meta((int) $id, '_wp_page_template', $meta['template']);
                }
                if ($slug === 'home') {
                    $home_id = (int) $id;
                }
            }
        }

        if ($home_id > 0 && (string) get_option('show_on_front', '') !== 'page') {
            update_option('show_on_front', 'page');
            update_option('page_on_front', $home_id);
        }
    }

    /**
     * Formats working hours array into a clean bilingual single-line summary.
     *
     * @param array<string, mixed>|null $branch
     */
    public static function format_working_hours(?array $branch, string $lang): string
    {
        $default = I18n::tr(
            'السبت – الخميس: 4:00 م – 9:00 م · الجمعة: إجازة',
            'Sat – Thu: 4:00 PM – 9:00 PM · Friday: Closed',
            $lang
        );
        if (!$branch || empty($branch['working_hours']) || !is_array($branch['working_hours'])) {
            return $default;
        }
        $friday = $branch['working_hours']['friday'] ?? null;
        $sat = $branch['working_hours']['saturday'] ?? null;
        if (!is_array($sat) || empty($sat['open']) || empty($sat['close'])) {
            return $default;
        }
        $fri_closed = is_array($friday) && !empty($friday['closed']);
        $open_fmt = esc_html((string) $sat['open']);
        $close_fmt = esc_html((string) $sat['close']);
        if ($lang === 'ar') {
            return $fri_closed
                ? sprintf('السبت – الخميس: %s – %s · الجمعة: إجازة', $open_fmt, $close_fmt)
                : sprintf('يومياً: %s – %s', $open_fmt, $close_fmt);
        }
        return $fri_closed
            ? sprintf('Sat – Thu: %s – %s · Friday: Closed', $open_fmt, $close_fmt)
            : sprintf('Daily: %s – %s', $open_fmt, $close_fmt);
    }

    private static function current_request_url(): string
    {
        $req_uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '/';
        if (!str_starts_with($req_uri, '/')) {
            $req_uri = '/';
        }
        return home_url($req_uri);
    }

    private static function safe_redirect_target(string $fallback): string
    {
        $candidate = isset($_POST['redirect_to']) ? esc_url_raw(wp_unslash((string) $_POST['redirect_to'])) : '';
        if ($candidate !== '') {
            $validated = wp_validate_redirect($candidate, $fallback);
            if ($validated !== '') {
                return remove_query_arg(['cms_bk', 'cms_bk_err', 'cms_ct', 'cms_ct_err'], $validated);
            }
        }
        return $fallback;
    }

    /**
     * @param array{ar: string, en: string} $messages
     */
    private static function redirect_with_flash(string $redirect, string $param, array $messages): void
    {
        $token = bin2hex(random_bytes(16));
        set_transient('cms_err_' . $token, $messages, self::TRANSIENT_TTL);
        $target = remove_query_arg(['cms_bk', 'cms_bk_err', 'cms_ct', 'cms_ct_err'], $redirect);
        wp_safe_redirect(add_query_arg($param, $token, $target));
        exit;
    }
}
