<?php

declare(strict_types=1);

/**
 * Presentation override for [clinic_doctor_intro].
 * Displays verified fields or explicit placeholders only — ZERO invented credentials.
 */

if (!defined('ABSPATH')) {
    exit;
}

$ctx       = isset($cms_ctx) && is_array($cms_ctx) ? $cms_ctx : [];
$is_ar     = !empty($ctx['is_ar']);
$mode      = ($ctx['mode'] ?? 'compact') === 'full' ? 'full' : 'compact';
$doctor    = isset($ctx['doctor']) && is_array($ctx['doctor']) ? $ctx['doctor'] : [];
$about_url = (string) ($ctx['about_url'] ?? elgebaly_clinic_page_url('about'));

$tr = static function (string $ar, string $en) use ($is_ar): string {
    return $is_ar ? $ar : $en;
};

$doc_name  = $tr((string) ($doctor['full_name_ar'] ?? 'د. أسامة الجبالي'), (string) ($doctor['full_name_en'] ?? 'Dr. Osama El-Gebaly'));
$specialty = $tr((string) ($doctor['specialty_ar'] ?? 'باطنة عامة'), (string) ($doctor['specialty_en'] ?? 'Internal Medicine'));
$bio       = $tr(
    (string) ($doctor['bio_ar'] ?? 'ملف عيادة الباطنة العامة. السيرة الذاتية والمؤهلات الرسمية تُضاف بمعرفة الدكتور.'),
    (string) ($doctor['bio_en'] ?? 'Internal Medicine clinic profile. Official biography and credentials will be entered by the doctor.')
);
$qualifications = isset($doctor['qualifications']) && is_array($doctor['qualifications']) ? $doctor['qualifications'] : [];
$achievements   = isset($doctor['achievements']) && is_array($doctor['achievements']) ? $doctor['achievements'] : [];
$experience     = (string) ($doctor['experience_placeholder'] ?? '[Add verified years of experience]');
?>
<?php if ($mode === 'compact'): ?>
<section class="cms-section">
    <div class="cms-container">
        <div class="cms-doctor-grid">
            <div class="cms-doctor-aside">
                <div class="cms-portrait-card cms-portrait-card-compact">
                    <div class="cms-portrait-top">
                        <span><?php echo esc_html($specialty); ?></span>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M4.8 2.3A.3.3 0 1 0 5 2H4a2 2 0 0 0-2 2v5a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6V4a2 2 0 0 0-2-2h-1a.2.2 0 1 0 .3.3"></path>
                            <path d="M8 15v1a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6v-4"></path>
                            <circle cx="20" cy="10" r="2"></circle>
                        </svg>
                    </div>
                    <div class="cms-portrait-center">
                        <div class="cms-monogram" aria-hidden="true"><?php echo esc_html($is_ar ? 'د.أ' : 'OE'); ?></div>
                        <p class="cms-portrait-name"><?php echo esc_html($doc_name); ?></p>
                        <p class="cms-portrait-note"><?php echo esc_html($tr('مساحة مخصصة للصورة الشخصية المعتمدة للطبيب', 'Placeholder for verified physician portrait')); ?></p>
                    </div>
                    <div class="cms-portrait-foot">
                        <?php echo esc_html($tr('يمكن تحديث الصورة والمؤهلات من لوحة الإدارة.', 'Portrait and credentials editable via Admin Settings.')); ?>
                    </div>
                </div>
            </div>

            <div class="cms-doctor-body">
                <p class="cms-eyebrow"><?php echo esc_html($tr('الطبيب المعالج', 'Attending Physician')); ?></p>
                <h2 class="cms-section-title"><?php echo esc_html($doc_name); ?></h2>
                <p class="cms-section-lead"><?php echo esc_html($bio); ?></p>

                <div class="cms-transparency-note">
                    <?php echo esc_html($tr(
                        'ملاحظة شفافية: لا يتم عرض أي شهادات أو مؤهلات غير معتمدة. الحقول المخصصة للمؤهلات والخبرات جاهزة للإضافة والتعديل بعد تزويد البيانات الموثقة.',
                        'Verification notice: No unverified credentials or degrees are displayed. Editable credential fields are ready once verified details are provided.'
                    )); ?>
                </div>

                <a class="cms-link-inline" href="<?php echo esc_url($about_url); ?>">
                    <span><?php echo esc_html($tr('عرض الملف الكامل للطبيب', 'View full physician profile')); ?></span>
                    <span class="cms-dir-arrow" aria-hidden="true">&rarr;</span>
                </a>
            </div>
        </div>
    </div>
</section>
<?php else: ?>
<section class="cms-section">
    <div class="cms-container cms-container-narrow">
        <p class="cms-eyebrow"><?php echo esc_html($tr('عن الطبيب والعيادة', 'About the Physician')); ?></p>
        <h1 class="cms-section-title" style="margin-bottom: 28px;"><?php echo esc_html($doc_name); ?></h1>

        <div class="cms-doctor-grid cms-doctor-grid-full">
            <div class="cms-doctor-aside">
                <div class="cms-portrait-card">
                    <div class="cms-portrait-top">
                        <span><?php echo esc_html($specialty); ?></span>
                    </div>
                    <div class="cms-portrait-center">
                        <div class="cms-monogram" aria-hidden="true"><?php echo esc_html($is_ar ? 'د.أ' : 'OE'); ?></div>
                        <p class="cms-portrait-name"><?php echo esc_html($doc_name); ?></p>
                        <p class="cms-portrait-note"><?php echo esc_html($specialty); ?></p>
                    </div>
                    <div class="cms-portrait-foot">
                        <?php echo esc_html($tr('صورة شخصية تجريبية — قابلة للاستبدال من لوحة الإدارة.', 'Portrait placeholder — replace from Admin Settings.')); ?>
                    </div>
                </div>
            </div>

            <div class="cms-doctor-body cms-stack">
                <div class="cms-card">
                    <h2 class="cms-pillar-title"><?php echo esc_html($tr('السيرة المهنية', 'Biography')); ?></h2>
                    <p class="cms-section-lead"><?php echo esc_html($bio); ?></p>
                </div>

                <div class="cms-card">
                    <h2 class="cms-pillar-title"><?php echo esc_html($tr('المؤهلات العلمية (حقول قابلة للتحديث)', 'Qualifications (Editable Placeholders)')); ?></h2>
                    <ul class="cms-clean-list">
                        <?php foreach ($qualifications as $item): ?>
                            <li><?php echo esc_html((string) $item); ?></li>
                        <?php endforeach; ?>
                        <?php if (empty($qualifications)): ?>
                            <li><?php echo esc_html('[Add verified qualification]'); ?></li>
                        <?php endif; ?>
                    </ul>
                </div>

                <div class="cms-card">
                    <h2 class="cms-pillar-title"><?php echo esc_html($tr('الخبرة الطبية', 'Medical Experience')); ?></h2>
                    <p class="cms-section-lead"><?php echo esc_html($experience); ?></p>
                </div>

                <div class="cms-card">
                    <h2 class="cms-pillar-title"><?php echo esc_html($tr('الإنجازات والعضويات (قابلة للتحديث)', 'Achievements & Memberships (Editable)')); ?></h2>
                    <ul class="cms-clean-list">
                        <?php foreach ($achievements as $item): ?>
                            <li><?php echo esc_html((string) $item); ?></li>
                        <?php endforeach; ?>
                        <?php if (empty($achievements)): ?>
                            <li><?php echo esc_html('[Add verified achievements]'); ?></li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>
