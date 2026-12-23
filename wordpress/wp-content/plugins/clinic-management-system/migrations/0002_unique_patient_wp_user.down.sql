-- Migration 0002 (DOWN): Reversible rollback of UNIQUE patient wp_user_id index (SEC-P7-02)
--
-- SAFETY:
-- - DO NOT execute rollback against production without explicit approval.
-- - Preserves all patient rows and data; changes index constraint only.
-- - Replace `{PREFIX}` with the actual WordPress table prefix (e.g. `wp_`).

ALTER TABLE `{PREFIX}cms_patients`
  DROP INDEX `uq_cms_patients_wp_user`,
  ADD KEY `idx_cms_patients_wp_user` (`wp_user_id`);
