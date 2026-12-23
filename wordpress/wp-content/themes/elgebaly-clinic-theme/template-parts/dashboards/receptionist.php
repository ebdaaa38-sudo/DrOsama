<?php

declare(strict_types=1);

/**
 * Receptionist Workspace presentation template (Phase 4).
 *
 * STRICTLY excludes diagnoses, clinical notes, prescriptions, lab results,
 * medical history, private attachments, conversations, follow-ups, and consents.
 */

if (!defined('ABSPATH')) {
    exit;
}

$d             = isset($cms_dash) && is_array($cms_dash) ? $cms_dash : [];
$is_ar         = !empty($d['is_ar']);
$lang          = (string) ($d['lang'] ?? 'ar');
$active_tab    = (string) ($d['active_tab'] ?? 'today');
$portal_url    = (string) ($d['portal_url'] ?? elgebaly_clinic_page_url('portal'));
$action_url    = (string) ($d['action_url'] ?? admin_url('admin-post.php'));
$status_labels = isset($d['status_labels']) && is_array($d['status_labels']) ? $d['status_labels'] : [];
$data          = isset($d['data']) && is_array($d['data']) ? $d['data'] : [];
$kpis          = isset($data['kpis']) && is_array($data['kpis']) ? $data['kpis'] : [];

$tr = static function (string $ar, string $en) use ($is_ar): string {
    return $is_ar ? $ar : $en;
};
$lbl_status = static function (string $key) use ($status_labels, $is_ar): string {
    $entry = $status_labels[$key] ?? null;
    return is_array($entry) ? (string) ($is_ar ? $entry['ar'] : $entry['en']) : $key;
};

$appt_statuses = ['pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'no_show'];
$current_url   = add_query_arg(['tab' => $active_tab, 'lang' => $lang], $portal_url);
?>
<div class="cms-dash-header">
    <div>
        <h1 class="cms-dash-title"><?php echo esc_html($tr('مكتب الاستقبال والمواعيد', 'Reception Workspace')); ?></h1>
        <p class="cms-dash-subtitle">
            <?php echo esc_html($tr('إدارة المواعيد وبيانات التسجيل الأساسية واستفسارات التواصل فقط.', 'Appointments, basic demographics, waiting list, and contact inquiries only.')); ?>
        </p>
    </div>
</div>

<?php if ($active_tab === 'today'): ?>
    <div class="cms-kpi-grid">
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('مواعيد اليوم المحدد', 'Selected Day Appts')); ?></p>
            <p class="cms-kpi-value"><?php echo esc_html((string) ((int) ($kpis['today_count'] ?? 0))); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('قائمة الانتظار', 'Waiting List')); ?></p>
            <p class="cms-kpi-value is-accent"><?php echo esc_html((string) ((int) ($kpis['waiting_count'] ?? 0))); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('استفسارات جديدة', 'New Inquiries')); ?></p>
            <p class="cms-kpi-value"><?php echo esc_html((string) ((int) ($kpis['new_inquiries'] ?? 0))); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('التاريخ', 'Date')); ?></p>
            <p class="cms-font-data" style="font-size:1.1rem;font-weight:700;"><?php echo esc_html((string) ($data['selected_date'] ?? '')); ?></p>
        </div>
    </div>

    <div class="cms-panel">
        <form method="get" action="<?php echo esc_url($portal_url); ?>" class="cms-filter-bar">
            <input type="hidden" name="tab" value="today" />
            <input type="hidden" name="lang" value="<?php echo esc_attr($lang); ?>" />
            <div class="cms-field">
                <label class="cms-label" for="cms-rec-date"><?php echo esc_html($tr('تاريخ العرض', 'Filter Date')); ?></label>
                <input id="cms-rec-date" type="date" name="date" class="cms-input cms-font-data" value="<?php echo esc_attr((string) ($data['selected_date'] ?? '')); ?>" />
            </div>
            <button type="submit" class="cms-btn cms-btn-outline cms-btn-sm"><?php echo esc_html($tr('تحديث', 'Refresh')); ?></button>
        </form>

        <?php $rows = $data['day_appointments'] ?? []; ?>
        <?php if (empty($rows)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد مواعيد مسجلة في هذا اليوم.', 'No appointments scheduled for this date.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('الوقت', 'Time')); ?></th>
                        <th><?php echo esc_html($tr('الكود', 'Code')); ?></th>
                        <th><?php echo esc_html($tr('الاسم', 'Name')); ?></th>
                        <th><?php echo esc_html($tr('الهاتف', 'Phone')); ?></th>
                        <th><?php echo esc_html($tr('ملاحظات الاستقبال', 'Reception Notes')); ?></th>
                        <th><?php echo esc_html($tr('تحديث الحالة', 'Status')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($rows as $a): ?>
                            <tr>
                                <td class="cms-font-data"><?php echo esc_html((string) ($a['start_time'] ?? '')); ?></td>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($a['booking_code'] ?? '')); ?></td>
                                <td>
                                    <strong><?php echo esc_html((string) ($a['patient_name_snapshot'] ?? '')); ?></strong>
                                    <?php if (!empty($a['is_waiting_list'])): ?>
                                        <span class="cms-badge cms-badge-pending"><?php echo esc_html($tr('انتظار', 'Waitlist')); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="cms-font-data" dir="ltr"><?php echo esc_html((string) ($a['patient_phone_snapshot'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($a['reception_notes'] ?? '—')); ?></td>
                                <td>
                                    <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-inline-form">
                                        <input type="hidden" name="action" value="cms_dash_action" />
                                        <input type="hidden" name="dash_action" value="update_appointment" />
                                        <input type="hidden" name="appointment_id" value="<?php echo esc_attr((string) ((int) $a['id'])); ?>" />
                                        <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
                                        <?php wp_nonce_field('cms_clinic_dash_update_appointment', '_cms_nonce'); ?>
                                        <select name="status" class="cms-select">
                                            <?php foreach ($appt_statuses as $st): ?>
                                                <option value="<?php echo esc_attr($st); ?>" <?php selected((string) ($a['status'] ?? ''), $st); ?>><?php echo esc_html($lbl_status($st)); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="text" name="reception_notes" class="cms-input" value="<?php echo esc_attr((string) ($a['reception_notes'] ?? '')); ?>" placeholder="<?php echo esc_attr($tr('ملاحظة استقبال', 'Desk note')); ?>" />
                                        <button type="submit" class="cms-btn cms-btn-outline cms-btn-sm"><?php echo esc_html($tr('حفظ', 'Save')); ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($active_tab === 'book'): ?>
    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('حجز موعد من الاستقبال', 'Register Appointment')); ?></h2>
        <form method="get" action="<?php echo esc_url($portal_url); ?>" class="cms-filter-bar">
            <input type="hidden" name="tab" value="book" />
            <input type="hidden" name="lang" value="<?php echo esc_attr($lang); ?>" />
            <div class="cms-field">
                <label class="cms-label" for="cms-rb-date"><?php echo esc_html($tr('التاريخ', 'Date')); ?></label>
                <input id="cms-rb-date" type="date" name="date" class="cms-input cms-font-data" value="<?php echo esc_attr((string) ($data['selected_date'] ?? '')); ?>" min="<?php echo esc_attr((string) ($data['today'] ?? '')); ?>" />
            </div>
            <button type="submit" class="cms-btn cms-btn-outline cms-btn-sm"><?php echo esc_html($tr('تحميل الأوقات', 'Load Slots')); ?></button>
        </form>

        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="book_appointment" />
            <input type="hidden" name="appointment_date" value="<?php echo esc_attr((string) ($data['selected_date'] ?? '')); ?>" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url(add_query_arg(['tab' => 'today', 'date' => (string) ($data['selected_date'] ?? ''), 'lang' => $lang], $portal_url)); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_book_appointment', '_cms_nonce'); ?>

            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="cms-rb-name"><?php echo esc_html($tr('اسم المريض *', 'Patient Name *')); ?></label>
                    <input id="cms-rb-name" type="text" name="patient_name" class="cms-input" required />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="cms-rb-phone"><?php echo esc_html($tr('رقم الهاتف *', 'Phone *')); ?></label>
                    <input id="cms-rb-phone" type="tel" name="patient_phone" class="cms-input cms-font-data" dir="ltr" required />
                </div>
            </div>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="cms-rb-slot"><?php echo esc_html($tr('الوقت', 'Time Slot')); ?></label>
                    <select id="cms-rb-slot" name="start_time" class="cms-select" required>
                        <?php foreach (($data['slots'] ?? []) as $s): ?>
                            <option value="<?php echo esc_attr((string) ($s['start_time'] ?? '')); ?>">
                                <?php echo esc_html((string) ($s['start_time'] ?? '') . (empty($s['available']) ? ' (' . $tr('محجوز - انتظار', 'Booked - Waitlist') . ')' : '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="cms-rb-status"><?php echo esc_html($tr('الحالة الأولية', 'Initial Status')); ?></label>
                    <select id="cms-rb-status" name="status" class="cms-select">
                        <option value="confirmed"><?php echo esc_html($lbl_status('confirmed')); ?></option>
                        <option value="pending"><?php echo esc_html($lbl_status('pending')); ?></option>
                    </select>
                </div>
            </div>
            <label class="cms-checkbox-inline">
                <input type="checkbox" name="allow_waiting_list" value="1" checked />
                <span><?php echo esc_html($tr('تحويل تلقائي لقائمة الانتظار إذا كان الموعد محجوزاً', 'Add to waiting list if selected slot is already booked')); ?></span>
            </label>
            <div><button type="submit" class="cms-btn cms-btn-primary" <?php echo !empty($data['slots_closed']) ? 'disabled' : ''; ?>><?php echo esc_html($tr('تسجيل الموعد', 'Save Appointment')); ?></button></div>
        </form>
    </div>
<?php endif; ?>

<?php if ($active_tab === 'waiting_list'): ?>
    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('قائمة الانتظار', 'Waiting List Management')); ?></h2>
        <?php $wl = $data['waiting_list'] ?? []; ?>
        <?php if (empty($wl)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('قائمة الانتظار فارغة حالياً.', 'The waiting list is currently empty.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('التاريخ', 'Date')); ?></th>
                        <th><?php echo esc_html($tr('الوقت المطلوب', 'Requested Time')); ?></th>
                        <th><?php echo esc_html($tr('الاسم', 'Name')); ?></th>
                        <th><?php echo esc_html($tr('الهاتف', 'Phone')); ?></th>
                        <th><?php echo esc_html($tr('إجراء', 'Action')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($wl as $w): ?>
                            <tr>
                                <td class="cms-font-data"><?php echo esc_html((string) ($w['appointment_date'] ?? '')); ?></td>
                                <td class="cms-font-data"><?php echo esc_html((string) ($w['start_time'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($w['patient_name_snapshot'] ?? '')); ?></td>
                                <td class="cms-font-data" dir="ltr"><?php echo esc_html((string) ($w['patient_phone_snapshot'] ?? '')); ?></td>
                                <td>
                                    <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-inline-form">
                                        <input type="hidden" name="action" value="cms_dash_action" />
                                        <input type="hidden" name="dash_action" value="update_appointment" />
                                        <input type="hidden" name="appointment_id" value="<?php echo esc_attr((string) ((int) $w['id'])); ?>" />
                                        <input type="hidden" name="status" value="confirmed" />
                                        <input type="hidden" name="is_waiting_list" value="0" />
                                        <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
                                        <?php wp_nonce_field('cms_clinic_dash_update_appointment', '_cms_nonce'); ?>
                                        <button type="submit" class="cms-btn cms-btn-accent cms-btn-sm"><?php echo esc_html($tr('تأكيد الموعد', 'Promote & Confirm')); ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($active_tab === 'patients'): ?>
    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('فحص التكرار قبل التسجيل', 'Duplicate Patient Detection')); ?></h2>
        <form method="get" action="<?php echo esc_url($portal_url); ?>" class="cms-filter-bar">
            <input type="hidden" name="tab" value="patients" />
            <input type="hidden" name="lang" value="<?php echo esc_attr($lang); ?>" />
            <div class="cms-field">
                <label class="cms-label" for="cms-dup-phone"><?php echo esc_html($tr('رقم الهاتف', 'Phone')); ?></label>
                <input id="cms-dup-phone" type="tel" name="dup_phone" class="cms-input cms-font-data" dir="ltr" value="<?php echo esc_attr((string) ($data['dup_phone'] ?? '')); ?>" />
            </div>
            <div class="cms-field">
                <label class="cms-label" for="cms-dup-email"><?php echo esc_html($tr('البريد الإلكتروني', 'Email')); ?></label>
                <input id="cms-dup-email" type="email" name="dup_email" class="cms-input" dir="ltr" value="<?php echo esc_attr((string) ($data['dup_email'] ?? '')); ?>" />
            </div>
            <div class="cms-field">
                <label class="cms-label" for="cms-dup-nat4"><?php echo esc_html($tr('آخر 4 أرقام من الهوية', 'National ID last 4')); ?></label>
                <input id="cms-dup-nat4" type="text" name="dup_nat4" class="cms-input cms-font-data" maxlength="4" value="<?php echo esc_attr((string) ($data['dup_nat4'] ?? '')); ?>" />
            </div>
            <button type="submit" class="cms-btn cms-btn-outline cms-btn-sm"><?php echo esc_html($tr('فحص التكرار', 'Check Duplicates')); ?></button>
        </form>
        <?php if (!empty($data['duplicates'])): ?>
            <div class="cms-alert cms-alert-warn">
                <strong><?php echo esc_html($tr('تم العثور على سجلات مشابهة:', 'Possible duplicate records found:')); ?></strong>
                <ul class="cms-clean-list">
                    <?php foreach ($data['duplicates'] as $dup): ?>
                        <li><?php echo esc_html((string) ($dup['patient_code'] ?? '') . ' — ' . (string) ($dup['full_name'] ?? '') . ' (' . (string) ($dup['phone'] ?? '') . ')'); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>

    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('تسجيل بيانات مريض أساسية', 'Register Patient Demographics')); ?></h2>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="register_patient" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_register_patient', '_cms_nonce'); ?>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="cms-rp-name"><?php echo esc_html($tr('الاسم الكامل *', 'Full Name *')); ?></label>
                    <input id="cms-rp-name" type="text" name="full_name" class="cms-input" required maxlength="191" />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="cms-rp-phone"><?php echo esc_html($tr('رقم الهاتف *', 'Phone *')); ?></label>
                    <input id="cms-rp-phone" type="tel" name="phone" class="cms-input cms-font-data" dir="ltr" required maxlength="30" />
                </div>
            </div>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="cms-rp-email"><?php echo esc_html($tr('البريد الإلكتروني', 'Email')); ?></label>
                    <input id="cms-rp-email" type="email" name="email" class="cms-input" dir="ltr" />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="cms-rp-nat4"><?php echo esc_html($tr('آخر 4 أرقام من الهوية (اختياري)', 'National ID Last 4 (optional)')); ?></label>
                    <input id="cms-rp-nat4" type="text" name="national_id_last4" class="cms-input cms-font-data" maxlength="4" />
                </div>
            </div>
            <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('حفظ البيانات الأساسية', 'Save Demographics')); ?></button></div>
        </form>
    </div>

    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('دليل البيانات الأساسية للمرضى', 'Basic Patient Directory')); ?></h2>
        <?php $patients = $data['patients'] ?? []; ?>
        <?php if (empty($patients)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد سجلات.', 'No records found.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('الكود', 'Code')); ?></th>
                        <th><?php echo esc_html($tr('الاسم', 'Name')); ?></th>
                        <th><?php echo esc_html($tr('الهاتف', 'Phone')); ?></th>
                        <th><?php echo esc_html($tr('التصنيف', 'Classification')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($patients as $p): ?>
                            <tr>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($p['patient_code'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($p['full_name'] ?? '')); ?></td>
                                <td class="cms-font-data" dir="ltr"><?php echo esc_html((string) ($p['phone'] ?? '')); ?></td>
                                <td><span class="cms-badge"><?php echo esc_html($lbl_status((string) ($p['classification'] ?? 'new'))); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($active_tab === 'inquiries'): ?>
    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('استفسارات نموذج التواصل', 'Contact Inquiries')); ?></h2>
        <?php $inqs = $data['inquiries'] ?? []; ?>
        <?php if (empty($inqs)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد استفسارات حالياً.', 'No contact inquiries yet.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('الاسم', 'Name')); ?></th>
                        <th><?php echo esc_html($tr('الهاتف', 'Phone')); ?></th>
                        <th><?php echo esc_html($tr('الرسالة', 'Message')); ?></th>
                        <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($inqs as $inq): ?>
                            <tr>
                                <td><strong><?php echo esc_html((string) ($inq['full_name'] ?? '')); ?></strong></td>
                                <td class="cms-font-data" dir="ltr"><?php echo esc_html((string) ($inq['phone'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($inq['message'] ?? '')); ?></td>
                                <td>
                                    <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-inline-form">
                                        <input type="hidden" name="action" value="cms_dash_action" />
                                        <input type="hidden" name="dash_action" value="update_inquiry" />
                                        <input type="hidden" name="inquiry_id" value="<?php echo esc_attr((string) ((int) $inq['id'])); ?>" />
                                        <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
                                        <?php wp_nonce_field('cms_clinic_dash_update_inquiry', '_cms_nonce'); ?>
                                        <select name="status" class="cms-select">
                                            <?php foreach (['new', 'reviewed', 'resolved'] as $is): ?>
                                                <option value="<?php echo esc_attr($is); ?>" <?php selected((string) ($inq['status'] ?? ''), $is); ?>><?php echo esc_html($is); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="cms-btn cms-btn-outline cms-btn-sm"><?php echo esc_html($tr('حفظ', 'Save')); ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
