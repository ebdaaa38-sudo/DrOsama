<?php

declare(strict_types=1);

namespace ClinicCMS\Security;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Centralized CSRF nonce helpers for all state-changing clinic forms and actions.
 */
final class Nonce
{
    public static function action(string $scope): string
    {
        return 'cms_clinic_' . preg_replace('/[^a-z0-9_]/', '_', strtolower($scope));
    }

    public static function field(string $scope): void
    {
        wp_nonce_field(self::action($scope), '_cms_nonce');
    }

    public static function verify_request(string $scope, string $field_name = '_cms_nonce'): bool
    {
        if (!isset($_REQUEST[$field_name])) {
            return false;
        }
        $nonce = sanitize_text_field(wp_unslash((string) $_REQUEST[$field_name]));
        return wp_verify_nonce($nonce, self::action($scope)) !== false;
    }

    public static function create(string $scope): string
    {
        return wp_create_nonce(self::action($scope));
    }
}
