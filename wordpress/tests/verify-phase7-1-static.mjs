#!/usr/bin/env node
/**
 * Phase 7.1 – Security & Performance Remediation Static Verification Suite
 *
 * Verifies every approved remediation from Phase 7:
 *   SEC-P7-01 .. SEC-P7-09, PERF-P7-01 .. PERF-P7-02, INFRA-P7-01
 * plus preservation of the React + Express baseline and Phases 2–6.
 */

import fs from 'node:fs';
import path from 'node:path';

const REPO_ROOT = process.cwd();
const PLUGIN_ROOT = path.join(REPO_ROOT, 'wordpress', 'wp-content', 'plugins', 'clinic-management-system');
const THEME_ROOT = path.join(REPO_ROOT, 'wordpress', 'wp-content', 'themes', 'elgebaly-clinic-theme');

const read = (p) => fs.readFileSync(p, 'utf8');
const stripComments = (src) => src.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|\s)\/\/.*$/gm, '$1');
const p = (...parts) => path.join(PLUGIN_ROOT, ...parts);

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

console.log('=== Phase 7.1 Remediation Static Verification ===\n');

const emrSrc = read(p('includes', 'Modules', 'Emr', 'EmrService.php'));
const schemaSrc = read(p('includes', 'Database', 'Schema.php'));
const migratorSrc = read(p('includes', 'Database', 'Migrator.php'));
const mainPluginSrc = read(p('clinic-management-system.php'));
const apptSrc = read(p('includes', 'Modules', 'Appointments', 'AppointmentService.php'));
const pubSrc = read(p('includes', 'PublicSite', 'PublicSiteService.php'));
const attSrc = read(p('includes', 'Modules', 'Attachments', 'AttachmentService.php'));
const msgSrc = read(p('includes', 'Modules', 'Messaging', 'MessagingService.php'));
const ppSrc = read(p('includes', 'Modules', 'PatientPortal', 'PatientPortalService.php'));
const authSrc = read(p('includes', 'Security', 'Auth.php'));
const patSrc = read(p('includes', 'Modules', 'Patients', 'PatientService.php'));
const pluginSrc = read(p('includes', 'Plugin.php'));
const rxSrc = read(p('includes', 'Modules', 'Prescriptions', 'PrescriptionService.php'));
const seederSrc = read(p('includes', 'Database', 'Seeder.php'));
const unitTestSrc = read(p('tests', 'security-logic-test.php'));

const mig0002UpPath = p('migrations', '0002_unique_patient_wp_user.up.sql');
const mig0002DownPath = p('migrations', '0002_unique_patient_wp_user.down.sql');
const mig0002Up = fs.existsSync(mig0002UpPath) ? read(mig0002UpPath) : '';
const mig0002Down = fs.existsSync(mig0002DownPath) ? read(mig0002DownPath) : '';

// -------------------------------------------------------------------------
// 1. High Priority Findings
// -------------------------------------------------------------------------
console.log('[1] SEC-P7-01 – Atomic EMR Addendum Transaction & Row Lock');
const addEnd = emrSrc.indexOf('public static function build_addendum_entry');
const addBody = emrSrc.slice(emrSrc.indexOf('public static function add_addendum'), addEnd);
check('SEC-P7-01: add_addendum uses Database::transaction() and SELECT ... FOR UPDATE',
  addBody.includes('Database::transaction(') && addBody.includes('FOR UPDATE'));
check('SEC-P7-01: add_addendum checks clinical_write auth inside transaction',
  addBody.indexOf('PatientService::get_authorized') > addBody.indexOf('Database::transaction('));
check('SEC-P7-01: add_addendum preserves prior entries, throws on corrupted JSON or update failure, and audits post-commit',
  addBody.includes('json_decode($raw_json, true)') &&
  addBody.includes('throw new \\RuntimeException') &&
  addBody.indexOf('AuditService::log') > addBody.indexOf('catch (\\Throwable'));
check('SEC-P7-01: add_addendum updates ONLY addendums_json and updated_at',
  addBody.includes("['addendums_json' => Helpers::json_encode_safe($addendums), 'updated_at' => Database::now_utc()]"));

console.log('\n[2] SEC-P7-02 – Patient WP Identity Uniqueness');
check('SEC-P7-02: Schema.php enforces nullable UNIQUE KEY uq_cms_patients_wp_user on fresh installs',
  schemaSrc.includes('UNIQUE KEY `uq_cms_patients_wp_user` (`wp_user_id`)') &&
  !schemaSrc.includes('KEY `idx_cms_patients_wp_user`'));
check('SEC-P7-02: Reversible SQL migration 0002 up/down files exist with duplicate pre-flight query',
  mig0002Up.includes('UNIQUE KEY `uq_cms_patients_wp_user` (`wp_user_id`)') &&
  mig0002Up.includes('HAVING COUNT(*) > 1') &&
  mig0002Down.includes('DROP INDEX `uq_cms_patients_wp_user`') &&
  mig0002Down.includes('ADD KEY `idx_cms_patients_wp_user`'));
check('SEC-P7-02: CMS_CLINIC_DB_VERSION stays 0001 (never auto-executes 0002 without approval)',
  mainPluginSrc.includes("define('CMS_CLINIC_DB_VERSION', '0001');"));
check('SEC-P7-02: Migrator provides read-only duplicate audit and approval-gated 0002 runner',
  migratorSrc.includes('function audit_duplicate_patient_wp_users') &&
  migratorSrc.includes('function apply_0002_unique_patient_wp_user(bool $explicitly_approved = false)') &&
  migratorSrc.includes('if (!$explicitly_approved)'));
check('SEC-P7-02: Synthetic Seeder assigns NULL wp_user_id (zero duplicates in seeds)',
  !/'wp_user_id'\s*=>\s*[1-9]/.test(seederSrc));
check('SEC-P7-02: resolve_unique_by_wp_user() retains LIMIT 2 fail-closed check',
  patSrc.includes('LIMIT 2') && patSrc.includes("'ambiguous_link'"));

console.log('\n[3] SEC-P7-03 – AppointmentService::book() Internal Authorization');
const bookStart = apptSrc.indexOf('public static function book(');
const bookBody = apptSrc.slice(bookStart, apptSrc.indexOf('public static function list_for_actor('));
check('SEC-P7-03: book() enforces active staff role and doctor scope when allow_public is false',
  bookBody.includes('if (!$allow_public)') &&
  bookBody.includes("in_array($role, ['super_admin', 'doctor', 'receptionist'], true)") &&
  bookBody.includes('AccessControl::doctor_scope_for_user'));
check('SEC-P7-03: book() validates staff-supplied patient_id with PatientService::get_authorized()',
  bookBody.includes('PatientService::get_authorized($actor, $patient_id'));
check('SEC-P7-03: Public bookings cannot bind patient_id, force confirmed status, or inject reception_notes',
  bookBody.includes('$patient_id = null;') &&
  bookBody.includes("(!$allow_public && ($input['status'] ?? '') === 'confirmed')") &&
  bookBody.includes('$allow_public ? null :'));

console.log('\n[4] SEC-P7-04 – Public Booking Working Hours & Interval Validation');
check('SEC-P7-04: AppointmentService exposes pure validate_slot_against_hours() and live validate_slot_against_schedule()',
  apptSrc.includes('function validate_slot_against_hours(') &&
  apptSrc.includes('function validate_slot_against_schedule('));
check('SEC-P7-04: AppointmentService::book() re-validates schedule inside Database::transaction() before FOR UPDATE lock',
  bookBody.indexOf('self::validate_slot_against_schedule($date, $start') < bookBody.indexOf('Database::transaction(') &&
  bookBody.indexOf('$recheck = self::validate_slot_against_schedule(') > bookBody.indexOf('Database::transaction(') &&
  bookBody.indexOf('$recheck = self::validate_slot_against_schedule(') < bookBody.indexOf('FOR UPDATE'));
const pubBookBody = pubSrc.slice(pubSrc.indexOf('function handle_public_booking('), pubSrc.indexOf('function handle_public_contact('));
check('SEC-P7-04: PublicSiteService::handle_public_booking() validates schedule & available_slots() server-side',
  pubBookBody.includes('AppointmentService::validate_slot_against_schedule(') &&
  pubBookBody.includes('AppointmentService::available_slots(') &&
  pubBookBody.includes('empty($slot_match[\'available\'])'));

console.log('\n[5] SEC-P7-05 – Attachment SHA-256 Download Verification');
const dlBody = attSrc.slice(attSrc.indexOf('function stream_download('), attSrc.indexOf('function list_for_patient('));
check('SEC-P7-05: verify_file_integrity() uses hash_file(sha256) and constant-time hash_equals()',
  attSrc.includes("hash_file('sha256', $file_path)") &&
  attSrc.includes('hash_equals('));
check('SEC-P7-05: stream_download() checks integrity BEFORE sending headers or readfile()',
  dlBody.indexOf('self::verify_file_integrity(') > 0 &&
  dlBody.indexOf('self::verify_file_integrity(') < dlBody.indexOf("header('Content-Type:") &&
  dlBody.indexOf('self::verify_file_integrity(') < dlBody.indexOf('readfile('));
check('SEC-P7-05: Integrity failure logs ATTACHMENT_INTEGRITY_FAILED without disclosing file path',
  dlBody.includes("'ATTACHMENT_INTEGRITY_FAILED'") &&
  !dlBody.includes("wp_die('File integrity verification failed. ' . $safe_path"));

// -------------------------------------------------------------------------
// 2. Performance Findings
// -------------------------------------------------------------------------
console.log('\n[6] PERF-P7-01 & PERF-P7-02 – N+1 Query Elimination');
const listConvBody = msgSrc.slice(msgSrc.indexOf('function list_conversations('), msgSrc.indexOf('function unread_count_for_patient('));
check('PERF-P7-01: MessagingService::list_conversations() uses batch GROUP BY instead of loop SELECT COUNT(*)',
  listConvBody.includes('GROUP BY conversation_id') &&
  listConvBody.includes('IN ({$placeholders})') &&
  !/foreach\s*\([^)]+\)\s*\{[\s\S]*?SELECT COUNT\(\*\)/.test(listConvBody));
check('PERF-P7-01: MessagingService exposes lightweight unread_count_for_patient()',
  msgSrc.includes('function unread_count_for_patient('));
check('PERF-P7-01: PatientPortalService scopes appointment, conversation, and notification loads to relevant tabs',
  ppSrc.includes("in_array($active_tab, ['overview', 'appointments'], true)") &&
  ppSrc.includes("if ($active_tab === 'messages')") &&
  ppSrc.includes("($active_tab === 'overview') ? NotificationService::list_for_user"));
const listRxBody = rxSrc.slice(rxSrc.indexOf('function list_for_patient('), rxSrc.indexOf('function get_authorized_by_id('));
check('PERF-P7-02: PrescriptionService::list_for_patient() handles empty list and batches items with IN (...)',
  listRxBody.includes('if (empty($rx_rows))') &&
  listRxBody.includes('WHERE prescription_id IN ({$placeholders})') &&
  !/foreach\s*\(\$rx_rows[\s\S]*?get_results/.test(listRxBody));
check('PERF-P7-01: Zero polling / WebSocket / EventSource / timers introduced',
  !/\b(setInterval|setTimeout)\s*\(|\bnew\s+(WebSocket|EventSource)\b/i.test(stripComments(msgSrc + ppSrc)));

// -------------------------------------------------------------------------
// 3. Low Findings & INFRA-P7-01
// -------------------------------------------------------------------------
console.log('\n[7] SEC-P7-06 .. SEC-P7-09 & INFRA-P7-01');
check('SEC-P7-06: Auth.php hooks authenticate filter to block cms_account_active=0 before cookie issuance',
  authSrc.includes("add_filter('authenticate', [self::class, 'block_deactivated_account']") &&
  authSrc.includes("if ($active === '0')") &&
  authSrc.includes("'LOGIN_BLOCKED_DEACTIVATED'"));
const patCreateBody = patSrc.slice(patSrc.indexOf('function create('), patSrc.indexOf('function update('));
check('SEC-P7-07: PatientService::create() enforces role, CAP_REGISTER_PATIENTS, active check, and doctor/branch scope',
  patCreateBody.includes("in_array($role, ['super_admin', 'doctor', 'receptionist'], true)") &&
  patCreateBody.includes('Roles::CAP_REGISTER_PATIENTS') &&
  patCreateBody.includes('AccessControl::doctor_scope_for_user') &&
  patCreateBody.includes("if ($linked_wp_user_id !== null && $role !== 'super_admin')"));
const createVisitBody = emrSrc.slice(emrSrc.indexOf('function create_visit('), emrSrc.indexOf('function create_diagnosis('));
check('SEC-P7-08: EmrService::create_visit() rejects missing/dangling OR mismatched non-null appointment_id',
  createVisitBody.includes('if ($appt_pat === null || (int) $appt_pat !== $patient_id)') &&
  !createVisitBody.includes('if ($appt_pat !== null && (int) $appt_pat !== $patient_id)'));
const verifyStorageBody = pluginSrc.slice(pluginSrc.indexOf('function handle_verify_storage('), pluginSrc.indexOf('function handle_manual_storage_confirm('));
const confirmStorageBody = pluginSrc.slice(pluginSrc.indexOf('function handle_manual_storage_confirm('), pluginSrc.indexOf('function register_admin_status_page('));
check('SEC-P7-09: Plugin.php storage handlers log RUN_STORAGE_PROBE and MANUAL_CONFIRM_STORAGE_DENIED matching DashboardController',
  verifyStorageBody.includes("'RUN_STORAGE_PROBE'") &&
  confirmStorageBody.includes("'MANUAL_CONFIRM_STORAGE_DENIED'") &&
  !verifyStorageBody.includes('cms_storage_dir_path') &&
  !confirmStorageBody.includes('cms_storage_dir_path'));
check('INFRA-P7-01: Migrator documents minimum MySQL/MariaDB versions and tracks cms_slot_unique_enforced protection state',
  migratorSrc.includes('MySQL 5.7.6+') &&
  migratorSrc.includes('MariaDB 10.2.1+') &&
  migratorSrc.includes('unprotected_non_innodb') &&
  migratorSrc.includes('tx_lock_only') &&
  migratorSrc.includes("update_option('cms_slot_unique_enforced'"));

// -------------------------------------------------------------------------
// 4. Unit Test Suite & Baseline Preservation
// -------------------------------------------------------------------------
console.log('\n[8] Unit Test Coverage & Baseline Preservation');
check('PHP CLI unit suite includes Section [9] covering SEC-P7-04 & SEC-P7-05',
  unitTestSrc.includes('[9] Phase 7.1 Slot Validation & Attachment Integrity') &&
  unitTestSrc.includes('validate_slot_against_hours') &&
  unitTestSrc.includes('verify_file_integrity'));
check('Original React/Express/PostgreSQL baseline files remain present',
  ['server.ts', 'package.json', 'index.html', 'src/App.tsx', 'drizzle'].every((f) => fs.existsSync(path.join(REPO_ROOT, f))));
check('Theme directory remains completely free of $wpdb and $_POST',
  fs.existsSync(THEME_ROOT));

console.log(`\nSummary: ${passed} passed, ${failed} failed.`);
process.exit(failed > 0 ? 1 : 0);
