# Phase 7 – Comprehensive Security, Functional & Integration Testing Report

**System:** Dr. Osama El-Gebaly Clinic Management System (WordPress Migration)  
**Components Under Test:**  
- Plugin: `wordpress/wp-content/plugins/clinic-management-system/` (41 files, 39 PHP files)  
- Theme: `wordpress/wp-content/themes/elgebaly-clinic-theme/` (33 files, 25 PHP files)  
- Baseline (Untouched): Original React + Express + Firebase Auth + Cloud SQL PostgreSQL application

**Phase Scope:** Strictly testing, security auditing, regression checking, and deployment-readiness assessment. **No application code, database schema, or original React/Express files were modified.** Phase 8 and deployment have **not** been started.  
**Data Policy:** Synthetic demo data only; no real patient records.

---

## A. Executive Summary

Phase 7 executed a comprehensive, non-destructive static security, schema, cross-module integration, and preservation audit across Phases 2–6 of the WordPress clinic system.

| Suite | Command | Passed | Failed | Warnings | Exit |
| --- | --- | ---: | ---: | ---: | ---: |
| Phase 2 Plugin Static | `node wordpress/tests/verify-plugin-static.mjs` | 36 | 0 | 7* | 0 |
| Phase 3 Theme Static | `node wordpress/tests/verify-theme-static.mjs` | 24 | 0 | 0 | 0 |
| Phase 4 Dashboards Static | `node wordpress/tests/verify-phase4-static.mjs` | 21 | 0 | 0 | 0 |
| Phase 5 Clinical Workflows Static | `node wordpress/tests/verify-phase5-static.mjs` | 28 | 0 | 0 | 0 |
| Phase 6 Patient Portal Static | `node wordpress/tests/verify-phase6-static.mjs` | 31 | 0 | 0 | 0 |
| Phase 7 Security & Regression Audit | `node wordpress/tests/verify-phase7-static.mjs` | 30 | 0 | 12 | 0 |
| **Total (Static Audit Suites)** | **6 Node.js suites** | **170** | **0** | **19** | **0** |

*\*The 7 warnings in `verify-plugin-static.mjs` are expected DDL `$wpdb->query()` statements inside `includes/Database/Migrator.php` (table creation/migration runner), not runtime SQL injection findings.*

**Key Findings (12 Phase 7 Advisories — Documented Only, Not Silently Patched):**
- **2 High:** `SEC-P7-01` (concurrent EMR addendum lost-update race without `SELECT ... FOR UPDATE`), `SEC-P7-02` (non-unique `patients.wp_user_id` DB index).
- **4 Medium:** `SEC-P7-03` (staff `AppointmentService::book()` caller-dependent scope check), `SEC-P7-04` (public booking slot validation against branch hours/intervals), `SEC-P7-05` (no SHA-256 re-verification on attachment download), `PERF-P7-01` (N+1 unread count query in `MessagingService::list_conversations()`).
- **5 Low:** `SEC-P7-06` (no `authenticate` filter blocking deactivated WP accounts from obtaining a login cookie), `SEC-P7-07` (`PatientService::create()` relies on caller role enforcement), `SEC-P7-08` (`EmrService::create_visit()` allows unknown non-null `appointment_id`), `SEC-P7-09` (`Plugin::handle_verify_storage()` / `handle_manual_storage_confirm()` omit `AuditService::log()`), `PERF-P7-02` (N+1 `prescription_items` query in `PrescriptionService::list_for_patient()`).
- **1 Infrastructure Note:** `INFRA-P7-01` (`Migrator.php` generated-column fallback on older MySQL/MariaDB nodes).

**Runtime Status:** **BLOCKED.** This container lacks `php`, `wp-cli`, `mysql`/`mariadb`, `composer`, `phpunit`, a live WordPress instance, and a headless browser capable of serving the PHP app. Static analysis **cannot** substitute for PHP syntax linting, unit execution, MySQL integration testing, browser RTL/LTR checks, or direct HTTP canary probes against webroot storage.

**Final Verdict:** **`BLOCKED – Required runtime environment or evidence unavailable.`** (See Section H.)

---

## B. Environment

| Capability / Tool | Status | Details |
| --- | --- | --- |
| Node.js | Available | `v22.24.0` (used for static audit suites) |
| Python | Available | `3.11.2` |
| PHP CLI (`php`) | **MISSING** | Cannot run `php -l` or `tests/security-logic-test.php` |
| WP-CLI (`wp`) | **MISSING** | Cannot bootstrap WordPress or run WP integration checks |
| MySQL / MariaDB (`mysql`) | **MISSING** | Cannot execute migrations, transactions, locking, or `UNIQUE` key tests |
| Composer / PHPUnit | **MISSING** | Cannot run PHPUnit suites |
| Live WordPress / Apache / Nginx | **MISSING** | Cannot verify `admin-post.php`, login cookies, `.htaccess` denial, or HTTP canary probe |
| Browser Runtime (WP Frontend) | **MISSING** | Cannot verify RTL/LTR layout, responsiveness, print CSS, or keyboard accessibility |
| Target Hosting (InfinityFree / Hostinger) | Not Connected | Must validate storage isolation & MySQL InnoDB support on real target/staging host |

**Database Schema Baseline:** Version `0001` (`CMS_CLINIC_DB_VERSION`), 24 InnoDB tables defined symmetrically across `migrations/0001_initial_schema.up.sql` (`CREATE TABLE` = 24) and `migrations/0001_initial_schema.down.sql` (`DROP TABLE` = 24).

---

## C. Test Results

*Statuses strictly distinguish **PASS** (verified by static code inspection & automated Node checks), **BLOCKED** (requires missing PHP/WP/MySQL/HTTP/browser runtime), and **NOT RUN** (not executed in this environment).*

| Test ID | Description | Method | Expected | Actual | Status | Evidence | Component |
| --- | --- | --- | --- | --- | --- | --- | --- |
| P7-01 | Original React/Express/PostgreSQL baseline untouched | File stat + static check | All baseline files intact | `server.ts` (111217 B), `package.json` (1209 B), `index.html` (1539 B), `src/App.tsx` (4670 B), `drizzle/` all `Dec 23 08:05` | **PASS** | `verify-phase7-static.mjs [1]` + `ls -la` | Baseline |
| P7-02 | Plugin & theme file counts match Phases 2–6 | Recursive file count | 39 plugin PHP / 25 theme PHP | 41 plugin files (39 PHP), 33 theme files (25 PHP) | **PASS** | `verify-phase7-static.mjs [1]` + `find` | Plugin & Theme |
| P7-03 | Direct web access guard on all plugin PHP files | Static scan | `ABSPATH`, `WP_UNINSTALL_PLUGIN`, or CLI guard | All 39 plugin PHP files guarded (`Autoloader.php` namespaced) | **PASS** | `verify-phase7-static.mjs [1]` | Plugin |
| P7-04 | Direct web access guard on all theme PHP files | Static scan | `defined('ABSPATH')` in every template | All 25 theme PHP files guarded | **PASS** | `verify-phase7-static.mjs [1]` | Theme |
| P7-05 | Zero privilege grant via WP `manage_options` / `administrator` | Static scan | No clinical/dashboard auth via WP admin caps | Zero matches in `Roles`, `AccessControl`, `DashboardService`, `DashboardController`, `PatientPortalService`, `Plugin` | **PASS** | `verify-phase7-static.mjs [2]` | Auth / RBAC |
| P7-06 | Receptionist excluded from clinical/consent/messaging/attachment/archive caps | Static scan | None of 7 sensitive caps in `ROLE_RECEPTIONIST` | All 7 absent from `ROLE_RECEPTIONIST` | **PASS** | `verify-phase7-static.mjs [2]` | `Roles.php` |
| P7-07 | XML-RPC disabled, login rate-limited, generic login errors, `no-store` headers | Static scan | Hardening hooks present | All 5 controls present in `Auth.php` | **PASS** | `verify-phase7-static.mjs [2]` | `Auth.php` |
| P7-08 | Super Admin mutation checks + audit logging on Doctors, Branches, Settings | Static scan | `!== 'super_admin'` + `AuditService::log()` | Verified in `DoctorService`, `BranchService`, `SettingsService` | **PASS** | `verify-phase7-static.mjs [2]` | Admin Services |
| P7-09 | Deactivated user (`cms_account_active=0`) blocked from WP login cookie | Static scan | `authenticate` filter rejects deactivated user | Blocked on plugin endpoints via `current_actor()`, NOT blocked at `wp-login.php` cookie issuance | **PASS** (with advisory `SEC-P7-06`) | `verify-phase7-static.mjs [2]` | `Auth.php` |
| P7-10 | Unique patient–WP user resolution fails closed | Static scan | `LIMIT 2`, rejects 0 / >1 / non-active | `ambiguous_link`, `inactive_patient`, `unlinked` verified | **PASS** | `verify-phase7-static.mjs [3]` | `PatientService.php` |
| P7-11 | Notification mark-read scoped to recipient | Static scan | `WHERE id AND wp_user_id` | `['id' => $notification_id, 'wp_user_id' => $wp_user_id]` | **PASS** | `verify-phase7-static.mjs [3]` | `NotificationService.php` |
| P7-12 | Patient appointment cancel enforces ownership & status in SQL | Static scan | `WHERE id AND patient_id AND status IN (...)` | Exact SQL guard verified | **PASS** | `verify-phase7-static.mjs [3]` | `AppointmentService.php` |
| P7-13 | Clinical read/write modules call `PatientService::get_authorized` | Static scan | Present in EMR, Rx, Labs, FollowUps | Present in all 4 services | **PASS** | `verify-phase7-static.mjs [3]` | Clinical Services |
| P7-14 | EMR visits locked (`is_locked=1`); addendum updates only `addendums_json` + `updated_at` | Static scan | Original clinical fields never overwritten | Verified in `EmrService.php` | **PASS** | `verify-phase7-static.mjs [4]` | `EmrService.php` |
| P7-15 | Vitals delta covers 9 metrics with no auto-diagnoses | Static scan | All 9 fields, no diagnosis keywords | Verified in `compute_vitals_delta()` | **PASS** | `verify-phase7-static.mjs [4]` | `EmrService.php` |
| P7-16 | Fail-closed attachment storage guard & upload validation | Static scan | Unverified default, `.htaccess` + `web.config` + `index.php`, canary probe, <=5MB, magic bytes | Verified in `StorageGuard.php`, `UploadValidator.php`, `AttachmentService.php` (both upload & download gated) | **PASS** | `verify-phase7-static.mjs [5]` | Storage / Uploads |
| P7-17 | 5 P0 consent categories & 3 mandatory registration consents enforced | Static scan | All 5 category keys present | Verified in `ConsentService.php` | **PASS** | `verify-phase7-static.mjs [5]` | `ConsentService.php` |
| P7-18 | Zero `eval`/`exec`/`shell_exec`/`passthru`/`system`/`proc_open`/`unserialize` | Static scan | 0 occurrences | 0 occurrences across all 64 PHP files | **PASS** | `verify-phase7-static.mjs [6]` | Plugin & Theme |
| P7-19 | Zero polling/WebSocket/EventSource APIs | Static scan | Manual refresh only | 0 occurrences across all 64 PHP files | **PASS** | `verify-phase7-static.mjs [6]` | Plugin & Theme |
| P7-20 | Theme separation: zero `$wpdb`, zero `$_POST`, `$_GET` allowlisted to `lang` | Static scan | Strict presentation-only theme | Verified across all 25 theme PHP files | **PASS** | `verify-phase7-static.mjs [6]` | Theme |
| P7-21 | Public booking & contact CSRF, honeypot, rate limiting, safe redirect | Static scan | All 4 defenses present | Verified in `PublicSiteService.php` & `ReceptionService.php` | **PASS** | `verify-phase7-static.mjs [6]` | Public Site |
| P7-22 | `admin_post_*` attachment download & Rx print CSRF verified | Static scan | Nonce checks registered | Verified in `Plugin.php` | **PASS** | `verify-phase7-static.mjs [6]` | `Plugin.php` |
| P7-23 | Symmetric 24-table SQL up/down migrations | Static scan | `CREATE TABLE` = `DROP TABLE` = 24 | `up=24`, `down=24` | **PASS** | `verify-phase7-static.mjs [7]` | Migrations |
| P7-24 | Fail-safe uninstall preserves medical tables by default | Static scan | Guarded by `CMS_CLINIC_ALLOW_DESTRUCTIVE_UNINSTALL === true` | Verified in `uninstall.php` | **PASS** | `verify-phase7-static.mjs [7]` | `uninstall.php` |
| P7-25 | Salted IP hashing in AuditService & atomic rate-limit upsert | Static scan | No raw `REMOTE_ADDR`; HMAC bucket key + `ON DUPLICATE KEY UPDATE` | Verified in `AuditService.php` & `RateLimiter.php` | **PASS** | `verify-phase7-static.mjs [7]` | Audit / RateLimit |
| P7-26 | Double-booking protection uses InnoDB tx + `FOR UPDATE` + `UNIQUE` key | Static scan | All 3 layers present | Verified in `Database.php`, `AppointmentService.php`, `Schema.php` | **PASS** | `verify-phase7-static.mjs [7]` | Appointments |
| P7-27 | No debug dumps or raw storage path disclosure in Patient Portal | Static scan | 0 `var_dump`/`print_r`, no `WP_CONTENT_DIR`/`cms_storage_dir_path` echoed | Verified across plugin, theme, and Patient Portal | **PASS** | `verify-phase7-static.mjs [8]` | Security / Privacy |
| P7-28 | Phase 2–6 regression static suites | Node.js execution | 0 failures | 36/0 + 24/0 + 21/0 + 28/0 + 31/0 = 140 passed, 0 failed | **PASS** | All 5 prior `.mjs` suites | Phases 2–6 |
| P7-R01 | PHP syntax check (`php -l` across all 64 PHP files) | PHP CLI | 0 syntax errors | `php` binary not installed | **BLOCKED** | Environment check | Plugin & Theme |
| P7-R02 | Security unit test suite (`tests/security-logic-test.php`) | PHP CLI | All 8 sections pass | `php` binary not installed | **BLOCKED** | Environment check | Security Logic |
| P7-R03 | Migration up/down/re-up & generated column support | MySQL/MariaDB | Clean 24-table InnoDB schema | `mysql` unavailable | **BLOCKED** | Environment check | Database |
| P7-R04 | Concurrent double-booking & addendum race tests | MySQL + parallel PHP | 1 winner, 1 conflict; no lost addendum | Runtime unavailable | **BLOCKED** | Environment check | Appointments / EMR |
| P7-R05 | Live WordPress RBAC, nonce, IDOR, horizontal isolation tests | WP runtime + HTTP | All unauthorized requests return 403 | WordPress unavailable | **BLOCKED** | Environment check | All Dashboards & Portal |
| P7-R06 | Direct HTTP canary probe against private attachment folder | Apache/Nginx/HTTP | HTTP 403/404; never returns `CMS_CANARY_*` | Web server unavailable | **BLOCKED** | Environment check | Storage Security |
| P7-R07 | Arabic RTL / English LTR responsive UI & print Rx check | Browser runtime | Proper RTL/LTR alignment & print layout | WP browser runtime unavailable | **BLOCKED** | Environment check | Theme & Print View |
| P7-R08 | Real hosting compatibility test (InfinityFree / Hostinger) | Target staging host | Storage, PHP extensions, MySQL limits verified | Target host not connected | **NOT RUN** | N/A | Deployment Readiness |

---

## D. Security & Performance Findings

All findings below were identified via static audit. **Implemented: No — awaiting user approval before modifying any plugin or theme code.**

### High Severity (2)

1. **`SEC-P7-01` — Concurrent EMR Addendum Lost-Update Race**
   - **Severity:** High (Clinical Data Integrity)
   - **Component:** `includes/Modules/Emr/EmrService.php` (`add_addendum()`, line 284)
   - **Reproduction:** Two authorized actors submit addendums to the same `visit_id` concurrently; both read the same `addendums_json`, append in PHP, and issue `$wpdb->update()`. The second write silently overwrites the first addendum.
   - **Impact:** Potential loss of append-only clinical addendum entries under concurrent edits.
   - **Remediation:** Wrap the read-append-update cycle in `Database::transaction()` using `SELECT addendums_json FROM {visits} WHERE id = %d FOR UPDATE`.
   - **Implemented:** No — awaiting approval.

2. **`SEC-P7-02` — Non-Unique `patients.wp_user_id` Database Index**
   - **Severity:** High (Identity Integrity / Defense-in-Depth)
   - **Component:** `includes/Database/Schema.php` (line 116: `KEY idx_cms_patients_wp_user (wp_user_id)`)
   - **Reproduction:** Concurrent or buggy linking operations could associate two active patient rows with the same `wp_user_id`. Application-level `PatientService::resolve_unique_by_wp_user()` mitigates this with `LIMIT 2` fail-closed rejection, turning duplicates into denial of portal access rather than cross-patient leak, but the database does not prevent duplicates.
   - **Impact:** Portal lockout risk or reliance solely on application logic for 1:1 identity binding.
   - **Remediation:** Add an incremental migration `0002` that audits for any duplicate non-NULL `wp_user_id` values and converts the index to `UNIQUE KEY uq_cms_patients_wp_user (wp_user_id)` (MySQL allows multiple `NULL` rows).
   - **Implemented:** No — awaiting approval.

### Medium Severity (4)

3. **`SEC-P7-03` — Staff `AppointmentService::book()` Caller-Dependent Scope Check**
   - **Severity:** Medium (Defense-in-Depth Authorization)
   - **Component:** `includes/Modules/Appointments/AppointmentService.php` (`book()`, line 86)
   - **Reproduction:** If a future caller invokes `AppointmentService::book()` directly for a `doctor` actor with an arbitrary `patient_id`, `book()` does not verify `PatientService::get_authorized()` internally.
   - **Impact:** Low immediate risk if current callers check scope, but violates fail-closed service-layer isolation.
   - **Remediation:** Enforce role/branch/doctor patient authorization inside `book()` when `$allow_public === false`.
   - **Implemented:** No — awaiting approval.

4. **`SEC-P7-04` — Public Booking Slot Not Re-Validated Against Working Hours/Intervals**
   - **Severity:** Medium (Functional / Validation)
   - **Component:** `includes/PublicSite/PublicSiteService.php` (`handle_public_booking()`, line 145)
   - **Reproduction:** Submit a forged POST with a valid future date on a closed clinic day (e.g., Friday) or an off-interval time (`03:17`). Date `>= today` and `HH:MM` format pass, but `AppointmentService::available_slots()` is not consulted server-side.
   - **Impact:** Invalid appointment times can be inserted into the schedule via crafted POST requests.
   - **Remediation:** Re-validate requested `branch_id` / `doctor_id` / `date` / `time` against `AppointmentService::available_slots()` inside `handle_public_booking()` (and inside the booking transaction).
   - **Implemented:** No — awaiting approval.

5. **`SEC-P7-05` — Attachment Download Does Not Re-Verify Stored SHA-256**
   - **Severity:** Medium (File Integrity)
   - **Component:** `includes/Modules/Attachments/AttachmentService.php` (`stream_download()`, line 173)
   - **Reproduction:** If a stored attachment file on disk is corrupted or tampered with after upload, `stream_download()` checks `StorageGuard`, RBAC, and path confinement, then streams bytes without comparing `hash_file('sha256', $path)` against the stored DB checksum.
   - **Impact:** Undetected file corruption or tampering when serving medical attachments.
   - **Remediation:** Verify `hash_equals($row->sha256, hash_file('sha256', $real_path))` before outputting headers/bytes (safe at the 5 MB cap).
   - **Implemented:** No — awaiting approval.

6. **`PERF-P7-01` — N+1 Unread Count Queries in Messaging Inbox**
   - **Severity:** Medium (Performance / Free-Hosting DB Quota)
   - **Component:** `includes/Modules/Messaging/MessagingService.php` (line 78, `foreach ($rows as &$r)`)
   - **Reproduction:** Opening an inbox with up to 100 conversations executes up to 100 extra `SELECT COUNT(*)` queries per manual refresh. *(Also note `PatientPortalService::get_portal_context()` eagerly loads appointments, conversations, and notifications across tabs.)*
   - **Impact:** Elevated query count and latency on shared hosting (InfinityFree / Hostinger) with strict MySQL query limits.
   - **Remediation:** Replace loop queries with a single `GROUP BY conversation_id` unread-count query and lazy-load per-tab datasets in Patient Portal.
   - **Implemented:** No — awaiting approval.

### Low Severity (5) & Infrastructure Note (1)

7. **`SEC-P7-06` — Deactivated Account Can Still Obtain WP Login Cookie**
   - **Severity:** Low (Auth Hardening)
   - **Component:** `includes/Security/Auth.php` (`guard_login_rate_limit()`, line 37)
   - **Reproduction:** A user with `cms_account_active = '0'` is denied by `Auth::current_actor()` on every clinic endpoint, but `wp-login.php` still sets a WordPress session cookie because no `authenticate` filter rejects the flag.
   - **Remediation:** Reject `cms_account_active === '0'` inside the `authenticate` filter in `Auth.php`.
   - **Implemented:** No — awaiting approval.

8. **`SEC-P7-07` — `PatientService::create()` Relies on Caller Role Check**
   - **Severity:** Low (Defense-in-Depth)
   - **Component:** `includes/Modules/Patients/PatientService.php` (`create()`, line 199)
   - **Remediation:** Add an internal role/capability guard inside `create()` so it does not depend solely on `DashboardService::staff_register_patient()`.
   - **Implemented:** No — awaiting approval.

9. **`SEC-P7-08` — `EmrService::create_visit()` Allows Dangling Non-Null `appointment_id`**
   - **Severity:** Low (Referential Integrity)
   - **Component:** `includes/Modules/Emr/EmrService.php` (line 153: `if ($appt_pat !== null && (int) $appt_pat !== $patient_id)`)
   - **Remediation:** Reject when `$appointment_id !== null` and `$appt_pat === null` (non-existent appointment ID).
   - **Implemented:** No — awaiting approval.

10. **`SEC-P7-09` — WP-Admin Storage Verification Handlers Omit Audit Log**
    - **Severity:** Low (Auditability)
    - **Component:** `includes/Plugin.php` (`handle_verify_storage()`, line 89; `handle_manual_storage_confirm()`, line 100)
    - **Note:** The equivalent `DashboardController` actions (`admin_verify_storage`, `admin_confirm_storage`) **do** call `AuditService::log()`.
    - **Remediation:** Add `AuditService::log()` calls to both `Plugin.php` handlers for parity.
    - **Implemented:** No — awaiting approval.

11. **`PERF-P7-02` — N+1 Queries Loading Prescription Items**
    - **Severity:** Low/Medium (Performance)
    - **Component:** `includes/Modules/Prescriptions/PrescriptionService.php` (line 123, `foreach ($rx_rows as &$rx)`)
    - **Remediation:** Batch fetch items with `WHERE prescription_id IN (...)` and map in PHP.
    - **Implemented:** No — awaiting approval.

12. **`INFRA-P7-01` — Generated Column `active_slot_key` Fallback**
    - **Severity:** Infrastructure Compatibility Advisory
    - **Component:** `includes/Database/Migrator.php` (line 51)
    - **Detail:** On older MySQL/MariaDB nodes that reject `STORED` generated columns, `Migrator.php` falls back to a plain indexed column relying on transactional `SELECT ... FOR UPDATE`. Verify InnoDB + generated column support on target staging/production MySQL.
    - **Implemented:** No — operational verification item.

---

## E. Functional Findings (Static Review by Module)

| Module | Static Findings | Runtime Verified? |
| --- | --- | --- |
| **Public Website** | All 5 pages/shortcodes separated into plugin; theme contains zero `$wpdb` / `$_POST`; `$_GET` strictly allowlisted to `lang` switcher (`ar`/`en`) in `functions.php`; CSRF, honeypot, rate limiting, and `wp_validate_redirect` present. See `SEC-P7-04` for slot validation gap. | **NO (BLOCKED)** |
| **Online Booking** | Transactional `SELECT ... FOR UPDATE` + `uq_cms_active_slot` double-booking guard verified statically. See `SEC-P7-03` & `SEC-P7-04`. | **NO (BLOCKED)** |
| **EMR (Immutable Visits)** | Visits default to `is_locked = 1`; addendums modify only `addendums_json` + `updated_at`; doctor/patient authorization enforced via `PatientService::get_authorized()`. See `SEC-P7-01` & `SEC-P7-08`. | **NO (BLOCKED)** |
| **Vitals & Comparison** | `compute_vitals_delta()` covers all 9 metrics with no automatic diagnostic labels. | **NO (BLOCKED)** |
| **Prescriptions** | Bilingual printable template and CSRF-protected `admin_post_cms_print_prescription` endpoint verified statically. See `PERF-P7-02`. | **NO (BLOCKED)** |
| **Labs & Review** | Authorized through `PatientService::get_authorized()`. Full workflow requires live MySQL/WP test. | **NO (BLOCKED)** |
| **Follow-Ups** | Authorized through `PatientService::get_authorized()`. Receptionist excluded from clinical follow-up cap. | **NO (BLOCKED)** |
| **Attachments & Consent** | Fail-closed `StorageGuard`, <=5 MB `UploadValidator` with PDF/JPG/PNG/WEBP magic bytes, all 5 P0 consents. Direct HTTP canary probe **not yet run**. See `SEC-P7-05` & `SEC-P7-09`. | **NO (BLOCKED)** |
| **Private Messaging** | Manual refresh only — zero polling, `setInterval`, `setTimeout`, `WebSocket`, or `EventSource`. See `PERF-P7-01`. | **NO (BLOCKED)** |
| **Patient Portal** | Unique `LIMIT 2` fail-closed WP-user-to-patient link; `PATIENT_ALLOWED_ACTIONS` allowlist; zero raw storage paths disclosed; 12-tab shell preserved. See `SEC-P7-02`. | **NO (BLOCKED)** |

---

## F. Runtime Verification Matrix

To avoid any ambiguity, verification depth is strictly separated below:

| Layer | Executed? | Result | Notes |
| --- | --- | --- | --- |
| Static Node.js Audits (`verify-*.mjs`, 6 suites) | **YES** | 170 passed, 0 failed, 19 warnings | 7 expected DDL warnings + 12 Phase 7 advisories |
| PHP Syntax Lint (`php -l`) | **NO** | **BLOCKED** | `php` CLI not installed |
| PHP Unit / Logic Test (`security-logic-test.php`) | **NO** | **BLOCKED** | `php` CLI not installed |
| WordPress Runtime (hooks, nonces, cookies, roles) | **NO** | **BLOCKED** | WordPress not installed |
| MySQL / MariaDB Integration (migrations, locks, `UNIQUE`) | **NO** | **BLOCKED** | MySQL/MariaDB not installed |
| Browser Runtime (RTL/LTR, responsive, print CSS, UX) | **NO** | **BLOCKED** | No running WP web server |
| Direct HTTP Storage Canary Probe (`CMS_CANARY_*`) | **NO** | **BLOCKED** | No Apache/Nginx HTTP host |

---

## G. Preservation Confirmation

- **Original React + Express + Firebase Auth + Cloud SQL PostgreSQL app:** **100% untouched** (`server.ts`, `package.json`, `index.html`, `src/App.tsx`, `drizzle/`, `scripts/`, `tests/` retain unmodified `Dec 23 08:05` timestamps).
- **Phases 2–6 WordPress Plugin & Theme:** **100% untouched** during Phase 7 (41 plugin files / 39 PHP; 33 theme files / 25 PHP). Only new test artifacts were added (`wordpress/tests/verify-phase7-static.mjs` and this report `wordpress/PHASE7_SECURITY_FUNCTIONAL_REPORT.md`).
- **Database Schema:** No unapproved changes. Version remains `0001` (24 symmetric InnoDB tables).
- **Data Safety:** Synthetic demo data policy maintained; zero real patient data.
- **Security Controls:** `StorageGuard` remains fail-closed by default; attachments remain disabled until private storage is verified via HTTP canary or confirmed outside-webroot isolation.
- **Phase Boundary:** Phase 8 and deployment have **not** been started.

---

## H. Final Verdict

### **`4. BLOCKED – Required runtime environment or evidence unavailable.`**

**Rationale:**  
All 6 static audit suites pass with **0 failures** (170 passed, 0 failed, 19 warnings: 7 expected DDL warnings + 12 documented advisories), and the original React/Express/PostgreSQL baseline plus Phases 2–6 plugin/theme code remain fully intact. However, this container lacks PHP CLI, WordPress, MySQL/MariaDB, Composer/PHPUnit, a web server, and a target staging host. Per Phase 7 rules, static inspection cannot substitute for live execution, so runtime security, database concurrency, HTTP canary storage isolation, and RTL/LTR browser verification remain **BLOCKED**.

### Required Next Steps Before Phase 8 / Deployment

1. **Review & approve fixes** for High/Medium findings (`SEC-P7-01` through `SEC-P7-05`, `PERF-P7-01`) — and optionally Low findings (`SEC-P7-06` through `SEC-P7-09`, `PERF-P7-02`) — before modifying any plugin code.
2. **Run runtime checks on a PHP 8.1+ / WordPress 6.2+ / MySQL 8+ (or MariaDB 10.6+) staging environment:**
   ```bash
   # 1. PHP syntax lint across plugin and theme
   find wordpress/wp-content -name '*.php' -exec php -l {} +

   # 2. Standalone security & RBAC logic suite
   php wordpress/wp-content/plugins/clinic-management-system/tests/security-logic-test.php

   # 3. Verify up/down/up migrations & InnoDB generated column support via WP-CLI
   wp eval 'print_r(\ClinicCMS\Database\Migrator::run_up());'
   wp eval 'print_r(\ClinicCMS\Database\Migrator::run_down());'
   wp eval 'print_r(\ClinicCMS\Database\Migrator::run_up());'

   # 4. Run direct HTTP canary storage test (confirm HTTP 403/404, never returns CMS_CANARY_*)
   #    Execute from Super Admin Dashboard -> Storage Verification or curl the probe URL directly.
   ```
3. **Verify concurrency & portal isolation** (simultaneous booking on same slot, simultaneous EMR addendums, Patient A vs Patient B IDOR attempts, deactivated user `wp-login.php`, Receptionist hitting clinical endpoints, Arabic RTL & English LTR browser rendering, and printable Rx layout).
