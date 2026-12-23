<?php

declare(strict_types=1);

/**
 * Phase 6 Patient Portal Template (Presentation-only).
 * Receives sanitized, server-authorized $cms_dash from DashboardController / PatientPortalService.
 * ZERO database access, ZERO $_POST access, ZERO service calls, ZERO polling or WebSockets.
 */

if (!defined('ABSPATH')) {
    exit;
}

$d              = isset($cms_dash) && is_array($cms_dash) ? $cms_dash : [];
$is_ar          = !empty($d['is_ar']);
$lang           = (string) ($d['lang'] ?? 'ar');
$active_tab     = (string) ($d['active_tab'] ?? 'overview');
$portal_url     = (string) ($d['portal_url'] ?? elgebaly_clinic_page_url('portal'));
$booking_url    = (string) ($d['booking_url'] ?? elgebaly_clinic_page_url('booking'));
$lang_url_ar    = (string) ($d['lang_url_ar'] ?? add_query_arg(['tab' => $active_tab, 'lang' => 'ar'], $portal_url));
$lang_url_en    = (string) ($d['lang_url_en'] ?? add_query_arg(['tab' => $active_tab, 'lang' => 'en'], $portal_url));
$action_url     = (string) ($d['action_url'] ?? admin_url('admin-post.php'));
$logout_url     = (string) ($d['logout_url'] ?? wp_logout_url());
$status_labels  = isset($d['status_labels']) && is_array($d['status_labels']) ? $d['status_labels'] : [];
$consent_labels = isset($d['consent_labels']) && is_array($d['consent_labels']) ? $d['consent_labels'] : [];
$data           = isset($d['data']) && is_array($d['data']) ? $d['data'] : [];

$tr = static function (string $ar, string $en) use ($is_ar): string {
    return $is_ar ? $ar : $en;
};

$status_label = static function (string $key) use ($status_labels, $is_ar): string {
    if (isset($status_labels[$key])) {
        return $is_ar ? (string) $status_labels[$key]['ar'] : (string) $status_labels[$key]['en'];
    }
    return $key;
};

$current_tab_url = add_query_arg(['tab' => $active_tab, 'lang' => $lang], $portal_url);
$linked          = !empty($data['linked']);

if (!$linked):
    $link_reason = (string) ($data['link_reason'] ?? 'unlinked');
    $link_error  = (string) ($data['link_error'] ?? '');
?>
    <div class="cms-dash-header">
        <div>
            <h1 class="cms-dash-title"><?php echo esc_html($tr('بوابة المريض', 'Patient Portal')); ?></h1>
            <p class="cms-dash-subtitle"><?php echo esc_html((string) ($data['user_email'] ?? '')); ?></p>
        </div>
    </div>

    <section class="cms-panel">
        <div class="cms-alert cms-alert-error" role="alert">
            <strong><?php echo esc_html($tr('تعذر التحقق من ربط الحساب الطبي', 'Unable to Verify Patient Record Link')); ?></strong>
            <p style="margin-top:6px;">
                <?php
                if ($link_reason === 'ambiguous_link') {
                    echo esc_html($tr(
                        'يوجد تعارض في ربط حسابك بأكثر من ملف مريض. يرجى التواصل مع إدارة العيادة لحل الربط قبل عرض أي بيانات طبية.',
                        'Your account appears linked to multiple patient profiles. Access is blocked by default until administration resolves the conflict.'
                    ));
                } elseif ($link_reason === 'inactive_patient') {
                    echo esc_html($tr(
                        'ملف المريض المرتبط بحسابك غير نشط حالياً. يرجى التواصل مع الاستقبال.',
                        'Your linked patient profile is not active. Please contact clinic reception.'
                    ));
                } else {
                    echo esc_html($tr(
                        'حسابك غير مرتبط حالياً بملف مريض داخل العيادة. يرجى التواصل مع الاستقبال لإتمام الربط الآمن.',
                        'Your account is not yet linked to a clinic patient profile. Please contact reception to complete account verification.'
                    ));
                }
                ?>
            </p>
            <?php if ($link_error !== ''): ?>
                <p class="cms-code-meta" style="margin-top:6px;"><?php echo esc_html($link_error); ?></p>
            <?php endif; ?>
        </div>
        <div class="cms-inline-form" style="margin-top:16px;">
            <a class="cms-btn cms-btn-outline" href="<?php echo esc_url(elgebaly_clinic_page_url('contact')); ?>">
                <?php echo esc_html($tr('تواصل مع العيادة', 'Contact Clinic')); ?>
            </a>
            <a class="cms-btn cms-btn-outline" href="<?php echo esc_url($logout_url); ?>">
                <?php echo esc_html($tr('تسجيل الخروج', 'Sign Out')); ?>
            </a>
        </div>
    </section>
<?php
    return;
endif;

$profile          = isset($data['profile']) && is_array($data['profile']) ? $data['profile'] : [];
$consents_flags   = isset($data['consents_flags']) && is_array($data['consents_flags']) ? $data['consents_flags'] : [];
$has_emr_consent  = !empty($consents_flags['medical_record_storage']);
$has_msg_consent  = !empty($consents_flags['electronic_communication']);
$has_upl_consent  = !empty($consents_flags['medical_document_uploads']);
$storage_verified = !empty($data['storage_verified']);
$kpis             = isset($data['kpis']) && is_array($data['kpis']) ? $data['kpis'] : [];
$upcoming_appts   = isset($data['upcoming_appointments']) && is_array($data['upcoming_appointments']) ? $data['upcoming_appointments'] : [];
$past_appts       = isset($data['past_appointments']) && is_array($data['past_appointments']) ? $data['past_appointments'] : [];
$history          = isset($data['medical_history']) && is_array($data['medical_history']) ? $data['medical_history'] : null;
$visits           = isset($data['visits']) && is_array($data['visits']) ? $data['visits'] : [];
$prescriptions    = isset($data['prescriptions']) && is_array($data['prescriptions']) ? $data['prescriptions'] : [];
$lab_orders       = isset($data['lab_orders']) && is_array($data['lab_orders']) ? $data['lab_orders'] : [];
$lab_results      = isset($data['lab_results']) && is_array($data['lab_results']) ? $data['lab_results'] : [];
$follow_ups       = isset($data['follow_ups']) && is_array($data['follow_ups']) ? $data['follow_ups'] : [];
$attachments      = isset($data['attachments']) && is_array($data['attachments']) ? $data['attachments'] : [];
$conversations    = isset($data['conversations']) && is_array($data['conversations']) ? $data['conversations'] : [];
$active_conv      = isset($data['active_conv']) && is_array($data['active_conv']) ? $data['active_conv'] : null;
$active_messages  = isset($data['active_messages']) && is_array($data['active_messages']) ? $data['active_messages'] : [];
$messages_error   = (string) ($data['messages_error'] ?? '');
$consent_data     = isset($data['consent_data']) && is_array($data['consent_data']) ? $data['consent_data'] : [];
$notifications    = isset($data['notifications']) && is_array($data['notifications']) ? $data['notifications'] : [];

$doctor_display = $is_ar
    ? ((string) ($profile['doctor_name_ar'] ?? '') ?: (string) ($profile['doctor_name_en'] ?? ''))
    : ((string) ($profile['doctor_name_en'] ?? '') ?: (string) ($profile['doctor_name_ar'] ?? ''));
$branch_display = $is_ar
    ? ((string) ($profile['branch_name_ar'] ?? '') ?: (string) ($profile['branch_name_en'] ?? ''))
    : ((string) ($profile['branch_name_en'] ?? '') ?: (string) ($profile['branch_name_ar'] ?? ''));
$consents_tab_url = add_query_arg(['tab' => 'consents', 'lang' => $lang], $portal_url);

$render_consent_gate = static function () use ($tr, $consents_tab_url): void {
?>
    <section class="cms-panel">
        <div class="cms-alert cms-alert-error" role="status">
            <strong><?php echo esc_html($tr('موافقة حفظ السجل الطبي مطلوبة', 'Medical Record Storage Consent Required')); ?></strong>
            <p style="margin-top:6px;">
                <?php echo esc_html($tr(
                    'للاطلاع على التاريخ الطبي والزيارات والروشتات والتحاليل، يرجى تفعيل موافقة حفظ السجل الطبي من صفحة الموافقات والخصوصية.',
                    'To view your medical history, visits, prescriptions, and lab results, please activate medical record storage consent in the Consents & Privacy tab.'
                )); ?>
            </p>
        </div>
        <div style="margin-top:14px;">
            <a class="cms-btn cms-btn-primary" href="<?php echo esc_url($consents_tab_url); ?>">
                <?php echo esc_html($tr('إدارة الموافقات والخصوصية', 'Manage Consents & Privacy')); ?>
            </a>
        </div>
    </section>
<?php
};
?>

<div class="cms-dash-header">
    <div>
        <h1 class="cms-dash-title"><?php echo esc_html($tr('بوابة المريض', 'Patient Portal')); ?></h1>
        <p class="cms-dash-subtitle">
            <span class="cms-code-meta"><?php echo esc_html((string) ($profile['patient_code'] ?? '')); ?></span>
            <?php if ($doctor_display !== ''): ?>
                · <?php echo esc_html($doctor_display); ?>
            <?php endif; ?>
        </p>
    </div>
    <div class="cms-inline-form">
        <a class="cms-btn cms-btn-outline" href="<?php echo esc_url($booking_url); ?>">
            <?php echo esc_html($tr('حجز موعد جديد', 'Book Appointment')); ?>
        </a>
    </div>
</div>

<?php if ($active_tab === 'overview'): ?>
    <div class="cms-kpi-grid">
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('المواعيد القادمة', 'Upcoming Appointments')); ?></p>
            <p class="cms-kpi-value"><?php echo esc_html((string) ((int) ($kpis['upcoming_appointments'] ?? 0))); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('الروشتات المسجلة', 'Prescriptions')); ?></p>
            <p class="cms-kpi-value is-accent"><?php echo esc_html((string) ((int) ($kpis['active_prescriptions'] ?? 0))); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('نتائج التحاليل', 'Lab Results')); ?></p>
            <p class="cms-kpi-value"><?php echo esc_html((string) ((int) ($kpis['lab_results'] ?? 0))); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('الرسائل غير المقروءة', 'Unread Messages')); ?></p>
            <p class="cms-kpi-value"><?php echo esc_html((string) ((int) ($kpis['unread_messages'] ?? 0))); ?></p>
        </div>
    </div>

    <?php if (!$has_emr_consent): ?>
        <div class="cms-alert cms-alert-error" role="status">
            <?php echo esc_html($tr(
                'موافقة حفظ السجل الطبي غير مفعّلة حالياً. قم بتفعيلها لعرض زياراتك وروشتاتك وتحاليلك.',
                'Medical record storage consent is currently inactive. Enable it in Consents & Privacy to view clinical records.'
            )); ?>
            <a class="cms-link-inline" href="<?php echo esc_url($consents_tab_url); ?>"><?php echo esc_html($tr('فتح الموافقات', 'Open Consents')); ?></a>
        </div>
    <?php endif; ?>

    <section class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('الطبيب المعالج والفرع', 'Assigned Doctor & Clinic Branch')); ?></h2>
            <a class="cms-link-inline" href="<?php echo esc_url(add_query_arg(['tab' => 'profile', 'lang' => $lang], $portal_url)); ?>">
                <?php echo esc_html($tr('عرض وتحديث بياناتي', 'View & Update Profile')); ?>
            </a>
        </div>
        <dl class="cms-dl-grid">
            <div>
                <dt><?php echo esc_html($tr('الاسم الكامل', 'Full Name')); ?></dt>
                <dd><?php echo esc_html((string) ($profile['full_name'] ?? '—')); ?></dd>
            </div>
            <div>
                <dt><?php echo esc_html($tr('رقم الملف', 'Patient Code')); ?></dt>
                <dd class="cms-code-meta"><?php echo esc_html((string) ($profile['patient_code'] ?? '—')); ?></dd>
            </div>
            <div>
                <dt><?php echo esc_html($tr('الطبيب المسؤول', 'Assigned Physician')); ?></dt>
                <dd><?php echo esc_html($doctor_display !== '' ? $doctor_display : '—'); ?></dd>
            </div>
            <div>
                <dt><?php echo esc_html($tr('الفرع', 'Branch')); ?></dt>
                <dd><?php echo esc_html($branch_display !== '' ? $branch_display : '—'); ?></dd>
            </div>
        </dl>
    </section>

    <section class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('المواعيد القادمة', 'Upcoming Appointments')); ?></h2>
            <a class="cms-link-inline" href="<?php echo esc_url(add_query_arg(['tab' => 'appointments', 'lang' => $lang], $portal_url)); ?>">
                <?php echo esc_html($tr('كل المواعيد', 'All Appointments')); ?>
            </a>
        </div>
        <?php if (empty($upcoming_appts)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد مواعيد قادمة حالياً.', 'No upcoming appointments scheduled.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html($tr('الكود', 'Code')); ?></th>
                            <th><?php echo esc_html($tr('التاريخ', 'Date')); ?></th>
                            <th><?php echo esc_html($tr('الوقت', 'Time')); ?></th>
                            <th><?php echo esc_html($tr('نوع الزيارة', 'Visit Type')); ?></th>
                            <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($upcoming_appts, 0, 5) as $ap): ?>
                            <tr>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($ap['booking_code'] ?? '')); ?></td>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($ap['appointment_date'] ?? '')); ?></td>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($ap['start_time'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($ap['visit_type'] ?? 'consultation')); ?></td>
                                <td><span class="cms-badge cms-badge-<?php echo esc_attr((string) ($ap['status'] ?? 'pending')); ?>"><?php echo esc_html($status_label((string) ($ap['status'] ?? 'pending'))); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if (!empty($notifications)): ?>
        <section class="cms-panel">
            <div class="cms-panel-head">
                <h2 class="cms-panel-title"><?php echo esc_html($tr('الإشعارات الأخيرة', 'Recent Notifications')); ?></h2>
            </div>
            <div class="cms-inbox-list">
                <?php foreach (array_slice($notifications, 0, 6) as $nf): ?>
                    <div class="cms-inbox-item<?php echo empty($nf['is_read']) ? ' is-active' : ''; ?>">
                        <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start;">
                            <div>
                                <strong><?php echo esc_html($is_ar ? (string) ($nf['title_ar'] ?? '') : (string) ($nf['title_en'] ?? '')); ?></strong>
                                <p style="font-size:0.8125rem;color:var(--cms-slate-600);margin-top:4px;"><?php echo esc_html($is_ar ? (string) ($nf['body_ar'] ?? '') : (string) ($nf['body_en'] ?? '')); ?></p>
                                <p class="cms-code-meta" style="margin-top:4px;"><?php echo esc_html((string) ($nf['created_at'] ?? '')); ?></p>
                            </div>
                            <?php if (empty($nf['is_read'])): ?>
                                <form method="post" action="<?php echo esc_url($action_url); ?>">
                                    <input type="hidden" name="action" value="cms_dash_action" />
                                    <input type="hidden" name="dash_action" value="patient_mark_notification_read" />
                                    <input type="hidden" name="redirect_to" value="<?php echo esc_attr($current_tab_url); ?>" />
                                    <input type="hidden" name="notification_id" value="<?php echo esc_attr((string) ((int) ($nf['id'] ?? 0))); ?>" />
                                    <?php wp_nonce_field('cms_clinic_dash_patient_mark_notification_read', '_cms_nonce'); ?>
                                    <button type="submit" class="cms-btn cms-btn-outline" style="padding:5px 10px;font-size:0.75rem;">
                                        <?php echo esc_html($tr('تمت القراءة', 'Mark Read')); ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

<?php elseif ($active_tab === 'profile'): ?>
    <section class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('البيانات الشخصية الأساسية', 'Personal Information')); ?></h2>
        </div>
        <dl class="cms-dl-grid">
            <div>
                <dt><?php echo esc_html($tr('الاسم الكامل', 'Full Name')); ?></dt>
                <dd><?php echo esc_html((string) ($profile['full_name'] ?? '—')); ?></dd>
            </div>
            <div>
                <dt><?php echo esc_html($tr('رقم الملف', 'Patient Code')); ?></dt>
                <dd class="cms-code-meta"><?php echo esc_html((string) ($profile['patient_code'] ?? '—')); ?></dd>
            </div>
            <div>
                <dt><?php echo esc_html($tr('تاريخ الميلاد', 'Date of Birth')); ?></dt>
                <dd class="cms-code-meta"><?php echo esc_html((string) ($profile['date_of_birth'] ?? '—')); ?></dd>
            </div>
            <div>
                <dt><?php echo esc_html($tr('النوع', 'Gender')); ?></dt>
                <dd><?php echo esc_html((string) ($profile['gender'] ?? 'unspecified')); ?></dd>
            </div>
            <div>
                <dt><?php echo esc_html($tr('الطبيب المعالج', 'Primary Doctor')); ?></dt>
                <dd><?php echo esc_html($doctor_display !== '' ? $doctor_display : '—'); ?></dd>
            </div>
            <div>
                <dt><?php echo esc_html($tr('حالة الملف', 'Account Status')); ?></dt>
                <dd><span class="cms-badge cms-badge-<?php echo esc_attr((string) ($profile['account_status'] ?? 'active')); ?>"><?php echo esc_html($status_label((string) ($profile['account_status'] ?? 'active'))); ?></span></dd>
            </div>
        </dl>
    </section>

    <section class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('تحديث بيانات التواصل والطوارئ', 'Update Contact & Emergency Details')); ?></h2>
        </div>
        <p class="cms-dash-subtitle" style="margin-bottom:14px;">
            <?php echo esc_html($tr(
                'يمكنك تحديث رقم الهاتف والبريد الإلكتروني والعنوان وبيانات الطوارئ فقط. لتعديل الاسم أو تاريخ الميلاد يرجى مراجعة الاستقبال.',
                'You may update your phone, email, address, and emergency contact details. Contact reception to correct identity fields.'
            )); ?>
        </p>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-form-grid">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="patient_update_profile" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_attr($current_tab_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_patient_update_profile', '_cms_nonce'); ?>

            <div class="cms-field">
                <label class="cms-label" for="pt-phone"><?php echo esc_html($tr('رقم الهاتف', 'Phone Number')); ?></label>
                <input id="pt-phone" class="cms-input" type="text" name="phone" required value="<?php echo esc_attr((string) ($profile['phone'] ?? '')); ?>" />
            </div>
            <div class="cms-field">
                <label class="cms-label" for="pt-email"><?php echo esc_html($tr('البريد الإلكتروني', 'Email Address')); ?></label>
                <input id="pt-email" class="cms-input" type="email" name="email" value="<?php echo esc_attr((string) ($profile['email'] ?? '')); ?>" />
            </div>
            <div class="cms-field" style="grid-column:1 / -1;">
                <label class="cms-label" for="pt-address"><?php echo esc_html($tr('العنوان', 'Address')); ?></label>
                <textarea id="pt-address" class="cms-textarea" name="address" rows="2"><?php echo esc_textarea((string) ($profile['address'] ?? '')); ?></textarea>
            </div>
            <div class="cms-field">
                <label class="cms-label" for="pt-ecn"><?php echo esc_html($tr('اسم شخص للطوارئ', 'Emergency Contact Name')); ?></label>
                <input id="pt-ecn" class="cms-input" type="text" name="emergency_contact_name" value="<?php echo esc_attr((string) ($profile['emergency_contact_name'] ?? '')); ?>" />
            </div>
            <div class="cms-field">
                <label class="cms-label" for="pt-ecp"><?php echo esc_html($tr('هاتف الطوارئ', 'Emergency Contact Phone')); ?></label>
                <input id="pt-ecp" class="cms-input" type="text" name="emergency_contact_phone" value="<?php echo esc_attr((string) ($profile['emergency_contact_phone'] ?? '')); ?>" />
            </div>
            <div style="grid-column:1 / -1;">
                <button type="submit" class="cms-btn cms-btn-primary">
                    <?php echo esc_html($tr('حفظ التعديلات', 'Save Contact Details')); ?>
                </button>
            </div>
        </form>
    </section>

<?php elseif ($active_tab === 'appointments'): ?>
    <section class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('المواعيد القادمة', 'Upcoming Appointments')); ?></h2>
            <a class="cms-btn cms-btn-primary" href="<?php echo esc_url($booking_url); ?>">
                <?php echo esc_html($tr('حجز موعد جديد', 'Book New Appointment')); ?>
            </a>
        </div>
        <?php if (empty($upcoming_appts)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد مواعيد قادمة.', 'No upcoming appointments found.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html($tr('الكود', 'Code')); ?></th>
                            <th><?php echo esc_html($tr('التاريخ', 'Date')); ?></th>
                            <th><?php echo esc_html($tr('الوقت', 'Time')); ?></th>
                            <th><?php echo esc_html($tr('النوع', 'Type')); ?></th>
                            <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                            <th><?php echo esc_html($tr('إجراء', 'Action')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($upcoming_appts as $ap): ?>
                            <tr>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($ap['booking_code'] ?? '')); ?></td>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($ap['appointment_date'] ?? '')); ?></td>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($ap['start_time'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($ap['visit_type'] ?? 'consultation')); ?></td>
                                <td>
                                    <span class="cms-badge cms-badge-<?php echo esc_attr((string) ($ap['status'] ?? 'pending')); ?>">
                                        <?php echo esc_html($status_label((string) ($ap['status'] ?? 'pending'))); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($ap['can_cancel'])): ?>
                                        <form method="post" action="<?php echo esc_url($action_url); ?>">
                                            <input type="hidden" name="action" value="cms_dash_action" />
                                            <input type="hidden" name="dash_action" value="patient_cancel_appointment" />
                                            <input type="hidden" name="redirect_to" value="<?php echo esc_attr($current_tab_url); ?>" />
                                            <input type="hidden" name="appointment_id" value="<?php echo esc_attr((string) ((int) ($ap['id'] ?? 0))); ?>" />
                                            <?php wp_nonce_field('cms_clinic_dash_patient_cancel_appointment', '_cms_nonce'); ?>
                                            <button type="submit" class="cms-btn cms-btn-outline" style="padding:5px 10px;font-size:0.75rem;color:var(--cms-danger-text);border-color:var(--cms-danger-text);">
                                                <?php echo esc_html($tr('إلغاء الموعد', 'Cancel')); ?>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="cms-code-meta">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('سجل المواعيد السابقة والملغاة', 'Appointment History')); ?></h2>
        </div>
        <?php if (empty($past_appts)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا يوجد سجل مواعيد سابقة.', 'No historical appointments recorded.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html($tr('الكود', 'Code')); ?></th>
                            <th><?php echo esc_html($tr('التاريخ', 'Date')); ?></th>
                            <th><?php echo esc_html($tr('الوقت', 'Time')); ?></th>
                            <th><?php echo esc_html($tr('النوع', 'Type')); ?></th>
                            <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($past_appts as $ap): ?>
                            <tr>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($ap['booking_code'] ?? '')); ?></td>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($ap['appointment_date'] ?? '')); ?></td>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($ap['start_time'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($ap['visit_type'] ?? 'consultation')); ?></td>
                                <td><span class="cms-badge cms-badge-<?php echo esc_attr((string) ($ap['status'] ?? 'completed')); ?>"><?php echo esc_html($status_label((string) ($ap['status'] ?? 'completed'))); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($active_tab === 'history'): ?>
    <?php if (!$has_emr_consent): $render_consent_gate(); ?>
    <?php else: ?>
        <section class="cms-panel">
            <div class="cms-panel-head">
                <h2 class="cms-panel-title"><?php echo esc_html($tr('التاريخ الطبي (للقراءة فقط)', 'Medical History (Read-Only)')); ?></h2>
            </div>
            <?php if (!$history): ?>
                <div class="cms-empty-state"><?php echo esc_html($tr('لم يتم تسجيل تاريخ طبي بعد.', 'No medical history recorded yet.')); ?></div>
            <?php else: ?>
                <dl class="cms-dl-grid">
                    <div>
                        <dt><?php echo esc_html($tr('الأمراض السابقة', 'Previous Diseases')); ?></dt>
                        <dd><?php echo esc_html((string) ($history['previous_diseases'] ?? '—')); ?></dd>
                    </div>
                    <div>
                        <dt><?php echo esc_html($tr('الأمراض المزمنة', 'Chronic Conditions')); ?></dt>
                        <dd><?php echo esc_html((string) ($history['chronic_conditions'] ?? '—')); ?></dd>
                    </div>
                    <div>
                        <dt><?php echo esc_html($tr('العمليات الجراحية السابقة', 'Previous Surgeries')); ?></dt>
                        <dd><?php echo esc_html((string) ($history['previous_surgeries'] ?? '—')); ?></dd>
                    </div>
                    <div>
                        <dt><?php echo esc_html($tr('التاريخ العائلي', 'Family History')); ?></dt>
                        <dd><?php echo esc_html((string) ($history['family_history'] ?? '—')); ?></dd>
                    </div>
                    <div>
                        <dt><?php echo esc_html($tr('الحساسيات', 'Allergies')); ?></dt>
                        <dd><?php echo esc_html((string) ($history['allergies'] ?? '—')); ?></dd>
                    </div>
                    <div>
                        <dt><?php echo esc_html($tr('الأدوية الحالية', 'Current Medications')); ?></dt>
                        <dd><?php echo esc_html((string) ($history['current_medications'] ?? '—')); ?></dd>
                    </div>
                    <div>
                        <dt><?php echo esc_html($tr('التدخين', 'Smoking Status')); ?></dt>
                        <dd><?php echo esc_html((string) ($history['smoking_status'] ?? '—')); ?></dd>
                    </div>
                    <div>
                        <dt><?php echo esc_html($tr('آخر تحديث', 'Last Updated')); ?></dt>
                        <dd class="cms-code-meta"><?php echo esc_html((string) ($history['updated_at'] ?? '—')); ?></dd>
                    </div>
                </dl>
            <?php endif; ?>
        </section>
    <?php endif; ?>

<?php elseif ($active_tab === 'visits'): ?>
    <?php if (!$has_emr_consent): $render_consent_gate(); ?>
    <?php else: ?>
        <section class="cms-panel">
            <div class="cms-panel-head">
                <h2 class="cms-panel-title"><?php echo esc_html($tr('سجل الزيارات والتشخيص وخطة العلاج', 'Clinical Visits, Diagnoses & Treatment')); ?></h2>
            </div>
            <p class="cms-dash-subtitle" style="margin-bottom:14px;">
                <?php echo esc_html($tr(
                    'يتم عرض ملخص الزيارة المعتمد وخطة العلاج فقط (للقراءة فقط). الملاحظات الداخلية للطبيب لا تُعرض في بوابة المريض.',
                    'Displays read-only clinical visit summaries, diagnoses, and treatment plans. Internal physician notes are never exposed here.'
                )); ?>
            </p>
            <?php if (empty($visits)): ?>
                <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد زيارات مسجلة حتى الآن.', 'No clinical visits recorded yet.')); ?></div>
            <?php else: ?>
                <div style="display:flex;flex-direction:column;gap:14px;">
                    <?php foreach ($visits as $v): ?>
                        <article class="cms-visit-card">
                            <div class="cms-panel-head" style="margin-bottom:10px;">
                                <div>
                                    <span class="cms-code-meta"><?php echo esc_html((string) ($v['visit_code'] ?? '')); ?></span>
                                    · <span class="cms-code-meta"><?php echo esc_html(substr((string) ($v['visit_date'] ?? ''), 0, 10)); ?></span>
                                </div>
                                <?php if (!empty($v['is_locked'])): ?>
                                    <span class="cms-badge cms-badge-locked"><?php echo esc_html($tr('سجل معتمد ومغلق', 'Locked Record')); ?></span>
                                <?php endif; ?>
                            </div>
                            <dl class="cms-dl-grid">
                                <div>
                                    <dt><?php echo esc_html($tr('الشكوى الرئيسية', 'Chief Complaint')); ?></dt>
                                    <dd><?php echo esc_html((string) ($v['chief_complaint'] ?? '—')); ?></dd>
                                </div>
                                <div>
                                    <dt><?php echo esc_html($tr('الأعراض', 'Symptoms')); ?></dt>
                                    <dd><?php echo esc_html((string) ($v['symptoms'] ?? '—')); ?></dd>
                                </div>
                                <div>
                                    <dt><?php echo esc_html($tr('الفحص الإكلينيكي', 'Examination Summary')); ?></dt>
                                    <dd><?php echo esc_html((string) ($v['clinical_examination'] ?? '—')); ?></dd>
                                </div>
                                <div>
                                    <dt><?php echo esc_html($tr('خطة العلاج', 'Treatment Plan')); ?></dt>
                                    <dd><?php echo esc_html((string) ($v['treatment_plan'] ?? '—')); ?></dd>
                                </div>
                                <?php if (!empty($v['follow_up_date'])): ?>
                                    <div>
                                        <dt><?php echo esc_html($tr('موعد المتابعة المقترح', 'Recommended Follow-Up')); ?></dt>
                                        <dd class="cms-code-meta"><?php echo esc_html((string) $v['follow_up_date']); ?></dd>
                                    </div>
                                <?php endif; ?>
                            </dl>

                            <?php if (!empty($v['diagnoses'])): ?>
                                <div class="cms-addendum-list">
                                    <strong style="font-size:0.8125rem;color:var(--cms-navy);"><?php echo esc_html($tr('التشخيصات المعتمدة', 'Approved Diagnoses')); ?></strong>
                                    <?php foreach ($v['diagnoses'] as $dx): ?>
                                        <div class="cms-addendum-item">
                                            <strong><?php echo esc_html((string) ($dx['title'] ?? '')); ?></strong>
                                            <?php if (!empty($dx['icd_code'])): ?>
                                                <span class="cms-code-meta"> (<?php echo esc_html((string) $dx['icd_code']); ?>)</span>
                                            <?php endif; ?>
                                            <span class="cms-badge" style="margin-inline-start:6px;"><?php echo esc_html((string) ($dx['status'] ?? 'active')); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($v['addendums'])): ?>
                                <div class="cms-addendum-list">
                                    <strong style="font-size:0.8125rem;color:var(--cms-navy);"><?php echo esc_html($tr('ملاحق التوضيح الإضافية', 'Visit Addendums')); ?></strong>
                                    <?php foreach ($v['addendums'] as $ad): ?>
                                        <div class="cms-addendum-item">
                                            <p><?php echo esc_html((string) ($ad['note'] ?? '')); ?></p>
                                            <p class="cms-code-meta" style="margin-top:4px;">
                                                <?php echo esc_html((string) ($ad['authorName'] ?? '')); ?>
                                                · <?php echo esc_html(substr((string) ($ad['createdAt'] ?? ''), 0, 16)); ?>
                                            </p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

<?php elseif ($active_tab === 'prescriptions'): ?>
    <?php if (!$has_emr_consent): $render_consent_gate(); ?>
    <?php else: ?>
        <section class="cms-panel">
            <div class="cms-panel-head">
                <h2 class="cms-panel-title"><?php echo esc_html($tr('الروشتات الطبية', 'Prescriptions')); ?></h2>
            </div>
            <?php if (empty($prescriptions)): ?>
                <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد روشتات مسجلة.', 'No prescriptions recorded yet.')); ?></div>
            <?php else: ?>
                <div style="display:flex;flex-direction:column;gap:14px;">
                    <?php foreach ($prescriptions as $rx): ?>
                        <?php
                        $rx_id = (int) ($rx['id'] ?? 0);
                        $print_ar_url = wp_nonce_url(add_query_arg(['action' => 'cms_print_prescription', 'id' => $rx_id, 'lang' => 'ar'], $action_url), 'cms_clinic_print_rx_' . $rx_id, '_cms_nonce');
                        $print_en_url = wp_nonce_url(add_query_arg(['action' => 'cms_print_prescription', 'id' => $rx_id, 'lang' => 'en'], $action_url), 'cms_clinic_print_rx_' . $rx_id, '_cms_nonce');
                        ?>
                        <article class="cms-visit-card">
                            <div class="cms-panel-head" style="margin-bottom:10px;">
                                <div>
                                    <strong class="cms-code-meta"><?php echo esc_html((string) ($rx['prescription_code'] ?? '')); ?></strong>
                                    · <span class="cms-code-meta"><?php echo esc_html(substr((string) ($rx['prescribed_at'] ?? ''), 0, 10)); ?></span>
                                </div>
                                <div class="cms-inline-form">
                                    <a class="cms-btn cms-btn-outline" style="padding:5px 10px;font-size:0.75rem;" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url($print_ar_url); ?>">
                                        <?php echo esc_html($tr('طباعة (عربي)', 'Print (AR)')); ?>
                                    </a>
                                    <a class="cms-btn cms-btn-outline" style="padding:5px 10px;font-size:0.75rem;" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url($print_en_url); ?>">
                                        <?php echo esc_html($tr('طباعة (EN)', 'Print (EN)')); ?>
                                    </a>
                                </div>
                            </div>
                            <div class="cms-table-scroll">
                                <table class="cms-table">
                                    <thead>
                                        <tr>
                                            <th><?php echo esc_html($tr('الدواء', 'Medication')); ?></th>
                                            <th><?php echo esc_html($tr('الجرعة', 'Dosage')); ?></th>
                                            <th><?php echo esc_html($tr('التكرار', 'Frequency')); ?></th>
                                            <th><?php echo esc_html($tr('المدة', 'Duration')); ?></th>
                                            <th><?php echo esc_html($tr('تعليمات', 'Instructions')); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (($rx['items'] ?? []) as $it): ?>
                                            <tr>
                                                <td><strong><?php echo esc_html((string) ($it['medication_name'] ?? '')); ?></strong></td>
                                                <td><?php echo esc_html((string) ($it['dosage'] ?? '')); ?></td>
                                                <td><?php echo esc_html((string) ($it['frequency'] ?? '')); ?></td>
                                                <td><?php echo esc_html((string) ($it['duration'] ?? '')); ?></td>
                                                <td><?php echo esc_html((string) ($it['instructions'] ?? '—')); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php if (!empty($rx['general_instructions'])): ?>
                                <p style="font-size:0.875rem;color:var(--cms-slate-700);margin-top:10px;">
                                    <strong><?php echo esc_html($tr('تعليمات عامة:', 'General Instructions:')); ?></strong>
                                    <?php echo esc_html((string) $rx['general_instructions']); ?>
                                </p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

<?php elseif ($active_tab === 'labs'): ?>
    <?php if (!$has_emr_consent): $render_consent_gate(); ?>
    <?php else: ?>
        <section class="cms-panel">
            <div class="cms-panel-head">
                <h2 class="cms-panel-title"><?php echo esc_html($tr('طلبات التحاليل', 'Lab Orders')); ?></h2>
            </div>
            <?php if (empty($lab_orders)): ?>
                <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد طلبات تحاليل مسجلة.', 'No laboratory orders recorded.')); ?></div>
            <?php else: ?>
                <div class="cms-table-scroll">
                    <table class="cms-table">
                        <thead>
                            <tr>
                                <th><?php echo esc_html($tr('اسم التحليل', 'Test Name')); ?></th>
                                <th><?php echo esc_html($tr('الأولوية', 'Priority')); ?></th>
                                <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                                <th><?php echo esc_html($tr('تاريخ الطلب', 'Requested')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lab_orders as $lo): ?>
                                <tr>
                                    <td><strong><?php echo esc_html((string) ($lo['test_name'] ?? '')); ?></strong></td>
                                    <td><?php echo esc_html((string) ($lo['priority'] ?? 'routine')); ?></td>
                                    <td><span class="cms-badge"><?php echo esc_html((string) ($lo['status'] ?? 'requested')); ?></span></td>
                                    <td class="cms-code-meta"><?php echo esc_html(substr((string) ($lo['requested_at'] ?? ''), 0, 10)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="cms-panel">
            <div class="cms-panel-head">
                <h2 class="cms-panel-title"><?php echo esc_html($tr('نتائج التحاليل الطبية', 'Lab Results')); ?></h2>
            </div>
            <?php if (empty($lab_results)): ?>
                <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد نتائج تحاليل متاحة حالياً.', 'No laboratory results available yet.')); ?></div>
            <?php else: ?>
                <div class="cms-table-scroll">
                    <table class="cms-table">
                        <thead>
                            <tr>
                                <th><?php echo esc_html($tr('التحليل', 'Test')); ?></th>
                                <th><?php echo esc_html($tr('النتيجة', 'Result')); ?></th>
                                <th><?php echo esc_html($tr('المعدل المرجعي', 'Reference Range')); ?></th>
                                <th><?php echo esc_html($tr('التقييم', 'Flag')); ?></th>
                                <th><?php echo esc_html($tr('التاريخ', 'Date')); ?></th>
                                <th><?php echo esc_html($tr('ملاحظة الطبيب', 'Doctor Review')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lab_results as $lr): ?>
                                <?php $flag = (string) ($lr['flag'] ?? 'normal'); ?>
                                <tr>
                                    <td><strong><?php echo esc_html((string) ($lr['test_name'] ?? '')); ?></strong></td>
                                    <td class="cms-code-meta"><?php echo esc_html((string) ($lr['result_value'] ?? '') . (!empty($lr['unit']) ? ' ' . (string) $lr['unit'] : '')); ?></td>
                                    <td class="cms-code-meta"><?php echo esc_html((string) ($lr['reference_range'] ?? '—')); ?></td>
                                    <td><span class="cms-badge cms-flag-<?php echo esc_attr($flag); ?>"><?php echo esc_html($status_label($flag)); ?></span></td>
                                    <td class="cms-code-meta"><?php echo esc_html((string) ($lr['result_date'] ?? '')); ?></td>
                                    <td><?php echo esc_html((string) ($lr['doctor_comments'] ?? '—')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

<?php elseif ($active_tab === 'follow_ups'): ?>
    <?php if (!$has_emr_consent): $render_consent_gate(); ?>
    <?php else: ?>
        <section class="cms-panel">
            <div class="cms-panel-head">
                <h2 class="cms-panel-title"><?php echo esc_html($tr('مواعيد المتابعة الدورية', 'Follow-Up Schedule')); ?></h2>
            </div>
            <?php if (empty($follow_ups)): ?>
                <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد متابعات مجدولة حالياً.', 'No follow-ups scheduled.')); ?></div>
            <?php else: ?>
                <div class="cms-table-scroll">
                    <table class="cms-table">
                        <thead>
                            <tr>
                                <th><?php echo esc_html($tr('تاريخ الاستحقاق', 'Due Date')); ?></th>
                                <th><?php echo esc_html($tr('السبب', 'Reason')); ?></th>
                                <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($follow_ups as $fu): ?>
                                <tr>
                                    <td class="cms-code-meta"><?php echo esc_html((string) ($fu['due_date'] ?? '')); ?></td>
                                    <td><?php echo esc_html((string) ($fu['reason'] ?? '')); ?></td>
                                    <td><span class="cms-badge cms-badge-<?php echo esc_attr((string) ($fu['status'] ?? 'scheduled')); ?>"><?php echo esc_html($status_label((string) ($fu['status'] ?? 'scheduled'))); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

<?php elseif ($active_tab === 'attachments'): ?>
    <section class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('المرفقات والمستندات الطبية', 'Authorized Medical Attachments')); ?></h2>
        </div>

        <?php if (!$storage_verified): ?>
            <div class="cms-alert cms-alert-error" role="status" style="margin-bottom:14px;">
                <strong><?php echo esc_html($tr('التخزين الخاص غير محقق حالياً (وضع الإغلاق الآمن)', 'Private Storage Unverified (Fail-Closed)')); ?></strong>
                <p style="margin-top:4px;">
                    <?php echo esc_html($tr(
                        'رفع وتحميل الملفات معطّل مؤقتاً لحين تأكيد حماية مجلد المرفقات من الوصول المباشر.',
                        'Uploads and downloads are safely disabled until private storage HTTP denial is verified.'
                    )); ?>
                </p>
            </div>
        <?php endif; ?>

        <?php if (!$has_upl_consent): ?>
            <div class="cms-alert cms-alert-error" role="status" style="margin-bottom:14px;">
                <?php echo esc_html($tr(
                    'لرفع ملفات طبية، يرجى تفعيل موافقة رفع المستندات الطبية من صفحة الموافقات والخصوصية.',
                    'To upload medical documents, please enable medical document upload consent in Consents & Privacy.'
                )); ?>
                <a class="cms-link-inline" href="<?php echo esc_url($consents_tab_url); ?>"><?php echo esc_html($tr('فتح الموافقات', 'Open Consents')); ?></a>
            </div>
        <?php endif; ?>

        <form method="post" action="<?php echo esc_url($action_url); ?>" enctype="multipart/form-data" class="cms-form-grid" style="margin-bottom:20px;">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="patient_upload_attachment" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_attr($current_tab_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_patient_upload_attachment', '_cms_nonce'); ?>

            <div class="cms-field">
                <label class="cms-label" for="pt-att-cat"><?php echo esc_html($tr('نوع المستند', 'Category')); ?></label>
                <select id="pt-att-cat" class="cms-select" name="category" <?php echo (!$storage_verified || !$has_upl_consent) ? 'disabled' : ''; ?>>
                    <option value="lab_report"><?php echo esc_html($tr('تقرير تحاليل', 'Lab Report')); ?></option>
                    <option value="prescription_scan"><?php echo esc_html($tr('صورة روشتة', 'Prescription Scan')); ?></option>
                    <option value="medical_document"><?php echo esc_html($tr('مستند طبي آخر', 'Medical Document')); ?></option>
                </select>
            </div>
            <div class="cms-field">
                <label class="cms-label" for="pt-att-file"><?php echo esc_html($tr('الملف (PDF أو صورة — حد أقصى 5 MB)', 'File (PDF / JPG / PNG / WEBP — max 5 MB)')); ?></label>
                <input id="pt-att-file" class="cms-input" type="file" name="attachment_file" accept=".pdf,.jpg,.jpeg,.png,.webp" required <?php echo (!$storage_verified || !$has_upl_consent) ? 'disabled' : ''; ?> />
            </div>
            <div style="grid-column:1 / -1;">
                <button type="submit" class="cms-btn cms-btn-primary" <?php echo (!$storage_verified || !$has_upl_consent) ? 'disabled' : ''; ?>>
                    <?php echo esc_html($tr('رفع الملف بأمان', 'Upload Securely')); ?>
                </button>
            </div>
        </form>

        <?php if (empty($attachments)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد مرفقات طبية مسجلة.', 'No attachments uploaded yet.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html($tr('اسم الملف', 'Filename')); ?></th>
                            <th><?php echo esc_html($tr('النوع', 'Category')); ?></th>
                            <th><?php echo esc_html($tr('الحجم', 'Size')); ?></th>
                            <th><?php echo esc_html($tr('التاريخ', 'Uploaded')); ?></th>
                            <th><?php echo esc_html($tr('تحميل', 'Download')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attachments as $att): ?>
                            <?php
                            $att_pub = (string) ($att['public_id'] ?? '');
                            $norm_pub = str_replace('-', '_', strtolower($att_pub));
                            $dl_url = wp_nonce_url(add_query_arg(['action' => 'cms_download_attachment', 'id' => $att_pub], $action_url), 'cms_clinic_download_att_' . $norm_pub, '_cms_nonce');
                            $kb = max(1, (int) round(((int) ($att['size_bytes'] ?? 0)) / 1024));
                            ?>
                            <tr>
                                <td><?php echo esc_html((string) ($att['original_name'] ?? '')); ?></td>
                                <td><span class="cms-badge"><?php echo esc_html((string) ($att['category'] ?? 'medical_document')); ?></span></td>
                                <td class="cms-code-meta"><?php echo esc_html((string) $kb . ' KB'); ?></td>
                                <td class="cms-code-meta"><?php echo esc_html(substr((string) ($att['created_at'] ?? ''), 0, 10)); ?></td>
                                <td>
                                    <?php if ($storage_verified): ?>
                                        <a class="cms-btn cms-btn-outline" style="padding:5px 10px;font-size:0.75rem;" href="<?php echo esc_url($dl_url); ?>">
                                            <?php echo esc_html($tr('تحميل', 'Download')); ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="cms-code-meta"><?php echo esc_html($tr('معلّق', 'Disabled')); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($active_tab === 'messages'): ?>
    <section class="cms-panel">
        <div class="cms-panel-head">
            <div>
                <h2 class="cms-panel-title"><?php echo esc_html($tr('الرسائل الخاصة مع الطبيب', 'Private Messages with Your Doctor')); ?></h2>
                <p class="cms-dash-subtitle"><?php echo esc_html($tr('صندوق رسائل يدوي التحديث (لا يوجد تحديث تلقائي).', 'Asynchronous private inbox — manual refresh only.')); ?></p>
            </div>
            <a class="cms-btn cms-btn-outline" href="<?php echo esc_url($active_conv ? add_query_arg(['tab' => 'messages', 'conv_id' => (int) ($active_conv['id'] ?? 0), 'lang' => $lang], $portal_url) : $current_tab_url); ?>">
                <?php echo esc_html($tr('تحديث الرسائل', 'Refresh Messages')); ?>
            </a>
        </div>

        <?php if (!$has_msg_consent): ?>
            <div class="cms-alert cms-alert-error" role="status" style="margin-bottom:16px;">
                <?php echo esc_html($tr(
                    'موافقة المراسلة الإلكترونية مطلوبة قبل بدء محادثة أو إرسال رسائل جديدة.',
                    'Electronic communication consent is required before starting a thread or sending new messages.'
                )); ?>
                <a class="cms-link-inline" href="<?php echo esc_url($consents_tab_url); ?>"><?php echo esc_html($tr('إدارة الموافقات', 'Manage Consents')); ?></a>
            </div>
        <?php endif; ?>

        <?php if ($messages_error !== ''): ?>
            <div class="cms-alert cms-alert-error" role="alert" style="margin-bottom:14px;"><?php echo esc_html($messages_error); ?></div>
        <?php endif; ?>

        <?php if (empty($conversations)): ?>
            <div class="cms-empty-state" style="margin-bottom:16px;"><?php echo esc_html($tr('لا توجد محادثات مفتوحة مع الطبيب بعد.', 'No active conversation with your doctor yet.')); ?></div>
            <?php if ($has_msg_consent): ?>
                <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-form-grid">
                    <input type="hidden" name="action" value="cms_dash_action" />
                    <input type="hidden" name="dash_action" value="patient_open_conversation" />
                    <input type="hidden" name="redirect_to" value="<?php echo esc_attr($current_tab_url); ?>" />
                    <?php wp_nonce_field('cms_clinic_dash_patient_open_conversation', '_cms_nonce'); ?>
                    <div class="cms-field" style="grid-column:1 / -1;">
                        <label class="cms-label" for="pt-conv-subj"><?php echo esc_html($tr('موضوع الاستفسار', 'Inquiry Subject')); ?></label>
                        <input id="pt-conv-subj" class="cms-input" type="text" name="subject" maxlength="200" required placeholder="<?php echo esc_attr($tr('مثال: استفسار بخصوص الجرعة', 'e.g. Follow-up question about dosage')); ?>" />
                    </div>
                    <div>
                        <button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('بدء محادثة جديدة', 'Start Conversation')); ?></button>
                    </div>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <div class="cms-inbox-grid">
                <div class="cms-inbox-list">
                    <?php foreach ($conversations as $cv): ?>
                        <?php $cid = (int) ($cv['id'] ?? 0); ?>
                        <a class="cms-inbox-item<?php echo ($active_conv && (int) ($active_conv['id'] ?? 0) === $cid) ? ' is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(['tab' => 'messages', 'conv_id' => $cid, 'lang' => $lang], $portal_url)); ?>">
                            <div style="display:flex;justify-content:space-between;gap:8px;">
                                <strong><?php echo esc_html((string) ($cv['subject'] ?? '')); ?></strong>
                                <?php if ((int) ($cv['unread_count'] ?? 0) > 0): ?>
                                    <span class="cms-dash-count"><?php echo esc_html((string) ((int) $cv['unread_count'])); ?></span>
                                <?php endif; ?>
                            </div>
                            <p class="cms-code-meta" style="margin-top:4px;"><?php echo esc_html(substr((string) ($cv['last_message_at'] ?? ''), 0, 16)); ?></p>
                        </a>
                    <?php endforeach; ?>
                </div>

                <div>
                    <div class="cms-msg-list">
                        <?php if (empty($active_messages)): ?>
                            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد رسائل في هذه المحادثة بعد.', 'No messages in this thread yet.')); ?></div>
                        <?php else: ?>
                            <?php foreach ($active_messages as $msg): ?>
                                <div class="cms-msg-item<?php echo !empty($msg['is_from_patient']) ? ' is-mine' : ''; ?>">
                                    <p style="font-size:0.75rem;font-weight:700;color:var(--cms-navy);margin-bottom:4px;">
                                        <?php echo esc_html(!empty($msg['is_from_patient']) ? $tr('أنت', 'You') : ($doctor_display !== '' ? $doctor_display : $tr('الطبيب', 'Doctor'))); ?>
                                        · <span class="cms-code-meta"><?php echo esc_html(substr((string) ($msg['created_at'] ?? ''), 0, 16)); ?></span>
                                    </p>
                                    <p><?php echo esc_html((string) ($msg['body'] ?? '')); ?></p>
                                    <?php if (!empty($msg['attachment_public_id']) && $storage_verified): ?>
                                        <?php
                                        $mpub = (string) $msg['attachment_public_id'];
                                        $mnorm = str_replace('-', '_', strtolower($mpub));
                                        $mdl = wp_nonce_url(add_query_arg(['action' => 'cms_download_attachment', 'id' => $mpub], $action_url), 'cms_clinic_download_att_' . $mnorm, '_cms_nonce');
                                        ?>
                                        <p style="margin-top:6px;">
                                            <a class="cms-link-inline" href="<?php echo esc_url($mdl); ?>"><?php echo esc_html((string) ($msg['attachment_name'] ?? $tr('تحميل المرفق', 'Download Attachment'))); ?></a>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <?php if ($active_conv && $has_msg_consent): ?>
                        <form method="post" action="<?php echo esc_url($action_url); ?>" style="margin-top:14px;display:flex;flex-direction:column;gap:10px;">
                            <input type="hidden" name="action" value="cms_dash_action" />
                            <input type="hidden" name="dash_action" value="patient_send_message" />
                            <input type="hidden" name="redirect_to" value="<?php echo esc_attr(add_query_arg(['tab' => 'messages', 'conv_id' => (int) ($active_conv['id'] ?? 0), 'lang' => $lang], $portal_url)); ?>" />
                            <input type="hidden" name="conversation_id" value="<?php echo esc_attr((string) ((int) ($active_conv['id'] ?? 0))); ?>" />
                            <?php wp_nonce_field('cms_clinic_dash_patient_send_message', '_cms_nonce'); ?>

                            <div class="cms-field">
                                <label class="cms-label" for="pt-msg-body"><?php echo esc_html($tr('اكتب رسالتك للطبيب', 'Message Body')); ?></label>
                                <textarea id="pt-msg-body" class="cms-textarea" name="body" rows="3" maxlength="3000" required></textarea>
                            </div>
                            <?php if (!empty($attachments)): ?>
                                <div class="cms-field">
                                    <label class="cms-label" for="pt-msg-att"><?php echo esc_html($tr('إرفاق ملف من مرفقاتك (اختياري)', 'Attach Existing File (Optional)')); ?></label>
                                    <select id="pt-msg-att" class="cms-select" name="attachment_id">
                                        <option value=""><?php echo esc_html($tr('بدون مرفق', 'No attachment')); ?></option>
                                        <?php foreach ($attachments as $att): ?>
                                            <option value="<?php echo esc_attr((string) ((int) ($att['id'] ?? 0))); ?>"><?php echo esc_html((string) ($att['original_name'] ?? '')); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>
                            <div>
                                <button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('إرسال الرسالة', 'Send Message')); ?></button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($active_tab === 'consents'): ?>
    <section class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('الموافقات والخصوصية', 'Consents & Privacy Preferences')); ?></h2>
            <span class="cms-code-meta"><?php echo esc_html($tr('الإصدار: ', 'Policy v') . (string) ($consent_data['version'] ?? '1.0')); ?></span>
        </div>
        <div class="cms-consent-grid">
            <?php foreach (($consent_data['current'] ?? []) as $c): ?>
                <?php
                $ctype    = (string) ($c['consent_type'] ?? '');
                $accepted = !empty($c['accepted']);
                $label_ar = (string) ($consent_labels[$ctype]['ar'] ?? $ctype);
                $label_en = (string) ($consent_labels[$ctype]['en'] ?? $ctype);
                ?>
                <div class="cms-consent-row">
                    <div>
                        <p style="font-weight:600;color:var(--cms-navy);font-size:0.875rem;"><?php echo esc_html($tr($label_ar, $label_en)); ?></p>
                        <p class="cms-code-meta" style="margin-top:4px;">
                            <?php if ($accepted): ?>
                                <span class="cms-badge cms-badge-active"><?php echo esc_html($tr('مفعّلة', 'Granted')); ?></span>
                                <?php if (!empty($c['accepted_at'])): ?>
                                    · <?php echo esc_html(substr((string) $c['accepted_at'], 0, 16)); ?>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="cms-badge cms-badge-inactive"><?php echo esc_html($tr('غير مفعّلة / مسحوبة', 'Not Granted / Revoked')); ?></span>
                                <?php if (!empty($c['revoked_at'])): ?>
                                    · <?php echo esc_html(substr((string) $c['revoked_at'], 0, 16)); ?>
                                <?php endif; ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <form method="post" action="<?php echo esc_url($action_url); ?>">
                        <input type="hidden" name="action" value="cms_dash_action" />
                        <input type="hidden" name="dash_action" value="patient_update_consent" />
                        <input type="hidden" name="redirect_to" value="<?php echo esc_attr($current_tab_url); ?>" />
                        <input type="hidden" name="consent_type" value="<?php echo esc_attr($ctype); ?>" />
                        <input type="hidden" name="accepted" value="<?php echo $accepted ? '0' : '1'; ?>" />
                        <?php wp_nonce_field('cms_clinic_dash_patient_update_consent', '_cms_nonce'); ?>
                        <button type="submit" class="cms-btn <?php echo $accepted ? 'cms-btn-outline' : 'cms-btn-primary'; ?>" style="padding:6px 12px;font-size:0.8125rem;">
                            <?php echo esc_html($accepted ? $tr('سحب الموافقة', 'Revoke') : $tr('منح الموافقة', 'Grant')); ?>
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if (!empty($consent_data['history'])): ?>
        <section class="cms-panel">
            <div class="cms-panel-head">
                <h2 class="cms-panel-title"><?php echo esc_html($tr('سجل تغييرات الموافقات', 'Consent History')); ?></h2>
            </div>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html($tr('نوع الموافقة', 'Consent Type')); ?></th>
                            <th><?php echo esc_html($tr('الإصدار', 'Version')); ?></th>
                            <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                            <th><?php echo esc_html($tr('المصدر', 'Source')); ?></th>
                            <th><?php echo esc_html($tr('التاريخ', 'Timestamp')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($consent_data['history'] as $hr): ?>
                            <?php $htype = (string) ($hr['consent_type'] ?? ''); ?>
                            <tr>
                                <td><?php echo esc_html($tr((string) ($consent_labels[$htype]['ar'] ?? $htype), (string) ($consent_labels[$htype]['en'] ?? $htype))); ?></td>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($hr['consent_version'] ?? '')); ?></td>
                                <td><span class="cms-badge <?php echo !empty($hr['accepted']) ? 'cms-badge-active' : 'cms-badge-inactive'; ?>"><?php echo esc_html(!empty($hr['accepted']) ? $tr('ممنوحة', 'Granted') : $tr('مسحوبة', 'Revoked')); ?></span></td>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($hr['source'] ?? '')); ?></td>
                                <td class="cms-code-meta"><?php echo esc_html(substr((string) (!empty($hr['revoked_at']) ? $hr['revoked_at'] : ($hr['accepted_at'] ?? '')), 0, 16)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

<?php elseif ($active_tab === 'account'): ?>
    <section class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('إعدادات الحساب والجلسة', 'Account & Session Controls')); ?></h2>
        </div>
        <dl class="cms-dl-grid">
            <div>
                <dt><?php echo esc_html($tr('الاسم الظاهر', 'Display Name')); ?></dt>
                <dd><?php echo esc_html((string) ($data['display_name'] ?? '')); ?></dd>
            </div>
            <div>
                <dt><?php echo esc_html($tr('بريد تسجيل الدخول', 'Login Email')); ?></dt>
                <dd class="cms-code-meta"><?php echo esc_html((string) ($data['user_email'] ?? '')); ?></dd>
            </div>
            <div>
                <dt><?php echo esc_html($tr('حالة ربط الملف الطبي', 'Patient Identity Link')); ?></dt>
                <dd><span class="cms-badge cms-badge-active"><?php echo esc_html($tr('مرتبط ومُتحقق 1:1', 'Verified 1:1 Link')); ?></span></dd>
            </div>
            <div>
                <dt><?php echo esc_html($tr('رقم الملف', 'Patient Code')); ?></dt>
                <dd class="cms-code-meta"><?php echo esc_html((string) ($profile['patient_code'] ?? '')); ?></dd>
            </div>
        </dl>
        <div class="cms-inline-form" style="margin-top:20px;">
            <a class="cms-btn cms-btn-outline" href="<?php echo esc_url($lang_url_ar); ?>">العربية (RTL)</a>
            <a class="cms-btn cms-btn-outline" href="<?php echo esc_url($lang_url_en); ?>">English (LTR)</a>
            <a class="cms-btn cms-btn-outline" style="color:var(--cms-danger-text);border-color:var(--cms-danger-text);" href="<?php echo esc_url($logout_url); ?>">
                <?php echo esc_html($tr('تسجيل الخروج الآمن', 'Sign Out Securely')); ?>
            </a>
        </div>
    </section>
<?php endif; ?>
