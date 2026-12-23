<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Attachments;

use ClinicCMS\Core\Config;
use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Modules\Consents\ConsentService;
use ClinicCMS\Modules\Patients\PatientService;
use ClinicCMS\Security\AccessControl;
use ClinicCMS\Security\Auth;
use ClinicCMS\Security\RateLimiter;
use ClinicCMS\Security\Roles;
use ClinicCMS\Security\StorageGuard;
use ClinicCMS\Security\UploadValidator;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Protected medical attachment uploads & authenticated streaming downloads.
 *
 * FAIL-CLOSED:
 * Both upload AND download are BLOCKED until `StorageGuard::is_verified_private()` returns true.
 * Maximum file size: 5 MB (safely below InfinityFree's 10 MB hard filesystem limit).
 */
final class AttachmentService
{
    public const ALLOWED_CATEGORIES = ['lab_report', 'prescription_scan', 'message_attachment', 'medical_document'];

    /**
     * Verifies a stored file's SHA-256 integrity against the recorded checksum using constant-time hash_equals().
     * Never returns internal filesystem paths in error reasons.
     *
     * @return array{ok: bool, reason?: string}
     */
    public static function verify_file_integrity(string $file_path, string $expected_sha256): array
    {
        $expected = strtolower(trim($expected_sha256));
        if (!preg_match('/^[a-f0-9]{64}$/', $expected)) {
            return ['ok' => false, 'reason' => 'invalid_expected_hash'];
        }
        if (!is_file($file_path) || !is_readable($file_path)) {
            return ['ok' => false, 'reason' => 'file_missing_or_unreadable'];
        }
        $actual = hash_file('sha256', $file_path);
        if (!is_string($actual) || !hash_equals($expected, strtolower($actual))) {
            return ['ok' => false, 'reason' => 'sha256_mismatch'];
        }
        return ['ok' => true];
    }

    /**
     * @param array<string, mixed> $file_entry $_FILES['file']
     * @return array{ok: bool, error?: string, attachment?: array<string, mixed>}
     */
    public static function store_upload(
        ?\WP_User $actor,
        array $file_entry,
        int $patient_id,
        string $category = 'medical_document',
        ?int $visit_id = null,
        ?int $lab_result_id = null
    ): array {
        if (!$actor || !$actor->exists()) {
            return ['ok' => false, 'error' => 'Authentication required.'];
        }
        if (!RateLimiter::check('upload', 'u:' . $actor->ID, 15, 60)) {
            return ['ok' => false, 'error' => 'Upload rate limit exceeded. Please wait before uploading again.'];
        }

        // Fail-closed gate — NEVER store medical files in an unverified directory!
        if (!StorageGuard::is_verified_private()) {
            return [
                'ok'    => false,
                'error' => 'Private attachment storage has not yet been verified as blocked from direct public access. Uploads are disabled until verification succeeds.',
            ];
        }

        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'doctor', 'patient'], true)) {
            return ['ok' => false, 'error' => 'Access denied.'];
        }

        if ($role === 'patient') {
            $pat = PatientService::get_by_wp_user((int) $actor->ID);
            if (!$pat || (int) $pat['id'] !== $patient_id) {
                return ['ok' => false, 'error' => 'Access denied to patient record.'];
            }
            if (!ConsentService::has_active($patient_id, 'medical_document_uploads')) {
                return ['ok' => false, 'error' => 'Medical document upload consent is required before uploading files. Enable it in your Profile settings.'];
            }
        } else {
            $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_WRITE);
            if (!$auth['ok']) {
                return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
            }
        }

        // Ownership checks on optional visit/lab links
        global $wpdb;
        if ($visit_id !== null) {
            $v_pat = $wpdb->get_var($wpdb->prepare('SELECT patient_id FROM `' . Database::table('visits') . '` WHERE id = %d LIMIT 1', $visit_id));
            if (!$v_pat || (int) $v_pat !== $patient_id) {
                return ['ok' => false, 'error' => 'Referenced visit does not belong to this patient.'];
            }
        }
        if ($lab_result_id !== null) {
            $lr_pat = $wpdb->get_var($wpdb->prepare('SELECT patient_id FROM `' . Database::table('lab_results') . '` WHERE id = %d LIMIT 1', $lab_result_id));
            if (!$lr_pat || (int) $lr_pat !== $patient_id) {
                return ['ok' => false, 'error' => 'Referenced lab result does not belong to this patient.'];
            }
        }

        if (empty($file_entry['tmp_name']) || !is_uploaded_file((string) $file_entry['tmp_name'])) {
            return ['ok' => false, 'error' => 'No valid uploaded file received.'];
        }

        $orig_name = basename((string) ($file_entry['name'] ?? 'document'));
        $size_bytes = (int) ($file_entry['size'] ?? 0);
        $detected_mime = UploadValidator::detect_mime_from_file((string) $file_entry['tmp_name']) ?? (string) ($file_entry['type'] ?? '');

        $meta_err = UploadValidator::validate_metadata($orig_name, $detected_mime, $size_bytes, Config::max_upload_bytes());
        if ($meta_err !== null) {
            return ['ok' => false, 'error' => $meta_err];
        }

        $bytes = file_get_contents((string) $file_entry['tmp_name']);
        if ($bytes === false || !UploadValidator::has_valid_magic_bytes($bytes, $detected_mime)) {
            return ['ok' => false, 'error' => 'File content does not match an allowed PDF or image signature.'];
        }

        $ext = UploadValidator::MIME_TO_EXT[$detected_mime];
        $public_id = Helpers::uuidv4();
        $stored_name = Helpers::uuidv4() . '.' . $ext;
        $dest_path = StorageGuard::resolve_safe_path($stored_name);
        if ($dest_path === null) {
            return ['ok' => false, 'error' => 'Unable to resolve private storage path.'];
        }

        if (file_put_contents($dest_path, $bytes, LOCK_EX) === false) {
            return ['ok' => false, 'error' => 'Unable to write attachment to private storage.'];
        }

        $sha256 = hash('sha256', $bytes);
        $clean_cat = in_array($category, self::ALLOWED_CATEGORIES, true) ? $category : 'medical_document';
        $safe_orig = substr(sanitize_file_name($orig_name), 0, 200);

        $wpdb->insert(Database::table('attachments'), [
            'public_id'           => $public_id,
            'patient_id'          => $patient_id,
            'visit_id'            => $visit_id,
            'lab_result_id'       => $lab_result_id,
            'uploaded_by_user_id' => (int) $actor->ID,
            'original_name'       => $safe_orig,
            'stored_filename'     => $stored_name,
            'storage_provider'    => 'local_protected',
            'storage_mode'        => StorageGuard::status(),
            'sha256'              => $sha256,
            'mime_type'           => $detected_mime,
            'size_bytes'          => strlen($bytes),
            'category'            => $clean_cat,
            'created_at'          => Database::now_utc(),
        ]);
        $att_id = (int) $wpdb->insert_id;

        AuditService::log($actor, 'UPLOAD_ATTACHMENT', 'attachment', (string) $att_id, [
            'patient_id' => $patient_id,
            'category'   => $clean_cat,
            'mime_type'  => $detected_mime,
            'size_bytes' => strlen($bytes),
            'sha256'     => $sha256,
        ]);

        return [
            'ok'         => true,
            'attachment' => [
                'id'            => $att_id,
                'public_id'     => $public_id,
                'original_name' => $safe_orig,
                'mime_type'     => $detected_mime,
                'size_bytes'    => strlen($bytes),
                'category'      => $clean_cat,
            ],
        ];
    }

    /**
     * Streams a private attachment strictly after checking StorageGuard, RBAC, path confinement, and SHA-256 integrity.
     */
    public static function stream_download(?\WP_User $actor, string $public_id): void
    {
        if (!StorageGuard::is_verified_private()) {
            wp_die('Attachment downloads are temporarily disabled pending private storage verification.', 403);
        }
        if (!preg_match('/^[a-f0-9\-]{36}$/i', $public_id)) {
            wp_die('Invalid attachment identifier.', 400);
        }

        global $wpdb;
        $att = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM `' . Database::table('attachments') . '` WHERE public_id = %s LIMIT 1', $public_id),
            ARRAY_A
        );
        if (!$att) {
            wp_die('Attachment not found.', 404);
        }

        if ($att['patient_id']) {
            $auth = PatientService::get_authorized($actor, (int) $att['patient_id'], AccessControl::INTENT_CLINICAL_READ);
            if (!$auth['ok']) {
                wp_die('Access denied to this medical file.', 403);
            }
        } elseif (!$actor || (int) $att['uploaded_by_user_id'] !== (int) $actor->ID) {
            wp_die('Access denied to this medical file.', 403);
        }

        $safe_path = StorageGuard::resolve_safe_path((string) $att['stored_filename']);
        if ($safe_path === null || !is_file($safe_path) || !is_readable($safe_path)) {
            AuditService::log($actor, 'ATTACHMENT_INTEGRITY_FAILED', 'attachment', (string) $att['id'], [
                'patient_id' => $att['patient_id'] ? (int) $att['patient_id'] : null,
                'reason'     => 'file_missing_or_unreadable',
            ]);
            wp_die('Stored file not available.', 404);
        }

        // SEC-P7-05: Verify SHA-256 checksum with hash_equals() strictly BEFORE sending headers or bytes.
        $integrity = self::verify_file_integrity($safe_path, (string) ($att['sha256'] ?? ''));
        if (!$integrity['ok']) {
            AuditService::log($actor, 'ATTACHMENT_INTEGRITY_FAILED', 'attachment', (string) $att['id'], [
                'patient_id' => $att['patient_id'] ? (int) $att['patient_id'] : null,
                'reason'     => (string) ($integrity['reason'] ?? 'sha256_mismatch'),
            ]);
            wp_die('File integrity verification failed. Download has been blocked.', 500);
        }

        AuditService::log($actor, 'DOWNLOAD_ATTACHMENT', 'attachment', (string) $att['id'], [
            'patient_id' => $att['patient_id'] ? (int) $att['patient_id'] : null,
        ]);

        Auth::send_security_headers(true);
        header('Content-Type: ' . (string) $att['mime_type']);
        header('Content-Disposition: attachment; filename="' . rawurlencode((string) $att['original_name']) . '"');
        header('Content-Length: ' . (string) filesize($safe_path));
        readfile($safe_path);
        exit;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_for_patient(?\WP_User $actor, int $patient_id): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_READ);
        if (!$auth['ok']) {
            return [];
        }
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, public_id, original_name, mime_type, size_bytes, category, visit_id, lab_result_id, created_at
                 FROM `' . Database::table('attachments') . '`
                 WHERE patient_id = %d ORDER BY created_at DESC, id DESC',
                $patient_id
            ),
            ARRAY_A
        ) ?: [];
    }
}
