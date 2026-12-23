<?php
/**
 * Plugin Name:       Clinic Management System – Dr. Osama El-Gebaly
 * Plugin URI:        https://example.invalid/clinic-management-system
 * Description:       Complete Internal Medicine Clinic Management System (EMR, Appointments, Patient Portal, Consents, Audit Logs) built with custom MySQL InnoDB tables and strict RBAC. Designed for synthetic demo data on InfinityFree and portable to Hostinger WordPress hosting.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            Dr. Osama El-Gebaly Clinic
 * Text Domain:       clinic-management-system
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('CMS_CLINIC_VERSION', '1.0.0');
define('CMS_CLINIC_DB_VERSION', '0001');
define('CMS_CLINIC_FILE', __FILE__);
define('CMS_CLINIC_DIR', plugin_dir_path(__FILE__));
define('CMS_CLINIC_URL', plugin_dir_url(__FILE__));
define('CMS_CLINIC_MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB (safely below InfinityFree 10 MB hard limit)
define('CMS_CLINIC_CONSENT_VERSION', defined('CLINIC_CONSENT_VERSION') ? (string) CLINIC_CONSENT_VERSION : '1.0');

require_once CMS_CLINIC_DIR . 'includes/Core/Autoloader.php';

\ClinicCMS\Core\Autoloader::register('ClinicCMS\\', CMS_CLINIC_DIR . 'includes/');

register_activation_hook(__FILE__, [\ClinicCMS\Plugin::class, 'activate']);
register_deactivation_hook(__FILE__, [\ClinicCMS\Plugin::class, 'deactivate']);

add_action('plugins_loaded', [\ClinicCMS\Plugin::class, 'boot']);
