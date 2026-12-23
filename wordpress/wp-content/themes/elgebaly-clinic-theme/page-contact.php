<?php

declare(strict_types=1);

/**
 * Template Name: Contact Us
 */

if (!defined('ABSPATH')) {
    exit;
}

get_header();

if (elgebaly_clinic_plugin_active()) {
    echo do_shortcode('[clinic_contact]');
} else {
    ?>
    <section class="cms-section">
        <div class="cms-container">
            <div class="cms-alert cms-alert-warn">
                <?php echo esc_html(elgebaly_clinic_tr(
                    'يرجى تفعيل إضافة نظام إدارة العيادة لعرض بيانات التواصل ونموذج الاستفسار.',
                    'Please activate the clinic-management-system plugin to display contact details and the inquiry form.'
                )); ?>
            </div>
        </div>
    </section>
    <?php
}

get_footer();
