<?php

declare(strict_types=1);

namespace ClinicCMS\Security;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Clinic roles and explicit capabilities.
 *
 * CRITICAL SECURITY RULE:
 * Built-in WordPress `administrator` role does NOT automatically receive clinical EMR
 * capabilities (`cms_view_clinical_records`, `cms_edit_clinical_records`, `cms_access_attachments`).
 * Only explicit clinic roles assigned via clinic onboarding or explicit role grant may access records.
 */
final class Roles
{
    public const ROLE_SUPER_ADMIN  = 'cms_super_admin';
    public const ROLE_DOCTOR       = 'cms_doctor';
    public const ROLE_RECEPTIONIST = 'cms_receptionist';
    public const ROLE_PATIENT      = 'cms_patient';

    public const CAP_ACCESS_CLINIC_ADMIN   = 'cms_access_clinic_admin';
    public const CAP_MANAGE_CLINIC_USERS   = 'cms_manage_clinic_users';
    public const CAP_MANAGE_SETTINGS       = 'cms_manage_clinic_settings';
    public const CAP_VIEW_AUDIT_LOGS       = 'cms_view_audit_logs';
    public const CAP_VERIFY_STORAGE        = 'cms_verify_storage_protection';

    public const CAP_VIEW_BASIC_PATIENTS   = 'cms_view_basic_patients';
    public const CAP_REGISTER_PATIENTS     = 'cms_register_patients';
    public const CAP_MANAGE_APPOINTMENTS   = 'cms_manage_appointments';
    public const CAP_MANAGE_INQUIRIES      = 'cms_manage_inquiries';

    public const CAP_VIEW_CLINICAL         = 'cms_view_clinical_records';
    public const CAP_EDIT_CLINICAL         = 'cms_edit_clinical_records';
    public const CAP_ARCHIVE_PATIENTS      = 'cms_archive_patients';
    public const CAP_MANAGE_FOLLOW_UPS     = 'cms_manage_follow_ups';
    public const CAP_MANAGE_CONSENTS       = 'cms_manage_patient_consents';
    public const CAP_CLINIC_MESSAGING      = 'cms_clinic_messaging';
    public const CAP_ACCESS_ATTACHMENTS    = 'cms_access_attachments';

    public const CAP_PATIENT_PORTAL        = 'cms_access_patient_portal';

    /**
     * @return array<string, array{label: string, caps: array<string, bool>}>
     */
    public static function definitions(): array
    {
        return [
            self::ROLE_SUPER_ADMIN => [
                'label' => 'Clinic Super Admin',
                'caps'  => [
                    'read'                        => true,
                    self::CAP_ACCESS_CLINIC_ADMIN => true,
                    self::CAP_MANAGE_CLINIC_USERS => true,
                    self::CAP_MANAGE_SETTINGS     => true,
                    self::CAP_VIEW_AUDIT_LOGS     => true,
                    self::CAP_VERIFY_STORAGE      => true,
                    self::CAP_VIEW_BASIC_PATIENTS => true,
                    self::CAP_REGISTER_PATIENTS   => true,
                    self::CAP_MANAGE_APPOINTMENTS => true,
                    self::CAP_MANAGE_INQUIRIES    => true,
                    self::CAP_VIEW_CLINICAL       => true,
                    self::CAP_EDIT_CLINICAL       => true,
                    self::CAP_ARCHIVE_PATIENTS    => true,
                    self::CAP_MANAGE_FOLLOW_UPS   => true,
                    self::CAP_MANAGE_CONSENTS     => true,
                    self::CAP_CLINIC_MESSAGING    => true,
                    self::CAP_ACCESS_ATTACHMENTS  => true,
                ],
            ],
            self::ROLE_DOCTOR => [
                'label' => 'Clinic Doctor',
                'caps'  => [
                    'read'                        => true,
                    self::CAP_VIEW_BASIC_PATIENTS => true,
                    self::CAP_REGISTER_PATIENTS   => true,
                    self::CAP_MANAGE_APPOINTMENTS => true,
                    self::CAP_VIEW_CLINICAL       => true,
                    self::CAP_EDIT_CLINICAL       => true,
                    self::CAP_ARCHIVE_PATIENTS    => true,
                    self::CAP_MANAGE_FOLLOW_UPS   => true,
                    self::CAP_MANAGE_CONSENTS     => true,
                    self::CAP_CLINIC_MESSAGING    => true,
                    self::CAP_ACCESS_ATTACHMENTS  => true,
                ],
            ],
            self::ROLE_RECEPTIONIST => [
                'label' => 'Clinic Receptionist',
                'caps'  => [
                    'read'                        => true,
                    self::CAP_VIEW_BASIC_PATIENTS => true,
                    self::CAP_REGISTER_PATIENTS   => true,
                    self::CAP_MANAGE_APPOINTMENTS => true,
                    self::CAP_MANAGE_INQUIRIES    => true,
                    // Intentionally NO clinical, consent, messaging, attachment, or archive caps!
                ],
            ],
            self::ROLE_PATIENT => [
                'label' => 'Clinic Patient',
                'caps'  => [
                    'read'                       => true,
                    self::CAP_PATIENT_PORTAL     => true,
                    self::CAP_CLINIC_MESSAGING   => true,
                    self::CAP_ACCESS_ATTACHMENTS => true,
                ],
            ],
        ];
    }

    public static function install_roles(): void
    {
        foreach (self::definitions() as $slug => $def) {
            remove_role($slug);
            add_role($slug, $def['label'], $def['caps']);
        }
    }

    public static function remove_roles(): void
    {
        foreach (array_keys(self::definitions()) as $slug) {
            remove_role($slug);
        }
    }

    /**
     * Resolves the user's explicit clinic role code ('super_admin' | 'doctor' | 'receptionist' | 'patient' | 'none').
     * Built-in WordPress `administrator` without an explicit clinic role returns 'none' (no silent clinical escalation).
     */
    public static function user_clinic_role(?\WP_User $user): string
    {
        if (!$user || !$user->exists()) {
            return 'none';
        }
        $roles = (array) $user->roles;
        if (in_array(self::ROLE_SUPER_ADMIN, $roles, true)) {
            return 'super_admin';
        }
        if (in_array(self::ROLE_DOCTOR, $roles, true)) {
            return 'doctor';
        }
        if (in_array(self::ROLE_RECEPTIONIST, $roles, true)) {
            return 'receptionist';
        }
        if (in_array(self::ROLE_PATIENT, $roles, true)) {
            return 'patient';
        }
        return 'none';
    }

    public static function assign_clinic_role(int $wp_user_id, string $short_role): bool
    {
        $map = [
            'super_admin'  => self::ROLE_SUPER_ADMIN,
            'doctor'       => self::ROLE_DOCTOR,
            'receptionist' => self::ROLE_RECEPTIONIST,
            'patient'      => self::ROLE_PATIENT,
        ];
        if (!isset($map[$short_role])) {
            return false;
        }
        $user = get_userdata($wp_user_id);
        if (!$user) {
            return false;
        }
        foreach (array_values($map) as $slug) {
            $user->remove_role($slug);
        }
        $user->add_role($map[$short_role]);
        return true;
    }
}
