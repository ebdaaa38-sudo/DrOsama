<?php
/**
 * Uninstall handler for Clinic Management System.
 *
 * SAFETY DEFAULT: Medical tables and private attachments are NEVER deleted automatically
 * on uninstall to prevent accidental data loss. Explicit opt-in constant
 * CMS_CLINIC_ALLOW_DESTRUCTIVE_UNINSTALL must be defined true in wp-config.php.
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if (!defined('CMS_CLINIC_ALLOW_DESTRUCTIVE_UNINSTALL') || CMS_CLINIC_ALLOW_DESTRUCTIVE_UNINSTALL !== true) {
    // Preserve all clinical records, audit logs, consents, and roles safely.
    return;
}

require_once plugin_dir_path(__FILE__) . 'includes/Core/Autoloader.php';
\ClinicCMS\Core\Autoloader::register('ClinicCMS\\', plugin_dir_path(__FILE__) . 'includes/');

\ClinicCMS\Database\Migrator::rollback_all();
\ClinicCMS\Security\Roles::remove_roles();

delete_option('cms_db_version');
delete_option('cms_db_warnings');
delete_option('cms_storage_protection_status');
delete_option('cms_storage_dir_path');
delete_option('cms_storage_dir_url');
delete_option('cms_storage_canary_file');
delete_option('cms_storage_canary_token');
delete_option('cms_rate_limit_salt');
delete_option('cms_audit_salt');
