<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$cms_data     = elgebaly_clinic_public_data();
$cms_settings = $cms_data['settings'] ?? [];
$cms_is_ar    = elgebaly_clinic_is_rtl();

$clinic_name = elgebaly_clinic_tr(
    (string) ($cms_settings['clinicNameAr'] ?? 'عيادة د. أسامة الجبالي'),
    (string) ($cms_settings['clinicNameEn'] ?? 'Dr. Osama El-Gebaly Clinic')
);
$specialty = elgebaly_clinic_tr(
    (string) ($cms_settings['specialtyAr'] ?? 'الباطنة العامة'),
    (string) ($cms_settings['specialtyEn'] ?? 'Internal Medicine')
);
$emergency_notice = elgebaly_clinic_tr(
    (string) ($cms_settings['emergencyNoticeAr'] ?? 'في الحالات الطارئة يرجى التوجه لأقرب مستشفى طوارئ فوراً.'),
    (string) ($cms_settings['emergencyNoticeEn'] ?? 'For medical emergencies, please go to the nearest emergency department immediately.')
);

$switch_target = $cms_is_ar ? 'en' : 'ar';
$switch_url    = elgebaly_clinic_lang_switch_url($switch_target);
$portal_url    = elgebaly_clinic_page_url('portal');
$login_url     = is_user_logged_in() ? $portal_url : wp_login_url($portal_url);
?>
</main>

<footer class="cms-footer" role="contentinfo">
    <div class="cms-container cms-footer-inner">
        <div class="cms-footer-group">
            <span class="cms-footer-brand"><?php echo esc_html($clinic_name); ?></span>
            <span aria-hidden="true">&middot;</span>
            <span><?php echo esc_html($specialty); ?></span>
            <span aria-hidden="true">&middot;</span>
            <span class="cms-font-data">&copy; <?php echo esc_html(gmdate('Y')); ?></span>
        </div>

        <div class="cms-footer-group">
            <a class="cms-link-inline" href="<?php echo esc_url($switch_url); ?>" hreflang="<?php echo esc_attr($switch_target === 'ar' ? 'ar-EG' : 'en'); ?>">
                <?php echo esc_html($cms_is_ar ? 'English (LTR)' : 'العربية (RTL)'); ?>
            </a>
            <a class="cms-footer-portal-link" href="<?php echo esc_url($login_url); ?>">
                <?php echo esc_html(is_user_logged_in() ? elgebaly_clinic_tr('الدخول إلى الحساب', 'Open Account') : elgebaly_clinic_tr('تسجيل دخول المرضى والطبيب', 'Sign In')); ?>
            </a>
        </div>
    </div>
    <div class="cms-container cms-footer-notice">
        <?php echo esc_html($emergency_notice); ?>
    </div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
