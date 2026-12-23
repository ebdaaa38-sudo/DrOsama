<?php

declare(strict_types=1);

namespace ClinicCMS;

use ClinicCMS\Dashboards\DashboardController;
use ClinicCMS\Database\Migrator;
use ClinicCMS\Database\Seeder;
use ClinicCMS\Modules\Attachments\AttachmentService;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\PublicSite\PublicSiteService;
use ClinicCMS\PublicSite\Shortcodes;
use ClinicCMS\Security\Auth;
use ClinicCMS\Security\Nonce;
use ClinicCMS\Security\Roles;
use ClinicCMS\Security\StorageGuard;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Central plugin bootstrap & WordPress hook coordinator.
 */
final class Plugin
{
    public static function activate(): void
    {
        Roles::install_roles();
        Migrator::migrate();
        Seeder::run();
        StorageGuard::ensure_directory();
        PublicSiteService::ensure_public_pages();
        DashboardController::ensure_portal_page();
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        // Never remove clinical tables, roles, or private attachments on deactivation.
        flush_rewrite_rules();
    }

    public static function boot(): void
    {
        Auth::register_hooks();
        PublicSiteService::register_hooks();
        Shortcodes::register();
        DashboardController::register_hooks();

        // Check incremental migrations safely if plugin files updated
        if ((string) get_option('cms_db_version', '') !== CMS_CLINIC_DB_VERSION) {
            Migrator::migrate();
        }

        // Protected attachment download & printable prescription endpoints (admin-post.php works safely on InfinityFree)
        add_action('admin_post_cms_download_attachment', [self::class, 'handle_download_attachment']);
        add_action('admin_post_cms_print_prescription', [self::class, 'handle_print_prescription']);
        add_action('admin_post_cms_verify_storage', [self::class, 'handle_verify_storage']);
        add_action('admin_post_cms_confirm_storage_denied', [self::class, 'handle_manual_storage_confirm']);
        add_action('admin_menu', [self::class, 'register_admin_status_page']);
    }

    public static function handle_download_attachment(): void
    {
        if (!is_user_logged_in()) {
            wp_die('Authentication required.', 401);
        }
        $public_id = isset($_GET['id']) ? sanitize_text_field(wp_unslash((string) $_GET['id'])) : '';
        if ($public_id === '' || !Nonce::verify_request('download_att_' . $public_id)) {
            wp_die('Invalid or expired download security token.', 403);
        }
        AttachmentService::stream_download(Auth::current_actor(), $public_id);
    }

    public static function handle_print_prescription(): void
    {
        if (!is_user_logged_in()) {
            wp_die('Authentication required.', 401);
        }
        $rx_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($rx_id <= 0 || !Nonce::verify_request('print_rx_' . $rx_id)) {
            wp_die('Invalid or expired print security token.', 403);
        }
        $lang = isset($_GET['lang']) && sanitize_key(wp_unslash((string) $_GET['lang'])) === 'en' ? 'en' : 'ar';
        \ClinicCMS\Modules\Prescriptions\PrescriptionService::stream_printable(Auth::current_actor(), $rx_id, $lang);
    }

    public static function handle_verify_storage(): void
    {
        $actor = Auth::current_actor();
        if (!$actor || Roles::user_clinic_role($actor) !== 'super_admin' || !Nonce::verify_request('verify_storage')) {
            wp_die('Access denied.', 403);
        }
        $probe = StorageGuard::verify_http_denial();
        AuditService::log($actor, 'RUN_STORAGE_PROBE', 'storage', null, [
            'status' => (string) ($probe['status'] ?? 'unknown'),
            'source' => 'wp_admin',
        ]);
        wp_safe_redirect(admin_url('admin.php?page=cms-clinic-status'));
        exit;
    }

    public static function handle_manual_storage_confirm(): void
    {
        $actor = Auth::current_actor();
        if (!$actor || Roles::user_clinic_role($actor) !== 'super_admin' || !Nonce::verify_request('confirm_storage_denied')) {
            wp_die('Access denied.', 403);
        }
        StorageGuard::record_manual_denial_confirmation((int) $actor->ID);
        AuditService::log($actor, 'MANUAL_CONFIRM_STORAGE_DENIED', 'storage', null, [
            'source' => 'wp_admin',
        ]);
        wp_safe_redirect(admin_url('admin.php?page=cms-clinic-status'));
        exit;
    }

    public static function register_admin_status_page(): void
    {
        $actor = Auth::current_actor();
        if (!$actor || Roles::user_clinic_role($actor) !== 'super_admin') {
            return;
        }
        add_menu_page(
            'Clinic CMS Status',
            'Clinic CMS',
            Roles::CAP_ACCESS_CLINIC_ADMIN,
            'cms-clinic-status',
            [self::class, 'render_admin_status_page'],
            'dashicons-heart',
            30
        );
    }

    public static function render_admin_status_page(): void
    {
        $actor = Auth::current_actor();
        if (!$actor || Roles::user_clinic_role($actor) !== 'super_admin') {
            wp_die('Access denied.', 403);
        }
        $status = Migrator::status();
        $storage_status = StorageGuard::status();
        $dir = StorageGuard::ensure_directory();
        ?>
        <div class="wrap">
            <h1>Dr. Osama El-Gebaly Clinic CMS — Phase 2 Core Status</h1>
            <div class="notice notice-warning"><p><strong>Demo Environment Notice:</strong> Synthetic patient data only. Do not store real patient records on free hosting.</p></div>
            <h2>Database Migrations</h2>
            <p>Current DB Version: <code><?php echo esc_html((string) $status['current_version']); ?></code> / Target: <code><?php echo esc_html((string) $status['target_version']); ?></code></p>
            <?php if (!empty($status['warnings'])): ?>
                <ul>
                    <?php foreach ($status['warnings'] as $w): ?>
                        <li><?php echo esc_html((string) $w); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <h2>Private Attachment Storage Verification</h2>
            <p>Status: <strong><?php echo esc_html($storage_status); ?></strong></p>
            <p>Attachments Enabled: <strong><?php echo StorageGuard::is_verified_private() ? 'Yes' : 'No (Fail-Closed)'; ?></strong></p>
            <p>Outside Web Root: <strong><?php echo $dir['outside_webroot'] ? 'Yes' : 'No'; ?></strong></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin-right:8px;">
                <input type="hidden" name="action" value="cms_verify_storage" />
                <?php Nonce::field('verify_storage'); ?>
                <button type="submit" class="button button-primary">Run Storage Access Probe</button>
            </form>
            <?php if ($storage_status === StorageGuard::STATUS_UNVERIFIED && !$dir['outside_webroot']): ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;">
                    <input type="hidden" name="action" value="cms_confirm_storage_denied" />
                    <?php Nonce::field('confirm_storage_denied'); ?>
                    <button type="submit" class="button">I Verified Canary URL Returns 403/404</button>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }
}
