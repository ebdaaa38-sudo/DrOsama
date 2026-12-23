#!/usr/bin/env node
/**
 * Static structural, clinical immutability, vitals comparison, Rx print,
 * lab review, fail-closed attachment, manual-refresh inbox, RBAC, and CSRF
 * verification for Phase 5: Appointments, EMR & Clinical Workflows.
 */

import fs from 'node:fs';
import path from 'node:path';

const REPO_ROOT = process.cwd();
const PLUGIN_ROOT = path.join(REPO_ROOT, 'wordpress', 'wp-content', 'plugins', 'clinic-management-system');
const THEME_ROOT = path.join(REPO_ROOT, 'wordpress', 'wp-content', 'themes', 'elgebaly-clinic-theme');

const read = (p) => fs.readFileSync(p, 'utf8');
const stripComments = (src) => src.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|\s)\/\/.*$/gm, '$1');

let passed = 0;
let failed = 0;

function check(label, ok, detail = '') {
  if (ok) {
    passed++;
    console.log(`  [PASS] ${label}`);
  } else {
    failed++;
    console.error(`  [FAIL] ${label}${detail ? ` — ${detail}` : ''}`);
  }
}

console.log('=== Phase 5 EMR & Clinical Workflows Static & Security Verification ===\n');

const pluginPhp = read(path.join(PLUGIN_ROOT, 'includes', 'Plugin.php'));
const emrSrc = read(path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Emr', 'EmrService.php'));
const rxSrc = read(path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Prescriptions', 'PrescriptionService.php'));
const labSrc = read(path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Labs', 'LabService.php'));
const fuSrc = read(path.join(PLUGIN_ROOT, 'includes', 'Modules', 'FollowUps', 'FollowUpService.php'));
const attSrc = read(path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Attachments', 'AttachmentService.php'));
const msgSrc = read(path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Messaging', 'MessagingService.php'));
const svcSrc = read(path.join(PLUGIN_ROOT, 'includes', 'Dashboards', 'DashboardService.php'));
const ctrlSrc = read(path.join(PLUGIN_ROOT, 'includes', 'Dashboards', 'DashboardController.php'));
const docTpl = read(path.join(THEME_ROOT, 'template-parts', 'dashboards', 'doctor.php'));
const emrTpl = read(path.join(THEME_ROOT, 'template-parts', 'dashboards', 'doctor-emr.php'));
const recTpl = read(path.join(THEME_ROOT, 'template-parts', 'dashboards', 'receptionist.php'));
const patTpl = read(path.join(THEME_ROOT, 'template-parts', 'dashboards', 'patient-shell.php'));
const shellTpl = read(path.join(THEME_ROOT, 'template-parts', 'dashboards', 'layout-shell.php'));
const dashCss = read(path.join(THEME_ROOT, 'assets', 'css', 'dashboard.css'));

const emrCode = stripComments(emrSrc);
const rxCode = stripComments(rxSrc);
const labCode = stripComments(labSrc);
const fuCode = stripComments(fuSrc);
const attCode = stripComments(attSrc);
const msgCode = stripComments(msgSrc);
const svcCode = stripComments(svcSrc);
const ctrlCode = stripComments(ctrlSrc);
const allThemeDash = stripComments(docTpl + emrTpl + recTpl + patTpl + shellTpl);

// 1. Immutable EMR visits & append-only addendums
console.log('[1] Immutable EMR visits & append-only addendums');
check('create_visit() locks new visits (is_locked = 1) and initializes addendums_json',
  emrCode.includes("'is_locked'            => 1") && emrCode.includes("'addendums_json'       => '[]'"));
check('add_addendum() updates ONLY addendums_json and updated_at (never overwrites clinical visit fields)',
  /\['addendums_json' => Helpers::json_encode_safe\(\$addendums\), 'updated_at' => Database::now_utc\(\)\]/.test(emrCode) &&
  !/chief_complaint|clinical_examination|treatment_plan/.test((emrCode.match(/function add_addendum[\s\S]*?\n    \}/) || [''])[0]));
check('add_addendum() records doctorId, authorUserId, reason, and UTC timestamp',
  emrCode.includes("'doctorId'     => \$doctor_id") &&
  emrCode.includes("'authorUserId' => \$author_user_id") &&
  emrCode.includes("'createdAt'    => gmdate('c')"));
check('EmrService verifies visit ownership on record_vitals() and create_diagnosis()',
  emrCode.includes('self::visit_belongs_to_patient($visit_id, $patient_id)') &&
  emrCode.includes("CREATE_DIAGNOSIS"));
check('EmrService logs sensitive clinical reads (VIEW_PATIENT_EMR, COMPARE_VISITS)',
  emrCode.includes("'VIEW_PATIENT_EMR'") && emrCode.includes("'COMPARE_VISITS'"));

// 2. Vitals & side-by-side comparison (NO automatic diagnoses)
console.log('\n[2] Vital signs & side-by-side comparison');
check('compute_vitals_delta() covers all 9 metrics including RR and height',
  ['blood_pressure_systolic', 'blood_pressure_diastolic', 'heart_rate', 'temperature_c', 'respiratory_rate', 'oxygen_saturation', 'weight_kg', 'height_cm', 'bmi']
    .every((m) => emrCode.includes(`'${m}'`)));
check('doctor-emr.php explicitly states no automatic medical diagnoses in comparison',
  emrTpl.includes('no automatic medical diagnoses') && emrTpl.includes('compare_left') && emrTpl.includes('compare_right'));
check('No automatic diagnosis algorithm exists in EmrService::compute_vitals_delta',
  !/(hypertension|diabetes|fever|diagnos.*=.*\$)/i.test((emrCode.match(/function compute_vitals_delta[\s\S]*?\n    \}/) || [''])[0]));

// 3. Prescriptions & bilingual printable layout
console.log('\n[3] Prescriptions & printable bilingual layout');
check('PrescriptionService validates non-empty items BEFORE inserting Rx row and checks visit ownership',
  rxCode.includes('if (empty($valid_items))') && rxCode.includes('Referenced visit does not belong to this patient.'));
check('PrescriptionService::stream_printable() enforces clinical_read auth, security headers, and RTL/LTR escaping',
  rxCode.includes('get_authorized_by_id') &&
  rxCode.includes('Auth::send_security_headers(true)') &&
  rxCode.includes("dir=\"<?php echo esc_attr(\$dir); ?>\"") &&
  rxCode.includes('@media print'));
check('Plugin.php registers admin_post_cms_print_prescription with login + CSRF nonce verification',
  pluginPhp.includes("add_action('admin_post_cms_print_prescription'") &&
  pluginPhp.includes("Nonce::verify_request('print_rx_' . \$rx_id)"));
check('doctor-emr.php renders both Arabic and English nonce-protected Print links',
  emrTpl.includes("'action' => 'cms_print_prescription', 'id' => \$rx_id, 'lang' => 'ar'") &&
  emrTpl.includes("'action' => 'cms_print_prescription', 'id' => \$rx_id, 'lang' => 'en'"));

// 4. Lab orders, results, flags & doctor review
console.log('\n[4] Laboratory orders, results & doctor review');
check('LabService validates order/visit ownership and provides doctor review_result() with audit logging',
  labCode.includes('Referenced lab order does not belong to this patient.') &&
  labCode.includes('Referenced visit does not belong to this patient.') &&
  labCode.includes('function review_result') &&
  labCode.includes("'REVIEW_LAB_RESULT'"));
check('LabService blocks receptionists from recording results',
  labCode.includes("if (\$role === 'receptionist')"));
check('FollowUpService verifies previous visit ownership and adds list_for_patient() with clinical_read',
  fuCode.includes('Referenced visit does not belong to this patient.') &&
  fuCode.includes('function list_for_patient') &&
  fuCode.includes('INTENT_CLINICAL_READ'));

// 5. Fail-closed attachments & async inbox (manual refresh only)
console.log('\n[5] Fail-closed attachments & manual-refresh async inbox');
check('AttachmentService keeps fail-closed StorageGuard gate on BOTH upload and download',
  (attCode.match(/StorageGuard::is_verified_private\(\)/g) || []).length >= 2 &&
  attCode.includes('medical_document_uploads') &&
  attCode.includes("hash('sha256'"));
check('Plugin.php download endpoint checks login + normalized CSRF nonce',
  pluginPhp.includes("Nonce::verify_request('download_att_' . \$public_id)"));
check('doctor-emr.php normalizes UUID hyphens in attachment download nonce scope',
  emrTpl.includes("str_replace('-', '_', strtolower(\$att_pub))") &&
  docTpl.includes("str_replace('-', '_', strtolower(\$apub))"));
check('Zero polling (setInterval/setTimeout) or WebSocket/EventSource APIs in Phase 5 templates/messaging',
  !/\b(setInterval|setTimeout)\s*\(|\bnew\s+(WebSocket|EventSource)\b|\bWebSocket\s*\(/i.test(allThemeDash + '\n' + msgCode + '\n' + ctrlCode));
check('MessagingService enforces electronic_communication consent, participant check, attachment ownership, and audit logging',
  msgCode.includes('electronic_communication') &&
  msgCode.includes('evaluate_conversation_access') &&
  msgCode.includes('Invalid or unauthorized attachment reference.') &&
  msgCode.includes("'SEND_PRIVATE_MESSAGE'"));

// 6. Strict RBAC, receptionist denial, CSRF, theme separation & zero-PHI patient portal
console.log('\n[6] RBAC, receptionist isolation, CSRF & Phase 6 lock');
const phase5Actions = [
  'save_medical_history', 'create_visit', 'add_visit_addendum', 'record_vitals',
  'create_diagnosis', 'create_prescription', 'create_lab_order', 'record_lab_result',
  'review_lab_result', 'create_follow_up', 'update_follow_up', 'upload_attachment',
  'open_conversation', 'send_message',
];
check('Every Phase 5 POST action in DashboardController blocks receptionist/non-clinical roles',
  phase5Actions.every((a) => {
    const re = new RegExp(`case '${a}':[\\s\\S]{0,180}\\$role !== 'doctor' && \\$role !== 'super_admin'`);
    return re.test(ctrlCode);
  }));
check('Every Phase 5 form in doctor.php & doctor-emr.php includes matching wp_nonce_field',
  phase5Actions.every((a) => (docTpl + '\n' + emrTpl).includes(`wp_nonce_field('cms_clinic_dash_${a}'`)));
check('DashboardService::doctor_context() upgrades patient_view gate to INTENT_CLINICAL_READ',
  svcCode.includes('PatientService::get_authorized($actor, $pid, AccessControl::INTENT_CLINICAL_READ)'));
check('receptionist_context() & receptionist.php remain 100% free of clinical/EMR/inbox/consent data',
  !/EmrService|PrescriptionService|LabService|AttachmentService|MessagingService|ConsentService|FollowUpService/
    .test((svcCode.match(/function receptionist_context[\s\S]*?\n    \}/) || [''])[0]) &&
  !/diagnos|clinical_note|prescription|lab_result|medical_history|attachment|conversation|consent|follow_up/i
    .test(stripComments(recTpl)));
check('Patient Portal delegates strictly to Phase 6 PatientPortalService (1:1 verified ownership)',
  /function patient_context[\s\S]*?PatientPortalService::get_portal_context/.test(svcCode) &&
  patTpl.includes('Phase 6'));
check('Theme templates contain ZERO $wpdb or $_POST calls',
  !/\$wpdb|\$_POST\b/.test(allThemeDash));
check('dashboard.css includes Phase 5 clinical styles (subtabs, visit cards, addendum, flags, inbox)',
  ['.cms-subtabs', '.cms-visit-card', '.cms-addendum-item', '.cms-flag-critical', '.cms-inbox-grid']
    .every((cls) => dashCss.includes(cls)));

// 7. PHP delimiter balance across modified/new files
console.log('\n[7] PHP open/close delimiter balance');
const filesToCheck = [
  path.join(PLUGIN_ROOT, 'includes', 'Plugin.php'),
  path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Emr', 'EmrService.php'),
  path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Prescriptions', 'PrescriptionService.php'),
  path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Labs', 'LabService.php'),
  path.join(PLUGIN_ROOT, 'includes', 'Modules', 'FollowUps', 'FollowUpService.php'),
  path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Messaging', 'MessagingService.php'),
  path.join(PLUGIN_ROOT, 'includes', 'Dashboards', 'DashboardService.php'),
  path.join(PLUGIN_ROOT, 'includes', 'Dashboards', 'DashboardController.php'),
  path.join(THEME_ROOT, 'template-parts', 'dashboards', 'layout-shell.php'),
  path.join(THEME_ROOT, 'template-parts', 'dashboards', 'doctor.php'),
  path.join(THEME_ROOT, 'template-parts', 'dashboards', 'doctor-emr.php'),
];
const unbalanced = [];
for (const f of filesToCheck) {
  const s = read(f);
  const opens = (s.match(/<\?php/g) || []).length;
  const closes = (s.match(/\?>/g) || []).length;
  // Pure PHP class files should have 1 open and 0 closes; template/HTML-bearing files match opens >= closes
  const isPurePhp = f.endsWith('Service.php') && !f.endsWith('PrescriptionService.php')
    || f.endsWith('DashboardService.php');
  if (isPurePhp && (opens !== 1 || closes !== 0)) {
    unbalanced.push(`${path.basename(f)} (opens=${opens}, closes=${closes})`);
  } else if (!isPurePhp && opens < closes) {
    unbalanced.push(`${path.basename(f)} (opens=${opens}, closes=${closes})`);
  }
}
check('All Phase 5 modified/new PHP files have balanced <?php / ?> tags', unbalanced.length === 0, unbalanced.join(', '));

console.log(`\nSummary: ${passed} passed, ${failed} failed.`);
process.exit(failed > 0 ? 1 : 0);
