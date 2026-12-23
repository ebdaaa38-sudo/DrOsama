<?php

declare(strict_types=1);

/**
 * Template Name: Clinic Workspace Portal
 *
 * Delegates authentication, role routing, and all business logic strictly
 * to the `clinic-management-system` plugin via `[clinic_workspace]`.
 */

if (!defined('ABSPATH')) {
    exit;
}

get_header();

if (elgebaly_clinic_plugin_active()) {
    echo do_shortcode('[clinic_workspace]');
} else {
    ?>
    <section class="cms-section">
        <div class="cms-container cms-container-narrow">
            <div class="cms-alert cms-alert-warn">
                <?php echo esc_html(elgebaly_clinic_tr(
                    'يرجى تفعيل إضافة نظام إدارة العيادة (clinic-management-system) لفتح بوابة العمل.',
                    'Please activate the clinic-management-system plugin to access the workspace portal.'
                )); ?>
            </div>
        </div>
    </section>
    <?php
}

get_footer();
