<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Notifications;

use ClinicCMS\Core\Database;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * In-app database notifications (no background cron or PHP mail() dependency on InfinityFree).
 */
final class NotificationService
{
    public static function create(
        int $wp_user_id,
        string $type,
        string $title_ar,
        string $title_en,
        string $body_ar = '',
        string $body_en = '',
        string $link_target = ''
    ): void {
        if ($wp_user_id <= 0) {
            return;
        }
        global $wpdb;
        $wpdb->insert(Database::table('notifications'), [
            'wp_user_id'  => $wp_user_id,
            'type'        => substr($type, 0, 32),
            'title_ar'    => substr($title_ar, 0, 191),
            'title_en'    => substr($title_en, 0, 191),
            'body_ar'     => $body_ar !== '' ? substr($body_ar, 0, 1000) : null,
            'body_en'     => $body_en !== '' ? substr($body_en, 0, 1000) : null,
            'is_read'     => 0,
            'link_target' => $link_target !== '' ? substr($link_target, 0, 120) : null,
            'created_at'  => Database::now_utc(),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_for_user(int $wp_user_id, int $limit = 30): array
    {
        global $wpdb;
        $tbl = Database::table('notifications');
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `{$tbl}` WHERE wp_user_id = %d ORDER BY created_at DESC, id DESC LIMIT %d",
                $wp_user_id,
                max(1, min(100, $limit))
            ),
            ARRAY_A
        ) ?: [];
    }

    public static function mark_read(int $wp_user_id, int $notification_id): bool
    {
        global $wpdb;
        $updated = $wpdb->update(
            Database::table('notifications'),
            ['is_read' => 1],
            ['id' => $notification_id, 'wp_user_id' => $wp_user_id],
            ['%d'],
            ['%d', '%d']
        );
        return $updated !== false && $updated > 0;
    }

    public static function unread_count(int $wp_user_id): int
    {
        global $wpdb;
        $tbl = Database::table('notifications');
        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM `{$tbl}` WHERE wp_user_id = %d AND is_read = 0", $wp_user_id)
        );
    }
}
