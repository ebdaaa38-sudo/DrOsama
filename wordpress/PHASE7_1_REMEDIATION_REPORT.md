# Phase 7.1 – Security & Performance Remediation Report

**System:** Dr. Osama El-Gebaly Clinic Management System (WordPress Migration)  
**Scope:** Remediation of all approved Phase 7 findings (2 High, 4 Medium, 5 Low, and 1 MySQL compatibility advisory investigation).  
**Boundary:** No Phase 8 work, no packaging, no deployment, no destructive migrations executed, and no modification to the original React + Express + PostgreSQL application.

---

## 1. Summary Table of Findings & Status

| Finding ID | Severity | Original Issue | Files Modified / Added | Status |
| --- | --- | --- | --- | --- |
| **SEC-P7-01** | High | Concurrent EMR addendum lost-update race (`read-append-update` without row lock) | `includes/Modules/Emr/EmrService.php` | **FIXED AND STATICALLY VERIFIED** *(concurrency runtime test BLOCKED)* |
| **SEC-P7-02** | High | Non-unique `patients.wp_user_id` DB index | `includes/Database/Schema.php`, `includes/Database/Migrator.php`, `migrations/0002_unique_patient_wp_user.up.sql`, `migrations/0002_unique_patient_wp_user.down.sql` | **FIXED AND STATICALLY VERIFIED** *(live DB duplicate audit & execution awaiting approval / MySQL runtime)* |
| **SEC-P7-03** | Medium | `AppointmentService::book()` relied on callers for staff/patient scope authorization | `includes/Modules/Appointments/AppointmentService.php` | **FIXED AND STATICALLY VERIFIED** *(WP runtime test BLOCKED)* |
| **SEC-P7-04** | Medium | Public booking did not re-validate working hours, closed days, intervals, or doctor/branch assignment | `includes/Modules/Appointments/AppointmentService.php`, `includes/PublicSite/PublicSiteService.php`, `tests/security-logic-test.php` | **FIXED AND STATICALLY VERIFIED** *(PHP CLI & live POST tests BLOCKED)* |
| **SEC-P7-05** | Medium | `AttachmentService::stream_download()` did not re-verify stored SHA-256 before streaming bytes | `includes/Modules/Attachments/AttachmentService.php`, `tests/security-logic-test.php` | **FIXED AND STATICALLY VERIFIED** *(PHP CLI & live download tests BLOCKED)* |
| **PERF-P7-01** | Medium | N+1 unread-count queries in `MessagingService::list_conversations()` and eager unrelated tab loads in `PatientPortalService` | `includes/Modules/Messaging/MessagingService.php`, `includes/Modules/PatientPortal/PatientPortalService.php` | **FIXED AND STATICALLY VERIFIED** *(MySQL query-count runtime test BLOCKED)* |
| **SEC-P7-06** | Low | Deactivated accounts (`cms_account_active = '0'`) could still obtain a `wp-login.php` session cookie | `includes/Security/Auth.php` | **FIXED AND STATICALLY VERIFIED** *(WP login runtime test BLOCKED)* |
| **SEC-P7-07** | Low | `PatientService::create()` relied on callers for role/capability checks | `includes/Modules/Patients/PatientService.php` | **FIXED AND STATICALLY VERIFIED** *(WP runtime test BLOCKED)* |
| **SEC-P7-08** | Low | `EmrService::create_visit()` allowed non-existent dangling `appointment_id` | `includes/Modules/Emr/EmrService.php` | **FIXED AND STATICALLY VERIFIED** *(MySQL runtime test BLOCKED)* |
| **SEC-P7-09** | Low | WP-Admin storage handlers in `Plugin.php` omitted `AuditService::log()` | `includes/Plugin.php` | **FIXED AND STATICALLY VERIFIED** *(WP admin runtime test BLOCKED)* |
| **PERF-P7-02** | Low/Medium | N+1 `prescription_items` query loop in `PrescriptionService::list_for_patient()` | `includes/Modules/Prescriptions/PrescriptionService.php` | **FIXED AND STATICALLY VERIFIED** *(MySQL query-count runtime test BLOCKED)* |
| **INFRA-P7-01** | Advisory | Generated-column `active_slot_key` fallback could silently degrade locking on non-InnoDB engines | `includes/Database/Migrator.php` | **FIXED AND STATICALLY VERIFIED** *(target MySQL/MariaDB runtime verification BLOCKED)* |

---

## 2. Exact Remediations Applied

### SEC-P7-01 – Concurrent EMR Addendum Lost-Update Race
- **File:** `includes/Modules/Emr/EmrService.php` (`add_addendum()`)
- **Remediation:** Wrapped the read-append-write cycle inside `Database::transaction()` with row lock `SELECT id, patient_id, doctor_id, addendums_json FROM {visits} WHERE id = %d LIMIT 1 FOR UPDATE`. Validates `PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_WRITE)` inside the transaction. Parses existing `addendums_json` safely and throws `\RuntimeException` on corrupt JSON or failed `$wpdb->update()` so the transaction rolls back cleanly. Retains `id`, `note`, `reason`, `doctorId`, `authorUserId`, `authorName`, and UTC ISO-8601 `createdAt`. Strictly updates only `addendums_json` and `updated_at`. Logs `ADD_VISIT_ADDENDUM` strictly after successful commit.

### SEC-P7-02 – Patient WordPress Identity Uniqueness
- **Files:** `includes/Database/Schema.php`, `includes/Database/Migrator.php`, `migrations/0002_unique_patient_wp_user.up.sql`, `migrations/0002_unique_patient_wp_user.down.sql`
- **Repository Audit:** Inspected `includes/Database/Seeder.php` — all 3 synthetic demo patients use `'wp_user_id' => null` (zero duplicate non-NULL links in seeds/code). No live MySQL database is available in this container to query existing production/staging rows.
- **Remediation:**
  - Updated fresh-install `Schema.php` line 116 to `UNIQUE KEY uq_cms_patients_wp_user (wp_user_id)` (MySQL/InnoDB permits multiple `NULL` values).
  - Created reversible migration files `0002_unique_patient_wp_user.up.sql` (includes read-only pre-flight duplicate audit query) and `0002_unique_patient_wp_user.down.sql`.
  - Added read-only `Migrator::audit_duplicate_patient_wp_users()` and approval-gated `Migrator::apply_0002_unique_patient_wp_user(bool $explicitly_approved = false)` (refuses to run unless explicitly approved AND zero duplicate non-NULL links exist).
  - Kept `CMS_CLINIC_DB_VERSION` at `'0001'` so `Plugin::boot()` **never** auto-executes migration `0002` against any existing database without explicit approval.
  - Preserved `PatientService::resolve_unique_by_wp_user()` `LIMIT 2` fail-closed check.

### SEC-P7-03 – AppointmentService Caller-Dependent Authorization
- **File:** `includes/Modules/Appointments/AppointmentService.php` (`book()`)
- **Remediation:** When `$allow_public === false`, `book()` internally verifies authenticated user, active status (`cms_account_active !== '0'`), explicit staff role (`super_admin`, `doctor`, `receptionist`), linked doctor scope (`AccessControl::doctor_scope_for_user()`), doctor/branch scope match for doctors, and `PatientService::get_authorized($actor, $patient_id, INTENT_BASIC_DEMOGRAPHICS)` whenever `patient_id` is supplied. When `$allow_public === true`, forces `patient_id = null`, `status = 'pending'`, `is_waiting_list` controlled by slot conflict check only, and strips `reception_notes`.

### SEC-P7-04 – Public Booking Working-Hours & Interval Validation
- **Files:** `includes/Modules/Appointments/AppointmentService.php`, `includes/PublicSite/PublicSiteService.php`
- **Remediation:**
  - Added pure unit-testable `AppointmentService::validate_slot_against_hours()` and live `AppointmentService::validate_slot_against_schedule()` verifying valid date, non-past date (for public booking), valid `HH:MM`, active doctor, active branch, doctor-to-branch assignment, open weekday, working-hours bounds, and exact interval alignment.
  - Updated `AppointmentService::available_slots()` to reject inactive doctors, inactive branches, or mismatched doctor/branch assignments.
  - Updated `PublicSiteService::handle_public_booking()` to resolve doctor/branch server-side and validate against both `validate_slot_against_schedule()` and `available_slots()` (rejecting closed days, off-interval times, invalid doctor/branch pairs, and already-booked slots unless waiting list is explicitly checked).
  - Re-runs `validate_slot_against_schedule()` inside `AppointmentService::book()`'s `Database::transaction()` right before the `SELECT ... FOR UPDATE` lock.

### SEC-P7-05 – Attachment SHA-256 Download Verification
- **File:** `includes/Modules/Attachments/AttachmentService.php` (`verify_file_integrity()`, `stream_download()`)
- **Remediation:** Added `verify_file_integrity()` checking 64-hex SHA-256 format, `is_file()` + `is_readable()`, `hash_file('sha256', $file_path)`, and constant-time `hash_equals()`. Invoked inside `stream_download()` strictly **before** sending download headers or calling `readfile()`. Missing, unreadable, corrupted, or tampered files trigger `AuditService::log($actor, 'ATTACHMENT_INTEGRITY_FAILED', ...)` with zero filesystem paths exposed and return a safe `wp_die()` error (`404`/`500`). Preserves `StorageGuard`, nonce, RBAC, and consent checks.

### PERF-P7-01 – Messaging Inbox N+1 Queries & Portal Data Loading
- **Files:** `includes/Modules/Messaging/MessagingService.php`, `includes/Modules/PatientPortal/PatientPortalService.php`
- **Remediation:** Replaced the per-conversation `SELECT COUNT(*)` loop in `MessagingService::list_conversations()` with a single parameterized `WHERE conversation_id IN (...) AND \`{$read_col}\` = 0 GROUP BY conversation_id` query (with early return on empty conversation list). Added lightweight `MessagingService::unread_count_for_patient()` scoped strictly to the verified patient record. Updated `PatientPortalService::get_portal_context()` to load appointments only on `['overview', 'appointments']`, full conversations only on `'messages'` (using the single-count helper elsewhere for the sidebar badge), and full notification lists only on `'overview'` (retaining `unread_notifications` badge). Zero polling, timers, WebSockets, or EventSource introduced.

### SEC-P7-06 – Deactivated WordPress Accounts
- **File:** `includes/Security/Auth.php`
- **Remediation:** Hooked `add_filter('authenticate', [self::class, 'block_deactivated_account'], 30, 1)` to reject users with `cms_account_active === '0'` before WordPress issues a session cookie, logging `LOGIN_BLOCKED_DEACTIVATED` and returning a safe `WP_Error('cms_account_deactivated', ...)` while preserving normal WordPress authentication for all other accounts. `generic_login_error()` remains non-enumerating on `wp-login.php`.

### SEC-P7-07 – `PatientService::create()` Internal Authorization
- **File:** `includes/Modules/Patients/PatientService.php`
- **Remediation:** Enforces authenticated user, active status (`cms_account_active !== '0'`), explicit staff role (`super_admin`, `doctor`, `receptionist`), `Roles::CAP_REGISTER_PATIENTS` capability, linked doctor scope check (restricting doctors to their authorized doctor/branch scope), and restricts direct `linked_wp_user_id` assignment during creation to `super_admin` only.

### SEC-P7-08 – Dangling `appointment_id` in `EmrService::create_visit()`
- **File:** `includes/Modules/Emr/EmrService.php`
- **Remediation:** Rejects non-numeric/negative non-empty `appointment_id` values and changed the lookup check to `if ($appt_pat === null || (int) $appt_pat !== $patient_id)`, blocking both non-existent and mismatched appointment references while preserving standalone visit creation when `appointment_id` is `NULL`/omitted.

### SEC-P7-09 – Storage Verification Audit Events
- **File:** `includes/Plugin.php`
- **Remediation:** Imported `AuditService` and added `RUN_STORAGE_PROBE` in `handle_verify_storage()` and `MANUAL_CONFIRM_STORAGE_DENIED` in `handle_manual_storage_confirm()` (tagged `'source' => 'wp_admin'`, zero storage paths or secrets logged), matching `DashboardController` audit action names.

### PERF-P7-02 – Prescription Items N+1 Queries
- **File:** `includes/Modules/Prescriptions/PrescriptionService.php`
- **Remediation:** Added early `return []` for empty prescription lists and replaced the per-prescription query loop with a single parameterized `WHERE prescription_id IN (...) ORDER BY id ASC` query mapped by `prescription_id`, preserving prescription and item ordering.

### INFRA-P7-01 – Generated Column Compatibility Investigation
- **File:** `includes/Database/Migrator.php`
- **Findings & Hardening:**
  - Documented minimum versions: **MySQL 5.7.6+** (8.0+ recommended) and **MariaDB 10.2.1+** (10.6+ recommended) for InnoDB `STORED` generated columns.
  - **Fallback Risk Identified:** When `active_slot_key` falls back to a plain nullable column (`Schema::tables_sql(..., false)`), `uq_cms_active_slot` becomes a no-op because MySQL ignores `NULL` values in `UNIQUE` indexes. Uniqueness then depends **100% on InnoDB** (`START TRANSACTION` + `SELECT ... FOR UPDATE`). On non-InnoDB engines (e.g., MyISAM), locking and rollback do **not** exist.
  - **Hardening Added:** `Migrator::migrate()` now checks `Database::table_engine($prefix . 'appointments')` and records `cms_slot_unique_enforced` as `'generated_column'`, `'tx_lock_only'`, or `'unprotected_non_innodb'`, emitting explicit warnings whenever the engine is not `INNODB` or fallback mode activates. Compatibility is **not** claimed until runtime-tested on the target MySQL/MariaDB server.

---

## 3. Tests Added

1. **`wordpress/tests/verify-phase7-1-static.mjs`** — **32 assertions** verifying every approved remediation (`SEC-P7-01`..`09`, `PERF-P7-01`..`02`, `INFRA-P7-01`), migration `0002` safety, zero polling/WebSockets, PHP CLI test coverage, and baseline preservation.
2. **`wordpress/wp-content/plugins/clinic-management-system/tests/security-logic-test.php` (Section `[9]`)** — **10 new PHP CLI unit assertions** ready for PHP 8.1+ execution covering:
   - `AppointmentService::validate_slot_against_hours()` (valid slot, closed day, off-interval `16:17`, out-of-hours `20:45`, past date).
   - `AttachmentService::verify_file_integrity()` (valid PDF bytes, mismatched hash, tampered bytes, malformed hash, missing file without path disclosure).
   *(All prior Sections `[1]`–`[8]` preserved verbatim.)*

---

## 4. Static Test Results

| Suite | Passed | Failed | Warnings | Exit |
| --- | ---: | ---: | ---: | ---: |
| `verify-plugin-static.mjs` | 36 | 0 | 8* | 0 |
| `verify-theme-static.mjs` | 24 | 0 | 0 | 0 |
| `verify-phase4-static.mjs` | 21 | 0 | 0 | 0 |
| `verify-phase5-static.mjs` | 28 | 0 | 0 | 0 |
| `verify-phase6-static.mjs` | 31 | 0 | 0 | 0 |
| `verify-phase7-static.mjs` | 40 | 0 | 2† | 0 |
| `verify-phase7-1-static.mjs` | 32 | 0 | 0 | 0 |
| **Total (7 suites)** | **212** | **0** | **10** | **0** |

*\*Expected DDL `$wpdb->query()` calls inside `Migrator.php` (including the approval-gated `$alter` for migration `0002`).*  
*†Phase 7 warnings dropped from **12 → 2**: (1) legacy regex in preserved `verify-phase7-static.mjs` inspects `guard_login_rate_limit()` instead of the new `block_deactivated_account()` filter in `Auth.php`; (2) `INFRA-P7-01` operational check requiring target MySQL/MariaDB runtime verification.*

---

## 5. Runtime Test Results

| Runtime Check | Result | Reason |
| --- | --- | --- |
| `find wordpress/wp-content -name '*.php' -exec php -l {} \;` | **BLOCKED** | `PHP=MISSING` in container |
| `php .../tests/security-logic-test.php` (Sections `[1]`–`[9]`) | **BLOCKED** | `PHP=MISSING` in container |
| Concurrent EMR addendums (`SELECT ... FOR UPDATE`) | **BLOCKED** | MySQL/MariaDB + PHP unavailable |
| Duplicate `patients.wp_user_id` live DB audit & `0002` test | **BLOCKED** | MySQL/MariaDB unavailable |
| Unauthorized `book()` / `create()` / dangling `appointment_id` | **BLOCKED** | WordPress + MySQL unavailable |
| Forged public booking POSTs (closed day, off-interval, mismatch, booked, past, concurrent) | **BLOCKED** | WordPress + MySQL + HTTP unavailable |
| Valid vs tampered attachment download SHA-256 test | **BLOCKED** | WordPress + verified storage unavailable |
| Deactivated user `wp-login.php` cookie rejection | **BLOCKED** | WordPress unavailable |
| Storage audit events (`RUN_STORAGE_PROBE`, `MANUAL_CONFIRM_STORAGE_DENIED`) | **BLOCKED** | WordPress + MySQL unavailable |
| Messaging & Prescription SQL query-count checks | **BLOCKED** | WordPress + MySQL (`SAVEQUERIES`) unavailable |

*No unavailable runtime test is reported as passed.*

---

## 6. Migration Status

- **Migration `0001`:** Unchanged (`CMS_CLINIC_DB_VERSION = '0001'`).
- **Migration `0002` (`0002_unique_patient_wp_user.up.sql` / `.down.sql`):** **Prepared, NOT executed.**
  - Fresh installs receive `UNIQUE KEY uq_cms_patients_wp_user (wp_user_id)` via `Schema.php`.
  - Existing databases require running the read-only duplicate audit (`Migrator::audit_duplicate_patient_wp_users()` or the SQL query inside `0002_unique_patient_wp_user.up.sql`) and explicit approval before calling `Migrator::apply_0002_unique_patient_wp_user(true)`.
  - No `run_down()` / `rollback_all()` executed; no patient records modified, merged, or deleted.

---

## 7. Remaining Risks

1. **Unverified Runtime Execution:** PHP syntax linting, unit execution, MySQL transaction locking, WordPress hooks, HTTP canary storage probe, and RTL/LTR browser testing remain **BLOCKED** until executed on a PHP 8.1+ / WordPress 6.2+ / MySQL 5.7.6+ (or MariaDB 10.2.1+) staging environment.
2. **Existing-Database Duplicate Links:** Until `audit_duplicate_patient_wp_users()` runs on any existing database, uniqueness relies on `PatientService::resolve_unique_by_wp_user()` (`LIMIT 2` fail-closed).
3. **Shared-Hosting Storage Engine:** Confirm `appointments` uses `InnoDB` and supports `STORED` generated columns on the target host (check `cms_slot_unique_enforced` option after activation).
4. **Private Attachment Storage:** Remains **fail-closed** (`unverified`) until confirmed via HTTP canary probe or outside-webroot isolation.

---

## 8. Preservation Confirmation

- **Original React + Express + Firebase Auth + Cloud SQL PostgreSQL app:** **100% untouched** (`server.ts` 111217 B, `package.json` 1209 B, `index.html` 1539 B, `src/App.tsx` 4670 B — all unchanged `Dec 23 08:05` timestamps).
- **Phases 2–6 Functionality & Visual Design:** **100% intact.** Exact file counts preserved (39 plugin PHP files, 25 theme PHP files); zero theme files modified; zero UI redesigns; zero unrelated features; all existing test suites preserved untouched (except appending Section `[9]` to `security-logic-test.php`).
- **Stop Condition Honored:** Phase 8 and deployment have **not** been started. Attachments remain disabled pending verified private storage. Synthetic demo data only.
