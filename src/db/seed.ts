import { count, eq } from 'drizzle-orm';
import { db } from './index.ts';
import {
  appointments,
  auditLogs,
  branches,
  clinicSettings,
  diagnoses,
  doctors,
  followUps,
  labOrders,
  labResults,
  medicalHistories,
  patients,
  prescriptionItems,
  prescriptions,
  visits,
  vitalSigns,
} from './schema.ts';
import { ensureBaseRoles } from '../middleware/auth.ts';

let seedPromise: Promise<void> | null = null;

function isoDateOffset(daysOffset: number): string {
  const d = new Date();
  d.setDate(d.getDate() + daysOffset);
  return d.toISOString().slice(0, 10);
}

export async function ensureClinicSeeded(): Promise<void> {
  if (!seedPromise) {
    seedPromise = runSeed().catch((err) => {
      seedPromise = null;
      console.error('Clinic seed error:', err);
    });
  }
  return seedPromise;
}

async function runSeed(): Promise<void> {
  await ensureBaseRoles();

  // 1. Branch
  const existingBranches = await db.select().from(branches).limit(1);
  let branchId: string;
  if (existingBranches[0]) {
    branchId = existingBranches[0].id;
  } else {
    const [b] = await db
      .insert(branches)
      .values({
        nameEn: 'Main Branch (Placeholder Address)',
        nameAr: 'الفرع الرئيسي (عنوان تجريبي قابل للتعديل)',
        addressEn: 'Medical Plaza Street, District Name — Edit from Admin Settings',
        addressAr: 'شارع المركز الطبي، الحي — يرجى تحديث العنوان الفعلي من إعدادات الإدارة',
        phone: '+20 100 000 0000',
        whatsapp: '+20 100 000 0000',
        mapsEmbedPlaceholder: '30.0444,31.2357',
        workingHoursJson: {
          saturday: { open: '16:00', close: '21:00' },
          sunday: { open: '16:00', close: '21:00' },
          monday: { open: '16:00', close: '21:00' },
          tuesday: { open: '16:00', close: '21:00' },
          wednesday: { open: '16:00', close: '21:00' },
          thursday: { open: '16:00', close: '20:00' },
          friday: { open: '00:00', close: '00:00', closed: true },
        },
        isActive: true,
        isPrimary: true,
      })
      .returning();
    branchId = b.id;
  }

  // 2. Doctor (Dr. Osama El-Gebaly — no invented credentials!)
  const existingDoctors = await db.select().from(doctors).limit(1);
  let doctorId: string;
  if (existingDoctors[0]) {
    doctorId = existingDoctors[0].id;
  } else {
    const [d] = await db
      .insert(doctors)
      .values({
        branchId,
        fullNameEn: 'Dr. Osama El-Gebaly',
        fullNameAr: 'د. أسامة الجبالي',
        specialtyEn: 'Internal Medicine',
        specialtyAr: 'الباطنة العامة',
        bioEn:
          'Dedicated internal medicine consultation, structured chronic disease follow-up, and longitudinal medical care. Update this biography with verified credentials from the Admin Dashboard.',
        bioAr:
          'استشارات الباطنة العامة، والمتابعة الدورية المنظمة للأمراض المزمنة، ورعاية طبية شاملة ومستمرة لكل مريض. يمكن تحديث السيرة الذاتية والمؤهلات المعتمدة من لوحة تحكم الإدارة.',
        qualificationsPlaceholder: [
          'Editable placeholder: Add verified medical degree and university',
          'Editable placeholder: Add verified specialty board or fellowship',
          'Editable placeholder: Add verified medical syndicate registration',
        ],
        experiencePlaceholder:
          'Editable placeholder: Add verified years of practice, hospital appointments, and clinical leadership roles.',
        achievementsPlaceholder: [
          'Editable placeholder: Add verified clinical contributions or publications',
          'Editable placeholder: Add verified memberships in medical societies',
        ],
        consultationDurationMinutes: 30,
        consultationFee: null,
        isActive: true,
        isDefault: true,
      })
      .returning();
    doctorId = d.id;
  }

  // 3. Default Clinic Settings (editable)
  const existingSettings = await db.select().from(clinicSettings).where(eq(clinicSettings.key, 'general')).limit(1);
  if (!existingSettings[0]) {
    await db.insert(clinicSettings).values({
      key: 'general',
      valueJson: {
        clinicNameAr: 'عيادة د. أسامة الجبالي',
        clinicNameEn: 'Dr. Osama El-Gebaly Clinic',
        specialtyAr: 'الباطنة العامة',
        specialtyEn: 'Internal Medicine',
        slotDurationMinutes: 30,
        emergencyNoticeAr: 'خدمة الرسائل غير مخصصة للحالات الطارئة. في حالات الطوارئ يرجى التوجه لأقرب مستشفى فوراً.',
        emergencyNoticeEn: 'Messaging is not for medical emergencies. In an emergency, please visit the nearest hospital immediately.',
        services: [
          {
            id: 'general-internal',
            titleAr: 'استشارات الباطنة العامة',
            titleEn: 'General Internal Medicine Consultations',
            descAr: 'تقييم طبي شامل للأعراض الباطنية الحادة والمزمنة مع وضع خطة فحوصات ومتابعة دقيقة.',
            descEn: 'Comprehensive medical evaluation for acute and chronic internal complaints with clear diagnostic planning.',
          },
          {
            id: 'chronic-care',
            titleAr: 'متابعة الأمراض المزمنة',
            titleEn: 'Chronic Disease Follow-Up',
            descAr: 'برامج متابعة منتظمة لضغط الدم، والسكري، واضطرابات الدهون والغدة الدرقية وفق ملف طبي موثق.',
            descEn: 'Structured longitudinal monitoring for hypertension, diabetes, lipid, and thyroid conditions with documented records.',
          },
          {
            id: 'preventive-check',
            titleAr: 'الفحص الدوري والوقائي',
            titleEn: 'Preventive & Periodic Checkups',
            descAr: 'مراجعة المؤشرات الحيوية والتحاليل المخبرية الدورية للكشف المبكر والحفاظ على الصحة العامة.',
            descEn: 'Periodic review of vital signs and laboratory panels to support early detection and sustained wellness.',
          },
          {
            id: 'lab-review',
            titleAr: 'مراجعة التحاليل والتقارير الطبية',
            titleEn: 'Laboratory & Report Review',
            descAr: 'قراءة منهجية لنتائج الفحوصات المخبرية والتقارير السابقة ومقارنتها بالتاريخ المرضي للمريض.',
            descEn: 'Methodical review of laboratory results and prior reports integrated into the patient medical timeline.',
          },
        ],
      },
    });
  }

  // 4. Synthetic demo records (only seeded once if patients table is empty)
  const [{ value: patientCount }] = await db.select({ value: count() }).from(patients);
  if (Number(patientCount) > 0) {
    return;
  }

  const demoPatientsData = [
    {
      patientCode: 'CLN-2026-0001',
      fullName: 'محمود عبد الرحمن (بيانات تجريبية)',
      dateOfBirth: '1972-04-18',
      gender: 'male',
      phone: '01000001001',
      email: 'demo.patient1@example.local',
      address: 'مدينة نصر، القاهرة (تجريبي)',
      emergencyContactName: 'سارة محمود',
      emergencyContactPhone: '01000001099',
      nationalIdLast4: '4821',
      classification: 'returning',
      history: {
        previousDiseases: 'ارتفاع ضغط الدم منذ 6 سنوات',
        chronicConditions: 'ارتفاع ضغط الدم الأساسي، السكري من النوع الثاني',
        previousSurgeries: 'استئصال الزائدة الدودية (2004)',
        familyHistory: 'تاريخ عائلي للسكري لدى الوالد',
        allergies: 'لا توجد حساسية دوائية معروفة',
        currentMedications: 'Amlodipine 5mg يومياً، Metformin 850mg مرتين يومياً',
        smokingStatus: 'former',
        additionalNotes: 'سجل تجريبي اصطناعي لأغراض العرض فقط.',
      },
      visit: {
        visitCode: 'VST-2026-0101',
        daysAgo: 14,
        chiefComplaint: 'متابعة دورية لضغط الدم والسكر التراكمي',
        symptoms: 'صداع خفيف صباحاً أحياناً، بدون دوخة أو ألم بالصدر',
        clinicalExamination: 'حالة عامة جيدة، فحص القلب والرئتين طبيعي، لا يوجد تورم بالطرفين السفليين.',
        treatmentPlan: 'الاستمرار على خطة العلاج الحالية مع مراجعة نتائج التحاليل وتنظيم الغذاء.',
        doctorNotes: 'تم شرح أهمية قياس الضغط المنزلي يومياً وتدوين القراءات قبل الزيارة القادمة.',
        followUpDaysFromNow: 16,
        vitals: { sys: 138, dia: 86, hr: 76, temp: '36.8', rr: 16, spo2: 98, wt: '86.5', ht: '175', bmi: '28.2' },
        diagnosis: { icdCode: 'I10', title: 'ارتفاع ضغط الدم الأساسي (تجريبي)', severity: 'chronic', status: 'monitoring' },
        meds: [
          { medicationName: 'Amlodipine', dosage: '5 mg', frequency: 'مرة واحدة صباحاً', duration: 'مستمر - 30 يوماً', instructions: 'بعد الإفطار' },
          { medicationName: 'Metformin', dosage: '850 mg', frequency: 'مرتين يومياً', duration: 'مستمر - 30 يوماً', instructions: 'مع وجبتي الغداء والعشاء' },
        ],
        labs: [
          { testName: 'HbA1c', resultValue: '6.9', unit: '%', referenceRange: '< 6.5%', flag: 'high' },
          { testName: 'Serum Creatinine', resultValue: '0.9', unit: 'mg/dL', referenceRange: '0.7 - 1.3', flag: 'normal' },
        ],
      },
    },
    {
      patientCode: 'CLN-2026-0002',
      fullName: 'نادية حسن إبراهيم (بيانات تجريبية)',
      dateOfBirth: '1986-09-05',
      gender: 'female',
      phone: '01000002002',
      email: 'demo.patient2@example.local',
      address: 'مصر الجديدة، القاهرة (تجريبي)',
      emergencyContactName: 'طارق حسن',
      emergencyContactPhone: '01000002088',
      nationalIdLast4: '7190',
      classification: 'active',
      history: {
        previousDiseases: 'خمول خفيف بالغدة الدرقية',
        chronicConditions: 'قصور الغدة الدرقية',
        previousSurgeries: 'لا توجد',
        familyHistory: 'خمول بالغدة الدرقية لدى الأخت',
        allergies: 'حساسية من البنسلين',
        currentMedications: 'Levothyroxine 50mcg صباحاً',
        smokingStatus: 'never',
        additionalNotes: 'سجل تجريبي اصطناعي لأغراض العرض فقط.',
      },
      visit: {
        visitCode: 'VST-2026-0102',
        daysAgo: 7,
        chiefComplaint: 'إرهاق عام وطلب مراجعة تحاليل الغدة الدرقية',
        symptoms: 'تعب متوسط خلال الأسبوعين الماضيين',
        clinicalExamination: 'علامات حيوية مستقرة، فحص الرقبة بدون تضخم واضح.',
        treatmentPlan: 'إعادة تحليل TSH بعد 6 أسابيع مع الالتزام بموعد الجرعة الصباحية على معدة فارغة.',
        doctorNotes: 'تأكدت المريضة من عدم تناول مكملات الحديد أو الكالسيوم قبل مرور 4 ساعات.',
        followUpDaysFromNow: 3,
        vitals: { sys: 116, dia: 74, hr: 72, temp: '36.7', rr: 15, spo2: 99, wt: '67.0', ht: '164', bmi: '24.9' },
        diagnosis: { icdCode: 'E03.9', title: 'قصور الغدة الدرقية قيد المتابعة', severity: 'mild', status: 'monitoring' },
        meds: [
          { medicationName: 'Levothyroxine', dosage: '50 mcg', frequency: 'مرة واحدة يومياً', duration: '30 يوماً', instructions: 'قبل الإفطار بـ 30 دقيقة على معدة فارغة' },
        ],
        labs: [
          { testName: 'TSH', resultValue: '3.2', unit: 'mIU/L', referenceRange: '0.4 - 4.0', flag: 'normal' },
          { testName: 'Vitamin D (25-OH)', resultValue: '22', unit: 'ng/mL', referenceRange: '30 - 100', flag: 'low' },
        ],
      },
    },
    {
      patientCode: 'CLN-2026-0003',
      fullName: 'أحمد سامي عبد الله (بيانات تجريبية)',
      dateOfBirth: '1991-01-27',
      gender: 'male',
      phone: '01000003003',
      email: 'demo.patient3@example.local',
      address: 'المعادي، القاهرة (تجريبي)',
      emergencyContactName: 'منى سامي',
      emergencyContactPhone: '01000003077',
      nationalIdLast4: '2043',
      classification: 'new',
      history: {
        previousDiseases: 'لا توجد أمراض مزمنة مسجلة',
        chronicConditions: 'لا توجد',
        previousSurgeries: 'لا توجد',
        familyHistory: 'غير مسجل',
        allergies: 'لا توجد حساسية معروفة',
        currentMedications: 'لا توجد',
        smokingStatus: 'current',
        additionalNotes: 'سجل تجريبي اصطناعي لأغراض العرض فقط.',
      },
      visit: null,
    },
  ];

  const insertedPatients: Array<{ id: string; fullName: string; phone: string }> = [];

  for (const dp of demoPatientsData) {
    const [p] = await db
      .insert(patients)
      .values({
        patientCode: dp.patientCode,
        primaryDoctorId: doctorId,
        branchId,
        fullName: dp.fullName,
        dateOfBirth: dp.dateOfBirth,
        gender: dp.gender,
        phone: dp.phone,
        email: dp.email,
        address: dp.address,
        emergencyContactName: dp.emergencyContactName,
        emergencyContactPhone: dp.emergencyContactPhone,
        nationalIdLast4: dp.nationalIdLast4,
        classification: dp.classification,
        accountStatus: 'active',
        isSyntheticDemo: true,
      })
      .returning();

    insertedPatients.push({ id: p.id, fullName: p.fullName, phone: p.phone });

    await db.insert(medicalHistories).values({
      patientId: p.id,
      ...dp.history,
    });

    if (dp.visit) {
      const visitDate = new Date();
      visitDate.setDate(visitDate.getDate() - dp.visit.daysAgo);

      const [v] = await db
        .insert(visits)
        .values({
          visitCode: dp.visit.visitCode,
          patientId: p.id,
          doctorId,
          visitDate,
          chiefComplaint: dp.visit.chiefComplaint,
          symptoms: dp.visit.symptoms,
          clinicalExamination: dp.visit.clinicalExamination,
          treatmentPlan: dp.visit.treatmentPlan,
          doctorNotes: dp.visit.doctorNotes,
          followUpDate: isoDateOffset(dp.visit.followUpDaysFromNow),
          isLocked: true,
        })
        .returning();

      await db.insert(vitalSigns).values({
        patientId: p.id,
        visitId: v.id,
        bloodPressureSystolic: dp.visit.vitals.sys,
        bloodPressureDiastolic: dp.visit.vitals.dia,
        heartRate: dp.visit.vitals.hr,
        temperatureC: dp.visit.vitals.temp,
        respiratoryRate: dp.visit.vitals.rr,
        oxygenSaturation: dp.visit.vitals.spo2,
        weightKg: dp.visit.vitals.wt,
        heightCm: dp.visit.vitals.ht,
        bmi: dp.visit.vitals.bmi,
        recordedAt: visitDate,
      });

      await db.insert(diagnoses).values({
        patientId: p.id,
        visitId: v.id,
        doctorId,
        icdCode: dp.visit.diagnosis.icdCode,
        title: dp.visit.diagnosis.title,
        severity: dp.visit.diagnosis.severity,
        status: dp.visit.diagnosis.status,
      });

      const [rx] = await db
        .insert(prescriptions)
        .values({
          prescriptionCode: `RX-${dp.visit.visitCode}`,
          patientId: p.id,
          visitId: v.id,
          doctorId,
          generalInstructions: 'يرجى الالتزام بالمواعيد المحددة ومراجعة الطبيب عند ظهور أي أعراض جديدة.',
          prescribedAt: visitDate,
        })
        .returning();

      for (const item of dp.visit.meds) {
        await db.insert(prescriptionItems).values({
          prescriptionId: rx.id,
          ...item,
        });
      }

      for (const lab of dp.visit.labs) {
        const [order] = await db
          .insert(labOrders)
          .values({
            patientId: p.id,
            visitId: v.id,
            doctorId,
            testName: lab.testName,
            status: 'reviewed',
            requestedAt: visitDate,
          })
          .returning();

        await db.insert(labResults).values({
          patientId: p.id,
          labOrderId: order.id,
          visitId: v.id,
          testName: lab.testName,
          resultValue: lab.resultValue,
          unit: lab.unit,
          referenceRange: lab.referenceRange,
          flag: lab.flag,
          resultDate: isoDateOffset(-dp.visit.daysAgo + 2),
          doctorComments: 'تمت مراجعة النتيجة وإدراجها في الملف الطبي.',
          reviewedByDoctorId: doctorId,
          reviewedAt: visitDate,
        });
      }

      await db.insert(followUps).values({
        patientId: p.id,
        doctorId,
        previousVisitId: v.id,
        dueDate: isoDateOffset(dp.visit.followUpDaysFromNow),
        reason: dp.visit.chiefComplaint,
        status: 'scheduled',
      });
    }
  }

  // Appointments across today and upcoming days
  const today = isoDateOffset(0);
  const tomorrow = isoDateOffset(1);
  const nextWeek = isoDateOffset(3);

  const apptSeeds = [
    {
      bookingCode: 'BK-2026-1001',
      patient: insertedPatients[0],
      date: today,
      start: '16:30',
      end: '17:00',
      type: 'follow_up',
      status: 'confirmed',
      reason: 'متابعة ضغط الدم ومراجعة السكر التراكمي',
    },
    {
      bookingCode: 'BK-2026-1002',
      patient: insertedPatients[1],
      date: today,
      start: '17:30',
      end: '18:00',
      type: 'chronic_care',
      status: 'checked_in',
      reason: 'مراجعة تحاليل الغدة الدرقية وفيتامين د',
    },
    {
      bookingCode: 'BK-2026-1003',
      patient: insertedPatients[2],
      date: today,
      start: '18:30',
      end: '19:00',
      type: 'consultation',
      status: 'pending',
      reason: 'استشارة باطنة عامة أولى',
    },
    {
      bookingCode: 'BK-2026-1004',
      patient: insertedPatients[0],
      date: tomorrow,
      start: '17:00',
      end: '17:30',
      type: 'follow_up',
      status: 'confirmed',
      reason: 'مراجعة قياسات الضغط المنزلية',
    },
    {
      bookingCode: 'BK-2026-1005',
      patient: insertedPatients[1],
      date: nextWeek,
      start: '16:00',
      end: '16:30',
      type: 'follow_up',
      status: 'pending',
      reason: 'متابعة بعد تعديل الجرعة',
    },
  ];

  for (const a of apptSeeds) {
    await db
      .insert(appointments)
      .values({
        bookingCode: a.bookingCode,
        patientId: a.patient.id,
        doctorId,
        branchId,
        patientNameSnapshot: a.patient.fullName,
        patientPhoneSnapshot: a.patient.phone,
        appointmentDate: a.date,
        startTime: a.start,
        endTime: a.end,
        durationMinutes: 30,
        visitType: a.type,
        status: a.status,
        reason: a.reason,
      })
      .onConflictDoNothing({ target: appointments.bookingCode });
  }

  await db.insert(auditLogs).values({
    actorEmail: 'system@clinic.local',
    actorRole: 'system',
    action: 'SEED_SYNTHETIC_DEMO_DATA',
    entityType: 'clinic',
    entityId: branchId,
    metadataJson: { patientsSeeded: insertedPatients.length, note: 'Synthetic demo records initialized for development preview.' },
  });
}
