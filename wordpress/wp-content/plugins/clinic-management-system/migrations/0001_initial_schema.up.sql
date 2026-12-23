-- Migration 0001 UP: Clinic Management System (MySQL / MariaDB InnoDB)
-- Reference SQL mirror of includes/Database/Schema.php.
-- Replace {{PREFIX}} with your WordPress table prefix + cms_ (e.g. wp_cms_) before manual phpMyAdmin import.
-- Total tables: 24 (22 domain + 2 infra: migrations, rate_limits).

CREATE TABLE IF NOT EXISTS `{{PREFIX}}migrations` (
  `version` VARCHAR(32) NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `checksum` CHAR(64) NOT NULL,
  `applied_at` DATETIME NOT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}rate_limits` (
  `bucket_key` VARCHAR(191) NOT NULL,
  `hits` INT UNSIGNED NOT NULL DEFAULT 0,
  `window_expires_at` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`bucket_key`),
  KEY `idx_cms_rl_expires` (`window_expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}branches` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name_en` VARCHAR(191) NOT NULL,
  `name_ar` VARCHAR(191) NOT NULL,
  `address_en` TEXT NOT NULL,
  `address_ar` TEXT NOT NULL,
  `phone` VARCHAR(40) NOT NULL,
  `whatsapp` VARCHAR(40) NULL,
  `maps_embed_placeholder` TEXT NULL,
  `working_hours_json` LONGTEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_branches_active_primary` (`is_active`, `is_primary`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}doctors` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `wp_user_id` BIGINT UNSIGNED NULL,
  `branch_id` BIGINT UNSIGNED NULL,
  `full_name_en` VARCHAR(191) NOT NULL,
  `full_name_ar` VARCHAR(191) NOT NULL,
  `specialty_en` VARCHAR(191) NOT NULL,
  `specialty_ar` VARCHAR(191) NOT NULL,
  `bio_en` TEXT NULL,
  `bio_ar` TEXT NULL,
  `qualifications_placeholder` LONGTEXT NULL,
  `experience_placeholder` TEXT NULL,
  `achievements_placeholder` LONGTEXT NULL,
  `consultation_duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `consultation_fee` DECIMAL(10,2) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cms_doctors_wp_user` (`wp_user_id`),
  KEY `idx_cms_doctors_branch` (`branch_id`),
  KEY `idx_cms_doctors_active_default` (`is_active`, `is_default`),
  CONSTRAINT `fk_cms_doctors_branch` FOREIGN KEY (`branch_id`) REFERENCES `{{PREFIX}}branches` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}patients` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_code` VARCHAR(40) NOT NULL,
  `wp_user_id` BIGINT UNSIGNED NULL,
  `primary_doctor_id` BIGINT UNSIGNED NULL,
  `branch_id` BIGINT UNSIGNED NULL,
  `full_name` VARCHAR(191) NOT NULL,
  `date_of_birth` DATE NULL,
  `gender` VARCHAR(20) NOT NULL DEFAULT 'unspecified',
  `phone` VARCHAR(40) NOT NULL,
  `email` VARCHAR(191) NULL,
  `address` TEXT NULL,
  `emergency_contact_name` VARCHAR(191) NULL,
  `emergency_contact_phone` VARCHAR(40) NULL,
  `national_id_last4` VARCHAR(4) NULL,
  `classification` VARCHAR(20) NOT NULL DEFAULT 'new',
  `account_status` VARCHAR(20) NOT NULL DEFAULT 'active',
  `is_synthetic_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `registered_at` DATETIME NOT NULL,
  `archived_at` DATETIME NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cms_patients_code` (`patient_code`),
  KEY `idx_cms_patients_phone` (`phone`),
  KEY `idx_cms_patients_name` (`full_name`),
  KEY `idx_cms_patients_email` (`email`),
  KEY `idx_cms_patients_wp_user` (`wp_user_id`),
  KEY `idx_cms_patients_doctor_branch` (`primary_doctor_id`, `branch_id`),
  CONSTRAINT `fk_cms_patients_doctor` FOREIGN KEY (`primary_doctor_id`) REFERENCES `{{PREFIX}}doctors` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cms_patients_branch` FOREIGN KEY (`branch_id`) REFERENCES `{{PREFIX}}branches` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}appointments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_code` VARCHAR(40) NOT NULL,
  `patient_id` BIGINT UNSIGNED NULL,
  `doctor_id` BIGINT UNSIGNED NOT NULL,
  `branch_id` BIGINT UNSIGNED NULL,
  `patient_name_snapshot` VARCHAR(191) NOT NULL,
  `patient_phone_snapshot` VARCHAR(40) NOT NULL,
  `patient_email_snapshot` VARCHAR(191) NULL,
  `appointment_date` DATE NOT NULL,
  `start_time` CHAR(5) NOT NULL,
  `end_time` CHAR(5) NOT NULL,
  `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `visit_type` VARCHAR(30) NOT NULL DEFAULT 'consultation',
  `status` VARCHAR(24) NOT NULL DEFAULT 'pending',
  `is_waiting_list` TINYINT(1) NOT NULL DEFAULT 0,
  `active_slot_key` VARCHAR(120) AS (IF(`is_waiting_list` = 0 AND `status` <> 'cancelled', CONCAT(`doctor_id`, '#', `appointment_date`, '#', `start_time`), NULL)) STORED,
  `reason` TEXT NULL,
  `reception_notes` TEXT NULL,
  `created_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cms_booking_code` (`booking_code`),
  UNIQUE KEY `uq_cms_active_slot` (`active_slot_key`),
  KEY `idx_cms_appts_date` (`appointment_date`),
  KEY `idx_cms_appts_doctor_date` (`doctor_id`, `appointment_date`),
  KEY `idx_cms_appts_patient` (`patient_id`),
  KEY `idx_cms_appts_branch_date` (`branch_id`, `appointment_date`),
  CONSTRAINT `fk_cms_appts_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cms_appts_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `{{PREFIX}}doctors` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cms_appts_branch` FOREIGN KEY (`branch_id`) REFERENCES `{{PREFIX}}branches` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}medical_histories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` BIGINT UNSIGNED NOT NULL,
  `previous_diseases` TEXT NULL,
  `chronic_conditions` TEXT NULL,
  `previous_surgeries` TEXT NULL,
  `family_history` TEXT NULL,
  `allergies` TEXT NULL,
  `current_medications` TEXT NULL,
  `smoking_status` VARCHAR(24) NULL,
  `additional_notes` TEXT NULL,
  `updated_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cms_history_patient` (`patient_id`),
  CONSTRAINT `fk_cms_history_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}visits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `visit_code` VARCHAR(40) NOT NULL,
  `patient_id` BIGINT UNSIGNED NOT NULL,
  `doctor_id` BIGINT UNSIGNED NOT NULL,
  `appointment_id` BIGINT UNSIGNED NULL,
  `visit_date` DATETIME NOT NULL,
  `chief_complaint` TEXT NOT NULL,
  `symptoms` TEXT NULL,
  `clinical_examination` TEXT NULL,
  `treatment_plan` TEXT NULL,
  `doctor_notes` TEXT NULL,
  `addendums_json` LONGTEXT NULL,
  `follow_up_date` DATE NULL,
  `is_locked` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cms_visit_code` (`visit_code`),
  KEY `idx_cms_visits_patient` (`patient_id`),
  KEY `idx_cms_visits_date` (`visit_date`),
  KEY `idx_cms_visits_doctor` (`doctor_id`),
  CONSTRAINT `fk_cms_visits_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cms_visits_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `{{PREFIX}}doctors` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cms_visits_appt` FOREIGN KEY (`appointment_id`) REFERENCES `{{PREFIX}}appointments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}vital_signs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` BIGINT UNSIGNED NOT NULL,
  `visit_id` BIGINT UNSIGNED NULL,
  `blood_pressure_systolic` SMALLINT UNSIGNED NULL,
  `blood_pressure_diastolic` SMALLINT UNSIGNED NULL,
  `heart_rate` SMALLINT UNSIGNED NULL,
  `temperature_c` DECIMAL(4,1) NULL,
  `respiratory_rate` SMALLINT UNSIGNED NULL,
  `oxygen_saturation` TINYINT UNSIGNED NULL,
  `weight_kg` DECIMAL(5,1) NULL,
  `height_cm` DECIMAL(5,1) NULL,
  `bmi` DECIMAL(4,1) NULL,
  `recorded_by_user_id` BIGINT UNSIGNED NULL,
  `recorded_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_vitals_patient` (`patient_id`, `recorded_at`),
  KEY `idx_cms_vitals_visit` (`visit_id`),
  CONSTRAINT `fk_cms_vitals_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cms_vitals_visit` FOREIGN KEY (`visit_id`) REFERENCES `{{PREFIX}}visits` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}diagnoses` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` BIGINT UNSIGNED NOT NULL,
  `visit_id` BIGINT UNSIGNED NOT NULL,
  `doctor_id` BIGINT UNSIGNED NOT NULL,
  `icd_code` VARCHAR(40) NULL,
  `title` VARCHAR(255) NOT NULL,
  `severity` VARCHAR(24) NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'active',
  `notes` TEXT NULL,
  `diagnosed_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_dx_patient` (`patient_id`),
  KEY `idx_cms_dx_visit` (`visit_id`),
  CONSTRAINT `fk_cms_dx_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cms_dx_visit` FOREIGN KEY (`visit_id`) REFERENCES `{{PREFIX}}visits` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cms_dx_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `{{PREFIX}}doctors` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}prescriptions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `prescription_code` VARCHAR(40) NOT NULL,
  `patient_id` BIGINT UNSIGNED NOT NULL,
  `visit_id` BIGINT UNSIGNED NULL,
  `doctor_id` BIGINT UNSIGNED NOT NULL,
  `general_instructions` TEXT NULL,
  `prescribed_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cms_rx_code` (`prescription_code`),
  KEY `idx_cms_rx_patient` (`patient_id`),
  KEY `idx_cms_rx_visit` (`visit_id`),
  CONSTRAINT `fk_cms_rx_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cms_rx_visit` FOREIGN KEY (`visit_id`) REFERENCES `{{PREFIX}}visits` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cms_rx_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `{{PREFIX}}doctors` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}prescription_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `prescription_id` BIGINT UNSIGNED NOT NULL,
  `medication_name` VARCHAR(200) NOT NULL,
  `dosage` VARCHAR(120) NOT NULL,
  `frequency` VARCHAR(120) NOT NULL,
  `duration` VARCHAR(120) NOT NULL,
  `instructions` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_rx_items_rx` (`prescription_id`),
  CONSTRAINT `fk_cms_rx_items_rx` FOREIGN KEY (`prescription_id`) REFERENCES `{{PREFIX}}prescriptions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}lab_orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` BIGINT UNSIGNED NOT NULL,
  `visit_id` BIGINT UNSIGNED NULL,
  `doctor_id` BIGINT UNSIGNED NULL,
  `test_name` VARCHAR(200) NOT NULL,
  `priority` VARCHAR(20) NOT NULL DEFAULT 'routine',
  `status` VARCHAR(24) NOT NULL DEFAULT 'requested',
  `requested_at` DATETIME NOT NULL,
  `notes` TEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_lab_orders_patient` (`patient_id`),
  KEY `idx_cms_lab_orders_status` (`status`),
  CONSTRAINT `fk_cms_lab_orders_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cms_lab_orders_visit` FOREIGN KEY (`visit_id`) REFERENCES `{{PREFIX}}visits` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cms_lab_orders_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `{{PREFIX}}doctors` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}lab_results` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` BIGINT UNSIGNED NOT NULL,
  `lab_order_id` BIGINT UNSIGNED NULL,
  `visit_id` BIGINT UNSIGNED NULL,
  `test_name` VARCHAR(200) NOT NULL,
  `result_value` VARCHAR(120) NOT NULL,
  `unit` VARCHAR(60) NULL,
  `reference_range` VARCHAR(120) NULL,
  `flag` VARCHAR(20) NOT NULL DEFAULT 'normal',
  `result_date` DATE NOT NULL,
  `doctor_comments` TEXT NULL,
  `reviewed_by_doctor_id` BIGINT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `uploaded_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_lab_results_patient` (`patient_id`, `result_date`),
  KEY `idx_cms_lab_results_order` (`lab_order_id`),
  CONSTRAINT `fk_cms_lab_results_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cms_lab_results_order` FOREIGN KEY (`lab_order_id`) REFERENCES `{{PREFIX}}lab_orders` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cms_lab_results_visit` FOREIGN KEY (`visit_id`) REFERENCES `{{PREFIX}}visits` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cms_lab_results_doctor` FOREIGN KEY (`reviewed_by_doctor_id`) REFERENCES `{{PREFIX}}doctors` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}attachments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `public_id` CHAR(36) NOT NULL,
  `patient_id` BIGINT UNSIGNED NULL,
  `visit_id` BIGINT UNSIGNED NULL,
  `lab_result_id` BIGINT UNSIGNED NULL,
  `uploaded_by_user_id` BIGINT UNSIGNED NOT NULL,
  `original_name` VARCHAR(200) NOT NULL,
  `stored_filename` VARCHAR(120) NOT NULL,
  `storage_provider` VARCHAR(32) NOT NULL DEFAULT 'local_protected',
  `storage_mode` VARCHAR(40) NOT NULL DEFAULT 'unverified',
  `sha256` CHAR(64) NOT NULL,
  `mime_type` VARCHAR(80) NOT NULL,
  `size_bytes` INT UNSIGNED NOT NULL,
  `category` VARCHAR(40) NOT NULL DEFAULT 'medical_document',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cms_attachments_public_id` (`public_id`),
  KEY `idx_cms_attachments_patient` (`patient_id`),
  KEY `idx_cms_attachments_visit` (`visit_id`),
  KEY `idx_cms_attachments_lab` (`lab_result_id`),
  CONSTRAINT `fk_cms_attachments_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cms_attachments_visit` FOREIGN KEY (`visit_id`) REFERENCES `{{PREFIX}}visits` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cms_attachments_lab` FOREIGN KEY (`lab_result_id`) REFERENCES `{{PREFIX}}lab_results` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}conversations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` BIGINT UNSIGNED NOT NULL,
  `doctor_id` BIGINT UNSIGNED NULL,
  `subject` VARCHAR(200) NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'open',
  `last_message_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_conv_patient` (`patient_id`),
  KEY `idx_cms_conv_doctor_last` (`doctor_id`, `last_message_at`),
  CONSTRAINT `fk_cms_conv_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cms_conv_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `{{PREFIX}}doctors` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}conversation_participants` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversation_id` BIGINT UNSIGNED NOT NULL,
  `wp_user_id` BIGINT UNSIGNED NOT NULL,
  `last_read_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cms_conv_participant` (`conversation_id`, `wp_user_id`),
  KEY `idx_cms_conv_part_user` (`wp_user_id`),
  CONSTRAINT `fk_cms_conv_part_conv` FOREIGN KEY (`conversation_id`) REFERENCES `{{PREFIX}}conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversation_id` BIGINT UNSIGNED NOT NULL,
  `sender_user_id` BIGINT UNSIGNED NOT NULL,
  `body` TEXT NOT NULL,
  `attachment_id` BIGINT UNSIGNED NULL,
  `is_read_by_doctor` TINYINT(1) NOT NULL DEFAULT 0,
  `is_read_by_patient` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_messages_conv_created` (`conversation_id`, `created_at`),
  CONSTRAINT `fk_cms_messages_conv` FOREIGN KEY (`conversation_id`) REFERENCES `{{PREFIX}}conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cms_messages_att` FOREIGN KEY (`attachment_id`) REFERENCES `{{PREFIX}}attachments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}follow_ups` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` BIGINT UNSIGNED NOT NULL,
  `doctor_id` BIGINT UNSIGNED NULL,
  `previous_visit_id` BIGINT UNSIGNED NULL,
  `due_date` DATE NOT NULL,
  `reason` TEXT NOT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'scheduled',
  `reminder_sent` TINYINT(1) NOT NULL DEFAULT 0,
  `notes` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_follow_ups_due` (`due_date`, `status`),
  KEY `idx_cms_follow_ups_patient` (`patient_id`),
  CONSTRAINT `fk_cms_follow_ups_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cms_follow_ups_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `{{PREFIX}}doctors` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cms_follow_ups_visit` FOREIGN KEY (`previous_visit_id`) REFERENCES `{{PREFIX}}visits` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `wp_user_id` BIGINT UNSIGNED NOT NULL,
  `type` VARCHAR(32) NOT NULL,
  `title_ar` VARCHAR(191) NOT NULL,
  `title_en` VARCHAR(191) NOT NULL,
  `body_ar` TEXT NULL,
  `body_en` TEXT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `link_target` VARCHAR(120) NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_notif_user_read` (`wp_user_id`, `is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}patient_consents` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` BIGINT UNSIGNED NOT NULL,
  `consent_type` VARCHAR(60) NOT NULL,
  `consent_version` VARCHAR(20) NOT NULL DEFAULT '1.0',
  `accepted` TINYINT(1) NOT NULL DEFAULT 0,
  `accepted_at` DATETIME NULL,
  `revoked_at` DATETIME NULL,
  `source` VARCHAR(40) NOT NULL DEFAULT 'patient_portal',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_consents_patient_type` (`patient_id`, `consent_type`, `created_at`),
  CONSTRAINT `fk_cms_consents_patient` FOREIGN KEY (`patient_id`) REFERENCES `{{PREFIX}}patients` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_user_id` BIGINT UNSIGNED NULL,
  `actor_email` VARCHAR(191) NULL,
  `actor_role` VARCHAR(40) NULL,
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(60) NOT NULL,
  `entity_id` VARCHAR(64) NULL,
  `metadata_json` LONGTEXT NULL,
  `ip_hash` CHAR(64) NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_audit_created` (`created_at`),
  KEY `idx_cms_audit_entity` (`entity_type`, `entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}clinic_settings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(100) NOT NULL,
  `value_json` LONGTEXT NOT NULL,
  `updated_by_user_id` BIGINT UNSIGNED NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cms_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{PREFIX}}contact_inquiries` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(191) NOT NULL,
  `phone` VARCHAR(40) NOT NULL,
  `email` VARCHAR(191) NULL,
  `message` TEXT NOT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'new',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cms_inquiries_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
