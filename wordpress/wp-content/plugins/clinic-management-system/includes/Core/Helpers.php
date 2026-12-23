<?php

declare(strict_types=1);

namespace ClinicCMS\Core;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Shared utility helpers (identifiers, time slot math, JSON validation, sanitization).
 */
final class Helpers
{
    public static function uuidv4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function make_code(string $prefix): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z]/', '', $prefix) ?? 'ID');
        $year = gmdate('Y');
        $rand = (string) random_int(1000, 9999);
        $suffix = strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
        return "{$clean}-{$year}-{$rand}{$suffix}";
    }

    public static function is_valid_date(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        return checkdate($m, $d, $y);
    }

    public static function is_valid_time(string $hhmm): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hhmm);
    }

    public static function add_minutes_to_time(string $hhmm, int $minutes): string
    {
        if (!self::is_valid_time($hhmm)) {
            return $hhmm;
        }
        [$h, $m] = array_map('intval', explode(':', $hhmm));
        $total = ($h * 60 + $m + $minutes) % 1440;
        if ($total < 0) {
            $total += 1440;
        }
        return sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
    }

    public static function weekday_key(string $date): string
    {
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
        if (!$dt) {
            return 'saturday';
        }
        $days = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
        return $days[(int) $dt->format('w')];
    }

    public static function sanitize_phone(string $phone): string
    {
        return substr(trim(preg_replace('/[^\d+\-\s()]/', '', $phone) ?? ''), 0, 30);
    }

    /**
     * @param mixed $data
     */
    public static function json_encode_safe($data): string
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($encoded) ? $encoded : '{}';
    }

    /**
     * @return array<mixed>
     */
    public static function json_decode_array(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function calculate_bmi(?float $weight_kg, ?float $height_cm): ?float
    {
        if ($weight_kg === null || $height_cm === null || $weight_kg <= 0 || $height_cm <= 0) {
            return null;
        }
        $meters = $height_cm / 100.0;
        return round($weight_kg / ($meters * $meters), 1);
    }

    /**
     * Salted SHA-256 hash of client IP to avoid storing raw IP addresses in logs.
     */
    public static function hash_client_ip(string $ip, string $salt): string
    {
        return hash_hmac('sha256', trim($ip) !== '' ? trim($ip) : 'unknown', $salt);
    }
}
