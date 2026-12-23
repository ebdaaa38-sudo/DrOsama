<?php

declare(strict_types=1);

namespace ClinicCMS\Security;

use ClinicCMS\Core\Database;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * MySQL-backed fixed-window rate limiter replacing Redis on shared hosting (InfinityFree & Hostinger).
 * Opportunistically prunes expired rows on ~5% of writes because cron jobs are disabled on InfinityFree.
 */
final class RateLimiter
{
    public static function check(string $namespace, string $subject, int $max_requests, int $window_seconds): bool
    {
        global $wpdb;
        $tbl = Database::table('rate_limits');
        if (!Database::table_exists($tbl)) {
            return true; // Fail open only if plugin tables not yet migrated
        }

        $salt = self::salt();
        $bucket_key = hash_hmac('sha256', $namespace . '|' . $subject, $salt);
        $now = time();
        $new_expiry = $now + max(10, $window_seconds);

        // Opportunistic expired-row cleanup (no cron dependency)
        if (random_int(1, 20) === 1) {
            $wpdb->query($wpdb->prepare("DELETE FROM `{$tbl}` WHERE window_expires_at < %d LIMIT 200", $now));
        }

        // Atomic upsert + conditional reset in MySQL
        $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO `{$tbl}` (bucket_key, hits, window_expires_at)
                 VALUES (%s, 1, %d)
                 ON DUPLICATE KEY UPDATE
                   hits = IF(window_expires_at < %d, 1, hits + 1),
                   window_expires_at = IF(window_expires_at < %d, %d, window_expires_at)",
                $bucket_key,
                $new_expiry,
                $now,
                $now,
                $new_expiry
            )
        );

        $hits = (int) $wpdb->get_var(
            $wpdb->prepare("SELECT hits FROM `{$tbl}` WHERE bucket_key = %s LIMIT 1", $bucket_key)
        );

        return $hits <= $max_requests;
    }

    private static function salt(): string
    {
        $salt = (string) get_option('cms_rate_limit_salt', '');
        if (strlen($salt) < 32) {
            $salt = bin2hex(random_bytes(32));
            update_option('cms_rate_limit_salt', $salt, false);
        }
        return $salt;
    }
}
