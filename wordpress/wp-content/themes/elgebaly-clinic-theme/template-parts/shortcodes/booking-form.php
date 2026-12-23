<?php

declare(strict_types=1);

/**
 * Presentation override for [clinic_booking_form].
 * Zero booking/SQL/security logic here — posts strictly to plugin admin-post.php handler
 * with server-verified CSRF nonce and honeypot field.
 */

if (!defined('ABSPATH')) {
    exit;
}

$ctx            = isset($cms_ctx) && is_array($cms_ctx) ? $cms_ctx : [];
$is_ar          = !empty($ctx['is_ar']);
$lang           = (string) ($ctx['lang'] ?? 'ar');
$today          = (string) ($ctx['today'] ?? gmdate('Y-m-d'));
$selected_date  = (string) ($ctx['selected_date'] ?? $today);
$allow_waitlist = !empty($ctx['allow_waitlist']);
$doctor_id      = isset($ctx['doctor_id']) ? (int) $ctx['doctor_id'] : 0;
$branch_id      = isset($ctx['branch_id']) ? (int) $ctx['branch_id'] : 0;
$slots          = isset($ctx['slots']) && is_array($ctx['slots']) ? $ctx['slots'] : [];
$slots_closed   = !empty($ctx['slots_closed']);
$confirmation   = isset($ctx['confirmation']) && is_array($ctx['confirmation']) ? $ctx['confirmation'] : null;
$error_text     = (string) ($ctx['error_text'] ?? '');
$action_url     = (string) ($ctx['action_url'] ?? admin_url('admin-post.php'));
$page_url       = (string) ($ctx['page_url'] ?? elgebaly_clinic_page_url('booking'));
$nonce_html     = (string) ($ctx['nonce_html'] ?? '');

$tr = static function (string $ar, string $en) use ($is_ar): string {
    return $is_ar ? $ar : $en;
};
?>
<section class="cms-section">
    <div class="cms-container cms-container-booking">
        <p class="cms-eyebrow"><?php echo esc_html($tr('نظام حجز المواعيد', 'Online Scheduling')); ?></p>
        <h1 class="cms-section-title"><?php echo esc_html($tr('احجز موعدك بالعيادة', 'Book Your Appointment')); ?></h1>
        <p class="cms-section-lead" style="margin-bottom:28px;">
            <?php echo esc_html($tr(
                'اختر التاريخ والوقت المتاحين وأدخل بياناتك لإرسال طلب الحجز. سيتم تأكيد الموعد من مكتب الاستقبال.',
                'Select an available date and time slot to submit your booking request. Our reception desk will confirm your appointment.'
            )); ?>
        </p>

        <?php if ($confirmation): ?>
            <div class="cms-card cms-confirmation-card">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="var(--cms-teal)" stroke-width="2" style="margin:0 auto 12px;" aria-hidden="true">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                    <polyline points="22 4 12 14.01 9 11.01"></polyline>
                </svg>
                <h2 class="cms-section-title" style="font-size:1.375rem;">
                    <?php echo esc_html(!empty($confirmation['is_waiting_list'])
                        ? $tr('تم إضافتك إلى قائمة الانتظار بنجاح', 'Added to Waiting List')
                        : $tr('تم استلام طلب الحجز بنجاح', 'Booking Request Submitted')); ?>
                </h2>
                <p class="cms-section-lead" style="margin-inline:auto;">
                    <?php echo esc_html($tr('احتفظ برقم الحجز المرجعي التالي:', 'Please keep this booking reference code:')); ?>
                </p>
                <div class="cms-confirmation-code"><?php echo esc_html((string) ($confirmation['booking_code'] ?? '')); ?></div>
                <p class="cms-font-data" style="color:var(--cms-slate-600);margin-bottom:24px;">
                    <?php echo esc_html((string) ($confirmation['appointment_date'] ?? '')); ?>
                    &middot;
                    <?php echo esc_html((string) ($confirmation['start_time'] ?? '')); ?>
                </p>
                <a class="cms-btn cms-btn-primary" href="<?php echo esc_url($page_url); ?>">
                    <?php echo esc_html($tr('حجز موعد آخر', 'Book Another Appointment')); ?>
                </a>
            </div>
        <?php else: ?>
            <div class="cms-card cms-card-lg">
                <?php if ($error_text !== ''): ?>
                    <div class="cms-alert cms-alert-error" role="alert">
                        <?php echo esc_html($error_text); ?>
                    </div>
                <?php endif; ?>

                <!-- Step 1: Standard GET date/waitlist lookup (works with or without JS on InfinityFree) -->
                <form method="get" action="<?php echo esc_url($page_url); ?>" class="cms-date-picker-bar" data-cms-date-form>
                    <input type="hidden" name="lang" value="<?php echo esc_attr($lang); ?>" />
                    <div class="cms-field">
                        <label class="cms-label" for="cms-booking-date">
                            <?php echo esc_html($tr('تاريخ الموعد', 'Appointment Date')); ?>
                        </label>
                        <input
                            id="cms-booking-date"
                            type="date"
                            name="booking_date"
                            class="cms-input cms-font-data"
                            min="<?php echo esc_attr($today); ?>"
                            value="<?php echo esc_attr($selected_date); ?>"
                            required
                        />
                    </div>
                    <label class="cms-checkbox-inline">
                        <input type="checkbox" name="waitlist" value="1" <?php checked($allow_waitlist); ?> />
                        <span><?php echo esc_html($tr('السماح بقائمة الانتظار للأوقات المحجوزة', 'Allow waiting list for booked slots')); ?></span>
                    </label>
                    <button type="submit" class="cms-btn cms-btn-outline cms-btn-sm">
                        <?php echo esc_html($tr('عرض المواعيد', 'Show Slots')); ?>
                    </button>
                </form>

                <!-- Step 2: Authenticated POST submission handled by ClinicCMS\PublicSite\PublicSiteService -->
                <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
                    <input type="hidden" name="action" value="cms_public_book" />
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url(add_query_arg('booking_date', $selected_date, $page_url)); ?>" />
                    <input type="hidden" name="appointment_date" value="<?php echo esc_attr($selected_date); ?>" />
                    <input type="hidden" name="doctor_id" value="<?php echo esc_attr((string) $doctor_id); ?>" />
                    <input type="hidden" name="branch_id" value="<?php echo esc_attr((string) $branch_id); ?>" />
                    <?php if ($allow_waitlist): ?>
                        <input type="hidden" name="allow_waiting_list" value="1" />
                    <?php endif; ?>
                    <?php echo $nonce_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

                    <div class="cms-honeypot" aria-hidden="true">
                        <label for="cms-bk-hp">Website</label>
                        <input id="cms-bk-hp" type="text" name="clinic_website" tabindex="-1" autocomplete="off" />
                    </div>

                    <div class="cms-field">
                        <span class="cms-label"><?php echo esc_html($tr('المواعيد المتاحة ليوم', 'Available Slots for')); ?> <span class="cms-font-data"><?php echo esc_html($selected_date); ?></span></span>
                        <?php if ($slots_closed || empty($slots)): ?>
                            <div class="cms-alert cms-alert-warn" style="margin-bottom:0;">
                                <?php echo esc_html($tr('العيادة مغلقة في هذا اليوم. يرجى اختيار يوم آخر.', 'The clinic is closed on this day. Please pick another date.')); ?>
                            </div>
                        <?php else: ?>
                            <div class="cms-slot-grid" role="radiogroup" aria-label="<?php echo esc_attr($tr('المواعيد المتاحة', 'Available Time Slots')); ?>">
                                <?php foreach ($slots as $slot): ?>
                                    <?php
                                    $start     = (string) ($slot['start_time'] ?? '');
                                    $available = !empty($slot['available']);
                                    $disabled  = !$available && !$allow_waitlist;
                                    $cls       = $disabled ? ' is-booked' : (!$available ? ' is-waitlist' : '');
                                    $slot_id   = 'cms-slot-' . preg_replace('/[^0-9]/', '', $start);
                                    ?>
                                    <label class="cms-slot-option<?php echo esc_attr($cls); ?>" for="<?php echo esc_attr($slot_id); ?>">
                                        <input
                                            id="<?php echo esc_attr($slot_id); ?>"
                                            type="radio"
                                            name="start_time"
                                            value="<?php echo esc_attr($start); ?>"
                                            <?php echo $disabled ? 'disabled' : 'required'; ?>
                                        />
                                        <span class="cms-slot-label"><?php echo esc_html($start); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="cms-form-grid-2">
                        <div class="cms-field">
                            <label class="cms-label" for="cms-bk-visit-type"><?php echo esc_html($tr('نوع الزيارة', 'Visit Type')); ?></label>
                            <select id="cms-bk-visit-type" name="visit_type" class="cms-select">
                                <option value="consultation"><?php echo esc_html($tr('استشارة باطنة جديدة', 'New Consultation')); ?></option>
                                <option value="follow_up"><?php echo esc_html($tr('إعادة / متابعة', 'Follow-Up')); ?></option>
                                <option value="chronic_care"><?php echo esc_html($tr('متابعة أمراض مزمنة', 'Chronic Disease Follow-Up')); ?></option>
                            </select>
                        </div>
                        <div class="cms-field">
                            <label class="cms-label" for="cms-bk-reason"><?php echo esc_html($tr('سبب الزيارة (اختياري)', 'Reason for Visit (optional)')); ?></label>
                            <input id="cms-bk-reason" type="text" name="reason" class="cms-input" maxlength="200" />
                        </div>
                    </div>

                    <div class="cms-form-grid-2">
                        <div class="cms-field">
                            <label class="cms-label" for="cms-bk-name"><?php echo esc_html($tr('الاسم الكامل للمريض *', 'Patient Full Name *')); ?></label>
                            <input id="cms-bk-name" type="text" name="patient_name" class="cms-input" required maxlength="191" />
                        </div>
                        <div class="cms-field">
                            <label class="cms-label" for="cms-bk-phone"><?php echo esc_html($tr('رقم الهاتف *', 'Phone Number *')); ?></label>
                            <input id="cms-bk-phone" type="tel" name="patient_phone" class="cms-input cms-font-data" dir="ltr" required maxlength="30" />
                        </div>
                    </div>

                    <div class="cms-field">
                        <label class="cms-label" for="cms-bk-email"><?php echo esc_html($tr('البريد الإلكتروني (اختياري)', 'Email (optional)')); ?></label>
                        <input id="cms-bk-email" type="email" name="patient_email" class="cms-input" dir="ltr" maxlength="191" />
                    </div>

                    <div>
                        <button type="submit" class="cms-btn cms-btn-primary" <?php echo ($slots_closed || empty($slots)) ? 'disabled' : ''; ?>>
                            <?php echo esc_html($tr('تأكيد طلب الحجز', 'Submit Booking Request')); ?>
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</section>
