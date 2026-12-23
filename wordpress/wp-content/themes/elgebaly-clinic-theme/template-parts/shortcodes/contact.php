<?php

declare(strict_types=1);

/**
 * Presentation override for [clinic_contact].
 * Reuses clinic-exterior.jpg and submits strictly to plugin admin-post.php handler.
 */

if (!defined('ABSPATH')) {
    exit;
}

$ctx           = isset($cms_ctx) && is_array($cms_ctx) ? $cms_ctx : [];
$is_ar         = !empty($ctx['is_ar']);
$settings      = isset($ctx['settings']) && is_array($ctx['settings']) ? $ctx['settings'] : [];
$branch        = isset($ctx['branch']) && is_array($ctx['branch']) ? $ctx['branch'] : [];
$working_hours = (string) ($ctx['working_hours'] ?? '');
$sent          = !empty($ctx['sent']);
$error_text    = (string) ($ctx['error_text'] ?? '');
$action_url    = (string) ($ctx['action_url'] ?? admin_url('admin-post.php'));
$page_url      = (string) ($ctx['page_url'] ?? elgebaly_clinic_page_url('contact'));
$nonce_html    = (string) ($ctx['nonce_html'] ?? '');
$exterior_img  = elgebaly_clinic_image_url('clinic-exterior.jpg');

$tr = static function (string $ar, string $en) use ($is_ar): string {
    return $is_ar ? $ar : $en;
};

$phone    = (string) ($branch['phone'] ?? '+20 100 000 0000');
$whatsapp = (string) ($branch['whatsapp'] ?? '+20 100 000 0000');
$address  = $tr(
    (string) ($branch['address_ar'] ?? 'سيتم إضافة عنوان العيادة بمعرفة إدارة العيادة.'),
    (string) ($branch['address_en'] ?? 'Clinic address will be added by clinic administration.')
);
$maps_placeholder = (string) ($branch['maps_embed_placeholder'] ?? '');
$emergency_notice = $tr(
    (string) ($settings['emergencyNoticeAr'] ?? 'في الحالات الطارئة يرجى التوجه لأقرب مستشفى طوارئ فوراً.'),
    (string) ($settings['emergencyNoticeEn'] ?? 'For medical emergencies, please go to the nearest emergency department immediately.')
);
?>
<section class="cms-section">
    <div class="cms-container">
        <div class="cms-contact-grid">
            <div class="cms-contact-info">
                <p class="cms-eyebrow cms-eyebrow-teal"><?php echo esc_html($tr('تواصل معنا', 'Get in Touch')); ?></p>
                <h1 class="cms-section-title" style="margin-bottom:22px;"><?php echo esc_html($tr('بيانات العيادة والموقع', 'Clinic Location & Contact')); ?></h1>

                <div class="cms-media-card">
                    <?php if ($exterior_img !== ''): ?>
                        <img
                            src="<?php echo esc_url($exterior_img); ?>"
                            alt="<?php echo esc_attr($tr('مبنى عيادة د. أسامة الجبالي', 'Clinic building exterior')); ?>"
                            style="height:200px;"
                            loading="lazy"
                            decoding="async"
                        />
                    <?php endif; ?>
                    <div class="cms-contact-items">
                        <div class="cms-contact-item">
                            <svg class="cms-contact-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                            </svg>
                            <div>
                                <p class="cms-contact-meta"><?php echo esc_html($tr('الهاتف', 'Phone')); ?></p>
                                <p class="cms-font-data" dir="ltr" style="font-weight:600;"><?php echo esc_html($phone); ?></p>
                            </div>
                        </div>

                        <div class="cms-contact-item">
                            <svg class="cms-contact-icon cms-contact-icon-teal" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                            </svg>
                            <div>
                                <p class="cms-contact-meta"><?php echo esc_html($tr('واتساب العيادة', 'WhatsApp')); ?></p>
                                <p class="cms-font-data" dir="ltr" style="font-weight:600;"><?php echo esc_html($whatsapp); ?></p>
                            </div>
                        </div>

                        <div class="cms-contact-item">
                            <svg class="cms-contact-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                                <circle cx="12" cy="10" r="3"></circle>
                            </svg>
                            <div>
                                <p class="cms-contact-meta"><?php echo esc_html($tr('العنوان (قابل للتحديث)', 'Address (Editable Placeholder)')); ?></p>
                                <p><?php echo esc_html($address); ?></p>
                            </div>
                        </div>

                        <div class="cms-contact-item">
                            <svg class="cms-contact-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"></circle>
                                <polyline points="12 6 12 12 16 14"></polyline>
                            </svg>
                            <div>
                                <p class="cms-contact-meta"><?php echo esc_html($tr('ساعات العمل', 'Working Hours')); ?></p>
                                <p><?php echo esc_html($working_hours); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="cms-map-placeholder">
                    <p style="font-weight:700;color:var(--cms-navy);margin-bottom:4px;">
                        <?php echo esc_html($tr('خريطة الموقع (مساحة مخصصة)', 'Location Map Placeholder')); ?>
                    </p>
                    <p class="cms-font-data">
                        <?php echo esc_html($maps_placeholder !== '' ? $maps_placeholder : $tr('يُضاف رابط الموقع الجغرافي من إعدادات الفرع.', 'Add verified coordinates or map URL in Branch Settings.')); ?>
                    </p>
                </div>
            </div>

            <div class="cms-contact-form-wrap cms-card cms-card-lg">
                <h2 class="cms-section-title" style="font-size:1.375rem;"><?php echo esc_html($tr('أرسل استفساراً للعيادة', 'Send an Inquiry')); ?></h2>
                <p class="cms-section-lead" style="margin-bottom:22px;">
                    <?php echo esc_html($tr(
                        'للاستفسارات غير الطارئة، يرجى تعبئة النموذج التالي وسيتواصل معك فريق الاستقبال.',
                        'For non-emergency inquiries, submit the form below and our team will respond.'
                    )); ?>
                </p>

                <?php if ($sent): ?>
                    <div class="cms-alert cms-alert-success" role="status">
                        <?php echo esc_html($tr('تم استلام رسالتك بنجاح.', 'Your inquiry has been received.')); ?>
                    </div>
                <?php endif; ?>

                <?php if ($error_text !== ''): ?>
                    <div class="cms-alert cms-alert-error" role="alert">
                        <?php echo esc_html($error_text); ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
                    <input type="hidden" name="action" value="cms_public_contact" />
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url($page_url); ?>" />
                    <?php echo $nonce_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

                    <div class="cms-honeypot" aria-hidden="true">
                        <label for="cms-ct-hp">Website</label>
                        <input id="cms-ct-hp" type="text" name="clinic_website" tabindex="-1" autocomplete="off" />
                    </div>

                    <div class="cms-form-grid-2">
                        <div class="cms-field">
                            <label class="cms-label" for="cms-ct-name"><?php echo esc_html($tr('الاسم *', 'Full Name *')); ?></label>
                            <input id="cms-ct-name" type="text" name="full_name" class="cms-input" required maxlength="191" />
                        </div>
                        <div class="cms-field">
                            <label class="cms-label" for="cms-ct-phone"><?php echo esc_html($tr('رقم الهاتف *', 'Phone *')); ?></label>
                            <input id="cms-ct-phone" type="tel" name="phone" class="cms-input cms-font-data" dir="ltr" required maxlength="30" />
                        </div>
                    </div>

                    <div class="cms-field">
                        <label class="cms-label" for="cms-ct-email"><?php echo esc_html($tr('البريد الإلكتروني', 'Email')); ?></label>
                        <input id="cms-ct-email" type="email" name="email" class="cms-input" dir="ltr" maxlength="191" />
                    </div>

                    <div class="cms-field">
                        <label class="cms-label" for="cms-ct-msg"><?php echo esc_html($tr('الرسالة *', 'Message *')); ?></label>
                        <textarea id="cms-ct-msg" name="message" class="cms-textarea" required maxlength="1500" rows="5"></textarea>
                    </div>

                    <div>
                        <button type="submit" class="cms-btn cms-btn-primary">
                            <?php echo esc_html($tr('إرسال الرسالة', 'Send Message')); ?>
                        </button>
                    </div>
                </form>

                <div class="cms-emergency-note">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;margin-top:2px;" aria-hidden="true">
                        <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                        <line x1="12" y1="9" x2="12" y2="13"></line>
                        <line x1="12" y1="17" x2="12.01" y2="17"></line>
                    </svg>
                    <span><?php echo esc_html($emergency_notice); ?></span>
                </div>
            </div>
        </div>
    </div>
</section>
