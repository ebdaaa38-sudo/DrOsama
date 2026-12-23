-- Migration 0002 (UP): Enforce unique patient-to-WordPress user identity link (SEC-P7-02)
--
-- SAFETY & COMPATIBILITY:
-- - DO NOT EXECUTE against an existing database without explicit approval and a backup.
-- - Compatible with MySQL 5.7+ / 8.0+ and MariaDB 10.2+ (InnoDB).
-- - Multiple NULL values in `wp_user_id` remain permitted (standard SQL UNIQUE behavior).
-- - Before executing, run this read-only duplicate audit query. If ANY row is returned,
--   STOP and resolve duplicate links manually before running ALTER TABLE:
--
--     SELECT wp_user_id, COUNT(*) AS link_count, GROUP_CONCAT(id ORDER BY id ASC) AS patient_ids
--     FROM `{PREFIX}cms_patients`
--     WHERE wp_user_id IS NOT NULL
--     GROUP BY wp_user_id
--     HAVING COUNT(*) > 1;
--
-- Replace `{PREFIX}` with the actual WordPress table prefix (e.g. `wp_`).

ALTER TABLE `{PREFIX}cms_patients`
  DROP INDEX `idx_cms_patients_wp_user`,
  ADD UNIQUE KEY `uq_cms_patients_wp_user` (`wp_user_id`);
