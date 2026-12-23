<?php

declare(strict_types=1);

/**
 * Template Name: Online Appointment Booking
 */

if (!defined('ABSPATH')) {
    exit;
}

get_header();

if (elgebaly_clinic_plugin_active()) {
    echo do_shortcode('[clinic_booking_form]');
} else {
    ?>
    <section class="cms-section">
        <div class="cms-container cms-container-booking">
            <div class="cms-alert cms-alert-warn">
                <?php echo esc_html(elgebaly_clinic_tr(
                    'يرجى تفعيل إضافة نظام إدارة العيادة لتفعيل نظام حجز المواعيد.',
                    'Please activate the clinic-management-system plugin to enable appointment booking.'
                )); ?>
            </div>
        </div>
    </section>
    <?php
}

get_footer();
