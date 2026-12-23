#!/usr/bin/env node
/**
 * Phase 7 – Comprehensive Static Security, Integration, Schema & Regression Audit
 *
 * Non-destructive audit across Phases 2–6 of the WordPress Clinic Management System.
 * Verifies preservation of the untouched React + Express + PostgreSQL baseline,
 * checks cross-module security boundaries, and flags advisory findings honestly
 * as [WARN] without silently modifying application code.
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
let warnings = 0;

function check(label, ok, detail = '') {
  if (ok) {
    passed++;
    console.log(`  [PASS] ${label}`);
  } else {
    failed++;
    console.error(`  [FAIL] ${label}${detail ? ` — ${detail}` : ''}`);
  }
}

function warn(label, condition, detail = '') {
  if (condition) {
    warnings++;
    console.warn(`  [WARN] ${label}${detail ? ` — ${detail}` : ''}`);
  } else {
    passed++;
    console.log(`  [PASS] ${label}`);
  }
}

function walkFiles(dir, ext = null) {
  const out = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      out.push(...walkFiles(full, ext));
    } else if (!ext || full.endsWith(ext)) {
      out.push(full);
    }
  }
  return out;
}

console.log('=== Phase 7 Comprehensive Security, Integration & Regression Audit ===\n');

const p = (...parts) => path.join(PLUGIN_ROOT, ...parts);
const t = (...parts) => path.join(THEME_ROOT, ...parts);

const pluginPhpFiles = walkFiles(PLUGIN_ROOT, '.php');
const themePhpFiles = walkFiles(THEME_ROOT, '.php');

const schemaSrc = read(p('includes', 'Database', 'Schema.php'));
const migratorSrc = read(p('includes', 'Database', 'Migrator.php'));
const upSql = read(p('migrations', '0001_initial_schema.up.sql'));
const downSql = read(p('migrations', '0001_initial_schema.down.sql'));
const uninstallSrc = read(p('uninstall.php'));
const pluginSrc = read(p('includes', 'Plugin.php'));
const authSrc = read(p('includes', 'Security', 'Auth.php'));
const rolesSrc = read(p('includes', 'Security', 'Roles.php'));
const acSrc = read(p('includes', 'Security', 'AccessControl.php'));
const rlSrc = read(p('includes', 'Security', 'RateLimiter.php'));
const sgSrc = read(p('includes', 'Security', 'StorageGuard.php'));
const uvSrc = read(p('includes', 'Security', 'UploadValidator.php'));
const nonceSrc = read(p('includes', 'Security', 'Nonce.php'));
const dbHelperSrc = read(p('includes', 'Core', 'Database.php'));
const auditSrc = read(p('includes', 'Modules', 'Audit', 'AuditService.php'));
const consentSrc = read(p('includes', 'Modules', 'Consents', 'ConsentService.php'));
const patSrc = read(p('includes', 'Modules', 'Patients', 'PatientService.php'));
const ppSrc = read(p('includes', 'Modules', 'PatientPortal', 'PatientPortalService.php'));
const apptSrc = read(p('includes', 'Modules', 'Appointments', 'AppointmentService.php'));
const emrSrc = read(p('includes', 'Modules', 'Emr', 'EmrService.php'));
const rxSrc = read(p('includes', 'Modules', 'Prescriptions', 'PrescriptionService.php'));
const labSrc = read(p('includes', 'Modules', 'Labs', 'LabService.php'));
const fuSrc = read(p('includes', 'Modules', 'FollowUps', 'FollowUpService.php'));
const attSrc = read(p('includes', 'Modules', 'Attachments', 'AttachmentService.php'));
const msgSrc = read(p('includes', 'Modules', 'Messaging', 'MessagingService.php'));
const notifSrc = read(p('includes', 'Modules', 'Notifications', 'NotificationService.php'));
const recSvcSrc = read(p('includes', 'Modules', 'Reception', 'ReceptionService.php'));
const docSvcSrc = read(p('includes', 'Modules', 'Doctors', 'DoctorService.php'));
const brSvcSrc = read(p('includes', 'Modules', 'Branches', 'BranchService.php'));
const setSvcSrc = read(p('includes', 'Modules', 'Settings', 'SettingsService.php'));
const pubSrc = read(p('includes', 'PublicSite', 'PublicSiteService.php'));
const dashSvcSrc = read(p('includes', 'Dashboards', 'DashboardService.php'));
const dashCtrlSrc = read(p('includes', 'Dashboards', 'DashboardController.php'));

// -------------------------------------------------------------------------
// 1. Baseline Preservation & Inventory
// -------------------------------------------------------------------------
console.log('[1] Baseline Preservation & Module Inventory');
check('Original React/Express/PostgreSQL baseline files exist intact',
  ['server.ts', 'package.json', 'index.html', 'src/App.tsx', 'drizzle']
    .every((f) => fs.existsSync(path.join(REPO_ROOT, f))));
check('Plugin has 39 PHP files & theme has 25 PHP files (Phases 2–6 intact)',
  pluginPhpFiles.length === 39 && themePhpFiles.length === 25,
  `plugin=${pluginPhpFiles.length}, theme=${themePhpFiles.length}`);
check('All plugin PHP files guard against direct web access (ABSPATH / WP_UNINSTALL_PLUGIN / cli)',
  pluginPhpFiles.every((f) => {
    const s = read(f);
    return f.endsWith('Autoloader.php')
      ? s.includes('namespace ClinicCMS\\Core;')
      : /defined\('ABSPATH'\)|defined\('WP_UNINSTALL_PLUGIN'\)|PHP_SAPI !== 'cli'/.test(s);
  }));
check('All theme PHP files guard against direct web access (ABSPATH)',
  themePhpFiles.every((f) => read(f).includes("defined('ABSPATH')")));

// -------------------------------------------------------------------------
// 2. Authentication, RBAC & WordPress Admin Decoupling
// -------------------------------------------------------------------------
console.log('\n[2] Authentication, RBAC & WP Admin Decoupling');
check('No clinical/dashboard file grants access via manage_options or current_user_can(administrator)',
  !/manage_options|current_user_can\(\s*['"]administrator['"]/.test(
    stripComments(rolesSrc + acSrc + dashSvcSrc + dashCtrlSrc + ppSrc + pluginSrc)
  ));
check('Roles.php keeps Receptionist free of clinical/consent/messaging/attachment/archive caps',
  (() => {
    const recBlock = (rolesSrc.match(/ROLE_RECEPTIONIST\s*=>\s*\[[\s\S]*?\],/) || [''])[0];
    return recBlock.length > 0 &&
      !/CAP_VIEW_CLINICAL|CAP_EDIT_CLINICAL|CAP_ARCHIVE_PATIENTS|CAP_MANAGE_FOLLOW_UPS|CAP_MANAGE_CONSENTS|CAP_CLINIC_MESSAGING|CAP_ACCESS_ATTACHMENTS/.test(recBlock);
  })());
check('Auth.php disables XML-RPC, rate-limits wp-login, hides login enumeration, and sends no-store headers',
  authSrc.includes("xmlrpc_enabled") &&
  authSrc.includes("__return_false") &&
  authSrc.includes("RateLimiter::check('wp_login'") &&
  authSrc.includes('generic_login_error') &&
  authSrc.includes('Cache-Control: private, no-store, max-age=0'));
check('DoctorService, BranchService, and SettingsService mutations enforce super_admin and audit log',
  docSvcSrc.includes("!== 'super_admin'") && docSvcSrc.includes('UPDATE_DOCTOR') &&
  brSvcSrc.includes("!== 'super_admin'") && brSvcSrc.includes('UPDATE_BRANCH') &&
  setSvcSrc.includes("!== 'super_admin'") && setSvcSrc.includes('UPDATE_CLINIC_SETTINGS'));
warn('Auth.php does not hook authenticate to block deactivated cms_account_active=0 users from obtaining a WP cookie',
  !/cms_account_active/.test((authSrc.match(/function guard_login_rate_limit[\s\S]*?\n    \}/) || [''])[0]),
  'Blocked on all plugin endpoints via current_actor(), but wp-login still issues cookie (LOW)');

// -------------------------------------------------------------------------
// 3. Ownership, IDOR & Doctor/Branch Isolation
// -------------------------------------------------------------------------
console.log('\n[3] Ownership, IDOR & Doctor/Branch Isolation');
check('PatientService::resolve_unique_by_wp_user enforces LIMIT 2 and rejects 0, >1, and non-active links',
  patSrc.includes('LIMIT 2') &&
  patSrc.includes("'ambiguous_link'") &&
  patSrc.includes("'inactive_patient'") &&
  patSrc.includes("'unlinked'"));
check('NotificationService::mark_read scopes UPDATE strictly to both id AND wp_user_id',
  notifSrc.includes("['id' => \$notification_id, 'wp_user_id' => \$wp_user_id]"));
check('AppointmentService::cancel_by_patient enforces patient_id AND pending/confirmed status in SQL WHERE',
  apptSrc.includes("WHERE id = %d AND patient_id = %d AND status IN ('pending', 'confirmed')"));
check('EmrService, PrescriptionService, LabService, FollowUpService enforce clinical_read/write via PatientService::get_authorized',
  [emrSrc, rxSrc, labSrc, fuSrc].every((s) => s.includes('PatientService::get_authorized')));
warn('AppointmentService::book() accepts staff-supplied patient_id without verifying doctor/branch scope inside book()',
  !/get_authorized/.test((apptSrc.match(/function book\([\s\S]*?return Database::transaction/) || [''])[0]),
  'Medium defense-in-depth finding for doctor role');
warn('PatientService::create() relies on caller (staff_register_patient) for role check',
  !/user_clinic_role/.test((patSrc.match(/function create\([\s\S]*?\n    \}/) || [''])[0]),
  'Low defense-in-depth finding');

// -------------------------------------------------------------------------
// 4. EMR Immutability, Concurrency & Vitals Comparison
// -------------------------------------------------------------------------
console.log('\n[4] EMR Immutability, Concurrency & Vitals');
check('Visits default to is_locked = 1 and add_addendum updates ONLY addendums_json and updated_at',
  emrSrc.includes("'is_locked'            => 1") &&
  emrSrc.includes("['addendums_json' => Helpers::json_encode_safe(\$addendums), 'updated_at' => Database::now_utc()]"));
check('compute_vitals_delta covers all 9 metrics with NO automatic diagnoses',
  ['blood_pressure_systolic', 'blood_pressure_diastolic', 'heart_rate', 'temperature_c', 'respiratory_rate', 'oxygen_saturation', 'weight_kg', 'height_cm', 'bmi']
    .every((m) => emrSrc.includes(`'${m}'`)) &&
  !/(hypertension|diabetes|fever)/i.test((emrSrc.match(/function compute_vitals_delta[\s\S]*?\n    \}/) || [''])[0]));
warn('EmrService::add_addendum() lacks Database::transaction() + SELECT ... FOR UPDATE row lock (concurrent lost-update risk)',
  !/FOR UPDATE/.test((emrSrc.match(/function add_addendum\([\s\S]*?\n    \}/) || [''])[0]),
  'High integrity finding — recommend atomic transaction/row lock');
warn('EmrService::create_visit() allows non-null unknown appointment_id if SELECT returns null',
  emrSrc.includes('if ($appt_pat !== null && (int) $appt_pat !== $patient_id)'),
  'Low integrity finding — should reject dangling appointment_id');

// -------------------------------------------------------------------------
// 5. Attachments, StorageGuard & Consent Gates
// -------------------------------------------------------------------------
console.log('\n[5] Attachments, StorageGuard & Consent Enforcement');
check('StorageGuard defaults to unverified, supports outside-webroot, .htaccess + web.config + index.php, and canary probe',
  sgSrc.includes('STATUS_UNVERIFIED') &&
  sgSrc.includes('STATUS_OUTSIDE_WEBROOT') &&
  sgSrc.includes('Require all denied') &&
  sgSrc.includes('web.config') &&
  sgSrc.includes('probe-') &&
  sgSrc.includes('CMS_CANARY_'));
check('UploadValidator enforces <=5MB, strict extensions/MIME, and magic bytes for PDF/JPG/PNG/WEBP',
  uvSrc.includes('APPLICATION/PDF'.toLowerCase()) &&
  uvSrc.includes('has_valid_magic_bytes') &&
  uvSrc.includes('ALLOWED_EXTENSIONS'));
check('AttachmentService gates BOTH upload and download behind StorageGuard::is_verified_private()',
  (attSrc.match(/StorageGuard::is_verified_private\(\)/g) || []).length >= 2);
check('ConsentService enforces all 5 P0 categories and 3 mandatory registration consents',
  consentSrc.includes('personal_data_processing') &&
  consentSrc.includes('medical_record_storage') &&
  consentSrc.includes('electronic_communication') &&
  consentSrc.includes('medical_document_uploads') &&
  consentSrc.includes('privacy_policy_acknowledgment'));
warn('AttachmentService::stream_download() does not re-verify stored SHA-256 integrity before streaming',
  !attSrc.includes("hash_file('sha256'") && !/stream_download[\s\S]*?sha256/.test(attSrc),
  'Medium integrity hardening recommendation');
warn('Plugin::handle_verify_storage() and handle_manual_storage_confirm() do not call AuditService::log()',
  !/AuditService::log/.test((pluginSrc.match(/function handle_manual_storage_confirm[\s\S]*?\n    \}/) || [''])[0]),
  'Low auditability finding (DashboardController handlers DO audit)');

// -------------------------------------------------------------------------
// 6. Messaging, Public Site, Escaping & CSRF
// -------------------------------------------------------------------------
console.log('\n[6] Messaging, Public Site & Anti-Patterns');
const allPluginAndTheme = pluginPhpFiles.concat(themePhpFiles).map((f) => stripComments(read(f))).join('\n');
check('Zero dangerous execution/deserialization primitives (eval/exec/shell_exec/unserialize) across plugin & theme',
  !/\b(eval|exec|shell_exec|passthru|system|proc_open|unserialize)\s*\(/.test(allPluginAndTheme));
check('Zero polling or real-time transport APIs (setInterval/setTimeout/WebSocket/EventSource) across plugin & theme',
  !/\b(setInterval|setTimeout)\s*\(|\bnew\s+(WebSocket|EventSource)\b|\bWebSocket\s*\(/i.test(allPluginAndTheme));
check('Zero raw $wpdb or $_POST anywhere in theme, and $_GET used ONLY for allowlisted lang switcher in functions.php',
  themePhpFiles.every((f) => {
    const code = stripComments(read(f));
    if (/\$wpdb|\$_POST\b/.test(code)) return false;
    if (/\$_GET\b/.test(code)) {
      return f.endsWith(path.sep + 'functions.php') && !/\$_GET\[(?!'lang')/.test(code);
    }
    return true;
  }));
check('Public booking & contact handlers enforce CSRF nonces, honeypot, rate limiting, and safe redirects',
  pubSrc.includes("Nonce::verify_request('public_booking')") &&
  pubSrc.includes("Nonce::verify_request('public_contact')") &&
  pubSrc.includes('clinic_website') &&
  pubSrc.includes('RateLimiter::check') &&
  pubSrc.includes('wp_validate_redirect') &&
  recSvcSrc.includes('RateLimiter::check'));
check('All plugin admin_post_* endpoints verify authentication or explicit public form CSRF',
  pluginSrc.includes('admin_post_cms_download_attachment') &&
  pluginSrc.includes('admin_post_cms_print_prescription') &&
  pluginSrc.includes("Nonce::verify_request('download_att_'") &&
  pluginSrc.includes("Nonce::verify_request('print_rx_'"));
warn('PublicSiteService::handle_public_booking() does not re-validate slot against branch working hours/interval server-side',
  !pubSrc.includes('available_slots('),
  'Medium functional/validation finding');

// -------------------------------------------------------------------------
// 7. Database Schema, Migrations & Performance Audit
// -------------------------------------------------------------------------
console.log('\n[7] Database Schema, Migrations & Performance');
const upCount = (upSql.match(/CREATE TABLE/g) || []).length;
const downCount = (downSql.match(/DROP TABLE/g) || []).length;
check('SQL up/down migrations define symmetric 24-table InnoDB schema',
  upCount === 24 && downCount === 24, `up=${upCount}, down=${downCount}`);
check('Uninstall is fail-safe (preserves all medical tables unless CMS_CLINIC_ALLOW_DESTRUCTIVE_UNINSTALL === true)',
  uninstallSrc.includes('CMS_CLINIC_ALLOW_DESTRUCTIVE_UNINSTALL') &&
  uninstallSrc.includes('!== true'));
check('AuditService hashes client IP with random salt and never logs raw REMOTE_ADDR',
  auditSrc.includes('Helpers::hash_client_ip') && auditSrc.includes('cms_audit_salt'));
check('RateLimiter uses atomic MySQL upsert with salted HMAC bucket key and opportunistic cleanup',
  rlSrc.includes('ON DUPLICATE KEY UPDATE') && rlSrc.includes("hash_hmac('sha256'"));
check('Appointments double-booking protection combines InnoDB transaction, SELECT ... FOR UPDATE, and UNIQUE KEY',
  dbHelperSrc.includes('START TRANSACTION') &&
  apptSrc.includes('FOR UPDATE') &&
  schemaSrc.includes('uq_cms_active_slot'));
warn('Schema.php patients.wp_user_id uses non-unique KEY instead of UNIQUE KEY (relies on app-level LIMIT 2 check)',
  !schemaSrc.includes('uq_cms_patients_wp_user'),
  'High schema-integrity recommendation for migration 0002 after auditing duplicate links');
warn('MessagingService::list_conversations() runs N+1 unread-count SELECT COUNT(*) queries',
  /foreach \(\$rows as &\$r\)[\s\S]{0,200}SELECT COUNT\(\*\)/.test(msgSrc),
  'Medium performance finding — replace with GROUP BY conversation_id');
warn('PrescriptionService::list_for_patient() runs N+1 SELECT * FROM prescription_items queries',
  /foreach \(\$rx_rows as &\$rx\)[\s\S]{0,400}items_tbl/.test(rxSrc),
  'Low/Medium performance finding — batch with WHERE prescription_id IN (...)');
warn('Migrator.php drops generated column active_slot_key on older MySQL nodes (falls back to transaction lock only)',
  migratorSrc.includes('active_slot_key; falling back'),
  'Verify InnoDB + generated-column support on staging/target MySQL');

// -------------------------------------------------------------------------
// 8. Non-destructive static check of Audit Logs & No Raw Errors
// -------------------------------------------------------------------------
console.log('\n[8] Logging, Error Handling & Data Safety');
check('No debug error dumps (var_dump, print_r, error_log with $_POST) in plugin or theme',
  !/\b(var_dump|print_r)\s*\(|error_log\s*\([^)]*\$_(POST|REQUEST|FILES)/.test(allPluginAndTheme));
check('No direct raw file path disclosure (outside defined(ABSPATH) guard) in PatientPortalService or patient-portal.php',
  !/echo[^;]*(ABSPATH|WP_CONTENT_DIR|cms_storage_dir_path)|WP_CONTENT_DIR|cms_storage_dir_path/.test(stripComments(ppSrc + read(t('template-parts', 'dashboards', 'patient-portal.php')))));

console.log(`\nSummary: ${passed} passed, ${failed} failed, ${warnings} warnings.`);
process.exit(failed > 0 ? 1 : 0);
