<?php

declare(strict_types=1);

/**
 * Patient Portal — Visual Preparation Shell ONLY (Phase 6 scheduled).
 * Intentionally displays ZERO patient records, ZERO PHI, ZERO appointments,
 * ZERO prescriptions, ZERO lab results, and ZERO attachments.
 */

if (!defined('ABSPATH')) {
    exit;
}

$d     = isset($cms_dash) && is_array($cms_dash) ? $cms_dash : [];
$is_ar = !empty($d['is_ar']);
$name  = (string) ($d['user_name'] ?? '');

$tr = static function (string $ar, string $en) use ($is_ar): string {
    return $is_ar ? $ar : $en;
};
?>
<div class="cms-dash-header">
    <div>
        <h1 class="cms-dash-title"><?php echo esc_html($tr('بوابة المريض — قيد التجهيز', 'Patient Portal — Interface Preview')); ?></h1>
        <p class="cms-dash-subtitle">
            <?php echo esc_html($is_ar
                ? sprintf('أهلاً %s. تم تجهيز هيكل بوابة المريض تمهيداً للمرحلة السادسة.', $name)
                : sprintf('Welcome, %s. The Patient Portal visual shell is prepared for Phase 6.', $name)); ?>
        </p>
    </div>
</div>

<div class="cms-panel">
    <h2 class="cms-panel-title" style="margin-bottom:10px;">
        <?php echo esc_html($tr('الوظائف الطبية للمريض غير مفعّلة بعد', 'Patient Medical Access Not Yet Enabled')); ?>
    </h2>
    <p class="cms-section-lead" style="margin-bottom:20px;">
        <?php echo esc_html($tr(
            'وفق خطة الترحيل المعتمدة، سيتم تفعيل عرض المواعيد والسجل الطبي والروشتات ونتائج التحاليل والمرفقات والمراسلات الآمنة في المرحلة السادسة بعد اكتمال اختبارات الأمان والموافقات الطبية.',
            'Per the approved roadmap, patient appointments, medical records, prescriptions, lab results, attachments, and secure messaging will be enabled in Phase 6 after backend security and consent workflows are verified.'
        )); ?>
    </p>

    <div class="cms-kpi-grid">
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('المواعيد', 'Appointments')); ?></p>
            <p class="cms-code-meta"><?php echo esc_html($tr('المرحلة 6', 'Phase 6')); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('السجل الطبي', 'Medical Records')); ?></p>
            <p class="cms-code-meta"><?php echo esc_html($tr('المرحلة 6', 'Phase 6')); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('الروشتات والتحاليل', 'Rx & Lab Results')); ?></p>
            <p class="cms-code-meta"><?php echo esc_html($tr('المرحلة 6', 'Phase 6')); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('المرفقات والمراسلة', 'Files & Inbox')); ?></p>
            <p class="cms-code-meta"><?php echo esc_html($tr('المرحلة 6', 'Phase 6')); ?></p>
        </div>
    </div>
</div>
