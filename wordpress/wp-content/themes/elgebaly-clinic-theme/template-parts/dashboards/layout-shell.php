<?php

declare(strict_types=1);

/**
 * Shared responsive workspace shell for Phase 4 dashboards.
 * Receives $cms_dash and $cms_dash_view_file from DashboardController.
 */

if (!defined('ABSPATH')) {
    exit;
}

$d          = isset($cms_dash) && is_array($cms_dash) ? $cms_dash : [];
$is_ar      = !empty($d['is_ar']);
$lang       = (string) ($d['lang'] ?? 'ar');
$role       = (string) ($d['role'] ?? 'none');
$role_label = (string) ($d['role_label'] ?? '');
$user_name  = (string) ($d['user_name'] ?? '');
$active_tab = (string) ($d['active_tab'] ?? 'overview');
$portal_url = (string) ($d['portal_url'] ?? elgebaly_clinic_page_url('portal'));
$logout_url = (string) ($d['logout_url'] ?? wp_logout_url());
$flash      = isset($d['flash']) && is_array($d['flash']) ? $d['flash'] : null;
$data       = isset($d['data']) && is_array($d['data']) ? $d['data'] : [];

$tr = static function (string $ar, string $en) use ($is_ar): string {
    return $is_ar ? $ar : $en;
};

$nav_map = [
    'doctor' => [
        ['key' => 'overview',      'label' => $tr('نظرة عامة', 'Overview')],
        ['key' => 'appointments',  'label' => $tr('المواعيد', 'Appointments')],
        ['key' => 'schedule',      'label' => $tr('جدول اليوم', 'Daily Schedule')],
        ['key' => 'patients',      'label' => $tr('المرضى', 'Patients')],
        ['key' => 'follow_ups',    'label' => $tr('المتابعات', 'Follow-Ups'), 'badge' => count($data['due_follow_ups'] ?? [])],
        ['key' => 'inbox',         'label' => $tr('الرسائل الخاصة', 'Private Inbox'), 'badge' => (int) ($data['unread_messages'] ?? 0)],
        ['key' => 'notifications', 'label' => $tr('الإشعارات', 'Notifications'), 'badge' => (int) ($data['unread_notifications'] ?? 0)],
    ],
    'receptionist' => [
        ['key' => 'today',        'label' => $tr('مواعيد اليوم', "Today's Appointments")],
        ['key' => 'book',         'label' => $tr('حجز موعد جديد', 'Register Appointment')],
        ['key' => 'waiting_list', 'label' => $tr('قائمة الانتظار', 'Waiting List'), 'badge' => (int) ($data['kpis']['waiting_count'] ?? 0)],
        ['key' => 'patients',     'label' => $tr('بيانات المرضى', 'Patient Demographics')],
        ['key' => 'inquiries',    'label' => $tr('استفسارات التواصل', 'Contact Inquiries'), 'badge' => (int) ($data['kpis']['new_inquiries'] ?? 0)],
    ],
    'super_admin' => [
        ['key' => 'overview',  'label' => $tr('نظرة عامة', 'Overview')],
        ['key' => 'users',     'label' => $tr('المستخدمون والأدوار', 'Users & Roles')],
        ['key' => 'doctors',   'label' => $tr('الأطباء', 'Doctors')],
        ['key' => 'branches',  'label' => $tr('الفروع ومواعيد العمل', 'Branches & Hours')],
        ['key' => 'settings',  'label' => $tr('إعدادات العيادة والموقع', 'Clinic & Site Settings')],
        ['key' => 'inquiries', 'label' => $tr('الاستفسارات', 'Contact Inquiries')],
        ['key' => 'audit',     'label' => $tr('سجل المراجعة', 'Audit Logs')],
        ['key' => 'system',    'label' => $tr('النظام والتخزين', 'System & Storage')],
    ],
    'patient' => [
        ['key' => 'overview',      'label' => $tr('ملخص حسابي', 'Overview')],
        ['key' => 'profile',       'label' => $tr('بياناتي الشخصية', 'My Profile')],
        ['key' => 'appointments',  'label' => $tr('مواعيدي', 'Appointments')],
        ['key' => 'history',       'label' => $tr('التاريخ الطبي', 'Medical History')],
        ['key' => 'visits',        'label' => $tr('الزيارات والتشخيص', 'Clinical Visits')],
        ['key' => 'prescriptions', 'label' => $tr('الروشتات', 'Prescriptions')],
        ['key' => 'labs',          'label' => $tr('التحاليل الطبية', 'Lab Results')],
        ['key' => 'follow_ups',    'label' => $tr('المتابعات', 'Follow-Ups')],
        ['key' => 'attachments',   'label' => $tr('المرفقات الطبية', 'Attachments')],
        ['key' => 'messages',      'label' => $tr('الرسائل الخاصة', 'Messages'), 'badge' => (int) ($data['unread_messages'] ?? 0)],
        ['key' => 'consents',      'label' => $tr('الموافقات والخصوصية', 'Consents & Privacy')],
        ['key' => 'account',       'label' => $tr('إعدادات الحساب', 'Account & Session')],
    ],
];

$tabs = $nav_map[$role] ?? [];
?>
<div class="cms-container cms-dash-wrap">
    <div class="cms-dash-shell">
        <aside class="cms-dash-sidebar" aria-label="<?php echo esc_attr($tr('قائمة لوحة التحكم', 'Workspace Navigation')); ?>">
            <div class="cms-dash-user">
                <p class="cms-dash-user-name"><?php echo esc_html($user_name); ?></p>
                <span class="cms-dash-role-tag<?php echo $role === 'doctor' ? ' is-teal' : ''; ?>">
                    <?php echo esc_html($role_label); ?>
                </span>
            </div>

            <nav class="cms-dash-nav">
                <?php foreach ($tabs as $item): ?>
                    <?php
                    $is_locked = !empty($item['locked']);
                    $is_active = $active_tab === $item['key'] || ($role === 'doctor' && $active_tab === 'patient_view' && $item['key'] === 'patients');
                    $badge     = isset($item['badge']) ? (int) $item['badge'] : 0;
                    $tab_url   = add_query_arg(['tab' => $item['key'], 'lang' => $lang], $portal_url);
                    ?>
                    <?php if ($is_locked): ?>
                        <span class="cms-dash-nav-link is-locked" aria-disabled="true">
                            <span><?php echo esc_html($item['label']); ?></span>
                        </span>
                    <?php else: ?>
                        <a
                            class="cms-dash-nav-link<?php echo $is_active ? ' is-active' : ''; ?>"
                            href="<?php echo esc_url($tab_url); ?>"
                            <?php echo $is_active ? 'aria-current="page"' : ''; ?>
                        >
                            <span><?php echo esc_html($item['label']); ?></span>
                            <?php if ($badge > 0): ?>
                                <span class="cms-dash-count"><?php echo esc_html((string) $badge); ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>

            <div class="cms-dash-sidebar-foot">
                <a class="cms-link-inline" href="<?php echo esc_url(elgebaly_clinic_page_url('home')); ?>">
                    <?php echo esc_html($tr('العودة للموقع العام', 'Public Website')); ?>
                </a>
                <a class="cms-link-inline" style="color:var(--cms-danger-text);" href="<?php echo esc_url($logout_url); ?>">
                    <?php echo esc_html($tr('تسجيل الخروج', 'Sign Out')); ?>
                </a>
            </div>
        </aside>

        <div class="cms-dash-main">
            <div class="cms-phase-banner">
                <strong><?php echo esc_html($tr('بيئة تجريبية (بيانات اصطناعية فقط):', 'Demo Environment (Synthetic Data Only):')); ?></strong>
                <?php echo esc_html($tr(
                    'لا تقم بإدخال بيانات مرضى حقيقية على الاستضافة التجريبية.',
                    'Do not enter real patient information on demo or free hosting.'
                )); ?>
            </div>

            <?php if ($flash): ?>
                <?php $cls = ($flash['level'] ?? '') === 'error' ? 'cms-alert-error' : 'cms-alert-success'; ?>
                <div class="cms-alert <?php echo esc_attr($cls); ?>" role="status">
                    <?php echo esc_html($tr((string) ($flash['ar'] ?? ''), (string) ($flash['en'] ?? ''))); ?>
                </div>
            <?php endif; ?>

            <?php
            if (isset($cms_dash_view_file) && is_string($cms_dash_view_file) && is_file($cms_dash_view_file)) {
                include $cms_dash_view_file;
            }
            ?>
        </div>
    </div>
</div>
