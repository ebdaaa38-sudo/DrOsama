<?php

declare(strict_types=1);

/**
 * Template Name: About the Doctor
 */

if (!defined('ABSPATH')) {
    exit;
}

get_header();

if (elgebaly_clinic_plugin_active()) {
    echo do_shortcode('[clinic_doctor_intro mode="full"]');
} else {
    ?>
    <section class="cms-section">
        <div class="cms-container cms-container-narrow">
            <div class="cms-alert cms-alert-warn">
                <?php echo esc_html(elgebaly_clinic_tr(
                    'يرجى تفعيل إضافة نظام إدارة العيادة لعرض ملف الطبيب.',
                    'Please activate the clinic-management-system plugin to view the physician profile.'
                )); ?>
            </div>
        </div>
    </section>
    <?php
}

get_footer();
