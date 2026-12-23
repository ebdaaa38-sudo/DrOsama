<?php

declare(strict_types=1);

/**
 * Presentation override for [clinic_hero].
 * Receives $cms_ctx prepared by ClinicCMS\PublicSite\Shortcodes.
 */

if (!defined('ABSPATH')) {
    exit;
}

$ctx         = isset($cms_ctx) && is_array($cms_ctx) ? $cms_ctx : [];
$is_ar       = !empty($ctx['is_ar']);
$booking_url = (string) ($ctx['booking_url'] ?? elgebaly_clinic_page_url('booking'));
$login_url   = (string) ($ctx['login_url'] ?? wp_login_url());
$logged_in   = !empty($ctx['is_logged_in']);
$hero_img    = elgebaly_clinic_image_url('hero-clinic-interior.jpg');

$tr = static function (string $ar, string $en) use ($is_ar): string {
    return $is_ar ? $ar : $en;
};
?>
<section class="cms-hero">
    <div class="cms-container">
        <div class="cms-hero-grid">
            <div class="cms-hero-copy">
                <div class="cms-eyebrow">
                    <span><?php echo esc_html($tr('عيادة الباطنة العامة', 'Internal Medicine Clinic')); ?></span>
                    <span aria-hidden="true">&middot;</span>
                    <span><?php echo esc_html($tr('رعاية طبية منظمة', 'Structured Longitudinal Care')); ?></span>
                </div>

                <h1 class="cms-hero-title">
                    <?php echo esc_html($tr(
                        'رعاية طبية متكاملة في الباطنة العامة ومتابعة الأمراض المزمنة',
                        'Comprehensive Internal Medicine & Chronic Disease Care'
                    )); ?>
                </h1>

                <p class="cms-hero-desc">
                    <?php echo esc_html($tr(
                        'في عيادة د. أسامة الجبالي، يمتد الاهتمام بكل مريض من حجز الموعد الأول والفحص الطبي الدقيق، وحتى متابعة الملف الطبي الإلكتروني ونتائج التحاليل والوصفات الطبية في بيئة آمنة وهادئة.',
                        'At Dr. Osama El-Gebaly Clinic, patient care spans every step—from effortless appointment scheduling and thorough clinical assessment to a permanent electronic medical record, lab tracking, and ongoing follow-up.'
                    )); ?>
                </p>

                <div class="cms-hero-actions">
                    <a class="cms-btn cms-btn-primary" href="<?php echo esc_url($booking_url); ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                        <span><?php echo esc_html($tr('احجز موعد الكشف', 'Schedule Consultation')); ?></span>
                    </a>
                    <a class="cms-btn cms-btn-outline" href="<?php echo esc_url($login_url); ?>">
                        <span><?php echo esc_html($logged_in ? $tr('فتح لوحة التحكم / البوابة', 'Open Portal / Dashboard') : $tr('دخول المرضى والطاقم الطبي', 'Patient & Staff Sign In')); ?></span>
                    </a>
                </div>
            </div>

            <div class="cms-hero-media">
                <div class="cms-hero-image-frame">
                    <?php if ($hero_img !== ''): ?>
                        <img
                            src="<?php echo esc_url($hero_img); ?>"
                            alt="<?php echo esc_attr($tr('المدخل الداخلي لعيادة د. أسامة الجبالي للباطنة العامة', 'Dr. Osama El-Gebaly Clinic interior')); ?>"
                            loading="eager"
                            decoding="async"
                        />
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="cms-pillars">
            <div>
                <p class="cms-pillar-num">01</p>
                <h2 class="cms-pillar-title"><?php echo esc_html($tr('ملف طبي إلكتروني دائم', 'Permanent Medical Record')); ?></h2>
                <p class="cms-pillar-text"><?php echo esc_html($tr('حفظ كامل لتاريخ الزيارات والفحوصات بدون فقدان أو استبدال للسجلات السابقة.', 'Every consultation, vital sign, and report preserved chronologically.')); ?></p>
            </div>
            <div>
                <p class="cms-pillar-num">02</p>
                <h2 class="cms-pillar-title"><?php echo esc_html($tr('حجز دقيق بدون تعارض', 'Conflict-Free Scheduling')); ?></h2>
                <p class="cms-pillar-text"><?php echo esc_html($tr('مواعيد محددة مع منع الحجز المزدوج وإدارة واضحة لقائمة الانتظار.', 'Verified time slots backed by database-level double-booking prevention.')); ?></p>
            </div>
            <div>
                <p class="cms-pillar-num">03</p>
                <h2 class="cms-pillar-title"><?php echo esc_html($tr('تواصل خاص وآمن مع الطبيب', 'Private Doctor Messaging')); ?></h2>
                <p class="cms-pillar-text"><?php echo esc_html($tr('قناة مراسلة محمية لإرفاق التقارير والتحاليل ومتابعة التوصيات الطبية.', 'Protected messaging and private document uploads restricted to authorized care.')); ?></p>
            </div>
            <div>
                <p class="cms-pillar-num">04</p>
                <h2 class="cms-pillar-title"><?php echo esc_html($tr('متابعة مستمرة للحالات المزمنة', 'Structured Follow-Up')); ?></h2>
                <p class="cms-pillar-text"><?php echo esc_html($tr('تنبيهات مجدولة لمتابعة ضغط الدم والسكري والتحاليل الدورية.', 'Scheduled follow-up milestones linked directly to prior clinical visits.')); ?></p>
            </div>
        </div>
    </div>
</section>
