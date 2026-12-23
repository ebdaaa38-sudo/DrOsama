<?php

declare(strict_types=1);

/**
 * Doctor Workspace presentation template (Phase 4).
 * Receives pre-authorized data from ClinicCMS\Dashboards\DashboardService::doctor_context().
 */

if (!defined('ABSPATH')) {
    exit;
}

$d             = isset($cms_dash) && is_array($cms_dash) ? $cms_dash : [];
$is_ar         = !empty($d['is_ar']);
$lang          = (string) ($d['lang'] ?? 'ar');
$active_tab    = (string) ($d['active_tab'] ?? 'overview');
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

$appt_statuses = ['pending', 'confirmed', 'checked_in', 'in_progress', 'completed', 'cancelled', 'no_show'];
$current_url   = add_query_arg(['tab' => $active_tab, 'lang' => $lang], $portal_url);
?>

<?php if (empty($data['linked'])): ?>
    <div class="cms-alert cms-alert-warn" role="alert">
        <?php echo esc_html($tr(
            'حساب الطبيب غير مرتبط حالياً بملف طبيب نشط. يرجى التواصل مع مدير النظام لربط الحساب وتحديد الفرع المصرح به.',
            'Your doctor account is not yet linked to an active physician profile. Contact the clinic Super Admin to link your profile and authorized branch.'
        )); ?>
    </div>
<?php endif; ?>

<div class="cms-dash-header">
    <div>
        <h1 class="cms-dash-title"><?php echo esc_html($tr('لوحة تحكم الدكتور', 'Doctor Dashboard')); ?></h1>
        <p class="cms-dash-subtitle">
            <?php echo esc_html($tr('اليوم:', 'Today:')); ?>
            <span class="cms-font-data"><?php echo esc_html((string) ($data['today'] ?? gmdate('Y-m-d'))); ?></span>
        </p>
    </div>
</div>

<?php if ($active_tab === 'overview'): ?>
    <div class="cms-kpi-grid">
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('مواعيد اليوم', "Today's Appointments")); ?></p>
            <p class="cms-kpi-value"><?php echo esc_html((string) ((int) ($kpis['today_appointments'] ?? 0))); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('بانتظار التأكيد', 'Pending Confirmation')); ?></p>
            <p class="cms-kpi-value"><?php echo esc_html((string) ((int) ($kpis['pending_confirmations'] ?? 0))); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('المتابعات المستحقة', 'Due Follow-Ups')); ?></p>
            <p class="cms-kpi-value is-accent"><?php echo esc_html((string) ((int) ($kpis['due_follow_ups'] ?? 0))); ?></p>
        </div>
        <div class="cms-kpi-card">
            <p class="cms-kpi-label"><?php echo esc_html($tr('إشعارات غير مقروءة', 'Unread Notifications')); ?></p>
            <p class="cms-kpi-value"><?php echo esc_html((string) ((int) ($kpis['unread_notifications'] ?? 0))); ?></p>
        </div>
    </div>

    <div class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('مواعيد اليوم', "Today's Appointments")); ?></h2>
            <a class="cms-link-inline" href="<?php echo esc_url(add_query_arg(['tab' => 'appointments', 'lang' => $lang], $portal_url)); ?>">
                <?php echo esc_html($tr('عرض الكل', 'View All')); ?>
            </a>
        </div>
        <?php $today_appts = $data['today_appointments'] ?? []; ?>
        <?php if (empty($today_appts)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد مواعيد مسجلة اليوم.', 'No appointments scheduled for today.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html($tr('الوقت', 'Time')); ?></th>
                            <th><?php echo esc_html($tr('المريض', 'Patient')); ?></th>
                            <th><?php echo esc_html($tr('الحجز', 'Code')); ?></th>
                            <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                            <th><?php echo esc_html($tr('تحديث', 'Action')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($today_appts as $appt): ?>
                            <tr>
                                <td class="cms-font-data"><?php echo esc_html((string) ($appt['start_time'] ?? '')); ?></td>
                                <td>
                                    <strong><?php echo esc_html((string) ($appt['patient_name_snapshot'] ?? '')); ?></strong>
                                    <?php if (!empty($appt['patient_id'])): ?>
                                        <div><a class="cms-link-inline" style="font-size:0.75rem;" href="<?php echo esc_url(add_query_arg(['tab' => 'patient_view', 'patient_id' => (int) $appt['patient_id'], 'lang' => $lang], $portal_url)); ?>"><?php echo esc_html($tr('ملف المريض', 'Patient Profile')); ?></a></div>
                                    <?php endif; ?>
                                </td>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($appt['booking_code'] ?? '')); ?></td>
                                <td><span class="cms-badge cms-badge-<?php echo esc_attr((string) ($appt['status'] ?? '')); ?>"><?php echo esc_html($lbl_status((string) ($appt['status'] ?? ''))); ?></span></td>
                                <td>
                                    <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-inline-form">
                                        <input type="hidden" name="action" value="cms_dash_action" />
                                        <input type="hidden" name="dash_action" value="update_appointment" />
                                        <input type="hidden" name="appointment_id" value="<?php echo esc_attr((string) ((int) $appt['id'])); ?>" />
                                        <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
                                        <?php wp_nonce_field('cms_clinic_dash_update_appointment', '_cms_nonce'); ?>
                                        <select name="status" class="cms-select" aria-label="<?php echo esc_attr($tr('حالة الموعد', 'Appointment Status')); ?>">
                                            <?php foreach ($appt_statuses as $st): ?>
                                                <option value="<?php echo esc_attr($st); ?>" <?php selected((string) ($appt['status'] ?? ''), $st); ?>><?php echo esc_html($lbl_status($st)); ?></option>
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

    <div class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('مؤشرات المتابعة القادمة', 'Upcoming Follow-Up Indicators')); ?></h2>
            <a class="cms-link-inline" href="<?php echo esc_url(add_query_arg(['tab' => 'follow_ups', 'lang' => $lang], $portal_url)); ?>"><?php echo esc_html($tr('إدارة المتابعات', 'Manage')); ?></a>
        </div>
        <?php $due = $data['due_follow_ups'] ?? []; ?>
        <?php if (empty($due)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد متابعات عاجلة خلال الـ 7 أيام القادمة.', 'No follow-ups due in the next 7 days.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('تاريخ الاستحقاق', 'Due Date')); ?></th>
                        <th><?php echo esc_html($tr('المريض', 'Patient')); ?></th>
                        <th><?php echo esc_html($tr('السبب', 'Reason')); ?></th>
                        <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach (array_slice($due, 0, 5) as $f): ?>
                            <tr>
                                <td class="cms-font-data"><?php echo esc_html((string) ($f['due_date'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($f['patient_name'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($f['reason'] ?? '')); ?></td>
                                <td><span class="cms-badge cms-badge-<?php echo esc_attr((string) ($f['status'] ?? '')); ?>"><?php echo esc_html($lbl_status((string) ($f['status'] ?? ''))); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($active_tab === 'appointments'): ?>
    <?php foreach (['today_appointments' => $tr('مواعيد اليوم', "Today's Appointments"), 'upcoming_appointments' => $tr('المواعيد القادمة', 'Upcoming Appointments')] as $key => $heading): ?>
        <div class="cms-panel">
            <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($heading); ?></h2>
            <?php $rows = $data[$key] ?? []; ?>
            <?php if (empty($rows)): ?>
                <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد مواعيد.', 'No appointments found.')); ?></div>
            <?php else: ?>
                <div class="cms-table-scroll">
                    <table class="cms-table">
                        <thead><tr>
                            <th><?php echo esc_html($tr('التاريخ', 'Date')); ?></th>
                            <th><?php echo esc_html($tr('الوقت', 'Time')); ?></th>
                            <th><?php echo esc_html($tr('المريض', 'Patient')); ?></th>
                            <th><?php echo esc_html($tr('الهاتف', 'Phone')); ?></th>
                            <th><?php echo esc_html($tr('السبب', 'Reason')); ?></th>
                            <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                        </tr></thead>
                        <tbody>
                            <?php foreach ($rows as $a): ?>
                                <tr>
                                    <td class="cms-font-data"><?php echo esc_html((string) ($a['appointment_date'] ?? '')); ?></td>
                                    <td class="cms-font-data"><?php echo esc_html((string) ($a['start_time'] ?? '')); ?></td>
                                    <td>
                                        <strong><?php echo esc_html((string) ($a['patient_name_snapshot'] ?? '')); ?></strong>
                                        <?php if (!empty($a['is_waiting_list'])): ?>
                                            <span class="cms-badge cms-badge-pending"><?php echo esc_html($tr('انتظار', 'Waitlist')); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="cms-font-data" dir="ltr"><?php echo esc_html((string) ($a['patient_phone_snapshot'] ?? '')); ?></td>
                                    <td><?php echo esc_html((string) ($a['reason'] ?? '')); ?></td>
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
    <?php endforeach; ?>
<?php endif; ?>

<?php if ($active_tab === 'schedule'): ?>
    <div class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('جدول المواعيد اليومي', 'Appointment Schedule')); ?></h2>
        </div>
        <form method="get" action="<?php echo esc_url($portal_url); ?>" class="cms-filter-bar">
            <input type="hidden" name="tab" value="schedule" />
            <input type="hidden" name="lang" value="<?php echo esc_attr($lang); ?>" />
            <div class="cms-field">
                <label class="cms-label" for="cms-doc-sched-date"><?php echo esc_html($tr('اختر اليوم', 'Select Date')); ?></label>
                <input id="cms-doc-sched-date" type="date" name="date" class="cms-input cms-font-data" value="<?php echo esc_attr((string) ($data['sched_date'] ?? '')); ?>" />
            </div>
            <button type="submit" class="cms-btn cms-btn-primary cms-btn-sm"><?php echo esc_html($tr('عرض الجدول', 'Show Schedule')); ?></button>
        </form>
        <?php $day_rows = $data['day_schedule'] ?? []; ?>
        <?php if (empty($day_rows)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد مواعيد في هذا اليوم.', 'No appointments scheduled on this date.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('من', 'Start')); ?></th>
                        <th><?php echo esc_html($tr('إلى', 'End')); ?></th>
                        <th><?php echo esc_html($tr('المريض', 'Patient')); ?></th>
                        <th><?php echo esc_html($tr('النوع', 'Type')); ?></th>
                        <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($day_rows as $a): ?>
                            <tr>
                                <td class="cms-font-data"><?php echo esc_html((string) ($a['start_time'] ?? '')); ?></td>
                                <td class="cms-font-data"><?php echo esc_html((string) ($a['end_time'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($a['patient_name_snapshot'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($a['visit_type'] ?? '')); ?></td>
                                <td><span class="cms-badge cms-badge-<?php echo esc_attr((string) ($a['status'] ?? '')); ?>"><?php echo esc_html($lbl_status((string) ($a['status'] ?? ''))); ?></span></td>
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
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('البحث في ملفات المرضى المصرح بها', 'Search Authorized Patients')); ?></h2>
        <form method="get" action="<?php echo esc_url($portal_url); ?>" class="cms-filter-bar">
            <input type="hidden" name="tab" value="patients" />
            <input type="hidden" name="lang" value="<?php echo esc_attr($lang); ?>" />
            <div class="cms-field">
                <label class="cms-label" for="cms-doc-q"><?php echo esc_html($tr('الاسم أو الهاتف أو الكود', 'Name, phone, or code')); ?></label>
                <input id="cms-doc-q" type="text" name="q" class="cms-input" value="<?php echo esc_attr((string) ($data['search_q'] ?? '')); ?>" />
            </div>
            <div class="cms-field">
                <label class="cms-label" for="cms-doc-cls"><?php echo esc_html($tr('التصنيف', 'Classification')); ?></label>
                <select id="cms-doc-cls" name="cls" class="cms-select">
                    <option value=""><?php echo esc_html($tr('الكل', 'All')); ?></option>
                    <?php foreach (['new', 'returning', 'active', 'inactive'] as $c): ?>
                        <option value="<?php echo esc_attr($c); ?>" <?php selected((string) ($data['search_cls'] ?? ''), $c); ?>><?php echo esc_html($lbl_status($c)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="cms-btn cms-btn-primary cms-btn-sm"><?php echo esc_html($tr('بحث', 'Search')); ?></button>
        </form>
        <?php $patients = $data['patients'] ?? []; ?>
        <?php if (empty($patients)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد سجلات مرضى مطابقة ضمن نطاقك المصرح.', 'No matching patients within your authorized scope.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('الكود', 'Code')); ?></th>
                        <th><?php echo esc_html($tr('الاسم', 'Full Name')); ?></th>
                        <th><?php echo esc_html($tr('الهاتف', 'Phone')); ?></th>
                        <th><?php echo esc_html($tr('التصنيف', 'Classification')); ?></th>
                        <th><?php echo esc_html($tr('إجراء', 'View')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($patients as $p): ?>
                            <tr>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($p['patient_code'] ?? '')); ?></td>
                                <td><strong><?php echo esc_html((string) ($p['full_name'] ?? '')); ?></strong></td>
                                <td class="cms-font-data" dir="ltr"><?php echo esc_html((string) ($p['phone'] ?? '')); ?></td>
                                <td><span class="cms-badge"><?php echo esc_html($lbl_status((string) ($p['classification'] ?? 'new'))); ?></span></td>
                                <td>
                                    <a class="cms-link-inline" href="<?php echo esc_url(add_query_arg(['tab' => 'patient_view', 'patient_id' => (int) $p['id'], 'lang' => $lang], $portal_url)); ?>">
                                        <?php echo esc_html($tr('عرض الملف', 'Overview')); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('تسجيل مريض جديد (مرتبط بنطاق الدكتور)', 'Register Authorized Patient')); ?></h2>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="register_patient" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_register_patient', '_cms_nonce'); ?>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="cms-dp-name"><?php echo esc_html($tr('الاسم الكامل *', 'Full Name *')); ?></label>
                    <input id="cms-dp-name" type="text" name="full_name" class="cms-input" required maxlength="191" />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="cms-dp-phone"><?php echo esc_html($tr('رقم الهاتف *', 'Phone *')); ?></label>
                    <input id="cms-dp-phone" type="tel" name="phone" class="cms-input cms-font-data" dir="ltr" required maxlength="30" />
                </div>
            </div>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="cms-dp-dob"><?php echo esc_html($tr('تاريخ الميلاد', 'Date of Birth')); ?></label>
                    <input id="cms-dp-dob" type="date" name="date_of_birth" class="cms-input cms-font-data" />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="cms-dp-gender"><?php echo esc_html($tr('النوع', 'Gender')); ?></label>
                    <select id="cms-dp-gender" name="gender" class="cms-select">
                        <option value="unspecified"><?php echo esc_html($tr('غير محدد', 'Unspecified')); ?></option>
                        <option value="male"><?php echo esc_html($tr('ذكر', 'Male')); ?></option>
                        <option value="female"><?php echo esc_html($tr('أنثى', 'Female')); ?></option>
                    </select>
                </div>
            </div>
            <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('حفظ ملف المريض', 'Register Patient')); ?></button></div>
        </form>
    </div>
<?php endif; ?>

<?php if ($active_tab === 'patient_view'): ?>
    <?php if (!empty($data['patient_error'])): ?>
        <div class="cms-alert cms-alert-error"><?php echo esc_html((string) $data['patient_error']); ?></div>
    <?php elseif (!empty($data['selected_patient'])): ?>
        <?php $p = $data['selected_patient']; ?>
        <div class="cms-panel">
            <div class="cms-panel-head">
                <div>
                    <h2 class="cms-panel-title"><?php echo esc_html((string) ($p['full_name'] ?? '')); ?></h2>
                    <p class="cms-code-meta"><?php echo esc_html((string) ($p['patient_code'] ?? '')); ?></p>
                </div>
                <a class="cms-btn cms-btn-outline cms-btn-sm" href="<?php echo esc_url(add_query_arg(['tab' => 'patients', 'lang' => $lang], $portal_url)); ?>">
                    <?php echo esc_html($tr('عودة لقائمة المرضى', 'Back to Patients')); ?>
                </a>
            </div>
            <div class="cms-kpi-grid" style="margin-bottom:20px;">
                <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('الهاتف', 'Phone')); ?></p><p class="cms-font-data" dir="ltr"><?php echo esc_html((string) ($p['phone'] ?? '')); ?></p></div>
                <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('تاريخ الميلاد', 'Date of Birth')); ?></p><p class="cms-font-data"><?php echo esc_html((string) ($p['date_of_birth'] ?? '—')); ?></p></div>
                <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('النوع', 'Gender')); ?></p><p><?php echo esc_html((string) ($p['gender'] ?? 'unspecified')); ?></p></div>
                <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('التصنيف', 'Classification')); ?></p><p><span class="cms-badge"><?php echo esc_html($lbl_status((string) ($p['classification'] ?? 'new'))); ?></span></p></div>
            </div>
            <?php
            $emr_tpl = locate_template('template-parts/dashboards/doctor-emr.php', false, false);
            if (is_string($emr_tpl) && $emr_tpl !== '') {
                include $emr_tpl;
            }
            ?>
        </div>
        <div class="cms-panel">
            <h3 class="cms-panel-title" style="margin-bottom:12px;"><?php echo esc_html($tr('مواعيد المريض', 'Patient Appointments')); ?></h3>
            <?php $pappts = $data['patient_appointments'] ?? []; ?>
            <?php if (empty($pappts)): ?>
                <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد مواعيد مسجلة لهذا المريض.', 'No appointments recorded for this patient.')); ?></div>
            <?php else: ?>
                <div class="cms-table-scroll">
                    <table class="cms-table">
                        <thead><tr><th><?php echo esc_html($tr('التاريخ', 'Date')); ?></th><th><?php echo esc_html($tr('الوقت', 'Time')); ?></th><th><?php echo esc_html($tr('النوع', 'Type')); ?></th><th><?php echo esc_html($tr('الحالة', 'Status')); ?></th></tr></thead>
                        <tbody>
                            <?php foreach ($pappts as $pa): ?>
                                <tr>
                                    <td class="cms-font-data"><?php echo esc_html((string) ($pa['appointment_date'] ?? '')); ?></td>
                                    <td class="cms-font-data"><?php echo esc_html((string) ($pa['start_time'] ?? '')); ?></td>
                                    <td><?php echo esc_html((string) ($pa['visit_type'] ?? '')); ?></td>
                                    <td><span class="cms-badge cms-badge-<?php echo esc_attr((string) ($pa['status'] ?? '')); ?>"><?php echo esc_html($lbl_status((string) ($pa['status'] ?? ''))); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($active_tab === 'follow_ups'): ?>
    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('مؤشرات المتابعة الدورية', 'Follow-Up Indicators')); ?></h2>
        <?php $frows = $data['follow_ups'] ?? []; ?>
        <?php if (empty($frows)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد متابعات مجدولة.', 'No follow-ups scheduled.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('تاريخ الاستحقاق', 'Due Date')); ?></th>
                        <th><?php echo esc_html($tr('المريض', 'Patient')); ?></th>
                        <th><?php echo esc_html($tr('السبب', 'Reason')); ?></th>
                        <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                        <th><?php echo esc_html($tr('تحديث', 'Update')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($frows as $f): ?>
                            <tr>
                                <td class="cms-font-data"><?php echo esc_html((string) ($f['due_date'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($f['patient_name'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($f['reason'] ?? '')); ?></td>
                                <td><span class="cms-badge cms-badge-<?php echo esc_attr((string) ($f['status'] ?? '')); ?>"><?php echo esc_html($lbl_status((string) ($f['status'] ?? ''))); ?></span></td>
                                <td>
                                    <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-inline-form">
                                        <input type="hidden" name="action" value="cms_dash_action" />
                                        <input type="hidden" name="dash_action" value="update_follow_up" />
                                        <input type="hidden" name="follow_up_id" value="<?php echo esc_attr((string) ((int) $f['id'])); ?>" />
                                        <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
                                        <?php wp_nonce_field('cms_clinic_dash_update_follow_up', '_cms_nonce'); ?>
                                        <select name="status" class="cms-select">
                                            <?php foreach (['scheduled', 'completed', 'missed', 'cancelled'] as $fs): ?>
                                                <option value="<?php echo esc_attr($fs); ?>" <?php selected((string) ($f['status'] ?? ''), $fs); ?>><?php echo esc_html($lbl_status($fs)); ?></option>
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

<?php if ($active_tab === 'inbox'): ?>
    <?php
    $convs = isset($data['conversations']) && is_array($data['conversations']) ? $data['conversations'] : [];
    $active_conv = isset($data['active_conv']) && is_array($data['active_conv']) ? $data['active_conv'] : null;
    $active_msgs = isset($data['active_conv_messages']) && is_array($data['active_conv_messages']) ? $data['active_conv_messages'] : [];
    $active_atts = isset($data['active_conv_attachments']) && is_array($data['active_conv_attachments']) ? $data['active_conv_attachments'] : [];
    $inbox_pts = isset($data['patients']) && is_array($data['patients']) ? $data['patients'] : [];
    $inbox_err = (string) ($data['inbox_error'] ?? '');
    $inbox_url = add_query_arg(['tab' => 'inbox', 'lang' => $lang], $portal_url);
    $refresh_url = $active_conv ? add_query_arg('conv_id', (int) $active_conv['id'], $inbox_url) : $inbox_url;
    ?>
    <div class="cms-panel">
        <div class="cms-panel-head">
            <div>
                <h2 class="cms-panel-title"><?php echo esc_html($tr('صندوق الرسائل الخاصة (تحديث يدوي فقط)', 'Private Inbox (Manual Refresh Only)')); ?></h2>
                <p class="cms-code-meta">
                    <?php echo esc_html($tr(
                        'لا يوجد Polling تلقائي أو WebSockets. اضغط "تحديث" لجلب أحدث الرسائل.',
                        'No automatic polling or WebSockets. Click Refresh to check for new messages.'
                    )); ?>
                </p>
            </div>
            <a class="cms-btn cms-btn-outline cms-btn-sm" href="<?php echo esc_url($refresh_url); ?>"><?php echo esc_html($tr('تحديث يدوي', 'Refresh')); ?></a>
        </div>

        <?php if ($inbox_err !== ''): ?>
            <div class="cms-alert cms-alert-error"><?php echo esc_html($inbox_err); ?></div>
        <?php endif; ?>

        <div class="cms-inbox-grid">
            <div class="cms-inbox-list">
                <?php if (empty($convs)): ?>
                    <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد محادثات بعد.', 'No conversations yet.')); ?></div>
                <?php else: ?>
                    <?php foreach ($convs as $cv): ?>
                        <?php $is_sel = $active_conv && (int) $active_conv['id'] === (int) $cv['id']; ?>
                        <a class="cms-inbox-item<?php echo $is_sel ? ' is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('conv_id', (int) $cv['id'], $inbox_url)); ?>">
                            <div class="cms-panel-head" style="margin-bottom:4px;">
                                <strong><?php echo esc_html((string) ($cv['patient_name'] ?? '')); ?></strong>
                                <?php if ((int) ($cv['unread_count'] ?? 0) > 0): ?>
                                    <span class="cms-dash-count"><?php echo esc_html((string) ((int) $cv['unread_count'])); ?></span>
                                <?php endif; ?>
                            </div>
                            <p class="cms-code-meta"><?php echo esc_html((string) ($cv['subject'] ?? '') . ' · ' . substr((string) ($cv['last_message_at'] ?? ''), 0, 16)); ?></p>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>

                <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack" style="margin-top:16px;padding-top:14px;border-top:1px solid var(--cms-slate-200);">
                    <input type="hidden" name="action" value="cms_dash_action" />
                    <input type="hidden" name="dash_action" value="open_conversation" />
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url($inbox_url); ?>" />
                    <?php wp_nonce_field('cms_clinic_dash_open_conversation', '_cms_nonce'); ?>
                    <div class="cms-field">
                        <label class="cms-label" for="inb-pat"><?php echo esc_html($tr('بدء محادثة مع مريض مصرح', 'Start Thread With Authorized Patient')); ?></label>
                        <select id="inb-pat" name="patient_id" class="cms-select" required>
                            <option value=""><?php echo esc_html($tr('اختر مريضاً...', 'Select patient...')); ?></option>
                            <?php foreach ($inbox_pts as $ip): ?>
                                <option value="<?php echo esc_attr((string) ((int) $ip['id'])); ?>">
                                    <?php echo esc_html((string) ($ip['full_name'] ?? '') . ' (' . (string) ($ip['patient_code'] ?? '') . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <input type="text" name="subject" class="cms-input" placeholder="<?php echo esc_attr($tr('موضوع الرسالة', 'Subject')); ?>" maxlength="200" />
                    <button type="submit" class="cms-btn cms-btn-outline cms-btn-sm"><?php echo esc_html($tr('فتح المحادثة', 'Open Thread')); ?></button>
                </form>
            </div>

            <div class="cms-inbox-thread">
                <?php if (!$active_conv): ?>
                    <div class="cms-empty-state"><?php echo esc_html($tr('اختر محادثة من القائمة لعرض الرسائل.', 'Select a conversation from the list to view messages.')); ?></div>
                <?php else: ?>
                    <div class="cms-panel-head" style="margin-bottom:12px;">
                        <div>
                            <strong><?php echo esc_html((string) ($active_conv['patient_name'] ?? '')); ?></strong>
                            <span class="cms-code-meta"> · <?php echo esc_html((string) ($active_conv['subject'] ?? '')); ?></span>
                        </div>
                        <a class="cms-link-inline" href="<?php echo esc_url(add_query_arg(['tab' => 'patient_view', 'patient_id' => (int) $active_conv['patient_id'], 'lang' => $lang], $portal_url)); ?>">
                            <?php echo esc_html($tr('ملف المريض', 'Open EMR')); ?>
                        </a>
                    </div>
                    <div class="cms-msg-list">
                        <?php if (empty($active_msgs)): ?>
                            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد رسائل بعد في هذه المحادثة.', 'No messages in this conversation yet.')); ?></div>
                        <?php else: ?>
                            <?php foreach ($active_msgs as $msg): ?>
                                <div class="cms-msg-item">
                                    <p><?php echo esc_html((string) ($msg['body'] ?? '')); ?></p>
                                    <?php if (!empty($msg['attachment_public_id']) && !empty($data['storage_verified'])): ?>
                                        <?php
                                        $apub = (string) $msg['attachment_public_id'];
                                        $ascope = 'cms_clinic_download_att_' . str_replace('-', '_', strtolower($apub));
                                        $aurl = wp_nonce_url(add_query_arg(['action' => 'cms_download_attachment', 'id' => $apub], $action_url), $ascope, '_cms_nonce');
                                        ?>
                                        <p style="margin-top:6px;"><a class="cms-link-inline" href="<?php echo esc_url($aurl); ?>"><?php echo esc_html((string) ($msg['attachment_name'] ?? 'Attachment')); ?></a></p>
                                    <?php endif; ?>
                                    <p class="cms-code-meta"><?php echo esc_html('User #' . (int) ($msg['sender_user_id'] ?? 0) . ' · ' . (string) ($msg['created_at'] ?? '')); ?></p>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack" style="margin-top:16px;">
                        <input type="hidden" name="action" value="cms_dash_action" />
                        <input type="hidden" name="dash_action" value="send_message" />
                        <input type="hidden" name="conversation_id" value="<?php echo esc_attr((string) ((int) $active_conv['id'])); ?>" />
                        <input type="hidden" name="redirect_to" value="<?php echo esc_url($refresh_url); ?>" />
                        <?php wp_nonce_field('cms_clinic_dash_send_message', '_cms_nonce'); ?>
                        <div class="cms-field">
                            <label class="cms-label" for="inb-body"><?php echo esc_html($tr('نص الرسالة', 'Message')); ?></label>
                            <textarea id="inb-body" name="body" rows="3" class="cms-textarea" required maxlength="3000"></textarea>
                        </div>
                        <?php if (!empty($active_atts)): ?>
                            <div class="cms-field">
                                <label class="cms-label" for="inb-att"><?php echo esc_html($tr('إرفاق ملف مريض مصرح (اختياري)', 'Reference Patient Attachment (Optional)')); ?></label>
                                <select id="inb-att" name="attachment_id" class="cms-select">
                                    <option value=""><?php echo esc_html($tr('بدون مرفق', 'None')); ?></option>
                                    <?php foreach ($active_atts as $aa): ?>
                                        <option value="<?php echo esc_attr((string) ((int) $aa['id'])); ?>"><?php echo esc_html((string) ($aa['original_name'] ?? '')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('إرسال الرد', 'Send Reply')); ?></button></div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($active_tab === 'notifications'): ?>
    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('الإشعارات', 'Notifications')); ?></h2>
        <?php $nrows = $data['notifications'] ?? []; ?>
        <?php if (empty($nrows)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد إشعارات جديدة.', 'No notifications yet.')); ?></div>
        <?php else: ?>
            <div class="cms-stack">
                <?php foreach ($nrows as $n): ?>
                    <div class="cms-card" style="<?php echo empty($n['is_read']) ? 'border-color: var(--cms-blue);' : ''; ?>">
                        <div class="cms-panel-head" style="margin-bottom:6px;">
                            <strong><?php echo esc_html($tr((string) ($n['title_ar'] ?? ''), (string) ($n['title_en'] ?? ''))); ?></strong>
                            <?php if (empty($n['is_read'])): ?>
                                <form method="post" action="<?php echo esc_url($action_url); ?>">
                                    <input type="hidden" name="action" value="cms_dash_action" />
                                    <input type="hidden" name="dash_action" value="mark_notification_read" />
                                    <input type="hidden" name="notification_id" value="<?php echo esc_attr((string) ((int) $n['id'])); ?>" />
                                    <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
                                    <?php wp_nonce_field('cms_clinic_dash_mark_notification_read', '_cms_nonce'); ?>
                                    <button type="submit" class="cms-btn cms-btn-outline cms-btn-sm"><?php echo esc_html($tr('تحديد كمقروء', 'Mark Read')); ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <p class="cms-section-lead"><?php echo esc_html($tr((string) ($n['body_ar'] ?? ''), (string) ($n['body_en'] ?? ''))); ?></p>
                        <p class="cms-code-meta" style="margin-top:8px;"><?php echo esc_html((string) ($n['created_at'] ?? '')); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
