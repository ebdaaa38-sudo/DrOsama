import {
  boolean,
  date,
  integer,
  jsonb,
  numeric,
  pgTable,
  text,
  timestamp,
  uniqueIndex,
  uuid,
  index,
} from 'drizzle-orm/pg-core';
import { sql } from 'drizzle-orm';

// 1. Roles
export const roles = pgTable('roles', {
  id: uuid('id').defaultRandom().primaryKey(),
  code: text('code').notNull().unique(), // 'super_admin' | 'doctor' | 'receptionist' | 'patient'
  nameEn: text('name_en').notNull(),
  nameAr: text('name_ar').notNull(),
  description: text('description'),
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 2. Profiles (linked to Firebase Auth UID)
export const profiles = pgTable(
  'profiles',
  {
    id: uuid('id').defaultRandom().primaryKey(),
    uid: text('uid').notNull().unique(),
    email: text('email').notNull(),
    fullName: text('full_name').notNull(),
    phone: text('phone'),
    roleId: uuid('role_id')
      .references(() => roles.id)
      .notNull(),
    roleCode: text('role_code').notNull().default('patient'),
    avatarUrl: text('avatar_url'),
    preferredLanguage: text('preferred_language').notNull().default('ar'),
    isActive: boolean('is_active').notNull().default(true),
    createdAt: timestamp('created_at').defaultNow().notNull(),
    updatedAt: timestamp('updated_at').defaultNow().notNull(),
  },
  (t) => [index('profiles_email_idx').on(t.email), index('profiles_role_idx').on(t.roleCode)]
);

// 3. Branches
export const branches = pgTable('branches', {
  id: uuid('id').defaultRandom().primaryKey(),
  nameEn: text('name_en').notNull(),
  nameAr: text('name_ar').notNull(),
  addressEn: text('address_en').notNull(),
  addressAr: text('address_ar').notNull(),
  phone: text('phone').notNull(),
  whatsapp: text('whatsapp'),
  mapsEmbedPlaceholder: text('maps_embed_placeholder'),
  workingHoursJson: jsonb('working_hours_json').$type<Record<string, { open: string; close: string; closed?: boolean }>>(),
  isActive: boolean('is_active').notNull().default(true),
  isPrimary: boolean('is_primary').notNull().default(false),
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 4. Doctors
export const doctors = pgTable('doctors', {
  id: uuid('id').defaultRandom().primaryKey(),
  profileId: uuid('profile_id').references(() => profiles.id),
  branchId: uuid('branch_id').references(() => branches.id),
  fullNameEn: text('full_name_en').notNull(),
  fullNameAr: text('full_name_ar').notNull(),
  specialtyEn: text('specialty_en').notNull(),
  specialtyAr: text('specialty_ar').notNull(),
  bioEn: text('bio_en'),
  bioAr: text('bio_ar'),
  qualificationsPlaceholder: jsonb('qualifications_placeholder').$type<string[]>(),
  experiencePlaceholder: text('experience_placeholder'),
  achievementsPlaceholder: jsonb('achievements_placeholder').$type<string[]>(),
  consultationDurationMinutes: integer('consultation_duration_minutes').notNull().default(30),
  consultationFee: numeric('consultation_fee', { precision: 10, scale: 2 }),
  isActive: boolean('is_active').notNull().default(true),
  isDefault: boolean('is_default').notNull().default(false),
  createdAt: timestamp('created_at').defaultNow().notNull(),
  updatedAt: timestamp('updated_at').defaultNow().notNull(),
});

// 5. Patients
export const patients = pgTable(
  'patients',
  {
    id: uuid('id').defaultRandom().primaryKey(),
    patientCode: text('patient_code').notNull().unique(), // e.g., CLN-2026-0001
    profileId: uuid('profile_id').references(() => profiles.id),
    primaryDoctorId: uuid('primary_doctor_id').references(() => doctors.id),
    branchId: uuid('branch_id').references(() => branches.id),
    fullName: text('full_name').notNull(),
    dateOfBirth: date('date_of_birth'),
    gender: text('gender').notNull().default('unspecified'), // 'male' | 'female' | 'unspecified'
    phone: text('phone').notNull(),
    email: text('email'),
    address: text('address'),
    emergencyContactName: text('emergency_contact_name'),
    emergencyContactPhone: text('emergency_contact_phone'),
    nationalIdLast4: text('national_id_last4'),
    classification: text('classification').notNull().default('new'), // 'new' | 'returning' | 'active' | 'inactive'
    accountStatus: text('account_status').notNull().default('active'), // 'active' | 'inactive' | 'archived'
    isSyntheticDemo: boolean('is_synthetic_demo').notNull().default(false),
    registeredAt: timestamp('registered_at').defaultNow().notNull(),
    archivedAt: timestamp('archived_at'),
    updatedAt: timestamp('updated_at').defaultNow().notNull(),
  },
  (t) => [
    index('patients_phone_idx').on(t.phone),
    index('patients_name_idx').on(t.fullName),
    index('patients_code_idx').on(t.patientCode),
    index('patients_profile_idx').on(t.profileId),
  ]
);

// 6. Appointments
export const appointments = pgTable(
  'appointments',
  {
    id: uuid('id').defaultRandom().primaryKey(),
    bookingCode: text('booking_code').notNull().unique(),
    patientId: uuid('patient_id').references(() => patients.id),
    doctorId: uuid('doctor_id')
      .references(() => doctors.id)
      .notNull(),
    branchId: uuid('branch_id').references(() => branches.id),
    patientNameSnapshot: text('patient_name_snapshot').notNull(),
    patientPhoneSnapshot: text('patient_phone_snapshot').notNull(),
    patientEmailSnapshot: text('patient_email_snapshot'),
    appointmentDate: date('appointment_date').notNull(),
    startTime: text('start_time').notNull(), // HH:mm
    endTime: text('end_time').notNull(), // HH:mm
    durationMinutes: integer('duration_minutes').notNull().default(30),
    visitType: text('visit_type').notNull().default('consultation'), // 'consultation' | 'follow_up' | 'chronic_care'
    status: text('status').notNull().default('pending'), // 'pending' | 'confirmed' | 'checked_in' | 'in_progress' | 'completed' | 'cancelled' | 'no_show'
    isWaitingList: boolean('is_waiting_list').notNull().default(false),
    reason: text('reason'),
    receptionNotes: text('reception_notes'),
    createdByProfileId: uuid('created_by_profile_id').references(() => profiles.id),
    createdAt: timestamp('created_at').defaultNow().notNull(),
    updatedAt: timestamp('updated_at').defaultNow().notNull(),
  },
  (t) => [
    index('appointments_date_idx').on(t.appointmentDate),
    index('appointments_doctor_date_idx').on(t.doctorId, t.appointmentDate),
    index('appointments_patient_idx').on(t.patientId),
    uniqueIndex('appointments_no_double_book_idx')
      .on(t.doctorId, t.appointmentDate, t.startTime)
      .where(sql`${t.isWaitingList} = false AND ${t.status} <> 'cancelled'`),
  ]
);

// 7. Medical Histories (1 per patient)
export const medicalHistories = pgTable('medical_histories', {
  id: uuid('id').defaultRandom().primaryKey(),
  patientId: uuid('patient_id')
    .references(() => patients.id)
    .notNull()
    .unique(),
  previousDiseases: text('previous_diseases'),
  chronicConditions: text('chronic_conditions'),
  previousSurgeries: text('previous_surgeries'),
  familyHistory: text('family_history'),
  allergies: text('allergies'),
  currentMedications: text('current_medications'),
  smokingStatus: text('smoking_status'), // 'never' | 'former' | 'current' | 'not_collected'
  additionalNotes: text('additional_notes'),
  updatedByProfileId: uuid('updated_by_profile_id').references(() => profiles.id),
  createdAt: timestamp('created_at').defaultNow().notNull(),
  updatedAt: timestamp('updated_at').defaultNow().notNull(),
});

// 8. Clinical Visits (Immutable history with addendum support)
export const visits = pgTable(
  'visits',
  {
    id: uuid('id').defaultRandom().primaryKey(),
    visitCode: text('visit_code').notNull().unique(),
    patientId: uuid('patient_id')
      .references(() => patients.id)
      .notNull(),
    doctorId: uuid('doctor_id')
      .references(() => doctors.id)
      .notNull(),
    appointmentId: uuid('appointment_id').references(() => appointments.id),
    visitDate: timestamp('visit_date').defaultNow().notNull(),
    chiefComplaint: text('chief_complaint').notNull(),
    symptoms: text('symptoms'),
    clinicalExamination: text('clinical_examination'),
    treatmentPlan: text('treatment_plan'),
    doctorNotes: text('doctor_notes'),
    addendumsJson: jsonb('addendums_json').$type<Array<{ id: string; note: string; authorName: string; createdAt: string }>>().default([]),
    followUpDate: date('follow_up_date'),
    isLocked: boolean('is_locked').notNull().default(false),
    createdAt: timestamp('created_at').defaultNow().notNull(),
    updatedAt: timestamp('updated_at').defaultNow().notNull(),
  },
  (t) => [index('visits_patient_idx').on(t.patientId), index('visits_date_idx').on(t.visitDate)]
);

// 9. Vital Signs
export const vitalSigns = pgTable('vital_signs', {
  id: uuid('id').defaultRandom().primaryKey(),
  patientId: uuid('patient_id')
    .references(() => patients.id)
    .notNull(),
  visitId: uuid('visit_id').references(() => visits.id),
  bloodPressureSystolic: integer('blood_pressure_systolic'),
  bloodPressureDiastolic: integer('blood_pressure_diastolic'),
  heartRate: integer('heart_rate'),
  temperatureC: numeric('temperature_c', { precision: 4, scale: 1 }),
  respiratoryRate: integer('respiratory_rate'),
  oxygenSaturation: integer('oxygen_saturation'),
  weightKg: numeric('weight_kg', { precision: 5, scale: 1 }),
  heightCm: numeric('height_cm', { precision: 5, scale: 1 }),
  bmi: numeric('bmi', { precision: 4, scale: 1 }),
  recordedByProfileId: uuid('recorded_by_profile_id').references(() => profiles.id),
  recordedAt: timestamp('recorded_at').defaultNow().notNull(),
});

// 10. Diagnoses
export const diagnoses = pgTable('diagnoses', {
  id: uuid('id').defaultRandom().primaryKey(),
  patientId: uuid('patient_id')
    .references(() => patients.id)
    .notNull(),
  visitId: uuid('visit_id')
    .references(() => visits.id)
    .notNull(),
  doctorId: uuid('doctor_id')
    .references(() => doctors.id)
    .notNull(),
  icdCode: text('icd_code'),
  title: text('title').notNull(),
  severity: text('severity'), // 'mild' | 'moderate' | 'severe' | 'chronic'
  status: text('status').notNull().default('active'), // 'active' | 'resolved' | 'monitoring'
  notes: text('notes'),
  diagnosedAt: timestamp('diagnosed_at').defaultNow().notNull(),
});

// 11. Prescriptions
export const prescriptions = pgTable('prescriptions', {
  id: uuid('id').defaultRandom().primaryKey(),
  prescriptionCode: text('prescription_code').notNull().unique(),
  patientId: uuid('patient_id')
    .references(() => patients.id)
    .notNull(),
  visitId: uuid('visit_id').references(() => visits.id),
  doctorId: uuid('doctor_id')
    .references(() => doctors.id)
    .notNull(),
  generalInstructions: text('general_instructions'),
  prescribedAt: timestamp('prescribed_at').defaultNow().notNull(),
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 12. Prescription Items
export const prescriptionItems = pgTable('prescription_items', {
  id: uuid('id').defaultRandom().primaryKey(),
  prescriptionId: uuid('prescription_id')
    .references(() => prescriptions.id)
    .notNull(),
  medicationName: text('medication_name').notNull(),
  dosage: text('dosage').notNull(),
  frequency: text('frequency').notNull(),
  duration: text('duration').notNull(),
  instructions: text('instructions'),
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 13. Lab Orders
export const labOrders = pgTable('lab_orders', {
  id: uuid('id').defaultRandom().primaryKey(),
  patientId: uuid('patient_id')
    .references(() => patients.id)
    .notNull(),
  visitId: uuid('visit_id').references(() => visits.id),
  doctorId: uuid('doctor_id').references(() => doctors.id),
  testName: text('test_name').notNull(),
  priority: text('priority').notNull().default('routine'), // 'routine' | 'urgent'
  status: text('status').notNull().default('requested'), // 'requested' | 'completed' | 'reviewed'
  requestedAt: timestamp('requested_at').defaultNow().notNull(),
  notes: text('notes'),
});

// 14. Lab Results
export const labResults = pgTable('lab_results', {
  id: uuid('id').defaultRandom().primaryKey(),
  patientId: uuid('patient_id')
    .references(() => patients.id)
    .notNull(),
  labOrderId: uuid('lab_order_id').references(() => labOrders.id),
  visitId: uuid('visit_id').references(() => visits.id),
  testName: text('test_name').notNull(),
  resultValue: text('result_value').notNull(),
  unit: text('unit'),
  referenceRange: text('reference_range'),
  flag: text('flag').default('normal'), // 'normal' | 'high' | 'low' | 'critical'
  resultDate: date('result_date').notNull(),
  doctorComments: text('doctor_comments'),
  reviewedByDoctorId: uuid('reviewed_by_doctor_id').references(() => doctors.id),
  reviewedAt: timestamp('reviewed_at'),
  uploadedByProfileId: uuid('uploaded_by_profile_id').references(() => profiles.id),
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 15. Attachments (metadata for private file storage)
export const attachments = pgTable('attachments', {
  id: uuid('id').defaultRandom().primaryKey(),
  patientId: uuid('patient_id').references(() => patients.id),
  visitId: uuid('visit_id').references(() => visits.id),
  labResultId: uuid('lab_result_id').references(() => labResults.id),
  uploadedByProfileId: uuid('uploaded_by_profile_id')
    .references(() => profiles.id)
    .notNull(),
  originalName: text('original_name').notNull(),
  storedFilename: text('stored_filename').notNull(), // UUID file name inside private_uploads/ or fallback key
  storageProvider: text('storage_provider').notNull().default('local_private'), // 'gcs' | 'local_private'
  storageBucket: text('storage_bucket'),
  objectKey: text('object_key'),
  sha256: text('sha256'),
  mimeType: text('mime_type').notNull(),
  sizeBytes: integer('size_bytes').notNull(),
  category: text('category').notNull().default('medical_document'), // 'lab_report' | 'prescription_scan' | 'message_attachment' | 'medical_document'
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 16. Conversations
export const conversations = pgTable('conversations', {
  id: uuid('id').defaultRandom().primaryKey(),
  patientId: uuid('patient_id')
    .references(() => patients.id)
    .notNull(),
  doctorId: uuid('doctor_id').references(() => doctors.id),
  subject: text('subject'),
  status: text('status').notNull().default('open'), // 'open' | 'archived'
  lastMessageAt: timestamp('last_message_at').defaultNow().notNull(),
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 17. Conversation Participants
export const conversationParticipants = pgTable(
  'conversation_participants',
  {
    id: uuid('id').defaultRandom().primaryKey(),
    conversationId: uuid('conversation_id')
      .references(() => conversations.id)
      .notNull(),
    profileId: uuid('profile_id')
      .references(() => profiles.id)
      .notNull(),
    lastReadAt: timestamp('last_read_at'),
    createdAt: timestamp('created_at').defaultNow().notNull(),
  },
  (t) => [uniqueIndex('conv_participant_unique').on(t.conversationId, t.profileId)]
);

// 18. Messages
export const messages = pgTable(
  'messages',
  {
    id: uuid('id').defaultRandom().primaryKey(),
    conversationId: uuid('conversation_id')
      .references(() => conversations.id)
      .notNull(),
    senderProfileId: uuid('sender_profile_id')
      .references(() => profiles.id)
      .notNull(),
    body: text('body').notNull(),
    attachmentId: uuid('attachment_id').references(() => attachments.id),
    isReadByDoctor: boolean('is_read_by_doctor').notNull().default(false),
    isReadByPatient: boolean('is_read_by_patient').notNull().default(false),
    createdAt: timestamp('created_at').defaultNow().notNull(),
  },
  (t) => [index('messages_conv_idx').on(t.conversationId, t.createdAt)]
);

// 19. Follow-ups
export const followUps = pgTable(
  'follow_ups',
  {
    id: uuid('id').defaultRandom().primaryKey(),
    patientId: uuid('patient_id')
      .references(() => patients.id)
      .notNull(),
    doctorId: uuid('doctor_id').references(() => doctors.id),
    previousVisitId: uuid('previous_visit_id').references(() => visits.id),
    dueDate: date('due_date').notNull(),
    reason: text('reason').notNull(),
    status: text('status').notNull().default('scheduled'), // 'scheduled' | 'completed' | 'missed' | 'cancelled'
    reminderSent: boolean('reminder_sent').notNull().default(false),
    notes: text('notes'),
    createdAt: timestamp('created_at').defaultNow().notNull(),
    updatedAt: timestamp('updated_at').defaultNow().notNull(),
  },
  (t) => [index('follow_ups_due_idx').on(t.dueDate), index('follow_ups_patient_idx').on(t.patientId)]
);

// 20. Notifications
export const notifications = pgTable(
  'notifications',
  {
    id: uuid('id').defaultRandom().primaryKey(),
    profileId: uuid('profile_id')
      .references(() => profiles.id)
      .notNull(),
    type: text('type').notNull(), // 'appointment' | 'message' | 'follow_up' | 'lab_result' | 'system'
    titleAr: text('title_ar').notNull(),
    titleEn: text('title_en').notNull(),
    bodyAr: text('body_ar'),
    bodyEn: text('body_en'),
    isRead: boolean('is_read').notNull().default(false),
    linkTarget: text('link_target'),
    createdAt: timestamp('created_at').defaultNow().notNull(),
  },
  (t) => [index('notifications_profile_idx').on(t.profileId, t.isRead)]
);

// 21. Audit Logs
export const auditLogs = pgTable(
  'audit_logs',
  {
    id: uuid('id').defaultRandom().primaryKey(),
    actorProfileId: uuid('actor_profile_id').references(() => profiles.id),
    actorEmail: text('actor_email'),
    actorRole: text('actor_role'),
    action: text('action').notNull(), // e.g. 'CREATE_VISIT', 'ADD_VISIT_ADDENDUM', 'UPDATE_PATIENT', 'CONFIRM_APPOINTMENT'
    entityType: text('entity_type').notNull(),
    entityId: text('entity_id'),
    metadataJson: jsonb('metadata_json').$type<Record<string, unknown>>(),
    createdAt: timestamp('created_at').defaultNow().notNull(),
  },
  (t) => [index('audit_logs_created_idx').on(t.createdAt), index('audit_logs_entity_idx').on(t.entityType, t.entityId)]
);

// 22. Clinic Settings
export const clinicSettings = pgTable('clinic_settings', {
  id: uuid('id').defaultRandom().primaryKey(),
  key: text('key').notNull().unique(),
  valueJson: jsonb('value_json').$type<Record<string, unknown>>().notNull(),
  updatedByProfileId: uuid('updated_by_profile_id').references(() => profiles.id),
  updatedAt: timestamp('updated_at').defaultNow().notNull(),
});

// 23. Public Contact Inquiries
export const contactInquiries = pgTable('contact_inquiries', {
  id: uuid('id').defaultRandom().primaryKey(),
  fullName: text('full_name').notNull(),
  phone: text('phone').notNull(),
  email: text('email'),
  message: text('message').notNull(),
  status: text('status').notNull().default('new'), // 'new' | 'reviewed' | 'resolved'
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 24. Patient Consents (Egyptian personal data protection & granular opt-in audit)
export const patientConsents = pgTable(
  'patient_consents',
  {
    id: uuid('id').defaultRandom().primaryKey(),
    patientId: uuid('patient_id')
      .references(() => patients.id)
      .notNull(),
    consentType: text('consent_type').notNull(), // 'personal_data_processing' | 'medical_record_storage' | 'electronic_communication' | 'medical_document_uploads' | 'privacy_policy_acknowledgment'
    consentVersion: text('consent_version').notNull().default('1.0'),
    accepted: boolean('accepted').notNull().default(false),
    acceptedAt: timestamp('accepted_at'),
    revokedAt: timestamp('revoked_at'),
    source: text('source').notNull().default('patient_portal'), // 'patient_portal' | 'staff_registration' | 'public_booking'
    createdAt: timestamp('created_at').defaultNow().notNull(),
  },
  (t) => [index('patient_consents_patient_type_idx').on(t.patientId, t.consentType)]
);
