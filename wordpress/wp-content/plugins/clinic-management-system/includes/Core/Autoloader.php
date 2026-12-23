<?php

declare(strict_types=1);

namespace ClinicCMS\Core;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Minimal PSR-4 autoloader requiring zero Composer runtime dependencies on shared hosting.
 */
final class Autoloader
{
    public static function register(string $prefix, string $base_dir): void
    {
        $normalized_dir = rtrim($base_dir, '/\\') . DIRECTORY_SEPARATOR;

        spl_autoload_register(
            static function (string $class) use ($prefix, $normalized_dir): void {
                $len = strlen($prefix);
                if (strncmp($prefix, $class, $len) !== 0) {
                    return;
                }

                $relative = substr($class, $len);
                $file = $normalized_dir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

                if (is_file($file)) {
                    require_once $file;
                }
            }
        );
    }
}
