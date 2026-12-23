<?php

declare(strict_types=1);

namespace ClinicCMS\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Bilingual Egyptian Arabic (default, RTL) and English (secondary, LTR) helper.
 */
final class I18n
{
    public const COOKIE_NAME = 'cms_clinic_lang';

    public static function current_lang(): string
    {
        if (isset($_GET['lang'])) {
            $requested = strtolower(sanitize_text_field(wp_unslash((string) $_GET['lang'])));
            if (in_array($requested, ['ar', 'en'], true)) {
                return $requested;
            }
        }

        if (is_user_logged_in()) {
            $pref = (string) get_user_meta(get_current_user_id(), 'cms_preferred_language', true);
            if (in_array($pref, ['ar', 'en'], true)) {
                return $pref;
            }
        }

        if (isset($_COOKIE[self::COOKIE_NAME])) {
            $cookie = strtolower(sanitize_text_field(wp_unslash((string) $_COOKIE[self::COOKIE_NAME])));
            if (in_array($cookie, ['ar', 'en'], true)) {
                return $cookie;
            }
        }

        return Config::DEFAULT_LANG;
    }

    public static function is_rtl(?string $lang = null): bool
    {
        return ($lang ?? self::current_lang()) === 'ar';
    }

    public static function dir(?string $lang = null): string
    {
        return self::is_rtl($lang) ? 'rtl' : 'ltr';
    }

    public static function html_lang(?string $lang = null): string
    {
        return ($lang ?? self::current_lang()) === 'ar' ? 'ar-EG' : 'en';
    }

    public static function tr(string $ar_eg, string $en, ?string $lang = null): string
    {
        return ($lang ?? self::current_lang()) === 'ar' ? $ar_eg : $en;
    }

    public static function persist_lang(string $lang): void
    {
        if (!in_array($lang, ['ar', 'en'], true)) {
            return;
        }
        if (is_user_logged_in()) {
            update_user_meta(get_current_user_id(), 'cms_preferred_language', $lang);
        }
        if (!headers_sent()) {
            setcookie(self::COOKIE_NAME, $lang, [
                'expires'  => time() + (180 * DAY_IN_SECONDS),
                'path'     => defined('COOKIEPATH') ? COOKIEPATH : '/',
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    /**
     * @return array<string, array{ar: string, en: string}>
     */
    public static function status_labels(): array
    {
        return [
            'pending'     => ['ar' => 'لسه قيد الانتظار', 'en' => 'Pending'],
            'confirmed'   => ['ar' => 'مؤكد', 'en' => 'Confirmed'],
            'checked_in'  => ['ar' => 'وصل العيادة', 'en' => 'Checked In'],
            'in_progress' => ['ar' => 'جوه الكشف', 'en' => 'In Progress'],
            'completed'   => ['ar' => 'تم الكشف', 'en' => 'Completed'],
            'cancelled'   => ['ar' => 'ملغي', 'en' => 'Cancelled'],
            'no_show'     => ['ar' => 'محضرش', 'en' => 'No Show'],
            'scheduled'   => ['ar' => 'مجدول', 'en' => 'Scheduled'],
            'missed'      => ['ar' => 'فات معاده', 'en' => 'Missed'],
            'new'         => ['ar' => 'مريض جديد', 'en' => 'New'],
            'returning'   => ['ar' => 'متابعة / متردد', 'en' => 'Returning'],
            'active'      => ['ar' => 'نشط', 'en' => 'Active'],
            'inactive'    => ['ar' => 'غير نشط', 'en' => 'Inactive'],
            'archived'    => ['ar' => 'مؤرشف', 'en' => 'Archived'],
            'normal'      => ['ar' => 'طبيعي', 'en' => 'Normal'],
            'high'        => ['ar' => 'عالي', 'en' => 'High'],
            'low'         => ['ar' => 'منخفض', 'en' => 'Low'],
            'critical'    => ['ar' => 'حرج', 'en' => 'Critical'],
        ];
    }

    /**
     * @return array<string, array{ar: string, en: string}>
     */
    public static function role_labels(): array
    {
        return [
            'super_admin'  => ['ar' => 'مدير النظام', 'en' => 'Super Admin'],
            'doctor'       => ['ar' => 'دكتور', 'en' => 'Doctor'],
            'receptionist' => ['ar' => 'موظف استقبال', 'en' => 'Receptionist'],
            'patient'      => ['ar' => 'مريض', 'en' => 'Patient'],
        ];
    }

    /**
     * @return array<string, array{ar: string, en: string}>
     */
    public static function consent_labels(): array
    {
        return [
            'personal_data_processing' => [
                'ar' => 'موافق على معالجة بياناتي الشخصية لإدارة حسابي بالعيادة',
                'en' => 'Personal data processing for clinic account management',
            ],
            'medical_record_storage' => [
                'ar' => 'موافق على حفظ السجل الطبي والزيارات والروشتات بشكل آمن',
                'en' => 'Secure storage of medical records, visits, and prescriptions',
            ],
            'privacy_policy_acknowledgment' => [
                'ar' => 'قريت ووافقت على سياسة الخصوصية وحماية البيانات',
                'en' => 'Acknowledgment of the Privacy & Data Protection Policy',
            ],
            'electronic_communication' => [
                'ar' => 'موافق على المراسلة الإلكترونية مع الدكتور من خلال البوابة (اختياري)',
                'en' => 'Electronic messaging with your doctor via the portal (optional)',
            ],
            'medical_document_uploads' => [
                'ar' => 'موافق على رفع تقارير التحاليل والمستندات الطبية الخاصة (اختياري)',
                'en' => 'Uploading private lab reports and medical documents (optional)',
            ],
        ];
    }
}
