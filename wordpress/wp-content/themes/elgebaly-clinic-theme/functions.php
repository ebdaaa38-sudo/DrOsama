<?php

declare(strict_types=1);

/**
 * Dr. Osama El-Gebaly Clinic Theme — Presentation-only WordPress functions.
 *
 * All clinical, booking, patient, authentication, and authorization logic
 * stays strictly inside the `clinic-management-system` plugin.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ELGEBALY_THEME_VERSION', '1.0.0');

function elgebaly_clinic_setup(): void
{
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('custom-logo', [
        'height'      => 60,
        'width'       => 220,
        'flex-height' => true,
        'flex-width'  => true,
    ]);
    add_theme_support('html5', [
        'search-form',
        'comment-form',
        'comment-list',
        'gallery',
        'caption',
        'style',
        'script',
    ]);

    register_nav_menus([
        'primary' => __('Primary Clinic Navigation', 'elgebaly-clinic-theme'),
        'footer'  => __('Footer Clinic Navigation', 'elgebaly-clinic-theme'),
    ]);
}
add_action('after_setup_theme', 'elgebaly_clinic_setup');

function elgebaly_clinic_enqueue_assets(): void
{
    wp_enqueue_style(
        'elgebaly-clinic-main',
        get_template_directory_uri() . '/assets/css/clinic-theme.css',
        [],
        ELGEBALY_THEME_VERSION
    );

    // Optional external Google Fonts (disabled by default to avoid unnecessary CDN dependencies).
    // Hosts may enable via: add_filter('cms_clinic_load_google_fonts', '__return_true');
    if (apply_filters('cms_clinic_load_google_fonts', false)) {
        wp_enqueue_style(
            'elgebaly-clinic-fonts',
            'https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500;600&family=Inter:wght@400;500;600;700&display=swap',
            [],
            null
        );
    }

    if (is_page('portal') || is_page_template('page-portal.php')) {
        wp_enqueue_style(
            'elgebaly-clinic-dashboard',
            get_template_directory_uri() . '/assets/css/dashboard.css',
            ['elgebaly-clinic-main'],
            ELGEBALY_THEME_VERSION
        );
    }

    wp_enqueue_script(
        'elgebaly-clinic-js',
        get_template_directory_uri() . '/assets/js/theme.js',
        [],
        ELGEBALY_THEME_VERSION,
        true
    );
}
add_action('wp_enqueue_scripts', 'elgebaly_clinic_enqueue_assets');

/**
 * Ensures default public pages exist when switching to this theme if plugin is active.
 */
function elgebaly_clinic_after_switch_theme(): void
{
    if (class_exists('\ClinicCMS\PublicSite\PublicSiteService')) {
        \ClinicCMS\PublicSite\PublicSiteService::ensure_public_pages();
    }
    if (class_exists('\ClinicCMS\Dashboards\DashboardController')) {
        \ClinicCMS\Dashboards\DashboardController::ensure_portal_page();
    }
}
add_action('after_switch_theme', 'elgebaly_clinic_after_switch_theme');

function elgebaly_clinic_plugin_active(): bool
{
    return class_exists('\ClinicCMS\Core\I18n') && class_exists('\ClinicCMS\PublicSite\PublicSiteService');
}

function elgebaly_clinic_lang(): string
{
    if (elgebaly_clinic_plugin_active()) {
        return \ClinicCMS\Core\I18n::current_lang();
    }
    if (isset($_GET['lang'])) {
        $req = strtolower(sanitize_text_field(wp_unslash((string) $_GET['lang'])));
        if (in_array($req, ['ar', 'en'], true)) {
            return $req;
        }
    }
    if (isset($_COOKIE['cms_clinic_lang'])) {
        $cookie = strtolower(sanitize_text_field(wp_unslash((string) $_COOKIE['cms_clinic_lang'])));
        if (in_array($cookie, ['ar', 'en'], true)) {
            return $cookie;
        }
    }
    return 'ar';
}

function elgebaly_clinic_is_rtl(): bool
{
    return elgebaly_clinic_lang() === 'ar';
}

function elgebaly_clinic_html_lang(): string
{
    return elgebaly_clinic_is_rtl() ? 'ar-EG' : 'en';
}

function elgebaly_clinic_dir(): string
{
    return elgebaly_clinic_is_rtl() ? 'rtl' : 'ltr';
}

function elgebaly_clinic_tr(string $ar_eg, string $en): string
{
    return elgebaly_clinic_is_rtl() ? $ar_eg : $en;
}

function elgebaly_clinic_page_url(string $slug): string
{
    if (elgebaly_clinic_plugin_active()) {
        return \ClinicCMS\PublicSite\PublicSiteService::page_url($slug);
    }
    if ($slug === '' || $slug === 'home') {
        return home_url('/');
    }
    return home_url('/' . sanitize_title($slug) . '/');
}

function elgebaly_clinic_lang_switch_url(string $target_lang): string
{
    if (elgebaly_clinic_plugin_active()) {
        return \ClinicCMS\PublicSite\PublicSiteService::language_switch_url($target_lang);
    }
    $target = in_array($target_lang, ['ar', 'en'], true) ? $target_lang : 'ar';
    $req = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '/';
    if (!str_starts_with($req, '/')) {
        $req = '/';
    }
    return add_query_arg('lang', $target, remove_query_arg('lang', home_url($req)));
}

function elgebaly_clinic_image_url(string $filename): string
{
    $allowed = [
        'hero-clinic-interior.jpg',
        'diagnostic-tools.jpg',
        'consultation-room.jpg',
        'clinic-exterior.jpg',
    ];
    if (!in_array($filename, $allowed, true)) {
        return '';
    }
    return get_template_directory_uri() . '/assets/images/' . $filename;
}

function elgebaly_clinic_active_nav_slug(): string
{
    if (is_front_page() || is_home()) {
        return 'home';
    }
    if (is_page('about') || is_page_template('page-about.php')) {
        return 'about';
    }
    if (is_page('services') || is_page_template('page-services.php')) {
        return 'services';
    }
    if (is_page('booking') || is_page_template('page-booking.php')) {
        return 'booking';
    }
    if (is_page('contact') || is_page_template('page-contact.php')) {
        return 'contact';
    }
    return '';
}

function elgebaly_clinic_public_data(): array
{
    if (elgebaly_clinic_plugin_active()) {
        return \ClinicCMS\PublicSite\PublicSiteService::get_public_clinic_data();
    }
    return [
        'settings' => [],
        'branch'   => null,
        'doctor'   => null,
        'services' => [],
    ];
}

/**
 * Persists language cookie when theme is active even without plugin (graceful fallback).
 */
function elgebaly_clinic_fallback_lang_cookie(): void
{
    if (elgebaly_clinic_plugin_active() || !isset($_GET['lang']) || headers_sent()) {
        return;
    }
    $requested = strtolower(sanitize_text_field(wp_unslash((string) $_GET['lang'])));
    if (in_array($requested, ['ar', 'en'], true)) {
        setcookie('cms_clinic_lang', $requested, [
            'expires'  => time() + (180 * DAY_IN_SECONDS),
            'path'     => defined('COOKIEPATH') ? COOKIEPATH : '/',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
add_action('init', 'elgebaly_clinic_fallback_lang_cookie', 6);
