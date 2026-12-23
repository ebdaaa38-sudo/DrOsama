<?php

declare(strict_types=1);

namespace ClinicCMS\Security;

use ClinicCMS\Core\Database;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Central RBAC, patient ownership, doctor/branch isolation, and receptionist EMR lock.
 *
 * Mirrors the exact Phase P0 policy rules from src/lib/access-control.ts.
 * Since MySQL does not provide Row-Level Security (RLS), EVERY repository query must
 * enforce checks through this class.
 *
 * Pure policy evaluation (`evaluate_patient_access`) accepts plain arrays so it can be
 * unit-tested directly under standalone PHP without booting WordPress or MySQL.
 */
final class AccessControl
{
    public const INTENT_BASIC_DEMOGRAPHICS = 'basic_demographics';
    public const INTENT_CLINICAL_READ      = 'clinical_read';
    public const INTENT_CLINICAL_WRITE     = 'clinical_write';
    public const INTENT_ARCHIVE            = 'archive';

    /**
     * Pure deterministic policy check (testable with zero DB/WP dependencies).
     *
     * @param array{user_id: int, role: string, is_active: bool, doctor_id?: int|null, doctor_branch_id?: int|null} $actor
     * @param array{id: int, wp_user_id?: int|null, primary_doctor_id?: int|null, branch_id?: int|null} $patient
     */
    public static function evaluate_patient_access(array $actor, array $patient, string $intent): bool
    {
        if (empty($actor['is_active']) || (int) ($actor['user_id'] ?? 0) <= 0) {
            return false;
        }

        $role = (string) ($actor['role'] ?? 'none');

        // Plain WordPress admins without explicit `cms_super_admin` have role === 'none' and are DENIED.
        if ($role === 'super_admin') {
            return in_array($intent, [
                self::INTENT_BASIC_DEMOGRAPHICS,
                self::INTENT_CLINICAL_READ,
                self::INTENT_CLINICAL_WRITE,
                self::INTENT_ARCHIVE,
            ], true);
        }

        if ($role === 'receptionist') {
            return $intent === self::INTENT_BASIC_DEMOGRAPHICS;
        }

        if ($role === 'patient') {
            $owner_id = isset($patient['wp_user_id']) ? (int) $patient['wp_user_id'] : 0;
            if ($owner_id <= 0 || $owner_id !== (int) $actor['user_id']) {
                return false;
            }
            return in_array($intent, [self::INTENT_BASIC_DEMOGRAPHICS, self::INTENT_CLINICAL_READ], true);
        }

        if ($role === 'doctor') {
            $actor_doc_id = isset($actor['doctor_id']) ? (int) $actor['doctor_id'] : 0;
            if ($actor_doc_id <= 0) {
                // Unlinked doctor accounts cannot access any patient record
                return false;
            }
            $pat_doc_id = isset($patient['primary_doctor_id']) ? (int) $patient['primary_doctor_id'] : 0;
            $actor_branch_id = isset($actor['doctor_branch_id']) ? (int) $actor['doctor_branch_id'] : 0;
            $pat_branch_id = isset($patient['branch_id']) ? (int) $patient['branch_id'] : 0;

            $assigned_to_doctor = ($pat_doc_id > 0 && $pat_doc_id === $actor_doc_id);
            $in_authorized_branch = ($actor_branch_id > 0 && $pat_branch_id > 0 && $pat_branch_id === $actor_branch_id);

            return $assigned_to_doctor || $in_authorized_branch;
        }

        return false;
    }

    /**
     * Resolves WP user + linked doctor scope for live authorization checks.
     *
     * @return array{user_id: int, role: string, is_active: bool, doctor_id: int|null, doctor_branch_id: int|null}
     */
    public static function actor_context(?\WP_User $user): array
    {
        if (!$user || !$user->exists()) {
            return ['user_id' => 0, 'role' => 'none', 'is_active' => false, 'doctor_id' => null, 'doctor_branch_id' => null];
        }

        $active_meta = get_user_meta($user->ID, 'cms_account_active', true);
        $is_active = ($active_meta !== '0');
        $role = Roles::user_clinic_role($user);
        $doctor_id = null;
        $doctor_branch_id = null;

        if ($role === 'doctor') {
            $scope = self::doctor_scope_for_user($user->ID);
            $doctor_id = $scope['doctor_id'];
            $doctor_branch_id = $scope['branch_id'];
        }

        return [
            'user_id'          => (int) $user->ID,
            'role'             => $role,
            'is_active'        => $is_active,
            'doctor_id'        => $doctor_id,
            'doctor_branch_id' => $doctor_branch_id,
        ];
    }

    /**
     * @return array{doctor_id: int|null, branch_id: int|null, linked: bool}
     */
    public static function doctor_scope_for_user(int $wp_user_id): array
    {
        global $wpdb;
        $tbl = Database::table('doctors');
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT id, branch_id FROM `{$tbl}` WHERE wp_user_id = %d AND is_active = 1 LIMIT 1", $wp_user_id),
            ARRAY_A
        );
        if (!$row) {
            return ['doctor_id' => null, 'branch_id' => null, 'linked' => false];
        }
        return [
            'doctor_id' => (int) $row['id'],
            'branch_id' => $row['branch_id'] !== null ? (int) $row['branch_id'] : null,
            'linked'    => true,
        ];
    }

    /**
     * @param array<string, mixed> $patient_row
     */
    public static function can_access_patient(?\WP_User $user, array $patient_row, string $intent): bool
    {
        $actor = self::actor_context($user);
        $patient = [
            'id'                => (int) ($patient_row['id'] ?? 0),
            'wp_user_id'        => isset($patient_row['wp_user_id']) ? (int) $patient_row['wp_user_id'] : null,
            'primary_doctor_id' => isset($patient_row['primary_doctor_id']) ? (int) $patient_row['primary_doctor_id'] : null,
            'branch_id'         => isset($patient_row['branch_id']) ? (int) $patient_row['branch_id'] : null,
        ];
        return self::evaluate_patient_access($actor, $patient, $intent);
    }

    /**
     * Pure check for whether a conversation participant or authorized clinical user can view a thread.
     *
     * @param array{user_id: int, role: string, is_active: bool, doctor_id?: int|null, doctor_branch_id?: int|null} $actor
     * @param array{id: int, wp_user_id?: int|null, primary_doctor_id?: int|null, branch_id?: int|null} $patient
     * @param array<int, int> $participant_user_ids
     */
    public static function evaluate_conversation_access(array $actor, array $patient, array $participant_user_ids): bool
    {
        if (empty($actor['is_active']) || ($actor['role'] ?? 'none') === 'receptionist') {
            return false;
        }
        if (($actor['role'] ?? '') === 'patient') {
            return self::evaluate_patient_access($actor, $patient, self::INTENT_CLINICAL_READ);
        }
        if (($actor['role'] ?? '') === 'doctor') {
            return self::evaluate_patient_access($actor, $patient, self::INTENT_CLINICAL_READ)
                || in_array((int) $actor['user_id'], $participant_user_ids, true);
        }
        return ($actor['role'] ?? '') === 'super_admin';
    }
}
