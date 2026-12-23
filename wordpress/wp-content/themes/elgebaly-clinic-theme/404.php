<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>
<section class="cms-section">
    <div class="cms-container cms-container-narrow">
        <div class="cms-card cms-confirmation-card">
            <p class="cms-font-data" style="color: var(--cms-teal); font-weight: 700; font-size: 2rem; margin-bottom: 12px;">404</p>
            <h1 class="cms-section-title"><?php echo esc_html(elgebaly_clinic_tr('الصفحة غير موجودة', 'Page Not Found')); ?></h1>
            <p class="cms-section-lead" style="margin-inline: auto; margin-bottom: 24px;">
                <?php echo esc_html(elgebaly_clinic_tr(
                    'عذراً، لم نتمكن من العثور على الصفحة التي تبحث عنها. يمكنك العودة للرئيسية أو حجز موعد مباشرة.',
                    'Sorry, we could not find the page you requested. Return home or schedule an appointment directly.'
                )); ?>
            </p>
            <div class="cms-hero-actions" style="justify-content: center;">
                <a class="cms-btn cms-btn-primary" href="<?php echo esc_url(elgebaly_clinic_page_url('home')); ?>">
                    <?php echo esc_html(elgebaly_clinic_tr('الرئيسية', 'Home')); ?>
                </a>
                <a class="cms-btn cms-btn-outline" href="<?php echo esc_url(elgebaly_clinic_page_url('booking')); ?>">
                    <?php echo esc_html(elgebaly_clinic_tr('احجز موعداً', 'Book Appointment')); ?>
                </a>
            </div>
        </div>
    </div>
</section>
<?php
get_footer();
