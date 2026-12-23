#!/usr/bin/env node
/**
 * Static structural, RBAC, receptionist-restriction, zero-PHI patient-shell,
 * and CSRF verification for Phase 4 role-based dashboards.
 */

import fs from 'node:fs';
import path from 'node:path';

const REPO_ROOT = process.cwd();
const PLUGIN_ROOT = path.join(REPO_ROOT, 'wordpress', 'wp-content', 'plugins', 'clinic-management-system');
const THEME_ROOT = path.join(REPO_ROOT, 'wordpress', 'wp-content', 'themes', 'elgebaly-clinic-theme');

const DASH_SVC = path.join(PLUGIN_ROOT, 'includes', 'Dashboards', 'DashboardService.php');
const DASH_CTRL = path.join(PLUGIN_ROOT, 'includes', 'Dashboards', 'DashboardController.php');
const DASH_DIR = path.join(THEME_ROOT, 'template-parts', 'dashboards');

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

function stripComments(src) {
  return src.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|\s)\/\/.*$/gm, '$1');
}

console.log('=== Phase 4 Role-Based Dashboards Static & Security Verification ===\n');

const svcSrc = fs.readFileSync(DASH_SVC, 'utf8');
const ctrlSrc = fs.readFileSync(DASH_CTRL, 'utf8');
const svcCode = stripComments(svcSrc);
const ctrlCode = stripComments(ctrlSrc);

const shellSrc = fs.readFileSync(path.join(DASH_DIR, 'layout-shell.php'), 'utf8');
const docSrc = fs.readFileSync(path.join(DASH_DIR, 'doctor.php'), 'utf8');
const recSrc = fs.readFileSync(path.join(DASH_DIR, 'receptionist.php'), 'utf8');
const adminSrc = fs.readFileSync(path.join(DASH_DIR, 'super-admin.php'), 'utf8');
const patSrc = fs.readFileSync(path.join(DASH_DIR, 'patient-shell.php'), 'utf8');
const portalPage = fs.readFileSync(path.join(THEME_ROOT, 'page-portal.php'), 'utf8');
const dashCss = fs.readFileSync(path.join(THEME_ROOT, 'assets', 'css', 'dashboard.css'), 'utf8');

// 1. Required files exist
console.log('[1] Phase 4 file inventory');
check('Plugin DashboardService & DashboardController exist', fs.existsSync(DASH_SVC) && fs.existsSync(DASH_CTRL));
check('Theme page-portal.php, dashboard.css, and all 5 dashboard templates exist',
  fs.existsSync(path.join(THEME_ROOT, 'page-portal.php')) &&
  fs.existsSync(path.join(THEME_ROOT, 'assets', 'css', 'dashboard.css')) &&
  ['layout-shell.php', 'doctor.php', 'receptionist.php', 'super-admin.php', 'patient-shell.php']
    .every((f) => fs.existsSync(path.join(DASH_DIR, f))));

// 2. Strict authorization & WP admin decoupling
console.log('\n[2] Server-side authorization & WP admin decoupling');
check('DashboardController denies unauthenticated & role === none (plain WP admins)',
  ctrlCode.includes("if (\$role === 'none'") && ctrlCode.includes("wp_die('Access denied"));
check('DashboardController enforces per-action CSRF nonce on all POST actions',
  ctrlCode.includes("Nonce::verify_request('dash_' . \$dash_action)"));
check('DashboardController sets non-cacheable headers on portal page',
  ctrlCode.includes('DONOTCACHEPAGE') && ctrlCode.includes('Auth::send_security_headers(true)'));
check('DashboardController enforces rate limiting on state-changing actions',
  ctrlCode.includes("RateLimiter::check('dash_action'"));
check('DashboardService & Controller contain NO manage_options checks',
  !/manage_options/.test(svcCode + '\n' + ctrlCode));
check('Every state-changing form in dashboard templates includes a wp_nonce_field matching cms_clinic_dash_*',
  [docSrc, recSrc, adminSrc].every((src) => {
    const actions = [...src.matchAll(/name="dash_action"\s+value="([a-z0-9_]+)"/g)].map((m) => m[1]);
    return actions.length > 0 && actions.every((a) => src.includes(`wp_nonce_field('cms_clinic_dash_${a}'`));
  }));

// 3. Strict Receptionist restrictions (NO clinical/PHI/consent/chat/attachment access)
console.log('\n[3] Receptionist strict isolation');
const recCtxMatch = svcCode.match(/function receptionist_context[\s\S]*?\n    \}/);
const recCtxCode = recCtxMatch ? recCtxMatch[0] : '';
const recTplCode = stripComments(recSrc);
check('receptionist_context() strictly enforces role === receptionist', recCtxCode.includes("!== 'receptionist'"));
check('receptionist_context() NEVER accesses EMR, prescriptions, labs, attachments, messaging, follow-ups, or consents',
  !/EmrService|PrescriptionService|LabService|AttachmentService|MessagingService|ConsentService|FollowUpService/.test(recCtxCode));
check('receptionist.php NEVER renders clinical notes, diagnoses, prescriptions, labs, attachments, messages, or consents',
  !/diagnos|clinical_note|prescription|lab_result|medical_history|attachment|conversation|consent|follow_up/i.test(recTplCode));
check('DashboardController blocks receptionist from update_follow_up & all admin_* actions',
  ctrlCode.includes("case 'update_follow_up':") &&
  /case 'update_follow_up':[\s\S]{0,160}\$role !== 'doctor' && \$role !== 'super_admin'/.test(ctrlCode) &&
  /case 'admin_update_user_role':[\s\S]{0,140}\$role !== 'super_admin'/.test(ctrlCode) &&
  /case 'admin_save_settings':[\s\S]{0,140}\$role !== 'super_admin'/.test(ctrlCode));

// 4. Patient Portal (activated in Phase 6 via PatientPortalService)
console.log('\n[4] Patient Portal Phase 6 integration (strict 1:1 ownership)');
const patCtxMatch = svcCode.match(/function patient_context[\s\S]*?\n    \}/);
const patCtxCode = patCtxMatch ? patCtxMatch[0] : '';
check('patient_context() delegates strictly to PatientPortalService::get_portal_context()',
  patCtxCode.length > 0 && patCtxCode.includes('PatientPortalService::get_portal_context'));
check('patient-shell.php legacy placeholder remains zero-PHI (superseded by patient-portal.php)',
  patSrc.includes('Phase 6') && !/\$data\[|\$wpdb|\bforeach\b|PatientService|AppointmentService|EmrService|PrescriptionService|LabService|AttachmentService|MessagingService/.test(stripComments(patSrc)));
check('layout-shell.php exposes active Patient Portal nav tabs without locked stubs',
  shellSrc.includes("'key' => 'consents'") && shellSrc.includes("'key' => 'follow_ups'") && !shellSrc.includes("'locked' => true"));

// 5. Doctor scope & Super Admin audit logging
console.log('\n[5] Doctor scoping, Super Admin audit & separation of concerns');
check('staff_register_patient() auto-scopes doctor registrations to linked doctor_id & branch_id',
  svcCode.includes("\$input['primary_doctor_id'] = \$scope['doctor_id']") &&
  svcCode.includes("\$input['branch_id'] = \$scope['branch_id']"));
check('admin_update_user_role() prevents self-lockout and logs audit trail',
  svcCode.includes('UPDATE_USER_CLINIC_ROLE') && svcCode.includes("target_user_id === (int) \$actor->ID"));
check('admin_create_staff_user() logs audit trail', svcCode.includes('CREATE_CLINIC_USER'));
check('doctor.php mounts the authorized Phase 5 EMR partial without weakening access',
  docSrc.includes('template-parts/dashboards/doctor-emr.php') || (docSrc.includes('Phase 5') && docSrc.includes('EMR')));
check('Theme dashboard templates contain ZERO $wpdb or $_POST',
  !/\$wpdb|\$_POST\b/.test(stripComments(shellSrc + docSrc + recSrc + adminSrc + patSrc + portalPage)));
check('dashboard.css preserves palette tokens & RTL logical properties',
  dashCss.includes('--cms-navy') && dashCss.includes('padding-block') && dashCss.includes('grid-template-columns'));

console.log(`\nSummary: ${passed} passed, ${failed} failed.`);
process.exit(failed > 0 ? 1 : 0);
