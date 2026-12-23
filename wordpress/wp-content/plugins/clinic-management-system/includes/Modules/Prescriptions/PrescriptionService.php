<?php

declare(strict_types=1);

namespace ClinicCMS\Modules\Prescriptions;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;
use ClinicCMS\Modules\Audit\AuditService;
use ClinicCMS\Modules\Doctors\DoctorService;
use ClinicCMS\Modules\Patients\PatientService;
use ClinicCMS\Security\AccessControl;

if (!defined('ABSPATH')) {
    exit;
}

final class PrescriptionService
{
    /**
     * @param array<int, array<string, mixed>> $items
     * @return array{ok: bool, error?: string, prescription_id?: int, prescription_code?: string}
     */
    public static function create(?\WP_User $actor, int $patient_id, array $items, ?int $visit_id = null, string $instructions = ''): array
    {
        $auth = PatientService::get_authorized($actor, $patient_id, AccessControl::INTENT_CLINICAL_WRITE);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }

        $valid_items = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $med = sanitize_text_field((string) ($item['medication_name'] ?? ''));
            $dosage = sanitize_text_field((string) ($item['dosage'] ?? ''));
            $freq = sanitize_text_field((string) ($item['frequency'] ?? ''));
            $dur = sanitize_text_field((string) ($item['duration'] ?? ''));
            if ($med === '' || $dosage === '' || $freq === '' || $dur === '') {
                continue;
            }
            $valid_items[] = [
                'medication_name' => substr($med, 0, 200),
                'dosage'          => substr($dosage, 0, 120),
                'frequency'       => substr($freq, 0, 120),
                'duration'        => substr($dur, 0, 120),
                'instructions'    => sanitize_textarea_field((string) ($item['instructions'] ?? '')) ?: null,
            ];
        }
        if (empty($valid_items)) {
            return ['ok' => false, 'error' => 'At least one complete medication item (name, dosage, frequency, duration) is required.'];
        }

        global $wpdb;
        if ($visit_id !== null && $visit_id > 0) {
            $v_pat = $wpdb->get_var(
                $wpdb->prepare('SELECT patient_id FROM `' . Database::table('visits') . '` WHERE id = %d LIMIT 1', $visit_id)
            );
            if ($v_pat === null || (int) $v_pat !== $patient_id) {
                return ['ok' => false, 'error' => 'Referenced visit does not belong to this patient.'];
            }
        } else {
            $visit_id = null;
        }

        $scope = AccessControl::actor_context($actor);
        $doctor_id = $scope['doctor_id'] ?: DoctorService::primary_id();
        if (!$doctor_id) {
            return ['ok' => false, 'error' => 'No active doctor configured.'];
        }

        $code = Helpers::make_code('RX');
        $now = Database::now_utc();

        $wpdb->insert(Database::table('prescriptions'), [
            'prescription_code'    => $code,
            'patient_id'           => $patient_id,
            'visit_id'             => $visit_id,
            'doctor_id'            => $doctor_id,
            'general_instructions' => sanitize_textarea_field($instructions) ?: null,
            'prescribed_at'        => $now,
            'created_at'           => $now,
        ]);
        $rx_id = (int) $wpdb->insert_id;

        foreach ($valid_items as $vi) {
            $wpdb->insert(Database::table('prescription_items'), [
                'prescription_id' => $rx_id,
                'medication_name' => $vi['medication_name'],
                'dosage'          => $vi['dosage'],
                'frequency'       => $vi['frequency'],
                'duration'        => $vi['duration'],
                'instructions'    => $vi['instructions'],
                'created_at'      => $now,
            ]);
        }

        AuditService::log($actor, 'CREATE_PRESCRIPTION', 'prescription', (string) $rx_id, [
            'patient_id'        => $patient_id,
            'visit_id'          => $visit_id,
            'prescription_code' => $code,
            'item_count'        => count($valid_items),
        ]);
        return ['ok' => true, 'prescription_id' => $rx_id, 'prescription_code' => $code];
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
        $rx_rows = $wpdb->get_results(
            $wpdb->prepare('SELECT * FROM `' . Database::table('prescriptions') . '` WHERE patient_id = %d ORDER BY prescribed_at DESC, id DESC', $patient_id),
            ARRAY_A
        ) ?: [];
        if (empty($rx_rows)) {
            return [];
        }

        // PERF-P7-02: Single batched IN (...) query instead of N+1 per-prescription item queries.
        $rx_ids = array_values(array_unique(array_filter(array_map(static fn(array $r): int => (int) ($r['id'] ?? 0), $rx_rows))));
        $items_by_rx = [];
        if (!empty($rx_ids)) {
            $items_tbl = Database::table('prescription_items');
            $placeholders = implode(', ', array_fill(0, count($rx_ids), '%d'));
            $items_sql = "SELECT * FROM `{$items_tbl}` WHERE prescription_id IN ({$placeholders}) ORDER BY id ASC";
            $item_rows = $wpdb->get_results($wpdb->prepare($items_sql, ...$rx_ids), ARRAY_A) ?: [];
            foreach ($item_rows as $item) {
                $items_by_rx[(int) $item['prescription_id']][] = $item;
            }
        }

        foreach ($rx_rows as &$rx) {
            $rx['items'] = $items_by_rx[(int) ($rx['id'] ?? 0)] ?? [];
        }
        unset($rx);
        return $rx_rows;
    }

    /**
     * Fetches a single authorized prescription with items, patient demographics, doctor, and clinic metadata.
     * Receptionists and unauthorized doctors/patients are strictly denied.
     *
     * @return array{ok: bool, error?: string, prescription?: array<string, mixed>, patient?: array<string, mixed>, doctor?: array<string, mixed>|null, visit_code?: string|null}
     */
    public static function get_authorized_by_id(?\WP_User $actor, int $prescription_id): array
    {
        if ($prescription_id <= 0) {
            return ['ok' => false, 'error' => 'Invalid prescription ID.'];
        }
        global $wpdb;
        $rx = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM `' . Database::table('prescriptions') . '` WHERE id = %d LIMIT 1', $prescription_id),
            ARRAY_A
        );
        if (!$rx) {
            return ['ok' => false, 'error' => 'Prescription not found.'];
        }

        $auth = PatientService::get_authorized($actor, (int) $rx['patient_id'], AccessControl::INTENT_CLINICAL_READ);
        if (!$auth['ok']) {
            return ['ok' => false, 'error' => $auth['error'] ?? 'Access denied.'];
        }

        $rx['items'] = $wpdb->get_results(
            $wpdb->prepare('SELECT * FROM `' . Database::table('prescription_items') . '` WHERE prescription_id = %d ORDER BY id ASC', $prescription_id),
            ARRAY_A
        ) ?: [];

        $visit_code = null;
        if (!empty($rx['visit_id'])) {
            $visit_code = $wpdb->get_var(
                $wpdb->prepare('SELECT visit_code FROM `' . Database::table('visits') . '` WHERE id = %d LIMIT 1', (int) $rx['visit_id'])
            );
        }

        $doctor = !empty($rx['doctor_id']) ? DoctorService::get((int) $rx['doctor_id']) : null;

        AuditService::log($actor, 'PRINT_PRESCRIPTION', 'prescription', (string) $prescription_id, [
            'patient_id'        => (int) $rx['patient_id'],
            'prescription_code' => (string) $rx['prescription_code'],
        ]);

        return [
            'ok'           => true,
            'prescription' => $rx,
            'patient'      => $auth['patient'],
            'doctor'       => $doctor,
            'visit_code'   => is_string($visit_code) ? $visit_code : null,
        ];
    }

    /**
     * Outputs a standalone, non-cacheable, strictly escaped bilingual printable prescription page.
     * No external CDN fonts or public URLs are embedded.
     */
    public static function stream_printable(?\WP_User $actor, int $prescription_id, string $lang = 'ar'): void
    {
        $res = self::get_authorized_by_id($actor, $prescription_id);
        if (empty($res['ok'])) {
            wp_die(esc_html((string) ($res['error'] ?? 'Access denied.')), 403);
        }

        $is_ar = ($lang !== 'en');
        $dir = $is_ar ? 'rtl' : 'ltr';
        $html_lang = $is_ar ? 'ar-EG' : 'en';
        $rx = $res['prescription'];
        $pat = $res['patient'];
        $doc = $res['doctor'];
        $items = $rx['items'] ?? [];
        $settings = \ClinicCMS\Modules\Settings\SettingsService::get_general();
        $branch = \ClinicCMS\Modules\Branches\BranchService::primary();

        $clinic_name = $is_ar
            ? (string) ($settings['clinicNameAr'] ?? 'عيادة د. أسامة الجبالي للباطنة')
            : (string) ($settings['clinicNameEn'] ?? 'Dr. Osama El-Gebaly Internal Medicine Clinic');
        $specialty = $is_ar
            ? (string) ($settings['specialtyAr'] ?? 'الباطنة العامة')
            : (string) ($settings['specialtyEn'] ?? 'Internal Medicine');
        $doc_name = $doc
            ? ($is_ar ? (string) ($doc['full_name_ar'] ?? '') : (string) ($doc['full_name_en'] ?? ''))
            : $clinic_name;
        $doc_spec = $doc
            ? ($is_ar ? (string) ($doc['specialty_ar'] ?? '') : (string) ($doc['specialty_en'] ?? ''))
            : $specialty;
        $branch_addr = $branch
            ? ($is_ar ? (string) ($branch['address_ar'] ?? '') : (string) ($branch['address_en'] ?? ''))
            : '';
        $branch_phone = $branch ? (string) ($branch['phone'] ?? '') : '';

        \ClinicCMS\Security\Auth::send_security_headers(true);
        header('Content-Type: text/html; charset=UTF-8');
        $align_main = $is_ar ? 'right' : 'left';
        $align_opp  = $is_ar ? 'left' : 'right';
        $css = '
            * { box-sizing: border-box; margin: 0; padding: 0; }
            body { font-family: "Cairo", "Segoe UI", Tahoma, "Inter", Arial, sans-serif; color: #153B5B; background: #F7FAFC; padding: 24px; line-height: 1.5; }
            .rx-sheet { max-width: 780px; margin: 0 auto; background: #FFFFFF; border: 1px solid #DCE5EE; border-radius: 10px; padding: 32px; }
            .rx-head { display: flex; justify-content: space-between; gap: 16px; padding-bottom: 18px; border-bottom: 3px solid #153B5B; margin-bottom: 20px; }
            .rx-brand h1 { font-size: 20px; color: #153B5B; margin-bottom: 4px; }
            .rx-brand p { font-size: 13px; color: #475569; }
            .rx-meta { text-align: ' . $align_opp . '; font-size: 12px; color: #475569; }
            .rx-code { font-family: "IBM Plex Mono", monospace; font-size: 13px; font-weight: 700; color: #153B5B; }
            .rx-patient { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 20px; background: #F7FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 14px 18px; margin-bottom: 22px; font-size: 13px; }
            .rx-symbol { font-size: 28px; font-weight: 700; color: #2584B5; margin-bottom: 10px; font-family: Georgia, serif; }
            table { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 13px; }
            th, td { padding: 10px 12px; border-bottom: 1px solid #E2E8F0; text-align: ' . $align_main . '; vertical-align: top; }
            th { background: #F1F5F9; color: #153B5B; font-size: 12px; font-weight: 700; }
            .rx-notes { border-top: 1px dashed #CBD5E1; padding-top: 14px; margin-top: 10px; font-size: 13px; color: #334155; }
            .rx-footer { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; margin-top: 32px; padding-top: 16px; border-top: 1px solid #E2E8F0; font-size: 12px; color: #64748B; }
            .rx-sign { border-top: 1px solid #153B5B; min-width: 180px; text-align: center; padding-top: 6px; color: #153B5B; font-weight: 600; }
            .rx-actions { max-width: 780px; margin: 0 auto 14px; display: flex; justify-content: flex-end; gap: 10px; }
            .rx-btn { background: #153B5B; color: #FFFFFF; border: 0; border-radius: 6px; padding: 8px 16px; font-size: 13px; cursor: pointer; text-decoration: none; }
            .rx-btn-alt { background: #FFFFFF; color: #153B5B; border: 1px solid #CBD5E1; }
            .rx-demo { font-size: 11px; color: #92400E; background: #FEF3C7; padding: 6px 10px; border-radius: 4px; margin-bottom: 14px; }
            @media print {
                body { background: #FFFFFF; padding: 0; }
                .rx-actions { display: none !important; }
                .rx-sheet { border: 0; border-radius: 0; padding: 0; max-width: 100%; }
            }
        ';
        ?>
        <!doctype html>
        <html lang="<?php echo esc_attr($html_lang); ?>" dir="<?php echo esc_attr($dir); ?>">
        <head>
            <meta charset="utf-8" />
            <meta name="viewport" content="width=device-width, initial-scale=1" />
            <meta name="robots" content="noindex, nofollow" />
            <title><?php echo esc_html(($is_ar ? 'روشتة طبية — ' : 'Prescription — ') . (string) $rx['prescription_code']); ?></title>
            <style><?php echo $css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static internal stylesheet with allowlisted alignment literals. ?></style>
        </head>
        <body>
            <div class="rx-actions">
                <a class="rx-btn rx-btn-alt" href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'cms_print_prescription', 'id' => (int) $rx['id'], 'lang' => $is_ar ? 'en' : 'ar'], admin_url('admin-post.php')), 'cms_clinic_print_rx_' . (int) $rx['id'], '_cms_nonce')); ?>">
                    <?php echo esc_html($is_ar ? 'English Version' : 'النسخة العربية'); ?>
                </a>
                <button type="button" class="rx-btn" onclick="window.print()">
                    <?php echo esc_html($is_ar ? 'طباعة الروشتة' : 'Print Prescription'); ?>
                </button>
            </div>
            <main class="rx-sheet">
                <div class="rx-demo">
                    <?php echo esc_html($is_ar ? 'بيئة تجريبية — بيانات مرضى اصطناعية فقط' : 'Demo Environment — Synthetic Patient Data Only'); ?>
                </div>
                <header class="rx-head">
                    <div class="rx-brand">
                        <h1><?php echo esc_html($doc_name); ?></h1>
                        <p><?php echo esc_html($doc_spec); ?></p>
                        <?php if ($clinic_name !== $doc_name): ?>
                            <p><?php echo esc_html($clinic_name); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="rx-meta">
                        <p class="rx-code"><?php echo esc_html((string) $rx['prescription_code']); ?></p>
                        <p><?php echo esc_html(($is_ar ? 'التاريخ: ' : 'Date: ') . substr((string) $rx['prescribed_at'], 0, 10)); ?></p>
                        <?php if (!empty($res['visit_code'])): ?>
                            <p class="rx-code"><?php echo esc_html(($is_ar ? 'زيارة: ' : 'Visit: ') . (string) $res['visit_code']); ?></p>
                        <?php endif; ?>
                    </div>
                </header>

                <section class="rx-patient">
                    <div><strong><?php echo esc_html($is_ar ? 'اسم المريض:' : 'Patient:'); ?></strong> <?php echo esc_html((string) ($pat['full_name'] ?? '')); ?></div>
                    <div><strong><?php echo esc_html($is_ar ? 'كود المريض:' : 'Patient Code:'); ?></strong> <span class="rx-code"><?php echo esc_html((string) ($pat['patient_code'] ?? '')); ?></span></div>
                    <div><strong><?php echo esc_html($is_ar ? 'تاريخ الميلاد:' : 'Date of Birth:'); ?></strong> <?php echo esc_html((string) ($pat['date_of_birth'] ?? '—')); ?></div>
                    <div><strong><?php echo esc_html($is_ar ? 'النوع:' : 'Gender:'); ?></strong> <?php echo esc_html((string) ($pat['gender'] ?? 'unspecified')); ?></div>
                </section>

                <div class="rx-symbol" dir="ltr">Rx</div>

                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th><?php echo esc_html($is_ar ? 'اسم الدواء' : 'Medication'); ?></th>
                            <th><?php echo esc_html($is_ar ? 'الجرعة' : 'Dosage'); ?></th>
                            <th><?php echo esc_html($is_ar ? 'التكرار' : 'Frequency'); ?></th>
                            <th><?php echo esc_html($is_ar ? 'المدة' : 'Duration'); ?></th>
                            <th><?php echo esc_html($is_ar ? 'تعليمات' : 'Instructions'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $idx => $item): ?>
                            <tr>
                                <td class="rx-code"><?php echo esc_html((string) ($idx + 1)); ?></td>
                                <td><strong><?php echo esc_html((string) ($item['medication_name'] ?? '')); ?></strong></td>
                                <td><?php echo esc_html((string) ($item['dosage'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($item['frequency'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($item['duration'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($item['instructions'] ?? '—')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if (!empty($rx['general_instructions'])): ?>
                    <div class="rx-notes">
                        <strong><?php echo esc_html($is_ar ? 'تعليمات عامة:' : 'General Instructions:'); ?></strong>
                        <p style="margin-top:4px;white-space:pre-line;"><?php echo esc_html((string) $rx['general_instructions']); ?></p>
                    </div>
                <?php endif; ?>

                <footer class="rx-footer">
                    <div>
                        <?php if ($branch_addr !== ''): ?>
                            <p><?php echo esc_html($branch_addr); ?></p>
                        <?php endif; ?>
                        <?php if ($branch_phone !== ''): ?>
                            <p dir="ltr"><?php echo esc_html($branch_phone); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="rx-sign"><?php echo esc_html($is_ar ? 'توقيع الطبيب' : 'Physician Signature'); ?></div>
                </footer>
            </main>
        </body>
        </html>
        <?php
        exit;
    }
}
