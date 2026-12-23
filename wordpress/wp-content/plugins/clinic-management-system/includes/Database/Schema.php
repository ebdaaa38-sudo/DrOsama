<?php

declare(strict_types=1);

namespace ClinicCMS\Database;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Authoritative 24-table MySQL InnoDB schema for Clinic Management System.
 * Reconciled with PostgreSQL src/db/schema.ts (see wordpress/SCHEMA_RECONCILIATION.md):
 *   - 22 domain tables (roles & profiles merged into native WordPress auth)
 *   -  2 infrastructure tables (rate_limits, migrations)
 */
final class Schema
{
    /**
     * Returns ordered CREATE TABLE statements (parent tables before children).
     * Placeholder {{PREFIX}} is replaced with {$wpdb->prefix}cms_.
     *
     * @return array<string, string> short_table_name => SQL DDL
     */
    public static function tables_sql(string $prefix, string $collate, bool $include_generated_slot_col = true): array
    {
        $slot_col_ddl = $include_generated_slot_col
            ? "active_slot_key VARCHAR(120) AS (IF(is_waiting_list = 0 AND status <> 'cancelled', CONCAT(doctor_id, '#', appointment_date, '#', start_time), NULL)) STORED,\n"
            : "active_slot_key VARCHAR(120) NULL DEFAULT NULL,\n";

        return [
            'migrations' => "CREATE TABLE IF NOT EXISTS `{$prefix}migrations` (
                `version` VARCHAR(32) NOT NULL,
                `description` VARCHAR(255) NOT NULL,
                `checksum` CHAR(64) NOT NULL,
                `applied_at` DATETIME NOT NULL,
                PRIMARY KEY (`version`)
            ) ENGINE=InnoDB {$collate};",

            'rate_limits' => "CREATE TABLE IF NOT EXISTS `{$prefix}rate_limits` (
                `bucket_key` VARCHAR(191) NOT NULL,
                `hits` INT UNSIGNED NOT NULL DEFAULT 0,
                `window_expires_at` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`bucket_key`),
                KEY `idx_cms_rl_expires` (`window_expires_at`)
            ) ENGINE=InnoDB {$collate};",

            'branches' => "CREATE TABLE IF NOT EXISTS `{$prefix}branches` (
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
            ) ENGINE=InnoDB {$collate};",

            'doctors' => "CREATE TABLE IF NOT EXISTS `{$prefix}doctors` (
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
                KEY `idx_cms_doctors_active_default` (`is_active`, `is_default`)
            ) ENGINE=InnoDB {$collate};",

            'patients' => "CREATE TABLE IF NOT EXISTS `{$prefix}patients` (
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
                UNIQUE KEY `uq_cms_patients_wp_user` (`wp_user_id`),
                KEY `idx_cms_patients_doctor_branch` (`primary_doctor_id`, `branch_id`)
            ) ENGINE=InnoDB {$collate};",

            'appointments' => "CREATE TABLE IF NOT EXISTS `{$prefix}appointments` (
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
                {$slot_col_ddl}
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
                KEY `idx_cms_appts_branch_date` (`branch_id`, `appointment_date`)
            ) ENGINE=InnoDB {$collate};",

            'medical_histories' => "CREATE TABLE IF NOT EXISTS `{$prefix}medical_histories` (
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
                UNIQUE KEY `uq_cms_history_patient` (`patient_id`)
            ) ENGINE=InnoDB {$collate};",

            'visits' => "CREATE TABLE IF NOT EXISTS `{$prefix}visits` (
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
                KEY `idx_cms_visits_doctor` (`doctor_id`)
            ) ENGINE=InnoDB {$collate};",

            'vital_signs' => "CREATE TABLE IF NOT EXISTS `{$prefix}vital_signs` (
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
                KEY `idx_cms_vitals_visit` (`visit_id`)
            ) ENGINE=InnoDB {$collate};",

            'diagnoses' => "CREATE TABLE IF NOT EXISTS `{$prefix}diagnoses` (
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
                KEY `idx_cms_dx_visit` (`visit_id`)
            ) ENGINE=InnoDB {$collate};",

            'prescriptions' => "CREATE TABLE IF NOT EXISTS `{$prefix}prescriptions` (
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
                KEY `idx_cms_rx_visit` (`visit_id`)
            ) ENGINE=InnoDB {$collate};",

            'prescription_items' => "CREATE TABLE IF NOT EXISTS `{$prefix}prescription_items` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `prescription_id` BIGINT UNSIGNED NOT NULL,
                `medication_name` VARCHAR(200) NOT NULL,
                `dosage` VARCHAR(120) NOT NULL,
                `frequency` VARCHAR(120) NOT NULL,
                `duration` VARCHAR(120) NOT NULL,
                `instructions` TEXT NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_cms_rx_items_rx` (`prescription_id`)
            ) ENGINE=InnoDB {$collate};",

            'lab_orders' => "CREATE TABLE IF NOT EXISTS `{$prefix}lab_orders` (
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
                KEY `idx_cms_lab_orders_status` (`status`)
            ) ENGINE=InnoDB {$collate};",

            'lab_results' => "CREATE TABLE IF NOT EXISTS `{$prefix}lab_results` (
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
                KEY `idx_cms_lab_results_order` (`lab_order_id`)
            ) ENGINE=InnoDB {$collate};",

            'attachments' => "CREATE TABLE IF NOT EXISTS `{$prefix}attachments` (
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
                KEY `idx_cms_attachments_lab` (`lab_result_id`)
            ) ENGINE=InnoDB {$collate};",

            'conversations' => "CREATE TABLE IF NOT EXISTS `{$prefix}conversations` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `patient_id` BIGINT UNSIGNED NOT NULL,
                `doctor_id` BIGINT UNSIGNED NULL,
                `subject` VARCHAR(200) NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'open',
                `last_message_at` DATETIME NOT NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_cms_conv_patient` (`patient_id`),
                KEY `idx_cms_conv_doctor_last` (`doctor_id`, `last_message_at`)
            ) ENGINE=InnoDB {$collate};",

            'conversation_participants' => "CREATE TABLE IF NOT EXISTS `{$prefix}conversation_participants` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `conversation_id` BIGINT UNSIGNED NOT NULL,
                `wp_user_id` BIGINT UNSIGNED NOT NULL,
                `last_read_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_cms_conv_participant` (`conversation_id`, `wp_user_id`),
                KEY `idx_cms_conv_part_user` (`wp_user_id`)
            ) ENGINE=InnoDB {$collate};",

            'messages' => "CREATE TABLE IF NOT EXISTS `{$prefix}messages` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `conversation_id` BIGINT UNSIGNED NOT NULL,
                `sender_user_id` BIGINT UNSIGNED NOT NULL,
                `body` TEXT NOT NULL,
                `attachment_id` BIGINT UNSIGNED NULL,
                `is_read_by_doctor` TINYINT(1) NOT NULL DEFAULT 0,
                `is_read_by_patient` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_cms_messages_conv_created` (`conversation_id`, `created_at`)
            ) ENGINE=InnoDB {$collate};",

            'follow_ups' => "CREATE TABLE IF NOT EXISTS `{$prefix}follow_ups` (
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
                KEY `idx_cms_follow_ups_patient` (`patient_id`)
            ) ENGINE=InnoDB {$collate};",

            'notifications' => "CREATE TABLE IF NOT EXISTS `{$prefix}notifications` (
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
            ) ENGINE=InnoDB {$collate};",

            'patient_consents' => "CREATE TABLE IF NOT EXISTS `{$prefix}patient_consents` (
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
                KEY `idx_cms_consents_patient_type` (`patient_id`, `consent_type`, `created_at`)
            ) ENGINE=InnoDB {$collate};",

            'audit_logs' => "CREATE TABLE IF NOT EXISTS `{$prefix}audit_logs` (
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
            ) ENGINE=InnoDB {$collate};",

            'clinic_settings' => "CREATE TABLE IF NOT EXISTS `{$prefix}clinic_settings` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `setting_key` VARCHAR(100) NOT NULL,
                `value_json` LONGTEXT NOT NULL,
                `updated_by_user_id` BIGINT UNSIGNED NULL,
                `updated_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_cms_settings_key` (`setting_key`)
            ) ENGINE=InnoDB {$collate};",

            'contact_inquiries' => "CREATE TABLE IF NOT EXISTS `{$prefix}contact_inquiries` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `full_name` VARCHAR(191) NOT NULL,
                `phone` VARCHAR(40) NOT NULL,
                `email` VARCHAR(191) NULL,
                `message` TEXT NOT NULL,
                `status` VARCHAR(24) NOT NULL DEFAULT 'new',
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_cms_inquiries_status` (`status`, `created_at`)
            ) ENGINE=InnoDB {$collate};",
        ];
    }

    /**
     * Foreign key definitions applied defensively after table creation.
     *
     * @return array<int, array{table: string, name: string, column: string, ref_table: string, ref_column: string, on_delete: string, is_wp_users?: bool}>
     */
    public static function foreign_keys(): array
    {
        return [
            ['table' => 'doctors', 'name' => 'fk_cms_doctors_branch', 'column' => 'branch_id', 'ref_table' => 'branches', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'patients', 'name' => 'fk_cms_patients_doctor', 'column' => 'primary_doctor_id', 'ref_table' => 'doctors', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'patients', 'name' => 'fk_cms_patients_branch', 'column' => 'branch_id', 'ref_table' => 'branches', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'appointments', 'name' => 'fk_cms_appts_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'appointments', 'name' => 'fk_cms_appts_doctor', 'column' => 'doctor_id', 'ref_table' => 'doctors', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'appointments', 'name' => 'fk_cms_appts_branch', 'column' => 'branch_id', 'ref_table' => 'branches', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'medical_histories', 'name' => 'fk_cms_history_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'CASCADE'],
            ['table' => 'visits', 'name' => 'fk_cms_visits_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'visits', 'name' => 'fk_cms_visits_doctor', 'column' => 'doctor_id', 'ref_table' => 'doctors', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'visits', 'name' => 'fk_cms_visits_appt', 'column' => 'appointment_id', 'ref_table' => 'appointments', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'vital_signs', 'name' => 'fk_cms_vitals_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'vital_signs', 'name' => 'fk_cms_vitals_visit', 'column' => 'visit_id', 'ref_table' => 'visits', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'diagnoses', 'name' => 'fk_cms_dx_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'diagnoses', 'name' => 'fk_cms_dx_visit', 'column' => 'visit_id', 'ref_table' => 'visits', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'diagnoses', 'name' => 'fk_cms_dx_doctor', 'column' => 'doctor_id', 'ref_table' => 'doctors', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'prescriptions', 'name' => 'fk_cms_rx_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'prescriptions', 'name' => 'fk_cms_rx_visit', 'column' => 'visit_id', 'ref_table' => 'visits', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'prescriptions', 'name' => 'fk_cms_rx_doctor', 'column' => 'doctor_id', 'ref_table' => 'doctors', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'prescription_items', 'name' => 'fk_cms_rx_items_rx', 'column' => 'prescription_id', 'ref_table' => 'prescriptions', 'ref_column' => 'id', 'on_delete' => 'CASCADE'],
            ['table' => 'lab_orders', 'name' => 'fk_cms_lab_orders_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'lab_orders', 'name' => 'fk_cms_lab_orders_visit', 'column' => 'visit_id', 'ref_table' => 'visits', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'lab_orders', 'name' => 'fk_cms_lab_orders_doctor', 'column' => 'doctor_id', 'ref_table' => 'doctors', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'lab_results', 'name' => 'fk_cms_lab_results_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'lab_results', 'name' => 'fk_cms_lab_results_order', 'column' => 'lab_order_id', 'ref_table' => 'lab_orders', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'lab_results', 'name' => 'fk_cms_lab_results_visit', 'column' => 'visit_id', 'ref_table' => 'visits', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'lab_results', 'name' => 'fk_cms_lab_results_doctor', 'column' => 'reviewed_by_doctor_id', 'ref_table' => 'doctors', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'attachments', 'name' => 'fk_cms_attachments_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'attachments', 'name' => 'fk_cms_attachments_visit', 'column' => 'visit_id', 'ref_table' => 'visits', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'attachments', 'name' => 'fk_cms_attachments_lab', 'column' => 'lab_result_id', 'ref_table' => 'lab_results', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'conversations', 'name' => 'fk_cms_conv_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'conversations', 'name' => 'fk_cms_conv_doctor', 'column' => 'doctor_id', 'ref_table' => 'doctors', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'conversation_participants', 'name' => 'fk_cms_conv_part_conv', 'column' => 'conversation_id', 'ref_table' => 'conversations', 'ref_column' => 'id', 'on_delete' => 'CASCADE'],
            ['table' => 'messages', 'name' => 'fk_cms_messages_conv', 'column' => 'conversation_id', 'ref_table' => 'conversations', 'ref_column' => 'id', 'on_delete' => 'CASCADE'],
            ['table' => 'messages', 'name' => 'fk_cms_messages_att', 'column' => 'attachment_id', 'ref_table' => 'attachments', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'follow_ups', 'name' => 'fk_cms_follow_ups_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
            ['table' => 'follow_ups', 'name' => 'fk_cms_follow_ups_doctor', 'column' => 'doctor_id', 'ref_table' => 'doctors', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'follow_ups', 'name' => 'fk_cms_follow_ups_visit', 'column' => 'previous_visit_id', 'ref_table' => 'visits', 'ref_column' => 'id', 'on_delete' => 'SET NULL'],
            ['table' => 'patient_consents', 'name' => 'fk_cms_consents_patient', 'column' => 'patient_id', 'ref_table' => 'patients', 'ref_column' => 'id', 'on_delete' => 'RESTRICT'],
        ];
    }

    /**
     * Reverse drop order (children first) for safe rollback.
     *
     * @return array<int, string>
     */
    public static function drop_order(): array
    {
        return array_reverse(array_keys(self::tables_sql('cms_', '')));
    }
}
