export type Lang = 'ar' | 'en';
export type ClinicRole = 'super_admin' | 'doctor' | 'receptionist' | 'patient';

export interface Profile {
  id: string;
  uid: string;
  email: string;
  fullName: string;
  phone: string | null;
  roleCode: ClinicRole;
  avatarUrl: string | null;
  preferredLanguage: string;
  isActive: boolean;
}

export interface ClinicServiceItem {
  id: string;
  titleAr: string;
  titleEn: string;
  descAr: string;
  descEn: string;
}

export interface ClinicSettingsData {
  clinicNameAr: string;
  clinicNameEn: string;
  specialtyAr: string;
  specialtyEn: string;
  slotDurationMinutes: number;
  emergencyNoticeAr: string;
  emergencyNoticeEn: string;
  services: ClinicServiceItem[];
}

export interface Branch {
  id: string;
  nameEn: string;
  nameAr: string;
  addressEn: string;
  addressAr: string;
  phone: string;
  whatsapp: string | null;
  mapsEmbedPlaceholder: string | null;
  workingHoursJson: Record<string, { open: string; close: string; closed?: boolean }> | null;
  isActive: boolean;
  isPrimary: boolean;
}

export interface Doctor {
  id: string;
  fullNameEn: string;
  fullNameAr: string;
  specialtyEn: string;
  specialtyAr: string;
  bioEn: string | null;
  bioAr: string | null;
  qualificationsPlaceholder: string[] | null;
  experiencePlaceholder: string | null;
  achievementsPlaceholder: string[] | null;
  consultationDurationMinutes: number;
  isDefault: boolean;
  branchId: string | null;
}

export interface Patient {
  id: string;
  patientCode: string;
  fullName: string;
  dateOfBirth: string | null;
  gender: 'male' | 'female' | 'unspecified';
  phone: string;
  email: string | null;
  address: string | null;
  emergencyContactName: string | null;
  emergencyContactPhone: string | null;
  classification: 'new' | 'returning' | 'active' | 'inactive';
  accountStatus: string;
  isSyntheticDemo?: boolean;
  registeredAt: string;
}

export interface Appointment {
  id: string;
  bookingCode: string;
  patientId: string | null;
  doctorId: string;
  patientNameSnapshot: string;
  patientPhoneSnapshot: string;
  patientEmailSnapshot: string | null;
  appointmentDate: string;
  startTime: string;
  endTime: string;
  durationMinutes: number;
  visitType: 'consultation' | 'follow_up' | 'chronic_care';
  status: 'pending' | 'confirmed' | 'checked_in' | 'in_progress' | 'completed' | 'cancelled' | 'no_show';
  isWaitingList: boolean;
  reason: string | null;
  receptionNotes: string | null;
  createdAt: string;
}

export interface MedicalHistory {
  id: string;
  patientId: string;
  previousDiseases: string | null;
  chronicConditions: string | null;
  previousSurgeries: string | null;
  familyHistory: string | null;
  allergies: string | null;
  currentMedications: string | null;
  smokingStatus: string | null;
  additionalNotes: string | null;
  updatedAt: string;
}

export interface VitalSign {
  id: string;
  patientId: string;
  visitId: string | null;
  bloodPressureSystolic: number | null;
  bloodPressureDiastolic: number | null;
  heartRate: number | null;
  temperatureC: string | null;
  respiratoryRate: number | null;
  oxygenSaturation: number | null;
  weightKg: string | null;
  heightCm: string | null;
  bmi: string | null;
  recordedAt: string;
}

export interface VisitRecord {
  id: string;
  visitCode: string;
  patientId: string;
  doctorId: string;
  visitDate: string;
  chiefComplaint: string;
  symptoms: string | null;
  clinicalExamination: string | null;
  treatmentPlan: string | null;
  doctorNotes: string | null;
  addendumsJson: Array<{ id: string; note: string; authorName: string; createdAt: string }> | null;
  followUpDate: string | null;
  isLocked: boolean;
}

export interface DiagnosisRecord {
  id: string;
  visitId: string;
  icdCode: string | null;
  title: string;
  severity: string | null;
  status: string;
  diagnosedAt: string;
}

export interface PrescriptionItem {
  id: string;
  medicationName: string;
  dosage: string;
  frequency: string;
  duration: string;
  instructions: string | null;
}

export interface PrescriptionRecord {
  id: string;
  prescriptionCode: string;
  visitId: string | null;
  generalInstructions: string | null;
  prescribedAt: string;
  items: PrescriptionItem[];
}

export interface LabOrder {
  id: string;
  testName: string;
  priority: string;
  status: string;
  requestedAt: string;
  notes: string | null;
}

export interface LabResult {
  id: string;
  labOrderId: string | null;
  testName: string;
  resultValue: string;
  unit: string | null;
  referenceRange: string | null;
  flag: 'normal' | 'high' | 'low' | 'critical';
  resultDate: string;
  doctorComments: string | null;
}

export interface AttachmentRecord {
  id: string;
  originalName: string;
  mimeType: string;
  sizeBytes: number;
  category: string;
  createdAt: string;
}

export interface FollowUpRecord {
  id: string;
  patientId: string;
  patientName?: string;
  patientCode?: string;
  patientPhone?: string;
  previousVisitId: string | null;
  dueDate: string;
  reason: string;
  status: 'scheduled' | 'completed' | 'missed' | 'cancelled';
  reminderSent: boolean;
  notes: string | null;
}

export interface ConversationSummary {
  id: string;
  patientId: string;
  patientName: string;
  patientCode: string;
  subject: string | null;
  status: string;
  lastMessageAt: string;
  lastMessagePreview: string;
  unreadCount: number;
}

export interface ChatMessage {
  id: string;
  conversationId: string;
  senderProfileId: string;
  senderName: string;
  senderRole: string;
  body: string;
  attachmentId: string | null;
  attachmentName: string | null;
  attachmentMime: string | null;
  isReadByDoctor: boolean;
  isReadByPatient: boolean;
  createdAt: string;
}
