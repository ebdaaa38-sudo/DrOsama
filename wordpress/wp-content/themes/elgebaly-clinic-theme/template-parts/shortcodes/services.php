<?php

declare(strict_types=1);

/**
 * Presentation override for [clinic_services].
 * Reuses diagnostic-tools.jpg (compact) and consultation-room.jpg (full).
 */

if (!defined('ABSPATH')) {
    exit;
}

$ctx          = isset($cms_ctx) && is_array($cms_ctx) ? $cms_ctx : [];
$is_ar        = !empty($ctx['is_ar']);
$mode         = ($ctx['mode'] ?? 'full') === 'compact' ? 'compact' : 'full';
$services     = isset($ctx['services']) && is_array($ctx['services']) ? $ctx['services'] : [];
$doctor       = isset($ctx['doctor']) && is_array($ctx['doctor']) ? $ctx['doctor'] : [];
$services_url = (string) ($ctx['services_url'] ?? elgebaly_clinic_page_url('services'));
$booking_url  = (string) ($ctx['booking_url'] ?? elgebaly_clinic_page_url('booking'));
$duration     = isset($doctor['consultation_duration_minutes']) ? max(10, (int) $doctor['consultation_duration_minutes']) : 30;

$tr = static function (string $ar, string $en) use ($is_ar): string {
    return $is_ar ? $ar : $en;
};
?>
<?php if ($mode === 'compact'): ?>
<?php $diag_img = elgebaly_clinic_image_url('diagnostic-tools.jpg'); ?>
<section class="cms-section cms-section-white">
    <div class="cms-container">
        <div class="cms-section-head cms-section-head-row">
            <div>
                <p class="cms-eyebrow cms-eyebrow-teal"><?php echo esc_html($tr('الخدمات الطبية', 'Clinical Services')); ?></p>
                <h2 class="cms-section-title" style="margin-bottom:0;"><?php echo esc_html($tr('خدمات الباطنة العامة بالعيادة', 'Internal Medicine Services')); ?></h2>
            </div>
            <a class="cms-link-inline" href="<?php echo esc_url($services_url); ?>">
                <span><?php echo esc_html($tr('جميع الخدمات', 'All Services')); ?></span>
                <span class="cms-dir-arrow" aria-hidden="true">&rarr;</span>
            </a>
        </div>

        <div class="cms-services-compact-grid">
            <div class="cms-media-card cms-services-media">
                <?php if ($diag_img !== ''): ?>
                    <img
                        src="<?php echo esc_url($diag_img); ?>"
                        alt="<?php echo esc_attr($tr('أدوات الفحص الطبي للباطنة العامة', 'Internal medicine diagnostic tools')); ?>"
                        loading="lazy"
                        decoding="async"
                    />
                <?php endif; ?>
            </div>
            <div class="cms-services-list-wrap">
                <div class="cms-services-rows">
                    <?php foreach ($services as $idx => $svc): ?>
                        <div class="cms-service-row">
                            <span class="cms-service-idx"><?php echo esc_html(str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) . '.'); ?></span>
                            <div>
                                <h3 class="cms-pillar-title"><?php echo esc_html($tr((string) ($svc['titleAr'] ?? ''), (string) ($svc['titleEn'] ?? ''))); ?></h3>
                                <p class="cms-section-lead"><?php echo esc_html($tr((string) ($svc['descAr'] ?? ''), (string) ($svc['descEn'] ?? ''))); ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</section>
<?php else: ?>
<?php $suite_img = elgebaly_clinic_image_url('consultation-room.jpg'); ?>
<section class="cms-section">
    <div class="cms-container">
        <div class="cms-section-head">
            <p class="cms-eyebrow cms-eyebrow-teal"><?php echo esc_html($tr('نطاق الرعاية الطبية', 'Scope of Practice')); ?></p>
            <h1 class="cms-section-title"><?php echo esc_html($tr('الخدمات الطبية بالعيادة', 'Clinic Medical Services')); ?></h1>
            <p class="cms-section-lead">
                <?php echo esc_html($tr(
                    'تركّز العيادة على تخصص الباطنة العامة ومتابعة الأمراض المزمنة. يمكن لمدير النظام إضافة أو تعديل الخدمات المعتمدة من لوحة الإدارة.',
                    'The clinic focuses strictly on Internal Medicine and structured chronic disease follow-up. Verified services can be added or updated from Admin Settings.'
                )); ?>
            </p>
        </div>

        <div class="cms-services-full-grid">
            <div class="cms-services-cards">
                <?php foreach ($services as $idx => $svc): ?>
                    <article class="cms-card">
                        <p class="cms-service-idx" style="margin-bottom:8px;"><?php echo esc_html(str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT)); ?></p>
                        <h2 class="cms-pillar-title"><?php echo esc_html($tr((string) ($svc['titleAr'] ?? ''), (string) ($svc['titleEn'] ?? ''))); ?></h2>
                        <p class="cms-section-lead"><?php echo esc_html($tr((string) ($svc['descAr'] ?? ''), (string) ($svc['descEn'] ?? ''))); ?></p>
                    </article>
                <?php endforeach; ?>
            </div>

            <aside class="cms-media-card cms-services-side">
                <?php if ($suite_img !== ''): ?>
                    <img
                        src="<?php echo esc_url($suite_img); ?>"
                        alt="<?php echo esc_attr($tr('غرفة الاستشارات الطبية بالعيادة', 'Modern consultation room')); ?>"
                        loading="lazy"
                        decoding="async"
                    />
                <?php endif; ?>
                <div class="cms-media-card-body">
                    <h3 class="cms-pillar-title"><?php echo esc_html($tr('بيئة كشف منظمة وهادئة', 'Calm, Evidence-Based Visits')); ?></h3>
                    <p class="cms-section-lead" style="margin-bottom:18px;">
                        <?php echo esc_html($is_ar
                            ? sprintf('مدة الكشف الافتراضية %d دقيقة لضمان فحص ومراجعة تاريخ المريض بعناية.', $duration)
                            : sprintf('Default consultation slot duration is %d minutes to support thorough clinical assessment.', $duration)
                        ); ?>
                    </p>
                    <a class="cms-btn cms-btn-primary cms-btn-full" href="<?php echo esc_url($booking_url); ?>">
                        <?php echo esc_html($tr('حجز موعد كشف', 'Book a Consultation')); ?>
                    </a>
                </div>
            </aside>
        </div>
    </div>
</section>
<?php endif; ?>
