<?php

declare(strict_types=1);

namespace ClinicCMS\Security;

use ClinicCMS\Core\Helpers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Protected medical attachment directory manager & fail-closed verification gate.
 *
 * CRITICAL SECURITY REQUIREMENT:
 * We DO NOT assume `.htaccess` works on InfinityFree (or any shared host).
 * Attachment uploads and downloads remain BLOCKED until direct public access is confirmed denied:
 *   1. Preferred: directory sits OUTSIDE `ABSPATH` (works cleanly on Hostinger / VPS).
 *   2. Fallback: randomized directory inside `wp-content/` with `.htaccess`, `web.config`, and `index.php`
 *      PLUS an explicit canary HTTP verification probe proving direct URL access returns 403/404.
 */
final class StorageGuard
{
    public const STATUS_UNVERIFIED       = 'unverified';
    public const STATUS_OUTSIDE_WEBROOT  = 'verified_outside_webroot';
    public const STATUS_HTTP_DENIED      = 'verified_http_denied';
    public const STATUS_FAILED_EXPOSED   = 'failed_exposed';

    /**
     * @return array{path: string, url: string|null, outside_webroot: bool}
     */
    public static function ensure_directory(): array
    {
        $existing_path = (string) get_option('cms_storage_dir_path', '');
        $existing_url = (string) get_option('cms_storage_dir_url', '');
        if ($existing_path !== '' && is_dir($existing_path) && is_writable($existing_path)) {
            $outside = self::is_outside_webroot($existing_path);
            return [
                'path'            => $existing_path,
                'url'             => $outside ? null : ($existing_url !== '' ? $existing_url : null),
                'outside_webroot' => $outside,
            ];
        }

        $token = bin2hex(random_bytes(12));
        $dir_name = 'cms-private-uploads-' . $token;

        // 1. Try strictly OUTSIDE WordPress web root first (preferred for Hostinger/VPS)
        $parent = dirname(rtrim(ABSPATH, '/\\'));
        $outside_candidate = $parent . DIRECTORY_SEPARATOR . $dir_name;
        if ($parent !== '' && $parent !== rtrim(ABSPATH, '/\\') && @wp_mkdir_p($outside_candidate) && is_writable($outside_candidate)) {
            self::write_defense_files($outside_candidate);
            update_option('cms_storage_dir_path', $outside_candidate, false);
            update_option('cms_storage_dir_url', '', false);
            update_option('cms_storage_protection_status', self::STATUS_OUTSIDE_WEBROOT, false);
            return ['path' => $outside_candidate, 'url' => null, 'outside_webroot' => true];
        }

        // 2. Fallback inside wp-content/ (starts strictly UNVERIFIED until canary access is confirmed denied)
        $inside_candidate = rtrim(WP_CONTENT_DIR, '/\\') . DIRECTORY_SEPARATOR . $dir_name;
        $inside_url = rtrim(content_url(), '/') . '/' . $dir_name;
        wp_mkdir_p($inside_candidate);
        self::write_defense_files($inside_candidate);

        update_option('cms_storage_dir_path', $inside_candidate, false);
        update_option('cms_storage_dir_url', $inside_url, false);
        update_option('cms_storage_protection_status', self::STATUS_UNVERIFIED, false);
        self::ensure_canary($inside_candidate);

        return ['path' => $inside_candidate, 'url' => $inside_url, 'outside_webroot' => false];
    }

    public static function is_outside_webroot(string $path): bool
    {
        $real_path = realpath($path);
        $real_root = realpath(ABSPATH);
        if ($real_path === false || $real_root === false) {
            return false;
        }
        $root_norm = rtrim($real_root, '/\\') . DIRECTORY_SEPARATOR;
        return strpos($real_path . DIRECTORY_SEPARATOR, $root_norm) !== 0;
    }

    public static function status(): string
    {
        $status = (string) get_option('cms_storage_protection_status', self::STATUS_UNVERIFIED);
        if (!in_array($status, [
            self::STATUS_UNVERIFIED,
            self::STATUS_OUTSIDE_WEBROOT,
            self::STATUS_HTTP_DENIED,
            self::STATUS_FAILED_EXPOSED,
        ], true)) {
            return self::STATUS_UNVERIFIED;
        }
        return $status;
    }

    /**
     * Fail-closed gate checked before ANY attachment upload or download.
     */
    public static function is_verified_private(): bool
    {
        $status = self::status();
        return $status === self::STATUS_OUTSIDE_WEBROOT || $status === self::STATUS_HTTP_DENIED;
    }

    /**
     * Attempts automated HTTP canary probe. If host blocks loopback (common on InfinityFree),
     * status remains `unverified` so the admin can confirm manually via browser.
     *
     * @return array{status: string, message: string, canary_url: string|null, http_code: int|null}
     */
    public static function verify_http_denial(): array
    {
        $dir = self::ensure_directory();
        if ($dir['outside_webroot']) {
            update_option('cms_storage_protection_status', self::STATUS_OUTSIDE_WEBROOT, false);
            return [
                'status'     => self::STATUS_OUTSIDE_WEBROOT,
                'message'    => 'Storage directory is located outside the public web root.',
                'canary_url' => null,
                'http_code'  => null,
            ];
        }

        $canary = self::ensure_canary($dir['path']);
        $canary_url = rtrim((string) $dir['url'], '/') . '/' . $canary['file'];

        $response = wp_remote_get($canary_url, [
            'timeout'     => 6,
            'redirection' => 0,
            'sslverify'   => true,
        ]);

        if (is_wp_error($response)) {
            update_option('cms_storage_protection_status', self::STATUS_UNVERIFIED, false);
            return [
                'status'     => self::STATUS_UNVERIFIED,
                'message'    => 'Loopback probe unavailable on this host. Open the canary URL in an incognito browser to confirm HTTP 403/404 before marking verified.',
                'canary_url' => $canary_url,
                'http_code'  => null,
            ];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);

        if ($code === 200 && str_contains($body, $canary['token'])) {
            update_option('cms_storage_protection_status', self::STATUS_FAILED_EXPOSED, false);
            return [
                'status'     => self::STATUS_FAILED_EXPOSED,
                'message'    => 'SECURITY ALERT: Direct access returned the canary file! Medical attachments remain DISABLED.',
                'canary_url' => $canary_url,
                'http_code'  => $code,
            ];
        }

        if (in_array($code, [403, 404], true) && !str_contains($body, $canary['token'])) {
            update_option('cms_storage_protection_status', self::STATUS_HTTP_DENIED, false);
            update_option('cms_storage_verified_at', gmdate('Y-m-d H:i:s'), false);
            return [
                'status'     => self::STATUS_HTTP_DENIED,
                'message'    => 'Verified: direct public access to private storage is denied (HTTP ' . $code . ').',
                'canary_url' => $canary_url,
                'http_code'  => $code,
            ];
        }

        update_option('cms_storage_protection_status', self::STATUS_UNVERIFIED, false);
        return [
            'status'     => self::STATUS_UNVERIFIED,
            'message'    => 'Unexpected probe response (HTTP ' . $code . '). Manual verification required.',
            'canary_url' => $canary_url,
            'http_code'  => $code,
        ];
    }

    /**
     * Explicit admin confirmation after manually testing canary URL in browser when loopback is blocked.
     */
    public static function record_manual_denial_confirmation(int $admin_user_id): void
    {
        update_option('cms_storage_protection_status', self::STATUS_HTTP_DENIED, false);
        update_option('cms_storage_verified_at', gmdate('Y-m-d H:i:s'), false);
        update_option('cms_storage_verified_by', $admin_user_id, false);
    }

    /**
     * Confines filename strictly inside the private directory (prevents path traversal).
     */
    public static function resolve_safe_path(string $stored_filename): ?string
    {
        if (!preg_match('/^[a-f0-9\-]{16,64}\.(pdf|jpg|png|webp)$/', $stored_filename)) {
            return null;
        }
        $dir = self::ensure_directory();
        $base = realpath($dir['path']);
        if ($base === false) {
            return null;
        }
        $candidate = $base . DIRECTORY_SEPARATOR . $stored_filename;
        $real_parent = realpath(dirname($candidate));
        if ($real_parent !== $base) {
            return null;
        }
        return $candidate;
    }

    /**
     * @return array{file: string, token: string}
     */
    private static function ensure_canary(string $dir_path): array
    {
        $file = (string) get_option('cms_storage_canary_file', '');
        $token = (string) get_option('cms_storage_canary_token', '');
        if ($file === '' || $token === '' || !is_file($dir_path . DIRECTORY_SEPARATOR . $file)) {
            $file = 'probe-' . Helpers::uuidv4() . '.txt';
            $token = 'CMS_CANARY_' . bin2hex(random_bytes(16));
            @file_put_contents($dir_path . DIRECTORY_SEPARATOR . $file, $token);
            update_option('cms_storage_canary_file', $file, false);
            update_option('cms_storage_canary_token', $token, false);
        }
        return ['file' => $file, 'token' => $token];
    }

    private static function write_defense_files(string $dir_path): void
    {
        $htaccess = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\nOptions -Indexes -ExecCGI\n";
        @file_put_contents($dir_path . DIRECTORY_SEPARATOR . '.htaccess', $htaccess);

        $webconfig = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n";
        @file_put_contents($dir_path . DIRECTORY_SEPARATOR . 'web.config', $webconfig);

        $index_php = "<?php http_response_code(403); exit;\n";
        @file_put_contents($dir_path . DIRECTORY_SEPARATOR . 'index.php', $index_php);
    }
}
