-- Migration 0001 DOWN: Reversible rollback for Clinic Management System
-- WARNING: Destructive! Removes all clinic tables. Never run on live medical records.
-- Replace {{PREFIX}} with your WordPress table prefix + cms_ (e.g. wp_cms_).

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `{{PREFIX}}contact_inquiries`;
DROP TABLE IF EXISTS `{{PREFIX}}clinic_settings`;
DROP TABLE IF EXISTS `{{PREFIX}}audit_logs`;
DROP TABLE IF EXISTS `{{PREFIX}}patient_consents`;
DROP TABLE IF EXISTS `{{PREFIX}}notifications`;
DROP TABLE IF EXISTS `{{PREFIX}}follow_ups`;
DROP TABLE IF EXISTS `{{PREFIX}}messages`;
DROP TABLE IF EXISTS `{{PREFIX}}conversation_participants`;
DROP TABLE IF EXISTS `{{PREFIX}}conversations`;
DROP TABLE IF EXISTS `{{PREFIX}}attachments`;
DROP TABLE IF EXISTS `{{PREFIX}}lab_results`;
DROP TABLE IF EXISTS `{{PREFIX}}lab_orders`;
DROP TABLE IF EXISTS `{{PREFIX}}prescription_items`;
DROP TABLE IF EXISTS `{{PREFIX}}prescriptions`;
DROP TABLE IF EXISTS `{{PREFIX}}diagnoses`;
DROP TABLE IF EXISTS `{{PREFIX}}vital_signs`;
DROP TABLE IF EXISTS `{{PREFIX}}visits`;
DROP TABLE IF EXISTS `{{PREFIX}}medical_histories`;
DROP TABLE IF EXISTS `{{PREFIX}}appointments`;
DROP TABLE IF EXISTS `{{PREFIX}}patients`;
DROP TABLE IF EXISTS `{{PREFIX}}doctors`;
DROP TABLE IF EXISTS `{{PREFIX}}branches`;
DROP TABLE IF EXISTS `{{PREFIX}}rate_limits`;
DROP TABLE IF EXISTS `{{PREFIX}}migrations`;

SET FOREIGN_KEY_CHECKS = 1;
