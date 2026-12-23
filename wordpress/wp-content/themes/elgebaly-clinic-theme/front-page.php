<?php

declare(strict_types=1);

/**
 * Home Page template — delegates dynamic clinic sections to the
 * `clinic-management-system` plugin shortcodes (presentation-only theme).
 */

if (!defined('ABSPATH')) {
    exit;
}

get_header();

if (elgebaly_clinic_plugin_active()) {
    echo do_shortcode('[clinic_hero]');
    echo do_shortcode('[clinic_doctor_intro mode="compact"]');
    echo do_shortcode('[clinic_services mode="compact"]');
} else {
    ?>
    <section class="cms-section">
        <div class="cms-container">
            <div class="cms-alert cms-alert-warn">
                <?php echo esc_html(elgebaly_clinic_tr(
                    'يرجى تفعيل إضافة نظام إدارة العيادة (clinic-management-system) لعرض الحجز والخدمات وبيانات العيادة.',
                    'Please activate the clinic-management-system plugin to display booking, services, and clinic details.'
                )); ?>
            </div>
        </div>
    </section>
    <?php
}
?>

<section class="cms-section">
    <div class="cms-container">
        <div class="cms-cta-band">
            <div class="cms-cta-copy">
                <h2 class="cms-cta-title">
                    <?php echo esc_html(elgebaly_clinic_tr(
                        'هل تحتاج إلى حجز استشارة أو متابعة دورية؟',
                        'Ready to book a consultation or follow-up?'
                    )); ?>
                </h2>
                <p class="cms-cta-desc">
                    <?php echo esc_html(elgebaly_clinic_tr(
                        'اختر اليوم والوقت المتاحين مباشرة من جدول العيادة، أو تواصل مع فريق الاستقبال للاستفسارات العامة.',
                        'Choose an available slot directly from the clinic schedule, or contact our reception team for general inquiries.'
                    )); ?>
                </p>
            </div>
            <div class="cms-cta-actions">
                <a class="cms-btn cms-btn-accent" href="<?php echo esc_url(elgebaly_clinic_page_url('booking')); ?>">
                    <?php echo esc_html(elgebaly_clinic_tr('احجز الآن', 'Book Now')); ?>
                </a>
                <a class="cms-btn cms-btn-ghost-light" href="<?php echo esc_url(elgebaly_clinic_page_url('contact')); ?>">
                    <?php echo esc_html(elgebaly_clinic_tr('بيانات التواصل', 'Contact Info')); ?>
                </a>
            </div>
        </div>
    </div>
</section>

<?php
get_footer();
