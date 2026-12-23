# Database Schema Reconciliation: PostgreSQL (24 Tables) → MySQL / WordPress (24 Custom Tables)

This document reconciles every single table in the existing React + Express + Cloud SQL PostgreSQL schema (`src/db/schema.ts`, **24 tables**) against the WordPress + MySQL InnoDB custom plugin schema (`clinic-management-system`, **22 domain tables + 2 infrastructure tables = 24 custom tables**).

**No existing database tables or records are modified or deleted.** All WordPress tables use the dynamic `{$wpdb->prefix}cms_` prefix (`ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`).

---

## Complete Table-by-Table Mapping

| # | Existing PostgreSQL Table (`src/db/schema.ts`) | WordPress / MySQL Target | Action | Notes & Column Differences |
|---|---|---|---|---|
| 1 | `roles` | Native WordPress Roles & Capabilities (`wp_options` → `{prefix}user_roles`) | **Merged into WP Core** | Mapped to 4 explicit roles: `cms_super_admin`, `cms_doctor`, `cms_receptionist`, `cms_patient`. Explicitly **decoupled** from built-in WP `administrator` so WP admins do not automatically gain EMR access. |
| 2 | `profiles` | Native `wp_users` + `wp_usermeta` | **Merged into WP Core** | Replaces Firebase `uid` with native `wp_users.ID`. Metadata stored in `wp_usermeta`: `cms_phone`, `cms_preferred_language` (`ar`/`en`), `cms_account_active` (`1`/`0`), `cms_avatar_url`. Single source of truth for authentication & password hashing. |
| 3 | `branches` | `{prefix}cms_branches` | **Preserved** | `id` changed from `uuid` to `BIGINT UNSIGNED AUTO_INCREMENT`. `working_hours_json` stored as `LONGTEXT` validated JSON. |
| 4 | `doctors` | `{prefix}cms_doctors` | **Preserved** | `profile_id` → `wp_user_id` (`BIGINT UNSIGNED`, nullable FK → `wp_users.ID`). `qualifications_placeholder` & `achievements_placeholder` stored as `LONGTEXT` JSON. No invented qualifications. |
| 5 | `patients` | `{prefix}cms_patients` | **Preserved** | `profile_id` → `wp_user_id`. Unique `patient_code` (`CLN-YYYY-XXXX`). Indexed on `phone`, `full_name`, `email`, `wp_user_id`, `(primary_doctor_id, branch_id)`. |
| 6 | `appointments` | `{prefix}cms_appointments` | **Preserved + Adapted** | PostgreSQL partial unique index `appointments_no_double_book_idx` does not exist in MySQL. Replaced with **InnoDB `STORED` generated column** `active_slot_key` + `UNIQUE KEY uq_cms_active_slot (active_slot_key)` (NULL for waiting list & cancelled, allowing multiple NULLs). Also backed by `SELECT ... FOR UPDATE` inside a transaction. |
| 7 | `medical_histories` | `{prefix}cms_medical_histories` | **Preserved** | 1:1 with `patients` (`UNIQUE KEY uq_cms_history_patient`). `updated_by_profile_id` → `updated_by_user_id`. |
| 8 | `visits` | `{prefix}cms_visits` | **Preserved** | Immutable clinical encounters (`is_locked = 1`). Append-only `addendums_json` (`LONGTEXT` JSON array). Never overwritten on follow-up. |
| 9 | `vital_signs` | `{prefix}cms_vital_signs` | **Preserved** | `recorded_by_profile_id` → `recorded_by_user_id`. Server-side BMI calculation preserved. |
| 10 | `diagnoses` | `{prefix}cms_diagnoses` | **Preserved** | Links `patient_id`, `visit_id`, `doctor_id`, optional `icd_code`, `severity`, `status`. |
| 11 | `prescriptions` | `{prefix}cms_prescriptions` | **Preserved** | Unique `prescription_code` (`RX-YYYY-XXXX`). |
| 12 | `prescription_items` | `{prefix}cms_prescription_items` | **Preserved** | FK → `cms_prescriptions.id`. |
| 13 | `lab_orders` | `{prefix}cms_lab_orders` | **Preserved** | `priority` (`routine`/`urgent`), `status` (`requested`/`completed`/`reviewed`). |
| 14 | `lab_results` | `{prefix}cms_lab_results` | **Preserved** | `flag` (`normal`/`high`/`low`/`critical`), `reviewed_by_doctor_id`, `uploaded_by_user_id`. |
| 15 | `attachments` | `{prefix}cms_attachments` | **Preserved + Adapted** | Added `public_id CHAR(36) UNIQUE` for opaque download references. `storage_provider` defaults to `local_protected` (5 MB max on InfinityFree; portable adapter supports outside-webroot storage on Hostinger/VPS). Includes `sha256 CHAR(64)`. |
| 16 | `conversations` | `{prefix}cms_conversations` | **Preserved** | Async doctor–patient inbox thread metadata. **No WebSockets or AJAX polling.** |
| 17 | `conversation_participants` | `{prefix}cms_conversation_participants` | **Preserved** | **Kept** (previously omitted in the draft 22-table summary) so multi-doctor/branch expansions on Hostinger maintain exact participant isolation. `profile_id` → `wp_user_id`. |
| 18 | `messages` | `{prefix}cms_messages` | **Preserved** | `sender_profile_id` → `sender_user_id`. Manual-refresh inbox messages only. |
| 19 | `follow_ups` | `{prefix}cms_follow_ups` | **Preserved** | Reminders computed on page load (no cron jobs on InfinityFree). |
| 20 | `notifications` | `{prefix}cms_notifications` | **Preserved** | `profile_id` → `wp_user_id`. In-app DB inbox only (PHP `mail()` disabled on InfinityFree; SMTP optional). |
| 21 | `audit_logs` | `{prefix}cms_audit_logs` | **Preserved** | `actor_profile_id` → `actor_user_id`. Added `ip_hash CHAR(64)` (salted SHA-256 hash — avoids logging raw IP unnecessarily). Append-only. |
| 22 | `clinic_settings` | `{prefix}cms_clinic_settings` | **Preserved** | Key-value `setting_key` + `value_json` (`LONGTEXT`). |
| 23 | `contact_inquiries` | `{prefix}cms_contact_inquiries` | **Preserved** | Public contact submissions (`new`/`reviewed`/`resolved`). |
| 24 | `patient_consents` | `{prefix}cms_patient_consents` | **Preserved** | All 5 granular consent types, version, `accepted_at`, `revoked_at`, `source`. Optional consents never auto-assumed. |

## Additional WordPress / MySQL Infrastructure Tables (+2)

| # | MySQL Table | Purpose | Replaces |
|---|---|---|---|
| 25 | `{prefix}cms_rate_limits` | Atomic sliding-window rate limiter buckets (`bucket_key`, `hits`, `window_expires_at`) with opportunistic cleanup on write (no cron required). | Redis (`src/lib/rate-limit.ts`) |
| 26 | `{prefix}cms_migrations` | Versioned migration tracking (`version`, `description`, `checksum`, `applied_at`) enabling safe upgrades and reversible rollbacks. | Drizzle migration journal |

---

## Reconciliation Summary

- **Existing PostgreSQL tables**: `24`
- **Intentionally merged into WordPress native auth**: `2` (`roles`, `profiles`)
- **Intentionally removed**: `0`
- **Domain custom MySQL tables preserved**: `22` (including `cms_conversation_participants` restored from the draft summary!)
- **New infrastructure custom MySQL tables**: `2` (`cms_rate_limits`, `cms_migrations`)
- **Total custom MySQL tables created**: `24`

## Portability Notes (InfinityFree ↔ Hostinger)

- **No MySQL-8-only syntax**: Uses `LONGTEXT` for JSON (not native `JSON` column restrictions on older MariaDB nodes), `utf8mb4_unicode_ci`, and standard `InnoDB`.
- **Generated column fallback**: If an older hosting node rejects `STORED` generated columns during activation, `AppointmentService` still enforces conflict prevention using `SELECT ... FOR UPDATE` inside an InnoDB transaction and logs a clear warning in the migration status option (`cms_db_warnings`).
- **Foreign keys**: Added defensively inside `Migrator` (never via `dbDelta`, which strips FK clauses). Note that `wp_users.ID` may be `MyISAM` on rare legacy WordPress setups; therefore FKs referencing `wp_users.ID` are applied conditionally only if `wp_users` uses `InnoDB`.
- **Storage portability**: `StorageGuard` prefers a directory **outside `ABSPATH`** (works natively on Hostinger/VPS) and falls back cleanly on `open_basedir`-restricted hosts (InfinityFree) **only after** verifying direct HTTP access is blocked.
