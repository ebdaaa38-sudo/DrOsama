<?php

declare(strict_types=1);

namespace ClinicCMS\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Safe database helper wrapping $wpdb with strict table prefixing,
 * InnoDB transaction support, and duplicate-key error detection.
 */
final class Database
{
    public static function table(string $short_name): string
    {
        global $wpdb;
        $safe = preg_replace('/[^a-z0-9_]/', '', strtolower($short_name)) ?? '';
        return $wpdb->prefix . 'cms_' . $safe;
    }

    /**
     * @param callable():mixed $callback
     * @return mixed
     * @throws \Throwable
     */
    public static function transaction(callable $callback)
    {
        global $wpdb;
        $wpdb->query('START TRANSACTION');
        try {
            $result = $callback();
            $wpdb->query('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            $wpdb->query('ROLLBACK');
            throw $e;
        }
    }

    /**
     * Detects MySQL duplicate key violations (error 1062) without exposing raw SQL.
     */
    public static function is_duplicate_entry(string $last_error): bool
    {
        return stripos($last_error, 'Duplicate entry') !== false
            || stripos($last_error, '1062') !== false
            || stripos($last_error, 'uq_cms_active_slot') !== false;
    }

    public static function table_engine(string $full_table_name): ?string
    {
        global $wpdb;
        $engine = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
                $full_table_name
            )
        );
        return is_string($engine) ? strtoupper($engine) : null;
    }

    public static function table_exists(string $full_table_name): bool
    {
        global $wpdb;
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full_table_name));
        return $found === $full_table_name;
    }

    public static function column_exists(string $full_table_name, string $column_name): bool
    {
        global $wpdb;
        $found = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
                $full_table_name,
                $column_name
            )
        );
        return $found === $column_name;
    }

    public static function foreign_key_exists(string $full_table_name, string $constraint_name): bool
    {
        global $wpdb;
        $found = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND CONSTRAINT_NAME = %s AND CONSTRAINT_TYPE = %s',
                $full_table_name,
                $constraint_name,
                'FOREIGN KEY'
            )
        );
        return $found === $constraint_name;
    }

    public static function now_utc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
