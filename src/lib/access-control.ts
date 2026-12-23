import { and, desc, eq } from 'drizzle-orm';
import { db } from '../db/index.ts';
import { doctors, patientConsents, patients } from '../db/schema.ts';
import type { ProfileRecord } from '../middleware/auth.ts';

export const CONSENT_TYPES = [
  'personal_data_processing',
  'medical_record_storage',
  'electronic_communication',
  'medical_document_uploads',
  'privacy_policy_acknowledgment',
] as const;

export type ConsentType = (typeof CONSENT_TYPES)[number];

export const REQUIRED_REGISTRATION_CONSENTS: ConsentType[] = [
  'personal_data_processing',
  'medical_record_storage',
  'privacy_policy_acknowledgment',
];

export const CURRENT_CONSENT_VERSION = process.env['CLINIC_CONSENT_VERSION']?.trim() || '1.0';

export interface DoctorScope {
  doctorId: string | null;
  branchId: string | null;
  linked: boolean;
}

export async function getDoctorScopeForProfile(profile: ProfileRecord): Promise<DoctorScope> {
  if (profile.roleCode !== 'doctor') {
    return { doctorId: null, branchId: null, linked: false };
  }
  const [doc] = await db
    .select({ id: doctors.id, branchId: doctors.branchId })
    .from(doctors)
    .where(eq(doctors.profileId, profile.id))
    .limit(1);

  if (!doc) {
    return { doctorId: null, branchId: null, linked: false };
  }
  return { doctorId: doc.id, branchId: doc.branchId, linked: true };
}

export async function canAccessPatient(
  profile: ProfileRecord,
  patient: { id: string; profileId: string | null; primaryDoctorId: string | null; branchId: string | null },
  intent: 'basic_demographics' | 'clinical_read' | 'clinical_write' | 'archive'
): Promise<boolean> {
  if (profile.roleCode === 'super_admin') return true;

  if (profile.roleCode === 'receptionist') {
    return intent === 'basic_demographics';
  }

  if (profile.roleCode === 'patient') {
    if (patient.profileId !== profile.id) return false;
    return intent === 'basic_demographics' || intent === 'clinical_read';
  }

  if (profile.roleCode === 'doctor') {
    const scope = await getDoctorScopeForProfile(profile);
    if (!scope.linked) return false;
    const assignedToDoctor = Boolean(patient.primaryDoctorId && patient.primaryDoctorId === scope.doctorId);
    const inAuthorizedBranch = Boolean(scope.branchId && patient.branchId && patient.branchId === scope.branchId);
    return assignedToDoctor || inAuthorizedBranch;
  }

  return false;
}

export async function hasActiveConsent(patientId: string, consentType: ConsentType): Promise<boolean> {
  const [latest] = await db
    .select({ accepted: patientConsents.accepted, revokedAt: patientConsents.revokedAt })
    .from(patientConsents)
    .where(and(eq(patientConsents.patientId, patientId), eq(patientConsents.consentType, consentType)))
    .orderBy(desc(patientConsents.createdAt))
    .limit(1);

  if (!latest) return false;
  return latest.accepted && latest.revokedAt === null;
}

export async function getPatientByIdForAccess(patientId: string) {
  const [pat] = await db.select().from(patients).where(eq(patients.id, patientId)).limit(1);
  return pat ?? null;
}
