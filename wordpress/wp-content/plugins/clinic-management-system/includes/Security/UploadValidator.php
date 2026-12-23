<?php

declare(strict_types=1);

namespace ClinicCMS\Security;

use ClinicCMS\Core\Config;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Pure upload metadata & binary magic-byte validator (5 MB max, PDF/JPG/PNG/WEBP only).
 * Testable standalone under PHP CLI without WordPress.
 */
final class UploadValidator
{
    /** @var array<string, string> */
    public const MIME_TO_EXT = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
    ];

    /** @var array<int, string> */
    public const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    public static function validate_metadata(string $original_name, string $mime_type, int $size_bytes, ?int $max_bytes = null): ?string
    {
        $limit = $max_bytes ?? Config::max_upload_bytes();
        if (!isset(self::MIME_TO_EXT[$mime_type])) {
            return 'Only PDF, JPG, PNG, and WEBP files are permitted.';
        }
        $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return 'Disallowed file extension.';
        }
        if ($size_bytes <= 0 || $size_bytes > $limit) {
            return sprintf('File size must be between 1 byte and %d MB.', (int) round($limit / 1048576));
        }
        return null;
    }

    public static function has_valid_magic_bytes(string $bytes, string $mime_type): bool
    {
        $len = strlen($bytes);
        if ($len < 4) {
            return false;
        }
        if ($mime_type === 'application/pdf') {
            return substr($bytes, 0, 4) === '%PDF';
        }
        if ($mime_type === 'image/jpeg') {
            return ord($bytes[0]) === 0xff && ord($bytes[1]) === 0xd8 && ord($bytes[2]) === 0xff;
        }
        if ($mime_type === 'image/png') {
            return ord($bytes[0]) === 0x89
                && ord($bytes[1]) === 0x50
                && ord($bytes[2]) === 0x4e
                && ord($bytes[3]) === 0x47;
        }
        if ($mime_type === 'image/webp') {
            return $len >= 12
                && substr($bytes, 0, 4) === 'RIFF'
                && substr($bytes, 8, 4) === 'WEBP';
        }
        return false;
    }

    public static function detect_mime_from_file(string $tmp_path): ?string
    {
        if (!is_file($tmp_path)) {
            return null;
        }
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi !== false) {
                $detected = finfo_file($fi, $tmp_path);
                finfo_close($fi);
                if (is_string($detected)) {
                    return $detected;
                }
            }
        }
        return null;
    }
}
