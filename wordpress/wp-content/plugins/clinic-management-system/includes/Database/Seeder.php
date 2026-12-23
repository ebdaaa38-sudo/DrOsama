<?php

declare(strict_types=1);

namespace ClinicCMS\Database;

use ClinicCMS\Core\Database;
use ClinicCMS\Core\Helpers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Idempotent synthetic demo data seeder.
 * Preserves exact clinic branding with ZERO invented doctor qualifications or real patient records.
 */
final class Seeder
{
    public static function run(): void
    {
        global $wpdb;
        $now = Database::now_utc();

        // 1. Primary branch
        $branches_tbl = Database::table('branches');
        $branch_id = (int) $wpdb->get_var("SELECT id FROM `{$branches_tbl}` ORDER BY is_primary DESC, id ASC LIMIT 1");
        if ($branch_id <= 0) {
            $working_hours = [
                'saturday'  => ['open' => '16:00', 'close' => '21:00', 'closed' => false],
                'sunday'    => ['open' => '16:00', 'close' => '21:00', 'closed' => false],
                'monday'    => ['open' => '16:00', 'close' => '21:00', 'closed' => false],
                'tuesday'   => ['open' => '16:00', 'close' => '21:00', 'closed' => false],
                'wednesday' => ['open' => '16:00', 'close' => '21:00', 'closed' => false],
                'thursday'  => ['open' => '16:00', 'close' => '21:00', 'closed' => false],
                'friday'    => ['open' => '16:00', 'close' => '21:00', 'closed' => true],
            ];
            $wpdb->insert($branches_tbl, [
                'name_en'                => 'Main Branch (Placeholder)',
                'name_ar'                => 'الفرع الرئيسي (بيانات تجريبية)',
                'address_en'             => 'Clinic address will be added by clinic administration.',
                'address_ar'             => 'سيتم إضافة عنوان العيادة بمعرفة إدارة العيادة.',
                'phone'                  => '+20 100 000 0000',
                'whatsapp'               => '+20 100 000 0000',
                'maps_embed_placeholder' => '',
                'working_hours_json'     => Helpers::json_encode_safe($working_hours),
                'is_active'              => 1,
                'is_primary'             => 1,
                'created_at'             => $now,
            ]);
            $branch_id = (int) $wpdb->insert_id;
        }

        // 2. Primary doctor (explicitly placeholder qualifications — nothing invented)
        $doctors_tbl = Database::table('doctors');
        $doctor_id = (int) $wpdb->get_var("SELECT id FROM `{$doctors_tbl}` ORDER BY is_default DESC, id ASC LIMIT 1");
        if ($doctor_id <= 0) {
            $wpdb->insert($doctors_tbl, [
                'wp_user_id'                    => null,
                'branch_id'                     => $branch_id,
                'full_name_en'                  => 'Dr. Osama El-Gebaly',
                'full_name_ar'                  => 'د. أسامة الجبالي',
                'specialty_en'                  => 'Internal Medicine',
                'specialty_ar'                  => 'باطنة عامة',
                'bio_en'                        => 'Internal Medicine clinic profile. Official biography and credentials will be entered by the doctor.',
                'bio_ar'                        => 'ملف عيادة الباطنة العامة. السيرة الذاتية والمؤهلات الرسمية تُضاف بمعرفة الدكتور.',
                'qualifications_placeholder'    => Helpers::json_encode_safe(['[Add verified qualification]']),
                'experience_placeholder'        => '[Add verified years of experience]',
                'achievements_placeholder'      => Helpers::json_encode_safe(['[Add verified achievements]']),
                'consultation_duration_minutes' => 30,
                'consultation_fee'              => null,
                'is_active'                     => 1,
                'is_default'                    => 1,
                'created_at'                    => $now,
                'updated_at'                    => $now,
            ]);
            $doctor_id = (int) $wpdb->insert_id;
        }

        // 3. Clinic settings
        $settings_tbl = Database::table('clinic_settings');
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM `{$settings_tbl}` WHERE setting_key = %s LIMIT 1", 'general'));
        if (!$exists) {
            $general = [
                'clinicNameAr'        => 'عيادة د. أسامة الجبالي',
                'clinicNameEn'        => 'Dr. Osama El-Gebaly Clinic',
                'specialtyAr'         => 'الباطنة العامة',
                'specialtyEn'         => 'Internal Medicine',
                'slotDurationMinutes' => 30,
                'emergencyNoticeAr'   => 'في الحالات الطارئة يرجى التوجه لأقرب مستشفى طوارئ فوراً.',
                'emergencyNoticeEn'   => 'For medical emergencies, please go to the nearest emergency department immediately.',
                'services'            => [
                    [
                        'id'      => 'general-internal',
                        'titleAr' => 'كشف الباطنة العامة',
                        'titleEn' => 'General Internal Medicine',
                        'descAr'  => 'تقييم وتشخيص حالات الباطنة العامة مع خطة متابعة واضحة.',
                        'descEn'  => 'Clinical evaluation and follow-up planning for general adult medicine.',
                    ],
                    [
                        'id'      => 'chronic-followup',
                        'titleAr' => 'متابعة الأمراض المزمنة',
                        'titleEn' => 'Chronic Condition Follow-Up',
                        'descAr'  => 'متابعة دورية لمرضى الضغط والسكر والغدة الدرقية وفق السجل الطبي.',
                        'descEn'  => 'Longitudinal monitoring for chronic internal medicine conditions.',
                    ],
                ],
            ];
            $wpdb->insert($settings_tbl, [
                'setting_key'        => 'general',
                'value_json'         => Helpers::json_encode_safe($general),
                'updated_by_user_id' => null,
                'updated_at'         => $now,
            ]);
        }

        // 4. Synthetic demo patients (3 fictional records only — zero real PHI)
        $patients_tbl = Database::table('patients');
        $patient_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$patients_tbl}`");
        if ($patient_count === 0) {
            $demo_patients = [
                [
                    'code'           => 'CLN-DEMO-1001',
                    'full_name'      => 'مريض تجريبي 1 (Synthetic Demo)',
                    'gender'         => 'male',
                    'dob'            => '1978-04-12',
                    'phone'          => '+201000000011',
                    'email'          => 'demo.patient1@example.invalid',
                    'classification' => 'returning',
                    'history'        => ['chronic' => 'Hypertension (demo)', 'allergies' => 'None reported (demo)'],
                    'complaint'      => 'متابعة ضغط الدم (بيانات تجريبية)',
                ],
                [
                    'code'           => 'CLN-DEMO-1002',
                    'full_name'      => 'مريضة تجريبية 2 (Synthetic Demo)',
                    'gender'         => 'female',
                    'dob'            => '1985-09-21',
                    'phone'          => '+201000000022',
                    'email'          => 'demo.patient2@example.invalid',
                    'classification' => 'active',
                    'history'        => ['chronic' => 'Type 2 Diabetes (demo)', 'allergies' => 'Penicillin (demo)'],
                    'complaint'      => 'مراجعة تحليل السكر التراكمي (بيانات تجريبية)',
                ],
                [
                    'code'           => 'CLN-DEMO-1003',
                    'full_name'      => 'مريض تجريبي 3 (Synthetic Demo)',
                    'gender'         => 'male',
                    'dob'            => '1992-01-30',
                    'phone'          => '+201000000033',
                    'email'          => 'demo.patient3@example.invalid',
                    'classification' => 'new',
                    'history'        => ['chronic' => 'None (demo)', 'allergies' => 'Not collected'],
                    'complaint'      => 'كشف أولي عام (بيانات تجريبية)',
                ],
            ];

            $histories_tbl = Database::table('medical_histories');
            $visits_tbl = Database::table('visits');
            $appts_tbl = Database::table('appointments');
            $follow_tbl = Database::table('follow_ups');
            $tomorrow = gmdate('Y-m-d', time() + 86400);

            foreach ($demo_patients as $idx => $dp) {
                $wpdb->insert($patients_tbl, [
                    'patient_code'            => $dp['code'],
                    'wp_user_id'              => null,
                    'primary_doctor_id'       => $doctor_id,
                    'branch_id'               => $branch_id,
                    'full_name'               => $dp['full_name'],
                    'date_of_birth'           => $dp['dob'],
                    'gender'                  => $dp['gender'],
                    'phone'                   => $dp['phone'],
                    'email'                   => $dp['email'],
                    'address'                 => 'Synthetic Demo Address',
                    'emergency_contact_name'  => 'Demo Contact',
                    'emergency_contact_phone' => '+201000000099',
                    'classification'          => $dp['classification'],
                    'account_status'          => 'active',
                    'is_synthetic_demo'       => 1,
                    'registered_at'           => $now,
                    'updated_at'              => $now,
                ]);
                $pid = (int) $wpdb->insert_id;

                $wpdb->insert($histories_tbl, [
                    'patient_id'         => $pid,
                    'chronic_conditions' => $dp['history']['chronic'],
                    'allergies'          => $dp['history']['allergies'],
                    'smoking_status'     => 'not_collected',
                    'created_at'         => $now,
                    'updated_at'         => $now,
                ]);

                $start_hour = 16 + $idx;
                $start_time = sprintf('%02d:00', $start_hour);
                $end_time = Helpers::add_minutes_to_time($start_time, 30);

                $wpdb->insert($appts_tbl, [
                    'booking_code'           => sprintf('BK-DEMO-10%d', $idx + 1),
                    'patient_id'             => $pid,
                    'doctor_id'              => $doctor_id,
                    'branch_id'              => $branch_id,
                    'patient_name_snapshot'  => $dp['full_name'],
                    'patient_phone_snapshot' => $dp['phone'],
                    'patient_email_snapshot' => $dp['email'],
                    'appointment_date'       => $tomorrow,
                    'start_time'             => $start_time,
                    'end_time'               => $end_time,
                    'duration_minutes'       => 30,
                    'visit_type'             => $idx === 2 ? 'consultation' : 'follow_up',
                    'status'                 => $idx === 0 ? 'confirmed' : 'pending',
                    'is_waiting_list'        => 0,
                    'reason'                 => $dp['complaint'],
                    'created_at'             => $now,
                    'updated_at'             => $now,
                ]);

                if ($idx < 2) {
                    $wpdb->insert($visits_tbl, [
                        'visit_code'           => sprintf('VST-DEMO-10%d', $idx + 1),
                        'patient_id'           => $pid,
                        'doctor_id'            => $doctor_id,
                        'visit_date'           => $now,
                        'chief_complaint'      => $dp['complaint'],
                        'symptoms'             => 'Synthetic demo symptom notes.',
                        'clinical_examination' => 'Synthetic demo exam findings.',
                        'treatment_plan'       => 'Synthetic demo follow-up plan.',
                        'addendums_json'       => '[]',
                        'follow_up_date'       => gmdate('Y-m-d', time() + (14 * 86400)),
                        'is_locked'            => 1,
                        'created_at'           => $now,
                        'updated_at'           => $now,
                    ]);
                    $vid = (int) $wpdb->insert_id;

                    $wpdb->insert($follow_tbl, [
                        'patient_id'        => $pid,
                        'doctor_id'         => $doctor_id,
                        'previous_visit_id' => $vid,
                        'due_date'          => gmdate('Y-m-d', time() + (14 * 86400)),
                        'reason'            => 'متابعة دورية (بيانات تجريبية)',
                        'status'            => 'scheduled',
                        'reminder_sent'     => 0,
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ]);
                }
            }
        }
    }
}
