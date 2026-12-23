<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Messaging;

use ClinicCMS\Core\Database;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Modules\Consents\ConsentService;
use ClinicCMS\Modules\Doctors\DoctorService;
use ClinicCMS\Modules\Notifications\NotificationService;
use ClinicCMS\Modules\Patients\PatientService;
use ClinicCMS\Security\AccessControl;
use ClinicCMS\Security\RateLimiter;
use ClinicCMS\Security\Roles;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Compliant Asynchronous Private Doctor-Patient Inbox (InfinityFree-safe).
 *
 * DESIGN CONSTRAINTS:
 * - NO WebSockets, NO background daemons, NO AJAX polling (`setInterval`).
 * - Messages load strictly on page visit or user-clicked manual "Refresh".
 * - Receptionists are strictly DENIED access.
 * - Patients require active `electronic_communication` consent before sending.
 * - Attachment links must strictly belong to the conversation's patient.
 */
final class MessagingService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_conversations(?\WP_User $actor): array
    {
        $role = Roles::user_clinic_role($actor);
        if (!in_array($role, ['super_admin', 'doctor', 'patient'], true)) {
            return [];
        }

        global $wpdb;
        $c_tbl = Database::table('conversations');
        $p_tbl = Database::table('patients');
        $where = ['1=1'];
        $params = [];

        if ($role === 'patient') {
            $pat = PatientService::get_by_wp_user((int) $actor->ID);
            if (!$pat) {
                return [];
            }
            $where[] = 'c.patient_id = %d';
            $params[] = (int) $pat['id'];
        } elseif ($role === 'doctor') {
            $scope = AccessControl::doctor_scope_for_user((int) $actor->ID);
            if (!$scope['linked']) {
                return [];
            }
            $where[] = '(p.primary_doctor_id = %d OR p.branch_id = %d OR c.doctor_id = %d)';
            $params[] = (int) $scope['doctor_id'];
            $params[] = (int) $scope['branch_id'];
            $params[] = (int) $scope['doctor_id'];
        }

        $sql = "SELECT c.*, p.full_name AS patient_name, p.patient_code
                FROM `{$c_tbl}` c
                INNER JOIN `{$p_tbl}` p ON c.patient_id = p.id
                WHERE " . implode(' AND ', $where) . '
                ORDER BY c.last_message_at DESC, c.id DESC LIMIT 100';

        $prepared = empty($params) ? $sql : $wpdb->prepare($sql, ...$params);
        $rows = $wpdb->get_results($prepared, ARRAY_A) ?: [];
        if (empty($rows)) {
            return [];
        }

        // PERF-P7-01: Single batched GROUP BY query instead of N+1 per-conversation SELECT COUNT(*).
        $conv_ids = array_values(array_unique(array_filter(array_map(static fn(array $r): int => (int) ($r['id'] ?? 0), $rows))));
        $unread_map = [];
        if (!empty($conv_ids)) {
            $m_tbl = Database::table('messages');
            $read_col = ($role === 'patient') ? 'is_read_by_patient' : 'is_read_by_doctor';
            $placeholders = implode(', ', array_fill(0, count($conv_ids), '%d'));
            $count_sql = "SELECT conversation_id, COUNT(*) AS unread_cnt
                          FROM `{$m_tbl}`
                          WHERE conversation_id IN ({$placeholders}) AND `{$read_col}` = 0
                          GROUP BY conversation_id";
            $count_rows = $wpdb->get_results($wpdb->prepare($count_sql, ...$conv_ids), ARRAY_A) ?: [];
            foreach ($count_rows as $cr) {
                $unread_map[(int) $cr['conversation_id']] = (int) $cr['unread_cnt'];
            }
        }

        foreach ($rows as &$r) {
            $r['unread_count'] = $unread_map[(int) ($r['id'] ?? 0)] ?? 0;
        }
        unset($r);
        return $rows;
    }

    /**
     * Lightweight single-query unread count strictly scoped to a verified patient record.
     */
    public static function unread_count_for_patient(?\WP_User $actor, int $patient_id): int
    {
        if (Roles::user_clinic_role($actor) !== 'patient' || !$actor) {
            return 0;
        }
        $pat = PatientService::get_by_wp_user((int) $actor->ID);
        if (!$pat || (int) $pat['id'] !== $patient_id) {
            return 0;
        }
        global $wpdb;
        $m_tbl = Database::table('messages');
        $c_tbl = Database::table('conversations');
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM `{$m_tbl}` m
                 INNER JOIN `{$c_tbl}` c ON m.conversation_id = c.id
                 WHERE c.patient_id = %d AND m.is_read_by_patient = 0",
                $patient_id
            )
        );
    }

    /**
     * @return array{ok: bool, error?: string, conversation_id?: int}
     */
    public static function open_or_get(?\WP_User $actor, int $patient_id, string $subject = ''): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_READ);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }
        $pat = $auth['patient'];

        global $wpdb;
        $c_tbl = Database::table('conversations');
        $existing_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM `{$c_tbl}` WHERE patient_id = %d LIMIT 1", $patient_id));
        if ($existing_id) {
            return ['ok' => true, 'conversation_id' => (int) $existing_id];
        }

        $doctor_id = !empty($pat['primary_doctor_id']) ? (int) $pat['primary_doctor_id'] : DoctorService::primary_id();
        $now = Database::now_utc();
        $wpdb->insert($c_tbl, [
            'patient_id'      => $patient_id,
            'doctor_id'       => $doctor_id,
            'subject'         => substr(sanitize_text_field($subject) ?: 'Private Medical Inquiry', 0, 200),
            'status'          => 'open',
            'last_message_at' => $now,
            'created_at'      => $now,
        ]);
        $conv_id = (int) $wpdb->insert_id;

        // Enroll creator, patient user, and assigned doctor user in conversation_participants
        $part_tbl = Database::table('conversation_participants');
        $users_to_enroll = array_unique(array_filter([
            $actor ? (int) $actor->ID : 0,
            !empty($pat['wp_user_id']) ? (int) $pat['wp_user_id'] : 0,
            self::doctor_wp_user_id($doctor_id),
        ]));
        foreach ($users_to_enroll as $uid) {
            $wpdb->query(
                $wpdb->prepare(
                    "INSERT IGNORE INTO `{$part_tbl}` (conversation_id, wp_user_id, created_at) VALUES (%d, %d, %s)",
                    $conv_id,
                    $uid,
                    $now
                )
            );
        }

        AuditService::log($actor, 'OPEN_CONVERSATION', 'conversation', (string) $conv_id, [
            'patient_id' => $patient_id,
        ]);
        return ['ok' => true, 'conversation_id' => $conv_id];
    }

    /**
     * @return array{ok: bool, error?: string, messages?: array<int, array<string, mixed>>}
     */
    public static function get_messages(?\WP_User $actor, int $conversation_id): array
    {
        $access = self::verify_conversation($actor, $conversation_id);
        if (!$access['ok']) {
            return ['ok' => false, 'error' => $access['error'] ?? 'Access denied.'];
        }

        global $wpdb;
        $m_tbl = Database::table('messages');
        $a_tbl = Database::table('attachments');
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT m.*, a.public_id AS attachment_public_id, a.original_name AS attachment_name, a.mime_type AS attachment_mime
                 FROM `{$m_tbl}` m
                 LEFT JOIN `{$a_tbl}` a ON m.attachment_id = a.id
                 WHERE m.conversation_id = %d
                 ORDER BY m.created_at ASC, m.id ASC",
                $conversation_id
            ),
            ARRAY_A
        ) ?: [];

        $read_col = Roles::user_clinic_role($actor) === 'patient' ? 'is_read_by_patient' : 'is_read_by_doctor';
        $wpdb->update($m_tbl, [$read_col => 1], ['conversation_id' => $conversation_id]);

        AuditService::log($actor, 'READ_CONVERSATION_MESSAGES', 'conversation', (string) $conversation_id, [
            'message_count' => count($rows),
        ]);

        return ['ok' => true, 'messages' => $rows];
    }

    /**
     * @return array{ok: bool, error?: string, message_id?: int}
     */
    public static function send_message(?\WP_User $actor, int $conversation_id, string $body, ?int $attachment_id = null): array
    {
        if (!$actor || !$actor->exists()) {
            return ['ok' => false, 'error' => 'Authentication required.'];
        }
        if (!RateLimiter::check('messaging', 'u:' . $actor->ID, 30, 60)) {
            return ['ok' => false, 'error' => 'Rate limit exceeded. Please wait before sending more messages.'];
        }

        $clean_body = trim(sanitize_textarea_field($body));
        if ($clean_body === '' || strlen($clean_body) > 3000) {
            return ['ok' => false, 'error' => 'Message body must be between 1 and 3000 characters.'];
        }

        $access = self::verify_conversation($actor, $conversation_id);
        if (!$access['ok']) {
            return ['ok' => false, 'error' => $access['error'] ?? 'Access denied.'];
        }
        $conv = $access['conversation'];
        $pat = $access['patient'];

        $is_patient = Roles::user_clinic_role($actor) === 'patient';
        if ($is_patient && !ConsentService::has_active((int) $pat['id'], 'electronic_communication')) {
            return ['ok' => false, 'error' => 'Electronic communication consent is required before sending messages. Enable it in your Profile settings.'];
        }

        global $wpdb;
        if ($attachment_id !== null) {
            $att_pat = $wpdb->get_var($wpdb->prepare('SELECT patient_id FROM `' . Database::table('attachments') . '` WHERE id = %d LIMIT 1', $attachment_id));
            if (!$att_pat || (int) $att_pat !== (int) $conv['patient_id']) {
                return ['ok' => false, 'error' => 'Invalid or unauthorized attachment reference.'];
            }
        }

        $now = Database::now_utc();
        $wpdb->insert(Database::table('messages'), [
            'conversation_id'    => $conversation_id,
            'sender_user_id'     => (int) $actor->ID,
            'body'               => $clean_body,
            'attachment_id'      => $attachment_id,
            'is_read_by_doctor'  => $is_patient ? 0 : 1,
            'is_read_by_patient' => $is_patient ? 1 : 0,
            'created_at'         => $now,
        ]);
        $msg_id = (int) $wpdb->insert_id;

        $wpdb->update(Database::table('conversations'), ['last_message_at' => $now], ['id' => $conversation_id]);

        // Notify recipient asynchronously in DB inbox
        $preview = substr($clean_body, 0, 100);
        if ($is_patient) {
            $doc_uid = self::doctor_wp_user_id(!empty($conv['doctor_id']) ? (int) $conv['doctor_id'] : null);
            if ($doc_uid > 0) {
                NotificationService::create($doc_uid, 'message', 'رسالة جديدة من مريض', 'New patient message', $preview, $preview, 'inbox');
            }
        } elseif (!empty($pat['wp_user_id'])) {
            NotificationService::create((int) $pat['wp_user_id'], 'message', 'رد جديد من الدكتور', 'New reply from your doctor', $preview, $preview, 'inbox');
        }

        AuditService::log($actor, 'SEND_PRIVATE_MESSAGE', 'message', (string) $msg_id, ['conversation_id' => $conversation_id]);
        return ['ok' => true, 'message_id' => $msg_id];
    }

    /**
     * @return array{ok: bool, error?: string, conversation?: array<string, mixed>, patient?: array<string, mixed>}
     */
    private static function verify_conversation(?\WP_User $actor, int $conversation_id): array
    {
        global $wpdb;
        $conv = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM `' . Database::table('conversations') . '` WHERE id = %d LIMIT 1', $conversation_id),
            ARRAY_A
        );
        if (!$conv) {
            return ['ok' => false, 'error' => 'Conversation not found.'];
        }
        $pat = PatientService::get_raw((int) $conv['patient_id']);
        if (!$pat) {
            return ['ok' => false, 'error' => 'Conversation patient record missing.'];
        }
        $participants = $wpdb->get_col(
            $wpdb->prepare('SELECT wp_user_id FROM `' . Database::table('conversation_participants') . '` WHERE conversation_id = %d', $conversation_id)
        ) ?: [];
        $part_ids = array_map('intval', $participants);

        $actor_ctx = AccessControl::actor_context($actor);
        $patient_ctx = [
            'id'                => (int) $pat['id'],
            'wp_user_id'        => isset($pat['wp_user_id']) ? (int) $pat['wp_user_id'] : null,
            'primary_doctor_id' => isset($pat['primary_doctor_id']) ? (int) $pat['primary_doctor_id'] : null,
            'branch_id'         => isset($pat['branch_id']) ? (int) $pat['branch_id'] : null,
        ];
        if (!AccessControl::evaluate_conversation_access($actor_ctx, $patient_ctx, $part_ids)) {
            return ['ok' => false, 'error' => 'Access denied to this conversation.'];
        }
        return ['ok' => true, 'conversation' => $conv, 'patient' => $pat];
    }

    private static function doctor_wp_user_id(?int $doctor_id): int
    {
        if (!$doctor_id || $doctor_id <= 0) {
            return 0;
        }
        $doc = DoctorService::get($doctor_id);
        return ($doc && !empty($doc['wp_user_id'])) ? (int) $doc['wp_user_id'] : 0;
    }
}
