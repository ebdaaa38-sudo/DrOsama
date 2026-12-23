<?php

declare(strict_types=1);

/**
 * Super Admin Workspace presentation template (Phase 4).
 * Requires explicit `cms_super_admin` clinic role (NOT plain WP administrator).
 */

if (!defined('ABSPATH')) {
    exit;
}

$d          = isset($cms_dash) && is_array($cms_dash) ? $cms_dash : [];
$is_ar      = !empty($d['is_ar']);
$lang       = (string) ($d['lang'] ?? 'ar');
$active_tab = (string) ($d['active_tab'] ?? 'overview');
$portal_url = (string) ($d['portal_url'] ?? elgebaly_clinic_page_url('portal'));
$action_url = (string) ($d['action_url'] ?? admin_url('admin-post.php'));
$data       = isset($d['data']) && is_array($d['data']) ? $d['data'] : [];
$kpis       = isset($data['kpis']) && is_array($data['kpis']) ? $data['kpis'] : [];
$counts     = isset($d['table_counts']) && is_array($d['table_counts']) ? $d['table_counts'] : [];

$tr = static function (string $ar, string $en) use ($is_ar): string {
    return $is_ar ? $ar : $en;
};
$current_url = add_query_arg(['tab' => $active_tab, 'lang' => $lang], $portal_url);
$days = [
    'saturday'  => $tr('السبت', 'Saturday'),
    'sunday'    => $tr('الأحد', 'Sunday'),
    'monday'    => $tr('الإثنين', 'Monday'),
    'tuesday'   => $tr('الثلاثاء', 'Tuesday'),
    'wednesday' => $tr('الأربعاء', 'Wednesday'),
    'thursday'  => $tr('الخميس', 'Thursday'),
    'friday'    => $tr('الجمعة', 'Friday'),
];
?>
<div class="cms-dash-header">
    <div>
        <h1 class="cms-dash-title"><?php echo esc_html($tr('لوحة مدير النظام', 'Super Admin Dashboard')); ?></h1>
        <p class="cms-dash-subtitle"><?php echo esc_html($tr('إدارة المستخدمين، الأطباء، الفروع، إعدادات العيادة والموقع، وسجل المراجعة.', 'Manage users, roles, doctors, branches, clinic settings, and audit logs.')); ?></p>
    </div>
</div>

<?php if ($active_tab === 'overview'): ?>
    <div class="cms-kpi-grid">
        <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('المستخدمون', 'Users')); ?></p><p class="cms-kpi-value"><?php echo esc_html((string) ((int) ($kpis['users_count'] ?? 0))); ?></p></div>
        <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('الأطباء النشطون', 'Active Doctors')); ?></p><p class="cms-kpi-value"><?php echo esc_html((string) ((int) ($kpis['doctors_count'] ?? 0))); ?></p></div>
        <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('الفروع', 'Branches')); ?></p><p class="cms-kpi-value"><?php echo esc_html((string) ((int) ($kpis['branches_count'] ?? 0))); ?></p></div>
        <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('استفسارات جديدة', 'New Inquiries')); ?></p><p class="cms-kpi-value is-accent"><?php echo esc_html((string) ((int) ($kpis['new_inquiries'] ?? 0))); ?></p></div>
    </div>

    <div class="cms-panel">
        <div class="cms-panel-head">
            <h2 class="cms-panel-title"><?php echo esc_html($tr('أحدث أحداث سجل المراجعة', 'Recent Audit Activity')); ?></h2>
            <a class="cms-link-inline" href="<?php echo esc_url(add_query_arg(['tab' => 'audit', 'lang' => $lang], $portal_url)); ?>"><?php echo esc_html($tr('السجل الكامل', 'Full Log')); ?></a>
        </div>
        <?php $logs = $data['audit_logs'] ?? []; ?>
        <?php if (empty($logs)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد أحداث مسجلة بعد.', 'No audit logs yet.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr><th><?php echo esc_html($tr('الوقت', 'Time')); ?></th><th><?php echo esc_html($tr('الدور', 'Role')); ?></th><th><?php echo esc_html($tr('الإجراء', 'Action')); ?></th><th><?php echo esc_html($tr('الكيان', 'Entity')); ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($log['created_at'] ?? '')); ?></td>
                                <td><span class="cms-badge"><?php echo esc_html((string) ($log['actor_role'] ?? '')); ?></span></td>
                                <td class="cms-font-data"><?php echo esc_html((string) ($log['action'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($log['entity_type'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($active_tab === 'users'): ?>
    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('إنشاء حساب طاقم جديد', 'Create Clinic User Account')); ?></h2>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="admin_create_user" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_admin_create_user', '_cms_nonce'); ?>
            <div class="cms-form-grid-2">
                <div class="cms-field"><label class="cms-label" for="cms-au-user"><?php echo esc_html($tr('اسم المستخدم *', 'Username *')); ?></label><input id="cms-au-user" type="text" name="username" class="cms-input" required /></div>
                <div class="cms-field"><label class="cms-label" for="cms-au-email"><?php echo esc_html($tr('البريد الإلكتروني *', 'Email *')); ?></label><input id="cms-au-email" type="email" name="email" class="cms-input" dir="ltr" required /></div>
            </div>
            <div class="cms-form-grid-2">
                <div class="cms-field"><label class="cms-label" for="cms-au-name"><?php echo esc_html($tr('الاسم المعروض *', 'Display Name *')); ?></label><input id="cms-au-name" type="text" name="display_name" class="cms-input" required /></div>
                <div class="cms-field">
                    <label class="cms-label" for="cms-au-role"><?php echo esc_html($tr('دور العيادة', 'Clinic Role')); ?></label>
                    <select id="cms-au-role" name="clinic_role" class="cms-select">
                        <option value="receptionist"><?php echo esc_html($tr('موظف استقبال', 'Receptionist')); ?></option>
                        <option value="doctor"><?php echo esc_html($tr('دكتور', 'Doctor')); ?></option>
                        <option value="super_admin"><?php echo esc_html($tr('مدير النظام', 'Super Admin')); ?></option>
                        <option value="patient"><?php echo esc_html($tr('مريض', 'Patient')); ?></option>
                    </select>
                </div>
            </div>
            <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('إنشاء الحساب', 'Create Account')); ?></button></div>
        </form>
    </div>

    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('إدارة المستخدمين والأدوار الصريحة', 'Manage Users & Explicit Clinic Roles')); ?></h2>
        <div class="cms-phase-banner" style="margin-bottom:14px;">
            <?php echo esc_html($tr(
                'صلاحية مدير ووردبريس الافتراضية (administrator) لا تمنح تلقائياً أي وصول لبيانات العيادة إلا بتعيين دور عيادة صريح.',
                'Built-in WordPress administrator status does NOT automatically grant clinic or medical access. Assign an explicit clinic role below.'
            )); ?>
        </div>
        <div class="cms-table-scroll">
            <table class="cms-table">
                <thead><tr><th>ID</th><th><?php echo esc_html($tr('الاسم', 'User')); ?></th><th><?php echo esc_html($tr('البريد', 'Email')); ?></th><th><?php echo esc_html($tr('أدوار WP', 'WP Roles')); ?></th><th><?php echo esc_html($tr('دور العيادة / الحالة', 'Clinic Role & Status')); ?></th></tr></thead>
                <tbody>
                    <?php foreach (($data['wp_users'] ?? []) as $u): ?>
                        <tr>
                            <td class="cms-font-data"><?php echo esc_html((string) ((int) $u['id'])); ?></td>
                            <td><strong><?php echo esc_html((string) ($u['display_name'] ?? '')); ?></strong></td>
                            <td dir="ltr"><?php echo esc_html((string) ($u['email'] ?? '')); ?></td>
                            <td class="cms-code-meta"><?php echo esc_html((string) ($u['wp_roles'] ?? '')); ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-inline-form">
                                    <input type="hidden" name="action" value="cms_dash_action" />
                                    <input type="hidden" name="dash_action" value="admin_update_user_role" />
                                    <input type="hidden" name="target_user_id" value="<?php echo esc_attr((string) ((int) $u['id'])); ?>" />
                                    <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
                                    <?php wp_nonce_field('cms_clinic_dash_admin_update_user_role', '_cms_nonce'); ?>
                                    <select name="clinic_role" class="cms-select">
                                        <?php foreach (['none', 'super_admin', 'doctor', 'receptionist', 'patient'] as $r): ?>
                                            <option value="<?php echo esc_attr($r); ?>" <?php selected((string) ($u['clinic_role'] ?? 'none'), $r); ?>><?php echo esc_html($r); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <label class="cms-checkbox-inline">
                                        <input type="checkbox" name="is_active" value="1" <?php checked(!empty($u['is_active'])); ?> />
                                        <span><?php echo esc_html($tr('نشط', 'Active')); ?></span>
                                    </label>
                                    <button type="submit" class="cms-btn cms-btn-outline cms-btn-sm"><?php echo esc_html($tr('حفظ', 'Save')); ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php if ($active_tab === 'doctors'): ?>
    <?php foreach (($data['doctors'] ?? []) as $doc): ?>
        <div class="cms-panel">
            <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr((string) ($doc['full_name_ar'] ?? ''), (string) ($doc['full_name_en'] ?? ''))); ?></h2>
            <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
                <input type="hidden" name="action" value="cms_dash_action" />
                <input type="hidden" name="dash_action" value="admin_update_doctor" />
                <input type="hidden" name="doctor_id" value="<?php echo esc_attr((string) ((int) $doc['id'])); ?>" />
                <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
                <?php wp_nonce_field('cms_clinic_dash_admin_update_doctor', '_cms_nonce'); ?>
                <div class="cms-form-grid-2">
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('الاسم (عربي)', 'Name (AR)')); ?></label><input type="text" name="full_name_ar" class="cms-input" value="<?php echo esc_attr((string) ($doc['full_name_ar'] ?? '')); ?>" /></div>
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('الاسم (إنجليزي)', 'Name (EN)')); ?></label><input type="text" name="full_name_en" class="cms-input" dir="ltr" value="<?php echo esc_attr((string) ($doc['full_name_en'] ?? '')); ?>" /></div>
                </div>
                <div class="cms-form-grid-2">
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('التخصص (عربي)', 'Specialty (AR)')); ?></label><input type="text" name="specialty_ar" class="cms-input" value="<?php echo esc_attr((string) ($doc['specialty_ar'] ?? '')); ?>" /></div>
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('التخصص (إنجليزي)', 'Specialty (EN)')); ?></label><input type="text" name="specialty_en" class="cms-input" dir="ltr" value="<?php echo esc_attr((string) ($doc['specialty_en'] ?? '')); ?>" /></div>
                </div>
                <div class="cms-form-grid-2">
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('حساب WP المرتبط', 'Linked WP User ID')); ?></label><input type="number" name="wp_user_id" class="cms-input cms-font-data" value="<?php echo esc_attr((string) ($doc['wp_user_id'] ?? '')); ?>" /></div>
                    <div class="cms-field">
                        <label class="cms-label"><?php echo esc_html($tr('الفرع المصرح', 'Authorized Branch')); ?></label>
                        <select name="branch_id" class="cms-select">
                            <?php foreach (($data['branches'] ?? []) as $br): ?>
                                <option value="<?php echo esc_attr((string) ((int) $br['id'])); ?>" <?php selected((int) ($doc['branch_id'] ?? 0), (int) $br['id']); ?>><?php echo esc_html($tr((string) ($br['name_ar'] ?? ''), (string) ($br['name_en'] ?? ''))); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="cms-form-grid-2">
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('نبذة (عربي)', 'Bio (AR)')); ?></label><textarea name="bio_ar" class="cms-textarea"><?php echo esc_textarea((string) ($doc['bio_ar'] ?? '')); ?></textarea></div>
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('نبذة (إنجليزي)', 'Bio (EN)')); ?></label><textarea name="bio_en" class="cms-textarea" dir="ltr"><?php echo esc_textarea((string) ($doc['bio_en'] ?? '')); ?></textarea></div>
                </div>
                <div class="cms-form-grid-2">
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('الخبرة (حقل نصي)', 'Experience Placeholder')); ?></label><input type="text" name="experience_placeholder" class="cms-input" value="<?php echo esc_attr((string) ($doc['experience_placeholder'] ?? '')); ?>" /></div>
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('مدة الكشف (دقيقة)', 'Slot Duration (min)')); ?></label><input type="number" name="consultation_duration_minutes" min="10" max="120" class="cms-input cms-font-data" value="<?php echo esc_attr((string) ((int) ($doc['consultation_duration_minutes'] ?? 30))); ?>" /></div>
                </div>
                <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('حفظ بيانات الطبيب', 'Save Doctor')); ?></button></div>
            </form>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php if ($active_tab === 'branches'): ?>
    <?php foreach (($data['branches'] ?? []) as $br): ?>
        <?php $wh = is_array($br['working_hours'] ?? null) ? $br['working_hours'] : []; ?>
        <div class="cms-panel">
            <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr((string) ($br['name_ar'] ?? ''), (string) ($br['name_en'] ?? ''))); ?></h2>
            <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
                <input type="hidden" name="action" value="cms_dash_action" />
                <input type="hidden" name="dash_action" value="admin_update_branch" />
                <input type="hidden" name="branch_id" value="<?php echo esc_attr((string) ((int) $br['id'])); ?>" />
                <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
                <?php wp_nonce_field('cms_clinic_dash_admin_update_branch', '_cms_nonce'); ?>
                <div class="cms-form-grid-2">
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('اسم الفرع (عربي)', 'Name (AR)')); ?></label><input type="text" name="name_ar" class="cms-input" value="<?php echo esc_attr((string) ($br['name_ar'] ?? '')); ?>" /></div>
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('اسم الفرع (إنجليزي)', 'Name (EN)')); ?></label><input type="text" name="name_en" class="cms-input" dir="ltr" value="<?php echo esc_attr((string) ($br['name_en'] ?? '')); ?>" /></div>
                </div>
                <div class="cms-form-grid-2">
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('العنوان (عربي)', 'Address (AR)')); ?></label><input type="text" name="address_ar" class="cms-input" value="<?php echo esc_attr((string) ($br['address_ar'] ?? '')); ?>" /></div>
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('العنوان (إنجليزي)', 'Address (EN)')); ?></label><input type="text" name="address_en" class="cms-input" dir="ltr" value="<?php echo esc_attr((string) ($br['address_en'] ?? '')); ?>" /></div>
                </div>
                <div class="cms-form-grid-2">
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('الهاتف', 'Phone')); ?></label><input type="text" name="phone" class="cms-input cms-font-data" dir="ltr" value="<?php echo esc_attr((string) ($br['phone'] ?? '')); ?>" /></div>
                    <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('واتساب', 'WhatsApp')); ?></label><input type="text" name="whatsapp" class="cms-input cms-font-data" dir="ltr" value="<?php echo esc_attr((string) ($br['whatsapp'] ?? '')); ?>" /></div>
                </div>
                <div class="cms-field">
                    <label class="cms-label"><?php echo esc_html($tr('ساعات العمل', 'Working Hours')); ?></label>
                    <div class="cms-hours-grid">
                        <?php foreach ($days as $dk => $dl): ?>
                            <?php $row = is_array($wh[$dk] ?? null) ? $wh[$dk] : ['open' => '16:00', 'close' => '21:00', 'closed' => ($dk === 'friday')]; ?>
                            <div class="cms-hours-row">
                                <span><?php echo esc_html($dl); ?></span>
                                <input type="time" name="working_hours[<?php echo esc_attr($dk); ?>][open]" class="cms-input cms-font-data" value="<?php echo esc_attr((string) ($row['open'] ?? '16:00')); ?>" />
                                <input type="time" name="working_hours[<?php echo esc_attr($dk); ?>][close]" class="cms-input cms-font-data" value="<?php echo esc_attr((string) ($row['close'] ?? '21:00')); ?>" />
                                <label class="cms-checkbox-inline">
                                    <input type="checkbox" name="working_hours[<?php echo esc_attr($dk); ?>][closed]" value="1" <?php checked(!empty($row['closed'])); ?> />
                                    <span><?php echo esc_html($tr('مغلق', 'Closed')); ?></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('حفظ الفرع وساعات العمل', 'Save Branch & Hours')); ?></button></div>
            </form>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php if ($active_tab === 'settings'): ?>
    <?php $st = is_array($data['settings'] ?? null) ? $data['settings'] : []; ?>
    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('إعدادات العيادة والموقع العام', 'Clinic & Public Website Settings')); ?></h2>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="admin_save_settings" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_admin_save_settings', '_cms_nonce'); ?>
            <div class="cms-form-grid-2">
                <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('اسم العيادة (عربي)', 'Clinic Name (AR)')); ?></label><input type="text" name="clinicNameAr" class="cms-input" value="<?php echo esc_attr((string) ($st['clinicNameAr'] ?? '')); ?>" /></div>
                <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('اسم العيادة (إنجليزي)', 'Clinic Name (EN)')); ?></label><input type="text" name="clinicNameEn" class="cms-input" dir="ltr" value="<?php echo esc_attr((string) ($st['clinicNameEn'] ?? '')); ?>" /></div>
            </div>
            <div class="cms-form-grid-2">
                <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('التخصص (عربي)', 'Specialty (AR)')); ?></label><input type="text" name="specialtyAr" class="cms-input" value="<?php echo esc_attr((string) ($st['specialtyAr'] ?? '')); ?>" /></div>
                <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('التخصص (إنجليزي)', 'Specialty (EN)')); ?></label><input type="text" name="specialtyEn" class="cms-input" dir="ltr" value="<?php echo esc_attr((string) ($st['specialtyEn'] ?? '')); ?>" /></div>
            </div>
            <div class="cms-form-grid-2">
                <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('تنبيه الطوارئ (عربي)', 'Emergency Notice (AR)')); ?></label><textarea name="emergencyNoticeAr" class="cms-textarea"><?php echo esc_textarea((string) ($st['emergencyNoticeAr'] ?? '')); ?></textarea></div>
                <div class="cms-field"><label class="cms-label"><?php echo esc_html($tr('تنبيه الطوارئ (إنجليزي)', 'Emergency Notice (EN)')); ?></label><textarea name="emergencyNoticeEn" class="cms-textarea" dir="ltr"><?php echo esc_textarea((string) ($st['emergencyNoticeEn'] ?? '')); ?></textarea></div>
            </div>
            <div class="cms-field" style="max-width:240px;">
                <label class="cms-label"><?php echo esc_html($tr('المدة الافتراضية للموعد (دقيقة)', 'Default Slot Duration (min)')); ?></label>
                <input type="number" name="slotDurationMinutes" min="10" max="120" class="cms-input cms-font-data" value="<?php echo esc_attr((string) ((int) ($st['slotDurationMinutes'] ?? 30))); ?>" />
            </div>
            <?php
            $svc_list = isset($st['services']) && is_array($st['services']) ? array_values($st['services']) : [];
            $svc_list[] = ['id' => '', 'titleAr' => '', 'titleEn' => '', 'descAr' => '', 'descEn' => ''];
            ?>
            <div class="cms-field">
                <label class="cms-label"><?php echo esc_html($tr('خدمات الموقع العام (اترك الصف الأخير فارغاً إذا لم ترغب بإضافة خدمة جديدة)', 'Public Website Services (leave last row blank unless adding a new service)')); ?></label>
                <div class="cms-stack">
                    <?php foreach ($svc_list as $idx => $svc): ?>
                        <div class="cms-card" style="padding:14px;">
                            <input type="hidden" name="services[<?php echo esc_attr((string) $idx); ?>][id]" value="<?php echo esc_attr((string) ($svc['id'] ?? '')); ?>" />
                            <div class="cms-form-grid-2" style="margin-bottom:10px;">
                                <input type="text" name="services[<?php echo esc_attr((string) $idx); ?>][titleAr]" class="cms-input" placeholder="<?php echo esc_attr($tr('عنوان الخدمة (عربي)', 'Service Title (AR)')); ?>" value="<?php echo esc_attr((string) ($svc['titleAr'] ?? '')); ?>" />
                                <input type="text" name="services[<?php echo esc_attr((string) $idx); ?>][titleEn]" class="cms-input" dir="ltr" placeholder="<?php echo esc_attr($tr('عنوان الخدمة (إنجليزي)', 'Service Title (EN)')); ?>" value="<?php echo esc_attr((string) ($svc['titleEn'] ?? '')); ?>" />
                            </div>
                            <div class="cms-form-grid-2">
                                <input type="text" name="services[<?php echo esc_attr((string) $idx); ?>][descAr]" class="cms-input" placeholder="<?php echo esc_attr($tr('وصف مختصر (عربي)', 'Description (AR)')); ?>" value="<?php echo esc_attr((string) ($svc['descAr'] ?? '')); ?>" />
                                <input type="text" name="services[<?php echo esc_attr((string) $idx); ?>][descEn]" class="cms-input" dir="ltr" placeholder="<?php echo esc_attr($tr('وصف مختصر (إنجليزي)', 'Description (EN)')); ?>" value="<?php echo esc_attr((string) ($svc['descEn'] ?? '')); ?>" />
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('حفظ الإعدادات', 'Save Settings')); ?></button></div>
        </form>
    </div>
<?php endif; ?>

<?php if ($active_tab === 'inquiries'): ?>
    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('استفسارات الموقع العام', 'Contact Inquiries')); ?></h2>
        <?php $inqs = $data['inquiries'] ?? []; ?>
        <?php if (empty($inqs)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد استفسارات.', 'No inquiries found.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr><th><?php echo esc_html($tr('الاسم', 'Name')); ?></th><th><?php echo esc_html($tr('الهاتف', 'Phone')); ?></th><th><?php echo esc_html($tr('الرسالة', 'Message')); ?></th><th><?php echo esc_html($tr('الحالة', 'Status')); ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($inqs as $inq): ?>
                            <tr>
                                <td><?php echo esc_html((string) ($inq['full_name'] ?? '')); ?></td>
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

<?php if ($active_tab === 'audit'): ?>
    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('سجل المراجعة الأمني (للقراءة فقط)', 'Security Audit Log (Append-Only)')); ?></h2>
        <?php $logs = $data['audit_logs'] ?? []; ?>
        <?php if (empty($logs)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('السجل فارغ.', 'Audit log is empty.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr><th><?php echo esc_html($tr('الوقت', 'Timestamp')); ?></th><th><?php echo esc_html($tr('المستخدم', 'Actor')); ?></th><th><?php echo esc_html($tr('الإجراء', 'Action')); ?></th><th><?php echo esc_html($tr('الكيان', 'Entity')); ?></th><th>IP Hash</th></tr></thead>
                    <tbody>
                        <?php foreach ($logs as $l): ?>
                            <tr>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($l['created_at'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($l['actor_email'] ?? '') . ' (' . (string) ($l['actor_role'] ?? '') . ')'); ?></td>
                                <td class="cms-font-data"><?php echo esc_html((string) ($l['action'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($l['entity_type'] ?? '') . ' #' . (string) ($l['entity_id'] ?? '')); ?></td>
                                <td class="cms-code-meta"><?php echo esc_html(substr((string) ($l['ip_hash'] ?? ''), 0, 12)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($active_tab === 'system'): ?>
    <?php $st_info = $data['storage_info'] ?? []; $mig = $data['migration_status'] ?? []; ?>
    <div class="cms-panel">
        <h2 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('حالة قاعدة البيانات وحماية المرفقات', 'System & Storage Configuration')); ?></h2>
        <div class="cms-kpi-grid" style="margin-bottom:20px;">
            <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('نسخة قاعدة البيانات', 'DB Version')); ?></p><p class="cms-font-data" style="font-weight:700;"><?php echo esc_html((string) ($mig['current_version'] ?? '')); ?></p></div>
            <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('حالة المرفقات', 'Storage Gate')); ?></p><p class="cms-font-data" style="font-weight:700;"><?php echo esc_html((string) ($st_info['status'] ?? 'unverified')); ?></p></div>
            <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('خارج مجلد الويب', 'Outside Webroot')); ?></p><p><?php echo esc_html(!empty($st_info['outside_webroot']) ? $tr('نعم', 'Yes') : $tr('لا', 'No')); ?></p></div>
            <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tr('السماح بالرفع/التنزيل', 'Uploads Enabled')); ?></p><p><?php echo esc_html(!empty($st_info['verified']) ? $tr('مفعّل', 'Yes') : $tr('معطّل احترازياً', 'Fail-Closed')); ?></p></div>
        </div>
        <div class="cms-inline-form" style="margin-bottom:20px;">
            <form method="post" action="<?php echo esc_url($action_url); ?>">
                <input type="hidden" name="action" value="cms_dash_action" />
                <input type="hidden" name="dash_action" value="admin_verify_storage" />
                <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
                <?php wp_nonce_field('cms_clinic_dash_admin_verify_storage', '_cms_nonce'); ?>
                <button type="submit" class="cms-btn cms-btn-primary cms-btn-sm"><?php echo esc_html($tr('فحص حماية المرفقات', 'Run Storage Probe')); ?></button>
            </form>
            <?php if (($st_info['status'] ?? '') === 'unverified' && empty($st_info['outside_webroot'])): ?>
                <form method="post" action="<?php echo esc_url($action_url); ?>">
                    <input type="hidden" name="action" value="cms_dash_action" />
                    <input type="hidden" name="dash_action" value="admin_confirm_storage" />
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url($current_url); ?>" />
                    <?php wp_nonce_field('cms_clinic_dash_admin_confirm_storage', '_cms_nonce'); ?>
                    <button type="submit" class="cms-btn cms-btn-outline cms-btn-sm"><?php echo esc_html($tr('تأكيد حجب الرابط المباشر (403/404)', 'Confirm Canary Returns 403/404')); ?></button>
                </form>
            <?php endif; ?>
        </div>
        <?php if (!empty($counts)): ?>
            <h3 class="cms-panel-title" style="margin-bottom:10px;"><?php echo esc_html($tr('إحصائيات الجداول الأساسية', 'Table Counts')); ?></h3>
            <div class="cms-kpi-grid">
                <?php foreach ($counts as $tbl => $cnt): ?>
                    <div class="cms-kpi-card"><p class="cms-kpi-label"><?php echo esc_html($tbl); ?></p><p class="cms-kpi-value"><?php echo esc_html((string) $cnt); ?></p></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
