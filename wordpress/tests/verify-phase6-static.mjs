#!/usr/bin/env node
/**
 * Static structural, ownership isolation, privacy redaction, consent gating,
 * fail-closed attachment, manual-refresh messaging, CSRF, and theme-separation
 * verification for Phase 6: Patient Portal Integration.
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

console.log('=== Phase 6 Patient Portal Static & Security Verification ===\n');

const pSvcPath = path.join(PLUGIN_ROOT, 'includes', 'Modules', 'PatientPortal', 'PatientPortalService.php');
const patSvcPath = path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Patients', 'PatientService.php');
const dashSvcPath = path.join(PLUGIN_ROOT, 'includes', 'Dashboards', 'DashboardService.php');
const dashCtrlPath = path.join(PLUGIN_ROOT, 'includes', 'Dashboards', 'DashboardController.php');
const pluginPhpPath = path.join(PLUGIN_ROOT, 'includes', 'Plugin.php');
const portalTplPath = path.join(THEME_ROOT, 'template-parts', 'dashboards', 'patient-portal.php');
const shellTplPath = path.join(THEME_ROOT, 'template-parts', 'dashboards', 'layout-shell.php');
const recTplPath = path.join(THEME_ROOT, 'template-parts', 'dashboards', 'receptionist.php');
const dashCssPath = path.join(THEME_ROOT, 'assets', 'css', 'dashboard.css');
const unitTestPath = path.join(PLUGIN_ROOT, 'tests', 'security-logic-test.php');

// 1. File inventory
console.log('[1] Phase 6 file inventory');
check('PatientPortalService.php exists inside plugin', fs.existsSync(pSvcPath));
check('patient-portal.php exists inside companion theme', fs.existsSync(portalTplPath));

const pSvc = read(pSvcPath);
const patSvc = read(patSvcPath);
const dashSvc = read(dashSvcPath);
const dashCtrl = read(dashCtrlPath);
const pluginPhp = read(pluginPhpPath);
const portalTpl = read(portalTplPath);
const shellTpl = read(shellTplPath);
const recTpl = read(recTplPath);
const dashCss = read(dashCssPath);
const unitTest = read(unitTestPath);

const pSvcCode = stripComments(pSvc);
const patSvcCode = stripComments(patSvc);
const dashSvcCode = stripComments(dashSvc);
const dashCtrlCode = stripComments(dashCtrl);
const portalTplCode = stripComments(portalTpl);

// 2. Strict 1:1 Patient Identity & Horizontal Escalation Protection
console.log('\n[2] 1:1 Patient identity & ownership enforcement');
check('PatientService::resolve_unique_by_wp_user enforces LIMIT 2 and rejects ambiguous/inactive links',
  patSvcCode.includes('function resolve_unique_by_wp_user') &&
  patSvcCode.includes('LIMIT 2') &&
  patSvcCode.includes("'ambiguous_link'") &&
  patSvcCode.includes("'inactive_patient'") &&
  patSvcCode.includes("count(\$rows) > 1"));
check('PatientService::get_by_wp_user delegates to strict resolve_unique_by_wp_user()',
  /function get_by_wp_user[\s\S]{0,160}resolve_unique_by_wp_user/.test(patSvcCode));
check('PatientPortalService::resolve_verified_patient checks active status, patient role, 1:1 link, and INTENT_CLINICAL_READ',
  pSvcCode.includes('function resolve_verified_patient') &&
  pSvcCode.includes("cms_account_active") &&
  pSvcCode.includes("!== 'patient'") &&
  pSvcCode.includes('PatientService::resolve_unique_by_wp_user') &&
  pSvcCode.includes('AccessControl::INTENT_CLINICAL_READ'));
check('PatientPortalService NEVER reads patient_id from query/input for ownership',
  !/\$query\['patient_id'\]|\$input\['patient_id'\]/.test(pSvcCode));
check('DashboardController patient_* handlers NEVER read $_POST[patient_id]',
  !(dashCtrlCode.match(/case 'patient_[\s\S]*?(?=if \(!empty\(\$res\['ok'\]\)\))/) || [''])[0].includes("$_POST['patient_id']"));
check('PatientPortalService::send_own_message verifies conversation belongs to resolved patient ID',
  pSvcCode.includes("(int) (\$cv['patient_id'] ?? 0) === \$pid") &&
  pSvcCode.includes('if (!$owns_conv)'));

// 3. Privacy Redaction (Zero Private Notes / Internal Storage Metadata)
console.log('\n[3] Clinical privacy redaction & allowlists');
check('sanitize_visit_for_patient omits doctor_notes, authorUserId, and secret diagnosis notes',
  !/['"]doctor_notes['"]/.test((pSvcCode.match(/function sanitize_visit_for_patient[\s\S]*?\n    \}/) || [''])[0]) &&
  !/['"]authorUserId['"]/.test((pSvcCode.match(/function sanitize_visit_for_patient[\s\S]*?\n    \}/) || [''])[0]) &&
  !/['"]notes['"]\s*=>\s*\$dx/.test((pSvcCode.match(/function sanitize_visit_for_patient[\s\S]*?\n    \}/) || [''])[0]));
check('sanitize_follow_up_for_patient omits confidential notes',
  !/['"]notes['"]/.test((pSvcCode.match(/function sanitize_follow_up_for_patient[\s\S]*?\n    \}/) || [''])[0]));
check('sanitize_attachment_for_patient omits stored_filename, storage_provider, storage_mode, sha256',
  !/stored_filename|storage_provider|storage_mode|sha256/.test((pSvcCode.match(/function sanitize_attachment_for_patient[\s\S]*?\n    \}/) || [''])[0]));
check('allowed_profile_update_fields strictly allowlists 5 safe contact fields only',
  ['phone', 'email', 'address', 'emergency_contact_name', 'emergency_contact_phone']
    .every((f) => pSvcCode.includes(`'${f}'`)) &&
  !/full_name|classification|account_status|primary_doctor_id|branch_id/.test(
    (pSvcCode.match(/public const ALLOWED_PROFILE_UPDATE_FIELDS = \[[\s\S]*?\];/) || [''])[0]
  ));
check('patient-portal.php NEVER references doctor_notes, stored_filename, audit_logs, or reception_notes',
  !/doctor_notes|stored_filename|audit_logs|reception_notes|national_id_last4/.test(portalTplCode));

// 4. Consent Gating & Fail-Closed Attachments
console.log('\n[4] Granular consent gating & fail-closed attachments');
check('PatientPortalService gates clinical EMR tabs on medical_record_storage consent',
  pSvcCode.includes("ConsentService::has_active(\$pid, 'medical_record_storage')") &&
  pSvcCode.includes("if (\$has_medical_storage && in_array(\$active_tab, ['history', 'visits'], true))") &&
  pSvcCode.includes("if (\$has_medical_storage && \$active_tab === 'prescriptions')") &&
  pSvcCode.includes("if (\$has_medical_storage && \$active_tab === 'labs')") &&
  pSvcCode.includes("if (\$has_medical_storage && \$active_tab === 'follow_ups')"));
check('PatientPortalService gates open/send messaging on electronic_communication consent',
  (pSvcCode.match(/ConsentService::has_active\(\$pid, 'electronic_communication'\)/g) || []).length >= 3);
check('PatientPortalService & template honor StorageGuard::is_verified_private() and medical_document_uploads consent',
  pSvcCode.includes('StorageGuard::is_verified_private()') &&
  pSvcCode.includes("ConsentService::has_active(\$pid, 'medical_document_uploads')") &&
  portalTpl.includes('!$storage_verified || !$has_upl_consent'));
check('patient-portal.php normalizes UUID hyphens in attachment download nonce scope',
  portalTpl.includes("str_replace('-', '_', strtolower(\$att_pub))") &&
  portalTpl.includes("str_replace('-', '_', strtolower(\$mpub))"));
check('patient-portal.php uses nonce-protected bilingual prescription print URLs',
  portalTpl.includes("'action' => 'cms_print_prescription', 'id' => \$rx_id, 'lang' => 'ar'") &&
  portalTpl.includes("'action' => 'cms_print_prescription', 'id' => \$rx_id, 'lang' => 'en'") &&
  pluginPhp.includes("Nonce::verify_request('print_rx_' . \$rx_id)"));

// 5. Role Separation, CSRF, Manual Refresh & Audit Logging
console.log('\n[5] Role allowlist, CSRF nonces, manual refresh & audit logging');
const patientActions = [
  'patient_update_profile',
  'patient_cancel_appointment',
  'patient_update_consent',
  'patient_upload_attachment',
  'patient_open_conversation',
  'patient_send_message',
  'patient_mark_notification_read',
];
check('DashboardController enforces explicit PATIENT_ALLOWED_ACTIONS allowlist',
  dashCtrlCode.includes('public const PATIENT_ALLOWED_ACTIONS') &&
  patientActions.every((a) => dashCtrlCode.includes(`'${a}'`)) &&
  dashCtrlCode.includes("!in_array(\$dash_action, self::PATIENT_ALLOWED_ACTIONS, true)"));
check('Every patient_* case in DashboardController checks $role !== patient',
  patientActions.every((a) => {
    const re = new RegExp(`case '${a}':[\\s\\S]{0,120}\\$role !== 'patient'`);
    return re.test(dashCtrlCode);
  }));
check('Every patient form in patient-portal.php includes matching wp_nonce_field',
  patientActions.every((a) => portalTpl.includes(`wp_nonce_field('cms_clinic_dash_${a}'`)));
check('PatientPortalService logs sensitive views and profile updates',
  pSvcCode.includes("'PATIENT_VIEW_PORTAL_SECTION'") &&
  pSvcCode.includes("'PATIENT_SELF_UPDATE_PROFILE'"));
check('Zero polling (setInterval/setTimeout) or WebSocket/EventSource APIs in Phase 6 files',
  !/\b(setInterval|setTimeout)\s*\(|\bnew\s+(WebSocket|EventSource)\b|\bWebSocket\s*\(/i.test(pSvcCode + '\n' + portalTplCode));
check('DashboardService routes patient_context() directly to PatientPortalService',
  dashSvcCode.includes('PatientPortalService::get_portal_context($actor, $tab, $query)'));
check('Receptionist isolation remains intact (zero EMR/clinical/consent/chat leakage)',
  !/EmrService|PrescriptionService|LabService|AttachmentService|MessagingService|ConsentService|FollowUpService|PatientPortalService/
    .test((dashSvcCode.match(/function receptionist_context[\s\S]*?\n    \}/) || [''])[0]) &&
  !/diagnos|clinical_note|prescription|lab_result|medical_history|attachment|conversation|consent|follow_up/i
    .test(stripComments(recTpl)));

// 6. Presentation-only theme separation, escaping & CSS
console.log('\n[6] Theme separation, escaping & styles');
check('patient-portal.php contains ZERO $wpdb, $_POST, $_GET, or direct service calls',
  !/\$wpdb|\$_POST\b|\$_GET\b|PatientService|AppointmentService|EmrService|PrescriptionService|LabService|AttachmentService|MessagingService|ConsentService|PatientPortalService/
    .test(portalTplCode));
check('patient-portal.php escapes dynamic outputs via esc_html/esc_attr/esc_url/esc_textarea',
  portalTplCode.includes('esc_html(') &&
  portalTplCode.includes('esc_attr(') &&
  portalTplCode.includes('esc_url(') &&
  portalTplCode.includes('esc_textarea('));
check('layout-shell.php unlocks all 12 Patient Portal tabs with zero locked stubs',
  ['overview', 'profile', 'appointments', 'history', 'visits', 'prescriptions', 'labs', 'follow_ups', 'attachments', 'messages', 'consents', 'account']
    .every((t) => shellTpl.includes(`'key' => '${t}'`)) &&
  !shellTpl.includes("'locked' => true"));
check('dashboard.css includes Phase 6 consent & patient message styles',
  ['.cms-consent-grid', '.cms-consent-row', '.cms-msg-item.is-mine'].every((c) => dashCss.includes(c)));
check('Standalone PHP unit test suite includes Section [8] Phase 6 coverage',
  unitTest.includes('[8] Phase 6 Patient Portal Security & Redaction') &&
  unitTest.includes('PatientPortalService::evaluate_patient_portal_access') &&
  unitTest.includes('PatientPortalService::sanitize_visit_for_patient'));

// 7. PHP delimiter balance across Phase 6 files
console.log('\n[7] PHP open/close delimiter balance');
const pureFiles = [pSvcPath, patSvcPath, dashSvcPath];
const tplFiles = [dashCtrlPath, portalTplPath, shellTplPath];
const unbalanced = [];
for (const f of pureFiles) {
  const s = read(f);
  const opens = (s.match(/<\?php/g) || []).length;
  const closes = (s.match(/\?>/g) || []).length;
  if (opens !== 1 || closes !== 0) {
    unbalanced.push(`${path.basename(f)} (opens=${opens}, closes=${closes})`);
  }
}
for (const f of tplFiles) {
  const s = read(f);
  const opens = (s.match(/<\?php/g) || []).length;
  const closes = (s.match(/\?>/g) || []).length;
  if (opens < closes) {
    unbalanced.push(`${path.basename(f)} (opens=${opens}, closes=${closes})`);
  }
}
check('All Phase 6 PHP files have balanced <?php / ?> delimiters', unbalanced.length === 0, unbalanced.join(', '));

console.log(`\nSummary: ${passed} passed, ${failed} failed.`);
process.exit(failed > 0 ? 1 : 0);
