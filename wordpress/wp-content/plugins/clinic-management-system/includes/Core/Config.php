<?php

declare(strict_types=1);

namespace ClinicCMS\Core;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Portable runtime configuration supporting InfinityFree free hosting and Hostinger WordPress hosting.
 */
final class Config
{
    public const MAX_UPLOAD_BYTES = 5242880; // 5 MB (below InfinityFree 10 MB filesystem cap)
    public const DEFAULT_LANG = 'ar';
    public const CONSENT_VERSION_DEFAULT = '1.0';
    public const DEMO_MODE = true; // Synthetic data banner flag

    public static function consent_version(): string
    {
        if (defined('CMS_CLINIC_CONSENT_VERSION')) {
            $v = trim((string) CMS_CLINIC_CONSENT_VERSION);
            if ($v !== '') {
                return $v;
            }
        }
        return self::CONSENT_VERSION_DEFAULT;
    }

    public static function max_upload_bytes(): int
    {
        $configured = defined('CMS_CLINIC_MAX_UPLOAD_BYTES')
            ? (int) CMS_CLINIC_MAX_UPLOAD_BYTES
            : self::MAX_UPLOAD_BYTES;
        return max(1024, min(self::MAX_UPLOAD_BYTES, $configured));
    }

    /**
     * Hosting profile hint ('infinityfree' | 'hostinger' | 'generic').
     * Used strictly for diagnostics and safe feature gating — never bypasses host limits.
     */
    public static function hosting_profile(): string
    {
        if (defined('CMS_HOSTING_PROFILE')) {
            $p = strtolower(trim((string) CMS_HOSTING_PROFILE));
            if (in_array($p, ['infinityfree', 'hostinger', 'generic'], true)) {
                return $p;
            }
        }

        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if (str_contains($host, 'infinityfree') || str_contains($host, 'epizy.com') || str_contains($host, 'rf.gd')) {
            return 'infinityfree';
        }
        if (str_contains($host, 'hostinger')) {
            return 'hostinger';
        }
        return 'generic';
    }

    public static function is_demo_mode(): bool
    {
        if (defined('CMS_CLINIC_DEMO_MODE')) {
            return (bool) CMS_CLINIC_DEMO_MODE;
        }
        return self::DEMO_MODE;
    }
}
