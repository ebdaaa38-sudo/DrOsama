<?php

declare(strict_types=1);

/**
 * Doctor EMR Workspace sub-partial (Phase 5 — strictly presentation-only).
 * Included from doctor.php inside `active_tab === 'patient_view'`.
 * Receives pre-authorized data from ClinicCMS\Dashboards\DashboardService::doctor_context().
 * Zero database queries, zero business logic, zero automatic diagnoses.
 */

if (!defined('ABSPATH')) {
    exit;
}

$p            = isset($data['selected_patient']) && is_array($data['selected_patient']) ? $data['selected_patient'] : [];
$pid          = (int) ($p['id'] ?? 0);
$emr_section  = (string) ($data['emr_section'] ?? 'history');
$bundle       = isset($data['emr_bundle']) && is_array($data['emr_bundle']) ? $data['emr_bundle'] : [];
$history      = isset($bundle['medical_history']) && is_array($bundle['medical_history']) ? $bundle['medical_history'] : [];
$visits       = isset($bundle['visits']) && is_array($bundle['visits']) ? $bundle['visits'] : [];
$vitals       = isset($bundle['vital_signs']) && is_array($bundle['vital_signs']) ? $bundle['vital_signs'] : [];
$diagnoses    = isset($bundle['diagnoses']) && is_array($bundle['diagnoses']) ? $bundle['diagnoses'] : [];
$rx_list      = isset($data['prescriptions']) && is_array($data['prescriptions']) ? $data['prescriptions'] : [];
$labs         = isset($data['labs']) && is_array($data['labs']) ? $data['labs'] : ['orders' => [], 'results' => []];
$lab_orders   = isset($labs['orders']) && is_array($labs['orders']) ? $labs['orders'] : [];
$lab_results  = isset($labs['results']) && is_array($labs['results']) ? $labs['results'] : [];
$pf_rows      = isset($data['patient_follow_ups']) && is_array($data['patient_follow_ups']) ? $data['patient_follow_ups'] : [];
$att_rows     = isset($data['attachments']) && is_array($data['attachments']) ? $data['attachments'] : [];
$storage_ok   = !empty($data['storage_verified']);
$storage_st   = (string) ($data['storage_status'] ?? 'unverified');
$consents_res = isset($data['consent_status']) && is_array($data['consent_status']) ? $data['consent_status'] : [];
$consent_rows = isset($consents_res['current']) && is_array($consents_res['current']) ? $consents_res['current'] : [];
$comparison   = isset($data['visit_comparison']) && is_array($data['visit_comparison']) ? $data['visit_comparison'] : null;
$cmp_left     = (int) ($data['compare_left'] ?? 0);
$cmp_right    = (int) ($data['compare_right'] ?? 0);
$conv_id      = (int) ($data['patient_conv_id'] ?? 0);
$conv_msgs    = isset($data['patient_messages']) && is_array($data['patient_messages']) ? $data['patient_messages'] : [];
$pappts       = isset($data['patient_appointments']) && is_array($data['patient_appointments']) ? $data['patient_appointments'] : [];

$section_url = static function (string $sec) use ($portal_url, $pid, $lang): string {
    return add_query_arg(['tab' => 'patient_view', 'patient_id' => $pid, 'section' => $sec, 'lang' => $lang], $portal_url);
};
$return_url = $section_url($emr_section);

$sections = [
    'history'       => $tr('التاريخ المرضي', 'Medical History'),
    'visits'        => $tr('الزيارات والإضافات', 'Visits & Addendums'),
    'vitals'        => $tr('المؤشرات الحيوية والمقارنة', 'Vitals & Comparison'),
    'diagnoses'     => $tr('التشخيصات', 'Diagnoses'),
    'prescriptions' => $tr('الروشتات', 'Prescriptions'),
    'labs'          => $tr('التحاليل', 'Labs'),
    'follow_ups'    => $tr('المتابعات', 'Follow-Ups'),
    'attachments'   => $tr('المرفقات', 'Attachments'),
    'messages'      => $tr('المراسلات', 'Private Thread'),
    'consents'      => $tr('الموافقات', 'Consents'),
];

$consent_names = [
    'personal_data_processing'      => $tr('معالجة البيانات الشخصية', 'Personal Data Processing'),
    'medical_record_storage'        => $tr('حفظ السجل الطبي', 'Medical Record Storage'),
    'privacy_policy_acknowledgment' => $tr('إقرار سياسة الخصوصية', 'Privacy Policy Acknowledgment'),
    'electronic_communication'      => $tr('المراسلة الإلكترونية (اختياري)', 'Electronic Communication (Optional)'),
    'medical_document_uploads'      => $tr('رفع المستندات الطبية (اختياري)', 'Medical Document Uploads (Optional)'),
];
?>

<div class="cms-phase-banner">
    <strong><?php echo esc_html($tr('السجل الطبي الإلكتروني (المرحلة 5):', 'EMR Workspace (Phase 5):')); ?></strong>
    <?php echo esc_html($tr(
        'الزيارات المحفوظة مقفلة وغير قابلة للتعديل الصامت؛ أي تصحيح يتم عبر إضافة (Addendum) موثقة بالطبيب والوقت.',
        'Saved clinical visits are locked and immutable. Corrections use append-only addendums recording doctor and UTC timestamp.'
    )); ?>
</div>

<nav class="cms-subtabs" aria-label="<?php echo esc_attr($tr('أقسام السجل الطبي', 'EMR Sections')); ?>">
    <?php foreach ($sections as $sk => $slabel): ?>
        <a
            class="cms-subtab<?php echo $emr_section === $sk ? ' is-active' : ''; ?>"
            href="<?php echo esc_url($section_url($sk)); ?>"
            <?php echo $emr_section === $sk ? 'aria-current="page"' : ''; ?>
        >
            <?php echo esc_html($slabel); ?>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($emr_section === 'history'): ?>
    <div class="cms-panel">
        <div class="cms-panel-head">
            <h3 class="cms-panel-title"><?php echo esc_html($tr('التاريخ المرضي للمريض', 'Patient Medical History')); ?></h3>
            <?php if (!empty($history['updated_at'])): ?>
                <span class="cms-code-meta"><?php echo esc_html($tr('آخر تحديث: ', 'Updated: ') . (string) $history['updated_at']); ?></span>
            <?php endif; ?>
        </div>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="save_medical_history" />
            <input type="hidden" name="patient_id" value="<?php echo esc_attr((string) $pid); ?>" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_save_medical_history', '_cms_nonce'); ?>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="emr-prev-dis"><?php echo esc_html($tr('الأمراض السابقة', 'Previous Diseases')); ?></label>
                    <textarea id="emr-prev-dis" name="previous_diseases" rows="3" class="cms-textarea"><?php echo esc_textarea((string) ($history['previous_diseases'] ?? '')); ?></textarea>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="emr-chronic"><?php echo esc_html($tr('الأمراض المزمنة', 'Chronic Conditions')); ?></label>
                    <textarea id="emr-chronic" name="chronic_conditions" rows="3" class="cms-textarea"><?php echo esc_textarea((string) ($history['chronic_conditions'] ?? '')); ?></textarea>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="emr-surg"><?php echo esc_html($tr('العمليات الجراحية السابقة', 'Previous Surgeries')); ?></label>
                    <textarea id="emr-surg" name="previous_surgeries" rows="3" class="cms-textarea"><?php echo esc_textarea((string) ($history['previous_surgeries'] ?? '')); ?></textarea>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="emr-fam"><?php echo esc_html($tr('التاريخ العائلي', 'Family History')); ?></label>
                    <textarea id="emr-fam" name="family_history" rows="3" class="cms-textarea"><?php echo esc_textarea((string) ($history['family_history'] ?? '')); ?></textarea>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="emr-alg"><?php echo esc_html($tr('الحساسيات (الأدوية / الطعام)', 'Allergies')); ?></label>
                    <textarea id="emr-alg" name="allergies" rows="2" class="cms-textarea"><?php echo esc_textarea((string) ($history['allergies'] ?? '')); ?></textarea>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="emr-meds"><?php echo esc_html($tr('الأدوية الحالية', 'Current Medications')); ?></label>
                    <textarea id="emr-meds" name="current_medications" rows="2" class="cms-textarea"><?php echo esc_textarea((string) ($history['current_medications'] ?? '')); ?></textarea>
                </div>
            </div>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="emr-smoke"><?php echo esc_html($tr('حالة التدخين', 'Smoking Status')); ?></label>
                    <?php $smk = (string) ($history['smoking_status'] ?? 'not_collected'); ?>
                    <select id="emr-smoke" name="smoking_status" class="cms-select">
                        <option value="not_collected" <?php selected($smk, 'not_collected'); ?>><?php echo esc_html($tr('غير مسجل', 'Not Collected')); ?></option>
                        <option value="never" <?php selected($smk, 'never'); ?>><?php echo esc_html($tr('غير مدخن', 'Never')); ?></option>
                        <option value="former" <?php selected($smk, 'former'); ?>><?php echo esc_html($tr('مدخن سابق', 'Former')); ?></option>
                        <option value="current" <?php selected($smk, 'current'); ?>><?php echo esc_html($tr('مدخن حالي', 'Current')); ?></option>
                    </select>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="emr-hnotes"><?php echo esc_html($tr('ملاحظات إضافية', 'Additional Notes')); ?></label>
                    <textarea id="emr-hnotes" name="additional_notes" rows="2" class="cms-textarea"><?php echo esc_textarea((string) ($history['additional_notes'] ?? '')); ?></textarea>
                </div>
            </div>
            <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('حفظ التاريخ المرضي', 'Save Medical History')); ?></button></div>
        </form>
    </div>
<?php endif; ?>

<?php if ($emr_section === 'visits'): ?>
    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('تسجيل زيارة طبية جديدة (تُقفل تلقائياً بعد الحفظ)', 'Record New Clinical Visit (Auto-Locked on Save)')); ?></h3>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="create_visit" />
            <input type="hidden" name="patient_id" value="<?php echo esc_attr((string) $pid); ?>" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_create_visit', '_cms_nonce'); ?>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="vst-appt"><?php echo esc_html($tr('ربط بموعد (اختياري)', 'Link to Appointment (Optional)')); ?></label>
                    <select id="vst-appt" name="appointment_id" class="cms-select">
                        <option value=""><?php echo esc_html($tr('بدون ربط بموعد', 'Standalone visit')); ?></option>
                        <?php foreach ($pappts as $pa): ?>
                            <option value="<?php echo esc_attr((string) ((int) $pa['id'])); ?>">
                                <?php echo esc_html((string) ($pa['appointment_date'] ?? '') . ' ' . (string) ($pa['start_time'] ?? '') . ' — ' . (string) ($pa['booking_code'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="vst-fup"><?php echo esc_html($tr('تاريخ المتابعة المقترح (اختياري)', 'Recommended Follow-Up Date')); ?></label>
                    <input id="vst-fup" type="date" name="follow_up_date" class="cms-input cms-font-data" />
                </div>
            </div>
            <div class="cms-field">
                <label class="cms-label" for="vst-chief"><?php echo esc_html($tr('الشكوى الرئيسية *', 'Chief Complaint *')); ?></label>
                <textarea id="vst-chief" name="chief_complaint" rows="2" class="cms-textarea" required></textarea>
            </div>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="vst-symp"><?php echo esc_html($tr('الأعراض', 'Symptoms')); ?></label>
                    <textarea id="vst-symp" name="symptoms" rows="2" class="cms-textarea"></textarea>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="vst-exam"><?php echo esc_html($tr('ملاحظات الفحص الإكلينيكي', 'Clinical Examination Notes')); ?></label>
                    <textarea id="vst-exam" name="clinical_examination" rows="2" class="cms-textarea"></textarea>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="vst-plan"><?php echo esc_html($tr('خطة العلاج', 'Treatment Plan')); ?></label>
                    <textarea id="vst-plan" name="treatment_plan" rows="2" class="cms-textarea"></textarea>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="vst-notes"><?php echo esc_html($tr('ملاحظات الطبيب', 'Doctor Notes')); ?></label>
                    <textarea id="vst-notes" name="doctor_notes" rows="2" class="cms-textarea"></textarea>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="vst-dx"><?php echo esc_html($tr('التشخيص المبدئي (اختياري)', 'Diagnosis Title (Optional)')); ?></label>
                    <input id="vst-dx" type="text" name="diagnosis_title" class="cms-input" maxlength="255" />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="vst-icd"><?php echo esc_html($tr('رمز ICD (اختياري)', 'ICD Code (Optional)')); ?></label>
                    <input id="vst-icd" type="text" name="diagnosis_icd" class="cms-input cms-font-data" dir="ltr" maxlength="40" />
                </div>
            </div>
            <fieldset class="cms-fieldset">
                <legend class="cms-label"><?php echo esc_html($tr('المؤشرات الحيوية لهذه الزيارة (اختياري)', 'Visit Vital Signs (Optional)')); ?></legend>
                <div class="cms-vitals-inputs">
                    <input type="number" name="vitals[blood_pressure_systolic]" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('انقباضي mmHg', 'Sys mmHg')); ?>" min="40" max="300" />
                    <input type="number" name="vitals[blood_pressure_diastolic]" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('انبساطي mmHg', 'Dia mmHg')); ?>" min="20" max="200" />
                    <input type="number" name="vitals[heart_rate]" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('النبض bpm', 'HR bpm')); ?>" min="20" max="250" />
                    <input type="number" step="0.1" name="vitals[temperature_c]" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('الحرارة °C', 'Temp °C')); ?>" min="30" max="45" />
                    <input type="number" name="vitals[respiratory_rate]" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('التنفس /د', 'RR br/min')); ?>" min="5" max="80" />
                    <input type="number" name="vitals[oxygen_saturation]" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('الأكسجين %', 'SpO2 %')); ?>" min="50" max="100" />
                    <input type="number" step="0.1" name="vitals[weight_kg]" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('الوزن kg', 'Weight kg')); ?>" min="1" max="350" />
                    <input type="number" step="0.1" name="vitals[height_cm]" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('الطول cm', 'Height cm')); ?>" min="30" max="260" />
                </div>
            </fieldset>
            <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('حفظ وقفل الزيارة', 'Save & Lock Visit')); ?></button></div>
        </form>
    </div>

    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('سجل الزيارات الطبية المقفل', 'Immutable Clinical Visits History')); ?></h3>
        <?php if (empty($visits)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد زيارات مسجلة لهذا المريض.', 'No clinical visits recorded yet.')); ?></div>
        <?php else: ?>
            <div class="cms-stack">
                <?php foreach ($visits as $v): ?>
                    <?php $adds = json_decode((string) ($v['addendums_json'] ?? '[]'), true); $adds = is_array($adds) ? $adds : []; ?>
                    <article class="cms-visit-card">
                        <div class="cms-panel-head" style="margin-bottom:10px;">
                            <div>
                                <span class="cms-code-meta"><?php echo esc_html((string) ($v['visit_code'] ?? '')); ?></span>
                                <span class="cms-badge cms-badge-locked"><?php echo esc_html($tr('مقفلة (غير قابلة للتعديل)', 'Locked (Immutable)')); ?></span>
                            </div>
                            <span class="cms-code-meta"><?php echo esc_html((string) ($v['visit_date'] ?? '') . ' · Doctor #' . (int) ($v['doctor_id'] ?? 0)); ?></span>
                        </div>
                        <dl class="cms-dl-grid">
                            <div><dt><?php echo esc_html($tr('الشكوى الرئيسية', 'Chief Complaint')); ?></dt><dd><?php echo esc_html((string) ($v['chief_complaint'] ?? '—')); ?></dd></div>
                            <div><dt><?php echo esc_html($tr('الأعراض', 'Symptoms')); ?></dt><dd><?php echo esc_html((string) ($v['symptoms'] ?? '—')); ?></dd></div>
                            <div><dt><?php echo esc_html($tr('الفحص الإكلينيكي', 'Clinical Examination')); ?></dt><dd><?php echo esc_html((string) ($v['clinical_examination'] ?? '—')); ?></dd></div>
                            <div><dt><?php echo esc_html($tr('خطة العلاج', 'Treatment Plan')); ?></dt><dd><?php echo esc_html((string) ($v['treatment_plan'] ?? '—')); ?></dd></div>
                            <?php if (!empty($v['doctor_notes'])): ?>
                                <div><dt><?php echo esc_html($tr('ملاحظات الطبيب', 'Doctor Notes')); ?></dt><dd><?php echo esc_html((string) $v['doctor_notes']); ?></dd></div>
                            <?php endif; ?>
                            <?php if (!empty($v['follow_up_date'])): ?>
                                <div><dt><?php echo esc_html($tr('تاريخ المتابعة', 'Follow-Up Date')); ?></dt><dd class="cms-font-data"><?php echo esc_html((string) $v['follow_up_date']); ?></dd></div>
                            <?php endif; ?>
                        </dl>

                        <?php if (!empty($adds)): ?>
                            <div class="cms-addendum-list">
                                <p class="cms-label" style="margin-bottom:6px;"><?php echo esc_html($tr('الإضافات والتصحيحات الموثقة (Addendums)', 'Append-Only Addendums')); ?></p>
                                <?php foreach ($adds as $ad): ?>
                                    <div class="cms-addendum-item">
                                        <p><?php echo esc_html((string) ($ad['note'] ?? '')); ?></p>
                                        <p class="cms-code-meta">
                                            <?php
                                            echo esc_html(
                                                (string) ($ad['authorName'] ?? 'Doctor')
                                                . (!empty($ad['doctorId']) ? ' (Doctor #' . (int) $ad['doctorId'] . ')' : '')
                                                . ' · ' . (string) ($ad['createdAt'] ?? '')
                                                . (!empty($ad['reason']) ? ' · ' . (string) $ad['reason'] : '')
                                            );
                                            ?>
                                        </p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-addendum-form">
                            <input type="hidden" name="action" value="cms_dash_action" />
                            <input type="hidden" name="dash_action" value="add_visit_addendum" />
                            <input type="hidden" name="visit_id" value="<?php echo esc_attr((string) ((int) $v['id'])); ?>" />
                            <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
                            <?php wp_nonce_field('cms_clinic_dash_add_visit_addendum', '_cms_nonce'); ?>
                            <input type="text" name="reason" class="cms-input" placeholder="<?php echo esc_attr($tr('سبب الإضافة / التصحيح (اختياري)', 'Reason for addendum (optional)')); ?>" maxlength="190" />
                            <textarea name="note" rows="2" class="cms-textarea" placeholder="<?php echo esc_attr($tr('إضافة ملحوظة جديدة دون تعديل الزيارة الأصلية...', 'Append addendum note without altering original visit...')); ?>" required></textarea>
                            <div><button type="submit" class="cms-btn cms-btn-outline cms-btn-sm"><?php echo esc_html($tr('إضافة ملحق موثق', 'Append Addendum')); ?></button></div>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($emr_section === 'vitals'): ?>
    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('تسجيل قراءة مؤشرات حيوية', 'Record Vital Signs')); ?></h3>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="record_vitals" />
            <input type="hidden" name="patient_id" value="<?php echo esc_attr((string) $pid); ?>" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_record_vitals', '_cms_nonce'); ?>
            <div class="cms-field" style="max-width:340px;">
                <label class="cms-label" for="vit-visit"><?php echo esc_html($tr('ربط بزيارة (اختياري)', 'Link to Visit (Optional)')); ?></label>
                <select id="vit-visit" name="visit_id" class="cms-select">
                    <option value=""><?php echo esc_html($tr('قراءة مستقلة', 'Standalone reading')); ?></option>
                    <?php foreach ($visits as $v): ?>
                        <option value="<?php echo esc_attr((string) ((int) $v['id'])); ?>">
                            <?php echo esc_html((string) ($v['visit_code'] ?? '') . ' — ' . substr((string) ($v['visit_date'] ?? ''), 0, 10)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cms-vitals-inputs">
                <input type="number" name="blood_pressure_systolic" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('انقباضي mmHg', 'Systolic mmHg')); ?>" min="40" max="300" />
                <input type="number" name="blood_pressure_diastolic" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('انبساطي mmHg', 'Diastolic mmHg')); ?>" min="20" max="200" />
                <input type="number" name="heart_rate" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('النبض bpm', 'Heart Rate bpm')); ?>" min="20" max="250" />
                <input type="number" step="0.1" name="temperature_c" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('الحرارة °C', 'Temp °C')); ?>" min="30" max="45" />
                <input type="number" name="respiratory_rate" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('التنفس br/min', 'RR br/min')); ?>" min="5" max="80" />
                <input type="number" name="oxygen_saturation" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('الأكسجين %', 'SpO2 %')); ?>" min="50" max="100" />
                <input type="number" step="0.1" name="weight_kg" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('الوزن kg', 'Weight kg')); ?>" min="1" max="350" />
                <input type="number" step="0.1" name="height_cm" class="cms-input cms-font-data" placeholder="<?php echo esc_attr($tr('الطول cm', 'Height cm')); ?>" min="30" max="260" />
            </div>
            <p class="cms-code-meta"><?php echo esc_html($tr('يُحسب مؤشر كتلة الجسم (BMI) تلقائياً على الخادم عند إدخال الوزن والطول.', 'BMI is calculated server-side from weight and height.')); ?></p>
            <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('حفظ القراءة', 'Save Vitals')); ?></button></div>
        </form>
    </div>

    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:10px;"><?php echo esc_html($tr('مقارنة زيارتين جنباً إلى جنب', 'Side-by-Side Two-Visit Comparison')); ?></h3>
        <p class="cms-code-meta" style="margin-bottom:14px;">
            <?php echo esc_html($tr(
                'تعرض المقارنة القيم والفروق الرقمية والتواريخ والوحدات فقط — بدون أي تشخيص طبي تلقائي.',
                'Displays raw previous vs. current values, numeric differences, dates, and units only — no automatic medical diagnoses.'
            )); ?>
        </p>
        <?php if (count($visits) < 2): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('تحتاج المقارنة إلى زيارتين على الأقل لنفس المريض.', 'At least two visits are required to compare.')); ?></div>
        <?php else: ?>
            <form method="get" action="<?php echo esc_url($portal_url); ?>" class="cms-filter-bar">
                <input type="hidden" name="tab" value="patient_view" />
                <input type="hidden" name="patient_id" value="<?php echo esc_attr((string) $pid); ?>" />
                <input type="hidden" name="section" value="vitals" />
                <input type="hidden" name="lang" value="<?php echo esc_attr($lang); ?>" />
                <div class="cms-field">
                    <label class="cms-label" for="cmp-left"><?php echo esc_html($tr('الزيارة السابقة', 'Previous Visit')); ?></label>
                    <select id="cmp-left" name="compare_left" class="cms-select">
                        <?php foreach ($visits as $v): ?>
                            <option value="<?php echo esc_attr((string) ((int) $v['id'])); ?>" <?php selected($cmp_left, (int) $v['id']); ?>>
                                <?php echo esc_html((string) ($v['visit_code'] ?? '') . ' (' . substr((string) ($v['visit_date'] ?? ''), 0, 10) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="cmp-right"><?php echo esc_html($tr('الزيارة الحالية / الأحدث', 'Current / Later Visit')); ?></label>
                    <select id="cmp-right" name="compare_right" class="cms-select">
                        <?php foreach ($visits as $v): ?>
                            <option value="<?php echo esc_attr((string) ((int) $v['id'])); ?>" <?php selected($cmp_right, (int) $v['id']); ?>>
                                <?php echo esc_html((string) ($v['visit_code'] ?? '') . ' (' . substr((string) ($v['visit_date'] ?? ''), 0, 10) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="cms-btn cms-btn-primary cms-btn-sm"><?php echo esc_html($tr('مقارنة', 'Compare')); ?></button>
            </form>

            <?php if ($comparison && !empty($comparison['comparison_rows'])): ?>
                <?php
                $lv = $comparison['left']['visit'] ?? [];
                $rv = $comparison['right']['visit'] ?? [];
                ?>
                <div class="cms-table-scroll">
                    <table class="cms-table">
                        <thead>
                            <tr>
                                <th><?php echo esc_html($tr('المؤشر', 'Metric')); ?></th>
                                <th><?php echo esc_html((string) ($lv['visit_code'] ?? '') . ' (' . substr((string) ($lv['visit_date'] ?? ''), 0, 10) . ')'); ?></th>
                                <th><?php echo esc_html((string) ($rv['visit_code'] ?? '') . ' (' . substr((string) ($rv['visit_date'] ?? ''), 0, 10) . ')'); ?></th>
                                <th><?php echo esc_html($tr('الفرق', 'Difference')); ?></th>
                                <th><?php echo esc_html($tr('الوحدة', 'Unit')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($comparison['comparison_rows'] as $row): ?>
                                <?php
                                $dval = $row['delta'];
                                $dtxt = $dval === null ? '—' : (($dval > 0 ? '+' : '') . (string) $dval);
                                ?>
                                <tr>
                                    <td><strong><?php echo esc_html($tr((string) $row['label_ar'], (string) $row['label_en'])); ?></strong></td>
                                    <td class="cms-font-data"><?php echo esc_html($row['left'] !== null ? (string) $row['left'] : '—'); ?></td>
                                    <td class="cms-font-data"><?php echo esc_html($row['right'] !== null ? (string) $row['right'] : '—'); ?></td>
                                    <td class="cms-font-data <?php echo $dval === null ? '' : ($dval > 0 ? 'cms-delta-up' : ($dval < 0 ? 'cms-delta-down' : '')); ?>" dir="ltr"><?php echo esc_html($dtxt); ?></td>
                                    <td class="cms-code-meta" dir="ltr"><?php echo esc_html((string) $row['unit']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('السجل الزمني للمؤشرات الحيوية', 'Chronological Vital Signs History')); ?></h3>
        <?php if (empty($vitals)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد قراءات مسجلة.', 'No vital sign readings recorded.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('التاريخ', 'Recorded At')); ?></th>
                        <th>BP (mmHg)</th>
                        <th>HR</th>
                        <th>Temp (°C)</th>
                        <th>RR</th>
                        <th>SpO2</th>
                        <th>Weight / Height</th>
                        <th>BMI</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($vitals as $vt): ?>
                            <tr>
                                <td class="cms-font-data"><?php echo esc_html((string) ($vt['recorded_at'] ?? '')); ?></td>
                                <td class="cms-font-data" dir="ltr"><?php echo esc_html(($vt['blood_pressure_systolic'] ?? '—') . '/' . ($vt['blood_pressure_diastolic'] ?? '—')); ?></td>
                                <td class="cms-font-data"><?php echo esc_html((string) ($vt['heart_rate'] ?? '—')); ?></td>
                                <td class="cms-font-data"><?php echo esc_html((string) ($vt['temperature_c'] ?? '—')); ?></td>
                                <td class="cms-font-data"><?php echo esc_html((string) ($vt['respiratory_rate'] ?? '—')); ?></td>
                                <td class="cms-font-data"><?php echo esc_html($vt['oxygen_saturation'] !== null ? ((string) $vt['oxygen_saturation'] . '%') : '—'); ?></td>
                                <td class="cms-font-data" dir="ltr"><?php echo esc_html(($vt['weight_kg'] ?? '—') . ' kg / ' . ($vt['height_cm'] ?? '—') . ' cm'); ?></td>
                                <td class="cms-font-data"><strong><?php echo esc_html((string) ($vt['bmi'] ?? '—')); ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($emr_section === 'diagnoses'): ?>
    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('إضافة تشخيص مرتبط بزيارة', 'Add Diagnosis Linked to Visit')); ?></h3>
        <?php if (empty($visits)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('سجل زيارة طبية أولاً لربط التشخيص بها.', 'Create a clinical visit first to link a diagnosis.')); ?></div>
        <?php else: ?>
            <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
                <input type="hidden" name="action" value="cms_dash_action" />
                <input type="hidden" name="dash_action" value="create_diagnosis" />
                <input type="hidden" name="patient_id" value="<?php echo esc_attr((string) $pid); ?>" />
                <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
                <?php wp_nonce_field('cms_clinic_dash_create_diagnosis', '_cms_nonce'); ?>
                <div class="cms-form-grid-2">
                    <div class="cms-field">
                        <label class="cms-label" for="dx-visit"><?php echo esc_html($tr('الزيارة *', 'Visit *')); ?></label>
                        <select id="dx-visit" name="visit_id" class="cms-select" required>
                            <?php foreach ($visits as $v): ?>
                                <option value="<?php echo esc_attr((string) ((int) $v['id'])); ?>">
                                    <?php echo esc_html((string) ($v['visit_code'] ?? '') . ' — ' . substr((string) ($v['visit_date'] ?? ''), 0, 10)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="cms-field">
                        <label class="cms-label" for="dx-icd"><?php echo esc_html($tr('رمز ICD', 'ICD Code')); ?></label>
                        <input id="dx-icd" type="text" name="icd_code" class="cms-input cms-font-data" dir="ltr" maxlength="40" />
                    </div>
                    <div class="cms-field">
                        <label class="cms-label" for="dx-title"><?php echo esc_html($tr('عنوان التشخيص *', 'Diagnosis Title *')); ?></label>
                        <input id="dx-title" type="text" name="title" class="cms-input" required maxlength="255" />
                    </div>
                    <div class="cms-form-grid-2">
                        <div class="cms-field">
                            <label class="cms-label" for="dx-sev"><?php echo esc_html($tr('الشدة', 'Severity')); ?></label>
                            <select id="dx-sev" name="severity" class="cms-select">
                                <option value=""><?php echo esc_html($tr('غير محددة', 'Unspecified')); ?></option>
                                <option value="mild"><?php echo esc_html($tr('خفيفة', 'Mild')); ?></option>
                                <option value="moderate"><?php echo esc_html($tr('متوسطة', 'Moderate')); ?></option>
                                <option value="severe"><?php echo esc_html($tr('شديدة', 'Severe')); ?></option>
                                <option value="critical"><?php echo esc_html($tr('حرجة', 'Critical')); ?></option>
                            </select>
                        </div>
                        <div class="cms-field">
                            <label class="cms-label" for="dx-stat"><?php echo esc_html($tr('الحالة', 'Status')); ?></label>
                            <select id="dx-stat" name="status" class="cms-select">
                                <option value="active"><?php echo esc_html($tr('نشط', 'Active')); ?></option>
                                <option value="chronic"><?php echo esc_html($tr('مزمن', 'Chronic')); ?></option>
                                <option value="resolved"><?php echo esc_html($tr('تم الشفاء', 'Resolved')); ?></option>
                                <option value="ruled_out"><?php echo esc_html($tr('مستبعد', 'Ruled Out')); ?></option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="dx-notes"><?php echo esc_html($tr('ملاحظات سريرية', 'Clinical Notes')); ?></label>
                    <textarea id="dx-notes" name="notes" rows="2" class="cms-textarea"></textarea>
                </div>
                <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('حفظ التشخيص', 'Save Diagnosis')); ?></button></div>
            </form>
        <?php endif; ?>
    </div>

    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('قائمة التشخيصات المسجلة', 'Recorded Diagnoses')); ?></h3>
        <?php if (empty($diagnoses)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد تشخيصات مسجلة.', 'No diagnoses recorded.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('التاريخ', 'Date')); ?></th>
                        <th>ICD</th>
                        <th><?php echo esc_html($tr('التشخيص', 'Diagnosis')); ?></th>
                        <th><?php echo esc_html($tr('الشدة', 'Severity')); ?></th>
                        <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                        <th><?php echo esc_html($tr('ملاحظات', 'Notes')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($diagnoses as $dx): ?>
                            <tr>
                                <td class="cms-font-data"><?php echo esc_html(substr((string) ($dx['diagnosed_at'] ?? ''), 0, 10)); ?></td>
                                <td class="cms-code-meta" dir="ltr"><?php echo esc_html((string) ($dx['icd_code'] ?? '—')); ?></td>
                                <td><strong><?php echo esc_html((string) ($dx['title'] ?? '')); ?></strong></td>
                                <td><?php echo esc_html((string) ($dx['severity'] ?? '—')); ?></td>
                                <td><span class="cms-badge cms-badge-<?php echo esc_attr((string) ($dx['status'] ?? 'active')); ?>"><?php echo esc_html((string) ($dx['status'] ?? 'active')); ?></span></td>
                                <td><?php echo esc_html((string) ($dx['notes'] ?? '—')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($emr_section === 'prescriptions'): ?>
    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('إنشاء روشتة طبية جديدة', 'Create New Prescription')); ?></h3>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="create_prescription" />
            <input type="hidden" name="patient_id" value="<?php echo esc_attr((string) $pid); ?>" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_create_prescription', '_cms_nonce'); ?>
            <div class="cms-field" style="max-width:340px;">
                <label class="cms-label" for="rx-visit"><?php echo esc_html($tr('ربط بزيارة (اختياري)', 'Link to Visit (Optional)')); ?></label>
                <select id="rx-visit" name="visit_id" class="cms-select">
                    <option value=""><?php echo esc_html($tr('بدون ربط بزيارة', 'Standalone Rx')); ?></option>
                    <?php foreach ($visits as $v): ?>
                        <option value="<?php echo esc_attr((string) ((int) $v['id'])); ?>">
                            <?php echo esc_html((string) ($v['visit_code'] ?? '') . ' — ' . substr((string) ($v['visit_date'] ?? ''), 0, 10)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cms-table-scroll">
                <table class="cms-table cms-rx-input-table">
                    <thead><tr>
                        <th>#</th>
                        <th><?php echo esc_html($tr('اسم الدواء', 'Medication')); ?></th>
                        <th><?php echo esc_html($tr('الجرعة', 'Dosage')); ?></th>
                        <th><?php echo esc_html($tr('التكرار', 'Frequency')); ?></th>
                        <th><?php echo esc_html($tr('المدة', 'Duration')); ?></th>
                        <th><?php echo esc_html($tr('تعليمات', 'Instructions')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php for ($i = 0; $i < 4; $i++): ?>
                            <tr>
                                <td class="cms-code-meta"><?php echo esc_html((string) ($i + 1)); ?></td>
                                <td><input type="text" name="items[<?php echo esc_attr((string) $i); ?>][medication_name]" class="cms-input" <?php echo $i === 0 ? 'required' : ''; ?> /></td>
                                <td><input type="text" name="items[<?php echo esc_attr((string) $i); ?>][dosage]" class="cms-input" <?php echo $i === 0 ? 'required' : ''; ?> /></td>
                                <td><input type="text" name="items[<?php echo esc_attr((string) $i); ?>][frequency]" class="cms-input" <?php echo $i === 0 ? 'required' : ''; ?> /></td>
                                <td><input type="text" name="items[<?php echo esc_attr((string) $i); ?>][duration]" class="cms-input" <?php echo $i === 0 ? 'required' : ''; ?> /></td>
                                <td><input type="text" name="items[<?php echo esc_attr((string) $i); ?>][instructions]" class="cms-input" /></td>
                            </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </div>
            <div class="cms-field">
                <label class="cms-label" for="rx-inst"><?php echo esc_html($tr('تعليمات عامة للروشتة', 'General Instructions')); ?></label>
                <textarea id="rx-inst" name="general_instructions" rows="2" class="cms-textarea"></textarea>
            </div>
            <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('إصدار الروشتة', 'Issue Prescription')); ?></button></div>
        </form>
    </div>

    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('سجل الروشتات الطبية', 'Prescription History')); ?></h3>
        <?php if (empty($rx_list)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد روشتات مسجلة.', 'No prescriptions recorded yet.')); ?></div>
        <?php else: ?>
            <div class="cms-stack">
                <?php foreach ($rx_list as $rx): ?>
                    <?php
                    $rx_id = (int) $rx['id'];
                    $print_ar = wp_nonce_url(add_query_arg(['action' => 'cms_print_prescription', 'id' => $rx_id, 'lang' => 'ar'], $action_url), 'cms_clinic_print_rx_' . $rx_id, '_cms_nonce');
                    $print_en = wp_nonce_url(add_query_arg(['action' => 'cms_print_prescription', 'id' => $rx_id, 'lang' => 'en'], $action_url), 'cms_clinic_print_rx_' . $rx_id, '_cms_nonce');
                    ?>
                    <article class="cms-visit-card">
                        <div class="cms-panel-head" style="margin-bottom:10px;">
                            <div>
                                <strong class="cms-code-meta"><?php echo esc_html((string) ($rx['prescription_code'] ?? '')); ?></strong>
                                <span class="cms-code-meta"> · <?php echo esc_html((string) ($rx['prescribed_at'] ?? '')); ?></span>
                            </div>
                            <div class="cms-inline-form">
                                <a class="cms-btn cms-btn-outline cms-btn-sm" href="<?php echo esc_url($print_ar); ?>"><?php echo esc_html($tr('طباعة (عربي)', 'Print (Arabic)')); ?></a>
                                <a class="cms-btn cms-btn-outline cms-btn-sm" href="<?php echo esc_url($print_en); ?>"><?php echo esc_html($tr('طباعة (English)', 'Print (English)')); ?></a>
                            </div>
                        </div>
                        <div class="cms-table-scroll">
                            <table class="cms-table">
                                <thead><tr>
                                    <th><?php echo esc_html($tr('الدواء', 'Medication')); ?></th>
                                    <th><?php echo esc_html($tr('الجرعة', 'Dosage')); ?></th>
                                    <th><?php echo esc_html($tr('التكرار', 'Frequency')); ?></th>
                                    <th><?php echo esc_html($tr('المدة', 'Duration')); ?></th>
                                    <th><?php echo esc_html($tr('تعليمات', 'Instructions')); ?></th>
                                </tr></thead>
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
                            <p class="cms-code-meta" style="margin-top:8px;"><?php echo esc_html((string) $rx['general_instructions']); ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($emr_section === 'labs'): ?>
    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('طلب تحليل معملي جديد', 'Create Lab Order')); ?></h3>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="create_lab_order" />
            <input type="hidden" name="patient_id" value="<?php echo esc_attr((string) $pid); ?>" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_create_lab_order', '_cms_nonce'); ?>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="lab-test"><?php echo esc_html($tr('اسم التحليل *', 'Test Name *')); ?></label>
                    <input id="lab-test" type="text" name="test_name" class="cms-input" required maxlength="200" />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="lab-prio"><?php echo esc_html($tr('الأولوية', 'Priority')); ?></label>
                    <select id="lab-prio" name="priority" class="cms-select">
                        <option value="routine"><?php echo esc_html($tr('عادي', 'Routine')); ?></option>
                        <option value="urgent"><?php echo esc_html($tr('عاجل', 'Urgent')); ?></option>
                    </select>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="lab-visit"><?php echo esc_html($tr('ربط بزيارة (اختياري)', 'Link to Visit (Optional)')); ?></label>
                    <select id="lab-visit" name="visit_id" class="cms-select">
                        <option value=""><?php echo esc_html($tr('بدون ربط بزيارة', 'None')); ?></option>
                        <?php foreach ($visits as $v): ?>
                            <option value="<?php echo esc_attr((string) ((int) $v['id'])); ?>">
                                <?php echo esc_html((string) ($v['visit_code'] ?? '') . ' — ' . substr((string) ($v['visit_date'] ?? ''), 0, 10)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="lab-notes"><?php echo esc_html($tr('ملاحظات الطلب', 'Order Notes')); ?></label>
                    <input id="lab-notes" type="text" name="notes" class="cms-input" />
                </div>
            </div>
            <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('تسجيل طلب التحليل', 'Create Order')); ?></button></div>
        </form>
    </div>

    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('إدخال نتيجة تحليل', 'Record Laboratory Result')); ?></h3>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="record_lab_result" />
            <input type="hidden" name="patient_id" value="<?php echo esc_attr((string) $pid); ?>" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_record_lab_result', '_cms_nonce'); ?>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="lr-order"><?php echo esc_html($tr('ربط بطلب تحليل (اختياري)', 'Link to Order (Optional)')); ?></label>
                    <select id="lr-order" name="lab_order_id" class="cms-select">
                        <option value=""><?php echo esc_html($tr('بدون ربط بطلب', 'None')); ?></option>
                        <?php foreach ($lab_orders as $lo): ?>
                            <option value="<?php echo esc_attr((string) ((int) $lo['id'])); ?>">
                                <?php echo esc_html((string) ($lo['test_name'] ?? '') . ' (' . (string) ($lo['status'] ?? '') . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="lr-name"><?php echo esc_html($tr('اسم التحليل *', 'Test Name *')); ?></label>
                    <input id="lr-name" type="text" name="test_name" class="cms-input" required maxlength="200" />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="lr-val"><?php echo esc_html($tr('النتيجة *', 'Result Value *')); ?></label>
                    <input id="lr-val" type="text" name="result_value" class="cms-input cms-font-data" required maxlength="120" />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="lr-unit"><?php echo esc_html($tr('الوحدة', 'Unit')); ?></label>
                    <input id="lr-unit" type="text" name="unit" class="cms-input cms-font-data" dir="ltr" maxlength="60" />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="lr-ref"><?php echo esc_html($tr('المعدل المرجعي', 'Reference Range')); ?></label>
                    <input id="lr-ref" type="text" name="reference_range" class="cms-input cms-font-data" dir="ltr" maxlength="120" />
                </div>
                <div class="cms-form-grid-2">
                    <div class="cms-field">
                        <label class="cms-label" for="lr-flag"><?php echo esc_html($tr('المؤشر', 'Flag')); ?></label>
                        <select id="lr-flag" name="flag" class="cms-select">
                            <option value="normal"><?php echo esc_html($tr('طبيعي', 'Normal')); ?></option>
                            <option value="high"><?php echo esc_html($tr('عالي', 'High')); ?></option>
                            <option value="low"><?php echo esc_html($tr('منخفض', 'Low')); ?></option>
                            <option value="critical"><?php echo esc_html($tr('حرج', 'Critical')); ?></option>
                        </select>
                    </div>
                    <div class="cms-field">
                        <label class="cms-label" for="lr-date"><?php echo esc_html($tr('تاريخ النتيجة *', 'Result Date *')); ?></label>
                        <input id="lr-date" type="date" name="result_date" class="cms-input cms-font-data" value="<?php echo esc_attr(gmdate('Y-m-d')); ?>" required />
                    </div>
                </div>
            </div>
            <div class="cms-field">
                <label class="cms-label" for="lr-comment"><?php echo esc_html($tr('تعليق ومراجعة الطبيب', 'Doctor Review Comment')); ?></label>
                <textarea id="lr-comment" name="doctor_comments" rows="2" class="cms-textarea"></textarea>
            </div>
            <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('حفظ النتيجة', 'Save Result')); ?></button></div>
        </form>
    </div>

    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('الطلبات السابقة', 'Lab Orders')); ?></h3>
        <?php if (empty($lab_orders)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد طلبات تحاليل.', 'No lab orders recorded.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('التاريخ', 'Requested')); ?></th>
                        <th><?php echo esc_html($tr('التحليل', 'Test')); ?></th>
                        <th><?php echo esc_html($tr('الأولوية', 'Priority')); ?></th>
                        <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($lab_orders as $lo): ?>
                            <tr>
                                <td class="cms-font-data"><?php echo esc_html(substr((string) ($lo['requested_at'] ?? ''), 0, 10)); ?></td>
                                <td><strong><?php echo esc_html((string) ($lo['test_name'] ?? '')); ?></strong></td>
                                <td><?php echo esc_html((string) ($lo['priority'] ?? 'routine')); ?></td>
                                <td><span class="cms-badge"><?php echo esc_html((string) ($lo['status'] ?? 'requested')); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('سجل نتائج التحاليل والمراجعة', 'Historical Lab Results & Doctor Review')); ?></h3>
        <?php if (empty($lab_results)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد نتائج تحاليل مسجلة.', 'No lab results recorded.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('التاريخ', 'Date')); ?></th>
                        <th><?php echo esc_html($tr('التحليل', 'Test')); ?></th>
                        <th><?php echo esc_html($tr('القيمة', 'Result')); ?></th>
                        <th><?php echo esc_html($tr('المرجعي', 'Ref Range')); ?></th>
                        <th><?php echo esc_html($tr('المؤشر', 'Flag')); ?></th>
                        <th><?php echo esc_html($tr('مراجعة الطبيب', 'Doctor Review')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($lab_results as $lr): ?>
                            <tr>
                                <td class="cms-font-data"><?php echo esc_html((string) ($lr['result_date'] ?? '')); ?></td>
                                <td><strong><?php echo esc_html((string) ($lr['test_name'] ?? '')); ?></strong></td>
                                <td class="cms-font-data" dir="ltr"><?php echo esc_html((string) ($lr['result_value'] ?? '') . ' ' . (string) ($lr['unit'] ?? '')); ?></td>
                                <td class="cms-code-meta" dir="ltr"><?php echo esc_html((string) ($lr['reference_range'] ?? '—')); ?></td>
                                <td><span class="cms-badge cms-flag-<?php echo esc_attr((string) ($lr['flag'] ?? 'normal')); ?>"><?php echo esc_html($lbl_status((string) ($lr['flag'] ?? 'normal'))); ?></span></td>
                                <td>
                                    <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-inline-form">
                                        <input type="hidden" name="action" value="cms_dash_action" />
                                        <input type="hidden" name="dash_action" value="review_lab_result" />
                                        <input type="hidden" name="lab_result_id" value="<?php echo esc_attr((string) ((int) $lr['id'])); ?>" />
                                        <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
                                        <?php wp_nonce_field('cms_clinic_dash_review_lab_result', '_cms_nonce'); ?>
                                        <select name="flag" class="cms-select">
                                            <?php foreach (['normal', 'high', 'low', 'critical'] as $fl): ?>
                                                <option value="<?php echo esc_attr($fl); ?>" <?php selected((string) ($lr['flag'] ?? 'normal'), $fl); ?>><?php echo esc_html($lbl_status($fl)); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="text" name="doctor_comments" class="cms-input" value="<?php echo esc_attr((string) ($lr['doctor_comments'] ?? '')); ?>" placeholder="<?php echo esc_attr($tr('تعليق الطبيب', 'Comment')); ?>" />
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

<?php if ($emr_section === 'follow_ups'): ?>
    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('جدولة متابعة طبية جديدة', 'Schedule Patient Follow-Up')); ?></h3>
        <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="create_follow_up" />
            <input type="hidden" name="patient_id" value="<?php echo esc_attr((string) $pid); ?>" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_create_follow_up', '_cms_nonce'); ?>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="fu-date"><?php echo esc_html($tr('تاريخ الاستحقاق *', 'Due Date *')); ?></label>
                    <input id="fu-date" type="date" name="due_date" class="cms-input cms-font-data" required />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="fu-visit"><?php echo esc_html($tr('الزيارة السابقة (اختياري)', 'Previous Visit (Optional)')); ?></label>
                    <select id="fu-visit" name="previous_visit_id" class="cms-select">
                        <option value=""><?php echo esc_html($tr('بدون ربط', 'None')); ?></option>
                        <?php foreach ($visits as $v): ?>
                            <option value="<?php echo esc_attr((string) ((int) $v['id'])); ?>">
                                <?php echo esc_html((string) ($v['visit_code'] ?? '') . ' — ' . substr((string) ($v['visit_date'] ?? ''), 0, 10)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="cms-field">
                <label class="cms-label" for="fu-reason"><?php echo esc_html($tr('سبب المتابعة *', 'Reason *')); ?></label>
                <input id="fu-reason" type="text" name="reason" class="cms-input" required />
            </div>
            <div class="cms-field">
                <label class="cms-label" for="fu-notes"><?php echo esc_html($tr('ملاحظات سرية (للطبيب فقط)', 'Confidential Follow-Up Notes (Doctor Only)')); ?></label>
                <textarea id="fu-notes" name="notes" rows="2" class="cms-textarea"></textarea>
            </div>
            <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('جدولة المتابعة', 'Schedule Follow-Up')); ?></button></div>
        </form>
    </div>

    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('متابعات المريض', 'Patient Follow-Ups')); ?></h3>
        <?php if (empty($pf_rows)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد متابعات لهذا المريض.', 'No follow-ups recorded for this patient.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('تاريخ الاستحقاق', 'Due Date')); ?></th>
                        <th><?php echo esc_html($tr('السبب', 'Reason')); ?></th>
                        <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                        <th><?php echo esc_html($tr('تحديث', 'Update')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($pf_rows as $pf): ?>
                            <tr>
                                <td class="cms-font-data"><?php echo esc_html((string) ($pf['due_date'] ?? '')); ?></td>
                                <td>
                                    <?php echo esc_html((string) ($pf['reason'] ?? '')); ?>
                                    <?php if (!empty($pf['notes'])): ?>
                                        <p class="cms-code-meta"><?php echo esc_html((string) $pf['notes']); ?></p>
                                    <?php endif; ?>
                                </td>
                                <td><span class="cms-badge cms-badge-<?php echo esc_attr((string) ($pf['status'] ?? '')); ?>"><?php echo esc_html($lbl_status((string) ($pf['status'] ?? ''))); ?></span></td>
                                <td>
                                    <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-inline-form">
                                        <input type="hidden" name="action" value="cms_dash_action" />
                                        <input type="hidden" name="dash_action" value="update_follow_up" />
                                        <input type="hidden" name="follow_up_id" value="<?php echo esc_attr((string) ((int) $pf['id'])); ?>" />
                                        <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
                                        <?php wp_nonce_field('cms_clinic_dash_update_follow_up', '_cms_nonce'); ?>
                                        <select name="status" class="cms-select">
                                            <?php foreach (['scheduled', 'completed', 'missed', 'cancelled'] as $fs): ?>
                                                <option value="<?php echo esc_attr($fs); ?>" <?php selected((string) ($pf['status'] ?? ''), $fs); ?>><?php echo esc_html($lbl_status($fs)); ?></option>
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

<?php if ($emr_section === 'attachments'): ?>
    <div class="cms-panel">
        <div class="cms-panel-head">
            <h3 class="cms-panel-title"><?php echo esc_html($tr('المرفقات الطبية المحمية (حد أقصى 5 ميجابايت)', 'Protected Medical Attachments (5 MB Max)')); ?></h3>
            <span class="cms-badge <?php echo $storage_ok ? 'cms-badge-confirmed' : 'cms-badge-cancelled'; ?>">
                <?php echo esc_html($storage_st); ?>
            </span>
        </div>

        <?php if (!$storage_ok): ?>
            <div class="cms-alert cms-alert-error" role="alert" style="margin-bottom:16px;">
                <strong><?php echo esc_html($tr('الرفع والتحميل متوقفان احترازياً (Fail-Closed):', 'Fail-Closed Gate Active:')); ?></strong>
                <?php echo esc_html($tr(
                    'لم يتم التحقق بعد من حجب الوصول المباشر لمجلد التخزين الخاص عبر HTTP. يجب على مدير النظام إتمام فحص الحماية قبل تفعيل رفع أو تحميل الملفات الطبية.',
                    'Private storage has not been conclusively verified as blocked from direct HTTP access. Uploads and downloads remain disabled until Super Admin completes storage verification.'
                )); ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?php echo esc_url($action_url); ?>" enctype="multipart/form-data" class="cms-stack" style="margin-bottom:20px;">
            <input type="hidden" name="action" value="cms_dash_action" />
            <input type="hidden" name="dash_action" value="upload_attachment" />
            <input type="hidden" name="patient_id" value="<?php echo esc_attr((string) $pid); ?>" />
            <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
            <?php wp_nonce_field('cms_clinic_dash_upload_attachment', '_cms_nonce'); ?>
            <div class="cms-form-grid-2">
                <div class="cms-field">
                    <label class="cms-label" for="att-file"><?php echo esc_html($tr('الملف (PDF, JPG, PNG, WEBP — حد أقصى 5 MB)', 'File (PDF, JPG, PNG, WEBP — Max 5 MB)')); ?></label>
                    <input id="att-file" type="file" name="attachment_file" class="cms-input" accept=".pdf,.jpg,.jpeg,.png,.webp" <?php echo !$storage_ok ? 'disabled' : 'required'; ?> />
                </div>
                <div class="cms-field">
                    <label class="cms-label" for="att-cat"><?php echo esc_html($tr('التصنيف', 'Category')); ?></label>
                    <select id="att-cat" name="category" class="cms-select" <?php echo !$storage_ok ? 'disabled' : ''; ?>>
                        <option value="lab_report"><?php echo esc_html($tr('تقرير تحاليل', 'Lab Report')); ?></option>
                        <option value="prescription_scan"><?php echo esc_html($tr('صورة روشتة', 'Prescription Scan')); ?></option>
                        <option value="medical_document"><?php echo esc_html($tr('مستند طبي', 'Medical Document')); ?></option>
                        <option value="message_attachment"><?php echo esc_html($tr('مرفق رسالة', 'Message Attachment')); ?></option>
                    </select>
                </div>
            </div>
            <div><button type="submit" class="cms-btn cms-btn-primary" <?php echo !$storage_ok ? 'disabled' : ''; ?>><?php echo esc_html($tr('رفع مرفق محمي', 'Upload Protected Attachment')); ?></button></div>
        </form>

        <?php if (empty($att_rows)): ?>
            <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد مرفقات مسجلة لهذا المريض.', 'No medical attachments recorded.')); ?></div>
        <?php else: ?>
            <div class="cms-table-scroll">
                <table class="cms-table">
                    <thead><tr>
                        <th><?php echo esc_html($tr('اسم الملف', 'Filename')); ?></th>
                        <th><?php echo esc_html($tr('التصنيف', 'Category')); ?></th>
                        <th><?php echo esc_html($tr('النوع / الحجم', 'MIME / Size')); ?></th>
                        <th><?php echo esc_html($tr('التاريخ', 'Uploaded')); ?></th>
                        <th><?php echo esc_html($tr('تحميل', 'Download')); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($att_rows as $att): ?>
                            <?php
                            $att_pub = (string) ($att['public_id'] ?? '');
                            $dl_scope = 'cms_clinic_download_att_' . str_replace('-', '_', strtolower($att_pub));
                            $dl_url = wp_nonce_url(add_query_arg(['action' => 'cms_download_attachment', 'id' => $att_pub], $action_url), $dl_scope, '_cms_nonce');
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html((string) ($att['original_name'] ?? '')); ?></strong></td>
                                <td><?php echo esc_html((string) ($att['category'] ?? '')); ?></td>
                                <td class="cms-code-meta" dir="ltr"><?php echo esc_html((string) ($att['mime_type'] ?? '') . ' · ' . number_format(((int) ($att['size_bytes'] ?? 0)) / 1024, 1) . ' KB'); ?></td>
                                <td class="cms-font-data"><?php echo esc_html((string) ($att['created_at'] ?? '')); ?></td>
                                <td>
                                    <?php if ($storage_ok): ?>
                                        <a class="cms-btn cms-btn-outline cms-btn-sm" href="<?php echo esc_url($dl_url); ?>"><?php echo esc_html($tr('تحميل آمن', 'Secure Download')); ?></a>
                                    <?php else: ?>
                                        <span class="cms-code-meta"><?php echo esc_html($tr('معطل حتى التحقق', 'Disabled (unverified)')); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($emr_section === 'messages'): ?>
    <div class="cms-panel">
        <div class="cms-panel-head">
            <h3 class="cms-panel-title"><?php echo esc_html($tr('المحادثة الخاصة (تحديث يدوي فقط)', 'Private Thread (Manual Refresh Only)')); ?></h3>
            <a class="cms-btn cms-btn-outline cms-btn-sm" href="<?php echo esc_url($return_url); ?>"><?php echo esc_html($tr('تحديث يدوي', 'Refresh')); ?></a>
        </div>
        <p class="cms-code-meta" style="margin-bottom:14px;">
            <?php echo esc_html($tr(
                'لا يوجد استعلام تلقائي (Polling) أو WebSockets. اضغط "تحديث يدوي" لتحميل الرسائل الجديدة.',
                'No automatic polling or WebSockets. Click Refresh to check for new messages.'
            )); ?>
        </p>
        <?php if ($conv_id <= 0): ?>
            <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack">
                <input type="hidden" name="action" value="cms_dash_action" />
                <input type="hidden" name="dash_action" value="open_conversation" />
                <input type="hidden" name="patient_id" value="<?php echo esc_attr((string) $pid); ?>" />
                <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
                <?php wp_nonce_field('cms_clinic_dash_open_conversation', '_cms_nonce'); ?>
                <div class="cms-field" style="max-width:420px;">
                    <label class="cms-label" for="conv-subj"><?php echo esc_html($tr('موضوع المحادثة', 'Conversation Subject')); ?></label>
                    <input id="conv-subj" type="text" name="subject" class="cms-input" placeholder="<?php echo esc_attr($tr('متابعة طبية خاصة', 'Private medical follow-up')); ?>" maxlength="200" />
                </div>
                <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('فتح محادثة خاصة', 'Open Private Thread')); ?></button></div>
            </form>
        <?php else: ?>
            <div class="cms-msg-list">
                <?php if (empty($conv_msgs)): ?>
                    <div class="cms-empty-state"><?php echo esc_html($tr('لا توجد رسائل بعد.', 'No messages in this thread yet.')); ?></div>
                <?php else: ?>
                    <?php foreach ($conv_msgs as $msg): ?>
                        <div class="cms-msg-item">
                            <p><?php echo esc_html((string) ($msg['body'] ?? '')); ?></p>
                            <p class="cms-code-meta"><?php echo esc_html('User #' . (int) ($msg['sender_user_id'] ?? 0) . ' · ' . (string) ($msg['created_at'] ?? '')); ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <form method="post" action="<?php echo esc_url($action_url); ?>" class="cms-stack" style="margin-top:16px;">
                <input type="hidden" name="action" value="cms_dash_action" />
                <input type="hidden" name="dash_action" value="send_message" />
                <input type="hidden" name="conversation_id" value="<?php echo esc_attr((string) $conv_id); ?>" />
                <input type="hidden" name="redirect_to" value="<?php echo esc_url($return_url); ?>" />
                <?php wp_nonce_field('cms_clinic_dash_send_message', '_cms_nonce'); ?>
                <div class="cms-field">
                    <label class="cms-label" for="msg-body"><?php echo esc_html($tr('إرسال رد', 'Send Reply')); ?></label>
                    <textarea id="msg-body" name="body" rows="3" class="cms-textarea" required maxlength="3000"></textarea>
                </div>
                <div><button type="submit" class="cms-btn cms-btn-primary"><?php echo esc_html($tr('إرسال الرسالة', 'Send Message')); ?></button></div>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($emr_section === 'consents'): ?>
    <div class="cms-panel">
        <h3 class="cms-panel-title" style="margin-bottom:14px;"><?php echo esc_html($tr('حالة موافقات المريض (للقراءة فقط)', 'Patient Consent Status (Read-Only)')); ?></h3>
        <div class="cms-table-scroll">
            <table class="cms-table">
                <thead><tr>
                    <th><?php echo esc_html($tr('فئة الموافقة', 'Consent Category')); ?></th>
                    <th><?php echo esc_html($tr('الحالة', 'Status')); ?></th>
                    <th><?php echo esc_html($tr('الإصدار', 'Version')); ?></th>
                    <th><?php echo esc_html($tr('التاريخ', 'Timestamp')); ?></th>
                </tr></thead>
                <tbody>
                    <?php foreach ($consent_rows as $cr): ?>
                        <?php $ck = (string) ($cr['consent_type'] ?? ''); $ok = !empty($cr['accepted']); ?>
                        <tr>
                            <td><strong><?php echo esc_html((string) ($consent_names[$ck] ?? $ck)); ?></strong></td>
                            <td>
                                <span class="cms-badge <?php echo $ok ? 'cms-badge-confirmed' : 'cms-badge-pending'; ?>">
                                    <?php echo esc_html($ok ? $tr('موافق', 'Active') : $tr('غير مفعّل / ملغي', 'Not Granted / Revoked')); ?>
                                </span>
                            </td>
                            <td class="cms-font-data"><?php echo esc_html((string) ($cr['consent_version'] ?? '1.0')); ?></td>
                            <td class="cms-font-data"><?php echo esc_html((string) ($ok ? ($cr['accepted_at'] ?? '—') : ($cr['revoked_at'] ?? '—'))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
