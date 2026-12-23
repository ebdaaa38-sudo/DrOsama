<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$cms_data     = elgebaly_clinic_public_data();
$cms_settings = $cms_data['settings'] ?? [];
$cms_lang     = elgebaly_clinic_lang();
$cms_is_ar    = elgebaly_clinic_is_rtl();
$cms_active   = elgebaly_clinic_active_nav_slug();

$clinic_name = elgebaly_clinic_tr(
    (string) ($cms_settings['clinicNameAr'] ?? 'عيادة د. أسامة الجبالي'),
    (string) ($cms_settings['clinicNameEn'] ?? 'Dr. Osama El-Gebaly Clinic')
);

$nav_items = [
    ['slug' => 'home',     'label' => elgebaly_clinic_tr('الرئيسية', 'Home')],
    ['slug' => 'about',    'label' => elgebaly_clinic_tr('عن الطبيب', 'About')],
    ['slug' => 'services', 'label' => elgebaly_clinic_tr('الخدمات', 'Services')],
    ['slug' => 'contact',  'label' => elgebaly_clinic_tr('تواصل معنا', 'Contact')],
];

$switch_target = $cms_is_ar ? 'en' : 'ar';
$switch_url    = elgebaly_clinic_lang_switch_url($switch_target);
$switch_label  = $cms_is_ar ? 'English' : 'العربية';
$booking_url   = elgebaly_clinic_page_url('booking');
$portal_url    = elgebaly_clinic_page_url('portal');
$login_url     = is_user_logged_in() ? $portal_url : wp_login_url($portal_url);
?><!doctype html>
<html lang="<?php echo esc_attr(elgebaly_clinic_html_lang()); ?>" dir="<?php echo esc_attr(elgebaly_clinic_dir()); ?>">
<head>
    <meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?php wp_head(); ?>
</head>
<body <?php body_class('cms-lang-' . $cms_lang); ?>>
<?php wp_body_open(); ?>

<a class="cms-skip-link" href="#main-content">
    <?php echo esc_html(elgebaly_clinic_tr('تخطي إلى المحتوى الرئيسي', 'Skip to main content')); ?>
</a>

<header class="cms-header" role="banner">
    <div class="cms-container cms-header-inner">
        <a class="cms-brand" href="<?php echo esc_url(elgebaly_clinic_page_url('home')); ?>">
            <?php echo esc_html($clinic_name); ?>
        </a>

        <nav class="cms-nav-desktop" aria-label="<?php echo esc_attr(elgebaly_clinic_tr('التنقل الرئيسي', 'Primary Navigation')); ?>">
            <?php foreach ($nav_items as $item): ?>
                <a
                    class="cms-nav-link<?php echo $cms_active === $item['slug'] ? ' is-active' : ''; ?>"
                    href="<?php echo esc_url(elgebaly_clinic_page_url($item['slug'])); ?>"
                    <?php echo $cms_active === $item['slug'] ? 'aria-current="page"' : ''; ?>
                >
                    <?php echo esc_html($item['label']); ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="cms-header-actions">
            <a
                class="cms-lang-pill"
                href="<?php echo esc_url($switch_url); ?>"
                hreflang="<?php echo esc_attr($switch_target === 'ar' ? 'ar-EG' : 'en'); ?>"
                aria-label="<?php echo esc_attr(elgebaly_clinic_tr('Switch language to English', 'التبديل إلى اللغة العربية')); ?>"
            >
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"></circle>
                    <path d="M2 12h20"></path>
                    <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>
                </svg>
                <span><?php echo esc_html($switch_label); ?></span>
            </a>

            <a class="cms-btn cms-btn-primary cms-btn-sm cms-header-cta" href="<?php echo esc_url($booking_url); ?>">
                <?php echo esc_html(elgebaly_clinic_tr('احجز موعداً', 'Book Appointment')); ?>
            </a>

            <button
                type="button"
                class="cms-menu-toggle"
                data-cms-menu-toggle
                aria-expanded="false"
                aria-controls="cms-mobile-drawer"
                aria-label="<?php echo esc_attr(elgebaly_clinic_tr('فتح القائمة', 'Toggle Navigation Menu')); ?>"
            >
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </button>
        </div>
    </div>

    <div id="cms-mobile-drawer" class="cms-mobile-drawer" data-cms-mobile-drawer>
        <nav class="cms-mobile-nav-list" aria-label="<?php echo esc_attr(elgebaly_clinic_tr('قائمة الجوال', 'Mobile Navigation')); ?>">
            <?php foreach ($nav_items as $item): ?>
                <a
                    class="cms-mobile-link<?php echo $cms_active === $item['slug'] ? ' is-active' : ''; ?>"
                    href="<?php echo esc_url(elgebaly_clinic_page_url($item['slug'])); ?>"
                >
                    <?php echo esc_html($item['label']); ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <a class="cms-btn cms-btn-primary cms-btn-full" href="<?php echo esc_url($booking_url); ?>">
            <?php echo esc_html(elgebaly_clinic_tr('احجز موعداً', 'Book Appointment')); ?>
        </a>

        <div class="cms-mobile-footer">
            <a class="cms-lang-pill" href="<?php echo esc_url($switch_url); ?>" hreflang="<?php echo esc_attr($switch_target === 'ar' ? 'ar-EG' : 'en'); ?>">
                <?php echo esc_html($cms_is_ar ? 'English (LTR)' : 'العربية (RTL)'); ?>
            </a>
            <a class="cms-link-inline" href="<?php echo esc_url($login_url); ?>">
                <?php echo esc_html(is_user_logged_in() ? elgebaly_clinic_tr('دخول البوابة', 'Open Portal') : elgebaly_clinic_tr('تسجيل الدخول', 'Sign In')); ?>
            </a>
        </div>
    </div>
</header>

<main id="main-content" class="cms-site-main" role="main">
