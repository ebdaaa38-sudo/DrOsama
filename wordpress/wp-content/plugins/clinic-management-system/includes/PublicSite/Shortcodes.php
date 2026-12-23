<?php

declare(strict_types=1);

namespace ClinicCMS\PublicSite;

use ClinicCMS\Core\Helpers;
use ClinicCMS\Core\I18n;
use ClinicCMS\Modules\Appointments\AppointmentService;
use ClinicCMS\Security\Nonce;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers public presentation shortcodes inside the plugin so switching themes
 * never breaks clinic booking, contact, doctor bio, or services functionality.
 *
 * If the active theme provides `template-parts/shortcodes/{name}.php`, that template
 * is rendered for visual customization; otherwise portable fallback HTML is output.
 */
final class Shortcodes
{
    public static function register(): void
    {
        add_shortcode('clinic_hero', [self::class, 'render_hero']);
        add_shortcode('clinic_doctor_intro', [self::class, 'render_doctor_intro']);
        add_shortcode('clinic_services', [self::class, 'render_services']);
        add_shortcode('clinic_booking_form', [self::class, 'render_booking_form']);
        add_shortcode('clinic_contact', [self::class, 'render_contact']);
        add_shortcode('clinic_language_switcher', [self::class, 'render_language_switcher']);
    }

    /**
     * @param array<string, mixed>|string $atts
     */
    public static function render_hero($atts = []): string
    {
        $lang = I18n::current_lang();
        $data = PublicSiteService::get_public_clinic_data();
        $ctx = [
            'lang'        => $lang,
            'is_ar'       => $lang === 'ar',
            'settings'    => $data['settings'],
            'branch'      => $data['branch'],
            'doctor'      => $data['doctor'],
            'booking_url' => PublicSiteService::page_url('booking'),
            'login_url'   => is_user_logged_in() ? PublicSiteService::page_url('portal') : wp_login_url(PublicSiteService::page_url('portal')),
            'is_logged_in'=> is_user_logged_in(),
        ];

        return self::render_view('hero', $ctx, static function () use ($ctx): string {
            $l = $ctx['lang'];
            ob_start();
            ?>
            <section class="cms-fallback-hero">
                <h1><?php echo esc_html(I18n::tr('رعاية طبية متكاملة في الباطنة العامة ومتابعة الأمراض المزمنة', 'Comprehensive Internal Medicine & Chronic Disease Care', $l)); ?></h1>
                <p><?php echo esc_html(I18n::tr('في عيادة د. أسامة الجبالي، يمتد الاهتمام بكل مريض من حجز الموعد والفحص الطبي وحتى متابعة السجل الطبي.', 'At Dr. Osama El-Gebaly Clinic, care spans scheduling, clinical evaluation, and structured follow-up.', $l)); ?></p>
                <p><a href="<?php echo esc_url($ctx['booking_url']); ?>"><?php echo esc_html(I18n::tr('احجز موعد الكشف', 'Schedule Consultation', $l)); ?></a></p>
            </section>
            <?php
            return (string) ob_get_clean();
        });
    }

    /**
     * @param array<string, mixed>|string $atts
     */
    public static function render_doctor_intro($atts = []): string
    {
        $parsed = shortcode_atts(['mode' => 'compact'], is_array($atts) ? $atts : [], 'clinic_doctor_intro');
        $mode = $parsed['mode'] === 'full' ? 'full' : 'compact';
        $lang = I18n::current_lang();
        $data = PublicSiteService::get_public_clinic_data();
        $ctx = [
            'lang'      => $lang,
            'is_ar'     => $lang === 'ar',
            'mode'      => $mode,
            'doctor'    => $data['doctor'],
            'about_url' => PublicSiteService::page_url('about'),
        ];

        return self::render_view('doctor-intro', $ctx, static function () use ($ctx): string {
            $l = $ctx['lang'];
            $d = $ctx['doctor'];
            $name = I18n::tr((string) ($d['full_name_ar'] ?? 'د. أسامة الجبالي'), (string) ($d['full_name_en'] ?? 'Dr. Osama El-Gebaly'), $l);
            $bio = I18n::tr((string) ($d['bio_ar'] ?? ''), (string) ($d['bio_en'] ?? ''), $l);
            ob_start();
            ?>
            <section class="cms-fallback-doctor">
                <h2><?php echo esc_html($name); ?></h2>
                <p><?php echo esc_html($bio); ?></p>
            </section>
            <?php
            return (string) ob_get_clean();
        });
    }

    /**
     * @param array<string, mixed>|string $atts
     */
    public static function render_services($atts = []): string
    {
        $parsed = shortcode_atts(['mode' => 'full'], is_array($atts) ? $atts : [], 'clinic_services');
        $mode = $parsed['mode'] === 'compact' ? 'compact' : 'full';
        $lang = I18n::current_lang();
        $data = PublicSiteService::get_public_clinic_data();
        $ctx = [
            'lang'         => $lang,
            'is_ar'        => $lang === 'ar',
            'mode'         => $mode,
            'services'     => $data['services'],
            'doctor'       => $data['doctor'],
            'services_url' => PublicSiteService::page_url('services'),
            'booking_url'  => PublicSiteService::page_url('booking'),
        ];

        return self::render_view('services', $ctx, static function () use ($ctx): string {
            $l = $ctx['lang'];
            ob_start();
            ?>
            <section class="cms-fallback-services">
                <h2><?php echo esc_html(I18n::tr('خدمات الباطنة العامة بالعيادة', 'Internal Medicine Services', $l)); ?></h2>
                <ul>
                    <?php foreach ($ctx['services'] as $svc): ?>
                        <li>
                            <strong><?php echo esc_html(I18n::tr((string) ($svc['titleAr'] ?? ''), (string) ($svc['titleEn'] ?? ''), $l)); ?></strong>
                            <p><?php echo esc_html(I18n::tr((string) ($svc['descAr'] ?? ''), (string) ($svc['descEn'] ?? ''), $l)); ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php
            return (string) ob_get_clean();
        });
    }

    /**
     * @param array<string, mixed>|string $atts
     */
    public static function render_booking_form($atts = []): string
    {
        $lang = I18n::current_lang();
        $data = PublicSiteService::get_public_clinic_data();
        $doctor = $data['doctor'];
        $branch = $data['branch'];

        $today = gmdate('Y-m-d');
        $requested_date = isset($_GET['booking_date']) ? sanitize_text_field(wp_unslash((string) $_GET['booking_date'])) : $today;
        $selected_date = (Helpers::is_valid_date($requested_date) && $requested_date >= $today) ? $requested_date : $today;
        $allow_waitlist = !empty($_GET['waitlist']);

        $doctor_id = isset($doctor['id']) ? (int) $doctor['id'] : null;
        $branch_id = isset($branch['id']) ? (int) $branch['id'] : null;
        $slots_payload = AppointmentService::available_slots($selected_date, $doctor_id, $branch_id);

        $confirmation = PublicSiteService::consume_flash('cms_bk', 'cms_bk_ok_');
        $error_flash = PublicSiteService::consume_flash('cms_bk_err', 'cms_err_');
        $error_text = $error_flash ? I18n::tr((string) ($error_flash['ar'] ?? ''), (string) ($error_flash['en'] ?? ''), $lang) : '';

        $ctx = [
            'lang'            => $lang,
            'is_ar'           => $lang === 'ar',
            'today'           => $today,
            'selected_date'   => $selected_date,
            'allow_waitlist'  => $allow_waitlist,
            'doctor_id'       => $doctor_id,
            'branch_id'       => $branch_id,
            'slots'           => $slots_payload['slots'],
            'slots_closed'    => $slots_payload['closed'],
            'duration'        => $slots_payload['duration_minutes'],
            'confirmation'    => $confirmation,
            'error_text'      => $error_text,
            'action_url'      => admin_url('admin-post.php'),
            'page_url'        => PublicSiteService::page_url('booking'),
            'nonce_html'      => self::capture_nonce('public_booking'),
        ];

        return self::render_view('booking-form', $ctx, static function () use ($ctx): string {
            $l = $ctx['lang'];
            ob_start();
            ?>
            <section class="cms-fallback-booking">
                <h2><?php echo esc_html(I18n::tr('احجز موعدك بالعيادة', 'Book Your Appointment', $l)); ?></h2>
                <?php if ($ctx['confirmation']): ?>
                    <p><strong><?php echo esc_html((string) ($ctx['confirmation']['booking_code'] ?? '')); ?></strong></p>
                <?php endif; ?>
                <?php if ($ctx['error_text'] !== ''): ?>
                    <p><?php echo esc_html($ctx['error_text']); ?></p>
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url($ctx['action_url']); ?>">
                    <input type="hidden" name="action" value="cms_public_book" />
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url($ctx['page_url']); ?>" />
                    <input type="hidden" name="appointment_date" value="<?php echo esc_attr($ctx['selected_date']); ?>" />
                    <?php echo $ctx['nonce_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <label><?php echo esc_html(I18n::tr('الاسم الكامل', 'Full Name', $l)); ?> <input type="text" name="patient_name" required /></label>
                    <label><?php echo esc_html(I18n::tr('رقم الهاتف', 'Phone', $l)); ?> <input type="tel" name="patient_phone" required /></label>
                    <select name="start_time" required>
                        <?php foreach ($ctx['slots'] as $slot): ?>
                            <?php if (!empty($slot['available'])): ?>
                                <option value="<?php echo esc_attr((string) $slot['start_time']); ?>"><?php echo esc_html((string) $slot['start_time']); ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit"><?php echo esc_html(I18n::tr('تأكيد طلب الحجز', 'Submit Booking Request', $l)); ?></button>
                </form>
            </section>
            <?php
            return (string) ob_get_clean();
        });
    }

    /**
     * @param array<string, mixed>|string $atts
     */
    public static function render_contact($atts = []): string
    {
        $lang = I18n::current_lang();
        $data = PublicSiteService::get_public_clinic_data();
        $sent = isset($_GET['cms_ct']) && sanitize_text_field(wp_unslash((string) $_GET['cms_ct'])) === 'sent';
        $error_flash = PublicSiteService::consume_flash('cms_ct_err', 'cms_err_');
        $error_text = $error_flash ? I18n::tr((string) ($error_flash['ar'] ?? ''), (string) ($error_flash['en'] ?? ''), $lang) : '';

        $ctx = [
            'lang'          => $lang,
            'is_ar'         => $lang === 'ar',
            'settings'      => $data['settings'],
            'branch'        => $data['branch'],
            'working_hours' => PublicSiteService::format_working_hours($data['branch'], $lang),
            'sent'          => $sent,
            'error_text'    => $error_text,
            'action_url'    => admin_url('admin-post.php'),
            'page_url'      => PublicSiteService::page_url('contact'),
            'nonce_html'    => self::capture_nonce('public_contact'),
        ];

        return self::render_view('contact', $ctx, static function () use ($ctx): string {
            $l = $ctx['lang'];
            ob_start();
            ?>
            <section class="cms-fallback-contact">
                <h2><?php echo esc_html(I18n::tr('أرسل استفساراً للعيادة', 'Send an Inquiry', $l)); ?></h2>
                <form method="post" action="<?php echo esc_url($ctx['action_url']); ?>">
                    <input type="hidden" name="action" value="cms_public_contact" />
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url($ctx['page_url']); ?>" />
                    <?php echo $ctx['nonce_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <input type="text" name="full_name" required placeholder="<?php echo esc_attr(I18n::tr('الاسم', 'Full Name', $l)); ?>" />
                    <input type="tel" name="phone" required placeholder="<?php echo esc_attr(I18n::tr('رقم الهاتف', 'Phone', $l)); ?>" />
                    <textarea name="message" required></textarea>
                    <button type="submit"><?php echo esc_html(I18n::tr('إرسال الرسالة', 'Send Message', $l)); ?></button>
                </form>
            </section>
            <?php
            return (string) ob_get_clean();
        });
    }

    /**
     * @param array<string, mixed>|string $atts
     */
    public static function render_language_switcher($atts = []): string
    {
        $lang = I18n::current_lang();
        $target = $lang === 'ar' ? 'en' : 'ar';
        $ctx = [
            'lang'       => $lang,
            'is_ar'      => $lang === 'ar',
            'target'     => $target,
            'switch_url' => PublicSiteService::language_switch_url($target),
            'label'      => $lang === 'ar' ? 'English' : 'العربية',
        ];

        return self::render_view('language-switcher', $ctx, static function () use ($ctx): string {
            return sprintf(
                '<a href="%s" hreflang="%s">%s</a>',
                esc_url($ctx['switch_url']),
                esc_attr($ctx['target'] === 'ar' ? 'ar-EG' : 'en'),
                esc_html($ctx['label'])
            );
        });
    }

    /**
     * Allows the active theme to supply presentation-only overrides without duplicating logic.
     *
     * @param array<string, mixed> $ctx
     * @param callable(): string   $fallback
     */
    private static function render_view(string $template_name, array $ctx, callable $fallback): string
    {
        $safe = preg_replace('/[^a-z0-9\-]/', '', strtolower($template_name)) ?? '';
        $theme_file = $safe !== '' ? locate_template('template-parts/shortcodes/' . $safe . '.php', false, false) : '';
        if (is_string($theme_file) && $theme_file !== '' && is_file($theme_file)) {
            ob_start();
            $cms_ctx = $ctx;
            include $theme_file;
            return (string) ob_get_clean();
        }
        return $fallback();
    }

    private static function capture_nonce(string $scope): string
    {
        ob_start();
        Nonce::field($scope);
        return (string) ob_get_clean();
    }
}
