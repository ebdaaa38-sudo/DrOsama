<?php

declare(strict_types=1);

namespace ClinicCMS\Security;

use ClinicCMS\Core\I18n;
use ClinicCMS\Modules\Audit\AuditService;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WordPress native authentication hardening, login rate limiting, and session safety.
 */
final class Auth
{
    public static function register_hooks(): void
    {
        // Disable XML-RPC brute-force surface
        add_filter('xmlrpc_enabled', '__return_false');

        // Rate-limit native wp-login attempts using MySQL sliding window
        add_filter('authenticate', [self::class, 'guard_login_rate_limit'], 15, 2);
        // Block deactivated clinic accounts before WordPress issues an auth cookie (SEC-P7-06)
        add_filter('authenticate', [self::class, 'block_deactivated_account'], 30, 1);
        add_action('wp_login_failed', [self::class, 'record_failed_login'], 10, 1);
        add_action('wp_login', [self::class, 'record_successful_login'], 10, 2);

        // Hide user enumeration via author archives / REST hints
        add_filter('login_errors', [self::class, 'generic_login_error']);
    }

    /**
     * @param \WP_User|\WP_Error|null $user
     * @return \WP_User|\WP_Error|null
     */
    public static function guard_login_rate_limit($user, string $username)
    {
        if (trim($username) === '') {
            return $user;
        }
        $ip = self::client_ip();
        $allowed = RateLimiter::check('wp_login', 'ip:' . $ip, 10, 300);
        if (!$allowed) {
            return new \WP_Error(
                'cms_rate_limited',
                I18n::tr(
                    'حاولت تسجل الدخول كتير في وقت قصير. استنى 5 دقايق وجرب تاني.',
                    'Too many login attempts. Please wait 5 minutes before trying again.'
                )
            );
        }
        return $user;
    }

    /**
     * Prevents deactivated accounts (`cms_account_active = '0'`) from obtaining a WordPress login cookie.
     * Preserves normal WordPress authentication for all other accounts.
     *
     * @param \WP_User|\WP_Error|null $user
     * @return \WP_User|\WP_Error|null
     */
    public static function block_deactivated_account($user)
    {
        if ($user instanceof \WP_User && $user->exists()) {
            $active = get_user_meta($user->ID, 'cms_account_active', true);
            if ($active === '0') {
                AuditService::log($user, 'LOGIN_BLOCKED_DEACTIVATED', 'auth', (string) $user->ID, []);
                return new \WP_Error(
                    'cms_account_deactivated',
                    I18n::tr(
                        'تعذر تسجيل الدخول بهذا الحساب. يرجى التواصل مع إدارة العيادة.',
                        'Unable to sign in with this account. Please contact clinic administration.'
                    )
                );
            }
        }
        return $user;
    }

    public static function record_failed_login(string $username): void
    {
        AuditService::log(
            null,
            'LOGIN_FAILED',
            'auth',
            null,
            ['username_hash' => hash('sha256', strtolower(trim($username)))]
        );
    }

    public static function record_successful_login(string $user_login, \WP_User $user): void
    {
        AuditService::log($user, 'LOGIN_SUCCESS', 'auth', (string) $user->ID, []);
    }

    public static function generic_login_error(string $error): string
    {
        // Avoid revealing whether a specific email/username exists
        if (str_contains($error, 'cms_rate_limited')) {
            return $error;
        }
        return I18n::tr(
            'بيانات الدخول غير صحيحة. اتأكد من البريد الإلكتروني وكلمة المرور.',
            'Invalid login credentials. Please check your email and password.'
        );
    }

    public static function current_actor(): ?\WP_User
    {
        if (!is_user_logged_in()) {
            return null;
        }
        $user = wp_get_current_user();
        if (!$user || !$user->exists()) {
            return null;
        }
        $active = get_user_meta($user->ID, 'cms_account_active', true);
        if ($active === '0') {
            return null;
        }
        return $user;
    }

    public static function client_ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }

    /**
     * Safely sends baseline security headers on clinic pages & file responses.
     */
    public static function send_security_headers(bool $private_no_store = false): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Frame-Options: SAMEORIGIN');
        if ($private_no_store) {
            header('Cache-Control: private, no-store, max-age=0');
            header('Pragma: no-cache');
        }
    }
}
