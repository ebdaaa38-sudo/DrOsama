import 'dotenv/config';
import express, { type Request, type Response, type NextFunction } from 'express';
import path from 'path';
import crypto from 'crypto';
import multer from 'multer';
import { z } from 'zod';
import { createServer as createViteServer } from 'vite';
import { and, desc, eq, gte, ilike, inArray, lte, ne, or, sql } from 'drizzle-orm';
import { db } from './src/db/index.ts';
import {
  appointments,
  attachments,
  auditLogs,
  branches,
  clinicSettings,
  contactInquiries,
  conversationParticipants,
  conversations,
  diagnoses,
  doctors,
  followUps,
  labOrders,
  labResults,
  medicalHistories,
  messages,
  notifications,
  patientConsents,
  patients,
  prescriptionItems,
  prescriptions,
  profiles,
  roles,
  visits,
  vitalSigns,
} from './src/db/schema.ts';
import { ensureClinicSeeded } from './src/db/seed.ts';
import {
  ensureBaseRoles,
  requireAuth,
  requireRoles,
  type AuthRequest,
  type ClinicRole,
} from './src/middleware/auth.ts';
import {
  MAX_UPLOAD_BYTES,
  getAttachmentSignedUrl,
  hasValidMagicBytesBuffer,
  openAttachmentReadStream,
  storePrivateAttachment,
  validateUploadMetadata,
} from './src/lib/storage.ts';
import { createDistributedRateLimiter } from './src/lib/rate-limit.ts';
import {
  CONSENT_TYPES,
  CURRENT_CONSENT_VERSION,
  REQUIRED_REGISTRATION_CONSENTS,
  canAccessPatient,
  getDoctorScopeForProfile,
  getPatientByIdForAccess,
  hasActiveConsent,
} from './src/lib/access-control.ts';

const app = express();
const PORT = Number(process.env['PORT'] ?? 3000);

app.disable('x-powered-by');
app.set('trust proxy', 1);
app.use(express.json({ limit: '2mb' }));
app.use((_req: Request, res: Response, next: NextFunction) => {
  res.setHeader('X-Content-Type-Options', 'nosniff');
  res.setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
  next();
});

// Distributed rate limiters (Redis sliding window when REDIS_URL is set, single-instance fallback otherwise)
const authSyncRateLimit = createDistributedRateLimiter({ namespace: 'auth_sync', maxRequests: 60, windowMs: 60_000 });
const registrationRateLimit = createDistributedRateLimiter({ namespace: 'registration', maxRequests: 20, windowMs: 60_000 });
const publicBookingRateLimit = createDistributedRateLimiter({ namespace: 'booking_public', maxRequests: 15, windowMs: 60_000 });
const authBookingRateLimit = createDistributedRateLimiter({ namespace: 'booking_auth', maxRequests: 25, windowMs: 60_000, keyByUser: true });
const contactRateLimit = createDistributedRateLimiter({ namespace: 'contact', maxRequests: 10, windowMs: 60_000 });
const uploadRateLimit = createDistributedRateLimiter({ namespace: 'upload', maxRequests: 20, windowMs: 60_000, keyByUser: true });
const messagingRateLimit = createDistributedRateLimiter({ namespace: 'messaging', maxRequests: 40, windowMs: 60_000, keyByUser: true });

function isUniqueConstraintError(error: unknown): boolean {
  if (!error || typeof error !== 'object') return false;
  const e = error as { code?: string; cause?: { code?: string } };
  return e.code === '23505' || e.cause?.code === '23505';
}

// Memory-buffered upload parser — magic bytes and metadata are verified before writing to private GCS/disk storage
const upload = multer({
  storage: multer.memoryStorage(),
  limits: { fileSize: MAX_UPLOAD_BYTES },
  fileFilter: (_req, file, cb) => {
    const err = validateUploadMetadata(file.originalname, file.mimetype, 1);
    if (err) {
      cb(new Error(err));
      return;
    }
    cb(null, true);
  },
});

// Simple helper utilities
function isUuid(val: string | undefined): val is string {
  return Boolean(val && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(val));
}

function addMinutesToTime(hhmm: string, mins: number): string {
  const [h, m] = hhmm.split(':').map(Number);
  const total = h * 60 + m + mins;
  const nh = Math.floor(total / 60) % 24;
  const nm = total % 60;
  return `${String(nh).padStart(2, '0')}:${String(nm).padStart(2, '0')}`;
}

function getWeekdayKey(dateStr: string): string {
  const [y, m, d] = dateStr.split('-').map(Number);
  const dt = new Date(Date.UTC(y, m - 1, d));
  const days = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
  return days[dt.getUTCDay()];
}

function makeCode(prefix: string): string {
  const year = new Date().getFullYear();
  const rnd = crypto.randomInt(1000, 9999);
  const suffix = Date.now().toString(36).slice(-3).toUpperCase();
  return `${prefix}-${year}-${rnd}${suffix}`;
}

async function logAudit(
  actor: AuthRequest['profile'] | undefined,
  action: string,
  entityType: string,
  entityId: string | null,
  metadataJson?: Record<string, unknown>
) {
  try {
    await db.insert(auditLogs).values({
      actorProfileId: actor?.id ?? null,
      actorEmail: actor?.email ?? 'anonymous',
      actorRole: actor?.roleCode ?? 'public',
      action,
      entityType,
      entityId,
      metadataJson: metadataJson ?? {},
    });
  } catch (err) {
    console.error('Audit log error:', err);
  }
}

async function getPrimaryDoctorId(): Promise<string> {
  const [doc] = await db
    .select()
    .from(doctors)
    .where(eq(doctors.isActive, true))
    .orderBy(desc(doctors.isDefault))
    .limit(1);
  if (!doc) throw new Error('No active doctor configured');
  return doc.id;
}

async function getPrimaryBranchId(): Promise<string | null> {
  const [br] = await db
    .select()
    .from(branches)
    .where(eq(branches.isActive, true))
    .orderBy(desc(branches.isPrimary))
    .limit(1);
  return br?.id ?? null;
}

function handleServerError(res: Response, error: unknown, publicMessage = 'Server error occurred') {
  console.error(publicMessage, error);
  res.status(500).json({ error: publicMessage });
}

// ==================================================
// PUBLIC ROUTES (zero private patient records exposed)
// ==================================================

app.get('/api/public/clinic', async (_req: Request, res: Response) => {
  try {
    await ensureClinicSeeded();
    const [settingsRow] = await db.select().from(clinicSettings).where(eq(clinicSettings.key, 'general')).limit(1);
    const activeBranches = await db.select().from(branches).where(eq(branches.isActive, true));
    const activeDoctors = await db
      .select({
        id: doctors.id,
        fullNameEn: doctors.fullNameEn,
        fullNameAr: doctors.fullNameAr,
        specialtyEn: doctors.specialtyEn,
        specialtyAr: doctors.specialtyAr,
        bioEn: doctors.bioEn,
        bioAr: doctors.bioAr,
        qualificationsPlaceholder: doctors.qualificationsPlaceholder,
        experiencePlaceholder: doctors.experiencePlaceholder,
        achievementsPlaceholder: doctors.achievementsPlaceholder,
        consultationDurationMinutes: doctors.consultationDurationMinutes,
        isDefault: doctors.isDefault,
        branchId: doctors.branchId,
      })
      .from(doctors)
      .where(eq(doctors.isActive, true))
      .orderBy(desc(doctors.isDefault));

    res.json({
      settings: settingsRow?.valueJson ?? null,
      branches: activeBranches,
      doctors: activeDoctors,
    });
  } catch (error) {
    handleServerError(res, error, 'Unable to load clinic information');
  }
});

app.get('/api/public/slots', async (req: Request, res: Response) => {
  try {
    await ensureClinicSeeded();
    const dateStr = String(req.query.date ?? '').trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) {
      res.status(400).json({ error: 'Valid YYYY-MM-DD date is required' });
      return;
    }

    const reqDoctorId = typeof req.query.doctorId === 'string' && isUuid(req.query.doctorId)
      ? req.query.doctorId
      : await getPrimaryDoctorId();

    const [doc] = await db.select().from(doctors).where(eq(doctors.id, reqDoctorId)).limit(1);
    const duration = doc?.consultationDurationMinutes ?? 30;
    const [branch] = await db.select().from(branches).where(eq(branches.isPrimary, true)).limit(1);
    const dayKey = getWeekdayKey(dateStr);
    const hours = branch?.workingHoursJson?.[dayKey] ?? { open: '16:00', close: '21:00', closed: dayKey === 'friday' };

    if (hours.closed) {
      res.json({ date: dateStr, doctorId: reqDoctorId, closed: true, slots: [] });
      return;
    }

    const booked = await db
      .select({ startTime: appointments.startTime })
      .from(appointments)
      .where(
        and(
          eq(appointments.doctorId, reqDoctorId),
          eq(appointments.appointmentDate, dateStr),
          eq(appointments.isWaitingList, false),
          ne(appointments.status, 'cancelled')
        )
      );
    const bookedSet = new Set(booked.map((b) => b.startTime));

    const slots: Array<{ startTime: string; endTime: string; available: boolean }> = [];
    const [openH, openM] = hours.open.split(':').map(Number);
    const [closeH, closeM] = hours.close.split(':').map(Number);
    let cursor = openH * 60 + openM;
    const limit = closeH * 60 + closeM;

    while (cursor + duration <= limit) {
      const hh = String(Math.floor(cursor / 60)).padStart(2, '0');
      const mm = String(cursor % 60).padStart(2, '0');
      const startTime = `${hh}:${mm}`;
      const endTime = addMinutesToTime(startTime, duration);
      slots.push({ startTime, endTime, available: !bookedSet.has(startTime) });
      cursor += duration;
    }

    res.json({ date: dateStr, doctorId: reqDoctorId, closed: false, durationMinutes: duration, slots });
  } catch (error) {
    handleServerError(res, error, 'Unable to load available time slots');
  }
});

const publicBookingSchema = z.object({
  fullName: z.string().trim().min(2).max(120),
  phone: z.string().trim().min(7).max(30),
  email: z.string().trim().email().optional().or(z.literal('')),
  appointmentDate: z.string().regex(/^\d{4}-\d{2}-\d{2}$/),
  startTime: z.string().regex(/^\d{2}:\d{2}$/),
  visitType: z.enum(['consultation', 'follow_up', 'chronic_care']).default('consultation'),
  reason: z.string().trim().max(500).optional(),
  doctorId: z.string().uuid().optional(),
  allowWaitingList: z.boolean().optional(),
});

app.post('/api/public/appointments', publicBookingRateLimit, async (req: Request, res: Response) => {
  try {
    await ensureClinicSeeded();
    const parsed = publicBookingSchema.safeParse(req.body);
    if (!parsed.success) {
      res.status(400).json({ error: 'Invalid booking information', details: parsed.error.flatten() });
      return;
    }

    const input = parsed.data;
    const doctorId = input.doctorId ?? (await getPrimaryDoctorId());
    const branchId = await getPrimaryBranchId();
    const [doc] = await db.select().from(doctors).where(eq(doctors.id, doctorId)).limit(1);
    const duration = doc?.consultationDurationMinutes ?? 30;
    const endTime = addMinutesToTime(input.startTime, duration);

    // Check slot conflict
    const conflicts = await db
      .select({ id: appointments.id })
      .from(appointments)
      .where(
        and(
          eq(appointments.doctorId, doctorId),
          eq(appointments.appointmentDate, input.appointmentDate),
          eq(appointments.startTime, input.startTime),
          eq(appointments.isWaitingList, false),
          ne(appointments.status, 'cancelled')
        )
      )
      .limit(1);

    if (conflicts.length > 0 && !input.allowWaitingList) {
      res.status(409).json({ error: 'Selected time slot is already booked. Please choose another time or join the waiting list.' });
      return;
    }

    const bookingCode = makeCode('BK');
    const [created] = await db
      .insert(appointments)
      .values({
        bookingCode,
        doctorId,
        branchId,
        patientNameSnapshot: input.fullName,
        patientPhoneSnapshot: input.phone,
        patientEmailSnapshot: input.email || null,
        appointmentDate: input.appointmentDate,
        startTime: input.startTime,
        endTime,
        durationMinutes: duration,
        visitType: input.visitType,
        status: 'pending',
        isWaitingList: conflicts.length > 0,
        reason: input.reason ?? null,
      })
      .returning();

    await logAudit(undefined, 'PUBLIC_BOOKING_REQUEST', 'appointment', created.id, {
      bookingCode,
      date: input.appointmentDate,
      startTime: input.startTime,
      waitingList: created.isWaitingList,
    });

    res.status(201).json({
      booking: {
        bookingCode: created.bookingCode,
        appointmentDate: created.appointmentDate,
        startTime: created.startTime,
        endTime: created.endTime,
        status: created.status,
        isWaitingList: created.isWaitingList,
      },
    });
  } catch (error) {
    if (isUniqueConstraintError(error)) {
      res.status(409).json({ error: 'Selected time slot was just booked. Please pick another time.' });
      return;
    }
    handleServerError(res, error, 'Unable to submit booking request');
  }
});

const contactSchema = z.object({
  fullName: z.string().trim().min(2).max(120),
  phone: z.string().trim().min(7).max(30),
  email: z.string().trim().email().optional().or(z.literal('')),
  message: z.string().trim().min(5).max(1500),
});

app.post('/api/public/contact', contactRateLimit, async (req: Request, res: Response) => {
  try {
    await ensureClinicSeeded();
    const parsed = contactSchema.safeParse(req.body);
    if (!parsed.success) {
      res.status(400).json({ error: 'Please complete all required fields properly.' });
      return;
    }
    const [row] = await db
      .insert(contactInquiries)
      .values({
        fullName: parsed.data.fullName,
        phone: parsed.data.phone,
        email: parsed.data.email || null,
        message: parsed.data.message,
      })
      .returning();
    res.status(201).json({ inquiryId: row.id, status: 'received' });
  } catch (error) {
    handleServerError(res, error, 'Unable to submit contact inquiry');
  }
});

// ==================================================
// AUTHENTICATED USER PROFILE & ONBOARDING
// ==================================================

app.get('/api/me', authSyncRateLimit, requireAuth, async (req: AuthRequest, res: Response) => {
  try {
    await ensureClinicSeeded();
    const profile = req.profile!;
    const [patientRecord] = await db
      .select()
      .from(patients)
      .where(eq(patients.profileId, profile.id))
      .limit(1);

    const [doctorRecord] = await db
      .select()
      .from(doctors)
      .where(eq(doctors.profileId, profile.id))
      .limit(1);

    const unreadNotifs = await db
      .select({ cnt: sql<number>`count(*)::int` })
      .from(notifications)
      .where(and(eq(notifications.profileId, profile.id), eq(notifications.isRead, false)));

    res.json({
      profile,
      patient: patientRecord ?? null,
      doctor: doctorRecord ?? null,
      unreadNotifications: unreadNotifs[0]?.cnt ?? 0,
    });
  } catch (error) {
    handleServerError(res, error, 'Unable to load account profile');
  }
});

app.patch('/api/me', requireAuth, async (req: AuthRequest, res: Response) => {
  try {
    const schema = z.object({
      fullName: z.string().trim().min(2).max(120).optional(),
      phone: z.string().trim().min(7).max(30).optional().or(z.literal('')),
      preferredLanguage: z.enum(['ar', 'en']).optional(),
    });
    const parsed = schema.safeParse(req.body);
    if (!parsed.success) {
      res.status(400).json({ error: 'Invalid profile fields' });
      return;
    }

    const updates: Record<string, unknown> = { updatedAt: new Date() };
    if (parsed.data.fullName !== undefined) updates.fullName = parsed.data.fullName;
    if (parsed.data.phone !== undefined) updates.phone = parsed.data.phone || null;
    if (parsed.data.preferredLanguage !== undefined) updates.preferredLanguage = parsed.data.preferredLanguage;

    const [updated] = await db
      .update(profiles)
      .set(updates)
      .where(eq(profiles.id, req.profile!.id))
      .returning();

    res.json({ profile: updated });
  } catch (error) {
    handleServerError(res, error, 'Unable to update profile');
  }
});

app.post('/api/me/patient-profile', registrationRateLimit, requireAuth, async (req: AuthRequest, res: Response) => {
  try {
    await ensureClinicSeeded();
    const profile = req.profile!;
    const existingByProfile = await db
      .select()
      .from(patients)
      .where(eq(patients.profileId, profile.id))
      .limit(1);

    if (existingByProfile[0]) {
      res.json({ patient: existingByProfile[0] });
      return;
    }

    const schema = z.object({
      fullName: z.string().trim().min(2).max(120),
      dateOfBirth: z.string().regex(/^\d{4}-\d{2}-\d{2}$/).optional().or(z.literal('')),
      gender: z.enum(['male', 'female', 'unspecified']).default('unspecified'),
      phone: z.string().trim().min(7).max(30),
      address: z.string().trim().max(300).optional(),
      emergencyContactName: z.string().trim().max(120).optional(),
      emergencyContactPhone: z.string().trim().max(30).optional(),
      consents: z.object({
        personal_data_processing: z.boolean(),
        medical_record_storage: z.boolean(),
        privacy_policy_acknowledgment: z.boolean(),
        electronic_communication: z.boolean().optional().default(false),
        medical_document_uploads: z.boolean().optional().default(false),
      }),
    });
    const parsed = schema.safeParse(req.body);
    if (!parsed.success) {
      res.status(400).json({ error: 'Please enter valid patient profile details and required consent selections.' });
      return;
    }

    for (const requiredKey of REQUIRED_REGISTRATION_CONSENTS) {
      if (!parsed.data.consents[requiredKey]) {
        res.status(400).json({
          error: `Required consent missing: ${requiredKey}.`,
          missingConsent: requiredKey,
        });
        return;
      }
    }

    // Never auto-merge based only on matching name! Check phone match to alert staff/patient cleanly
    const primaryDoctorId = await getPrimaryDoctorId();
    const branchId = await getPrimaryBranchId();
    const patientCode = makeCode('CLN');

    const [created] = await db
      .insert(patients)
      .values({
        patientCode,
        profileId: profile.id,
        primaryDoctorId,
        branchId,
        fullName: parsed.data.fullName,
        dateOfBirth: parsed.data.dateOfBirth || null,
        gender: parsed.data.gender,
        phone: parsed.data.phone,
        email: profile.email,
        address: parsed.data.address ?? null,
        emergencyContactName: parsed.data.emergencyContactName ?? null,
        emergencyContactPhone: parsed.data.emergencyContactPhone ?? null,
        classification: 'new',
        accountStatus: 'active',
      })
      .returning();

    await db.insert(medicalHistories).values({ patientId: created.id }).onConflictDoNothing();

    const now = new Date();
    await db.insert(patientConsents).values(
      CONSENT_TYPES.map((consentType) => {
        const accepted = Boolean(parsed.data.consents[consentType]);
        return {
          patientId: created.id,
          consentType,
          consentVersion: CURRENT_CONSENT_VERSION,
          accepted,
          acceptedAt: accepted ? now : null,
          revokedAt: null,
          source: 'patient_portal',
        };
      })
    );

    await logAudit(profile, 'CREATE_SELF_PATIENT_PROFILE', 'patient', created.id, {
      patientCode,
      consentVersion: CURRENT_CONSENT_VERSION,
      consentsAccepted: CONSENT_TYPES.filter((k) => parsed.data.consents[k]),
    });

    res.status(201).json({ patient: created });
  } catch (error) {
    handleServerError(res, error, 'Unable to create patient profile');
  }
});

// ==================================================
// DASHBOARD STATS (Role-aware)
// ==================================================

app.get(
  '/api/dashboard/stats',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'receptionist'),
  async (req: AuthRequest, res: Response) => {
    try {
      await ensureClinicSeeded();
      const role = req.profile!.roleCode;
      const today = new Date().toISOString().slice(0, 10);

      const allPatients = await db
        .select({
          id: patients.id,
          classification: patients.classification,
          accountStatus: patients.accountStatus,
          registeredAt: patients.registeredAt,
        })
        .from(patients)
        .where(ne(patients.accountStatus, 'archived'));

      const allAppts = await db.select().from(appointments).orderBy(desc(appointments.appointmentDate));

      const todaySchedule = allAppts.filter((a) => a.appointmentDate === today && !a.isWaitingList);
      const upcomingAppointments = allAppts.filter((a) => a.appointmentDate > today && a.status !== 'cancelled' && !a.isWaitingList);
      const pendingBookings = allAppts.filter((a) => a.status === 'pending');

      const [completedVisitsRow] = await db
        .select({ cnt: sql<number>`count(*)::int` })
        .from(visits);

      let unreadMessagesCount = 0;
      let followUpRequiredCount = 0;
      let recentVisits: Array<Record<string, unknown>> = [];
      let followUpReminders: Array<Record<string, unknown>> = [];

      // Receptionists must NOT access confidential clinical notes, diagnoses, or private messages
      if (role === 'super_admin' || role === 'doctor') {
        const [unreadMsgRow] = await db
          .select({ cnt: sql<number>`count(*)::int` })
          .from(messages)
          .where(eq(messages.isReadByDoctor, false));
        unreadMessagesCount = unreadMsgRow?.cnt ?? 0;

        const fuRows = await db
          .select({
            id: followUps.id,
            patientId: followUps.patientId,
            patientName: patients.fullName,
            patientCode: patients.patientCode,
            dueDate: followUps.dueDate,
            reason: followUps.reason,
            status: followUps.status,
          })
          .from(followUps)
          .innerJoin(patients, eq(followUps.patientId, patients.id))
          .where(inArray(followUps.status, ['scheduled', 'missed']))
          .orderBy(followUps.dueDate)
          .limit(8);
        followUpReminders = fuRows;
        followUpRequiredCount = fuRows.length;

        recentVisits = await db
          .select({
            id: visits.id,
            visitCode: visits.visitCode,
            patientId: visits.patientId,
            patientName: patients.fullName,
            patientCode: patients.patientCode,
            visitDate: visits.visitDate,
            chiefComplaint: visits.chiefComplaint,
          })
          .from(visits)
          .innerJoin(patients, eq(visits.patientId, patients.id))
          .orderBy(desc(visits.visitDate))
          .limit(6);
      }

      const recentPatients = await db
        .select({
          id: patients.id,
          patientCode: patients.patientCode,
          fullName: patients.fullName,
          phone: patients.phone,
          classification: patients.classification,
          registeredAt: patients.registeredAt,
        })
        .from(patients)
        .where(ne(patients.accountStatus, 'archived'))
        .orderBy(desc(patients.registeredAt))
        .limit(6);

      // Appointment status distribution for chart
      const statusCounts: Record<string, number> = {};
      for (const a of allAppts) {
        statusCounts[a.status] = (statusCounts[a.status] ?? 0) + 1;
      }

      // Weekly appointments trend (last 7 days + next 3 days)
      const trendMap = new Map<string, number>();
      for (let i = -4; i <= 3; i++) {
        const dt = new Date();
        dt.setDate(dt.getDate() + i);
        trendMap.set(dt.toISOString().slice(0, 10), 0);
      }
      for (const a of allAppts) {
        if (trendMap.has(a.appointmentDate)) {
          trendMap.set(a.appointmentDate, (trendMap.get(a.appointmentDate) ?? 0) + 1);
        }
      }

      res.json({
        role,
        stats: {
          totalPatients: allPatients.length,
          newPatients: allPatients.filter((p) => p.classification === 'new').length,
          returningPatients: allPatients.filter((p) => p.classification === 'returning').length,
          todayAppointments: todaySchedule.length,
          upcomingAppointments: upcomingAppointments.length,
          completedVisits: role === 'receptionist' ? null : completedVisitsRow?.cnt ?? 0,
          pendingBookings: pendingBookings.length,
          unreadMessages: role === 'receptionist' ? null : unreadMessagesCount,
          followUpRequired: role === 'receptionist' ? null : followUpRequiredCount,
        },
        todaySchedule,
        pendingRequests: pendingBookings.slice(0, 8),
        recentPatients,
        recentVisits,
        followUpReminders,
        charts: {
          statusDistribution: Object.entries(statusCounts).map(([status, value]) => ({ status, value })),
          appointmentsTrend: Array.from(trendMap.entries()).map(([date, count]) => ({ date, count })),
          classificationDistribution: [
            { key: 'new', value: allPatients.filter((p) => p.classification === 'new').length },
            { key: 'returning', value: allPatients.filter((p) => p.classification === 'returning').length },
            { key: 'active', value: allPatients.filter((p) => p.classification === 'active').length },
            { key: 'inactive', value: allPatients.filter((p) => p.classification === 'inactive').length },
          ],
        },
      });
    } catch (error) {
      handleServerError(res, error, 'Unable to load dashboard analytics');
    }
  }
);

// ==================================================
// PATIENT MANAGEMENT
// ==================================================

app.get(
  '/api/patients',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'receptionist'),
  async (req: AuthRequest, res: Response) => {
    try {
      await ensureClinicSeeded();
      const q = typeof req.query.q === 'string' ? req.query.q.trim() : '';
      const classification = typeof req.query.classification === 'string' ? req.query.classification.trim() : '';
      const conditions = [ne(patients.accountStatus, 'archived')];

      if (q) {
        conditions.push(
          or(
            ilike(patients.fullName, `%${q}%`),
            ilike(patients.phone, `%${q}%`),
            ilike(patients.patientCode, `%${q}%`)
          )!
        );
      }
      if (['new', 'returning', 'active', 'inactive'].includes(classification)) {
        conditions.push(eq(patients.classification, classification));
      }

      if (req.profile!.roleCode === 'doctor') {
        const scope = await getDoctorScopeForProfile(req.profile!);
        if (!scope.linked) {
          res.json({ patients: [] });
          return;
        }
        const scopeConds = [];
        if (scope.doctorId) scopeConds.push(eq(patients.primaryDoctorId, scope.doctorId));
        if (scope.branchId) scopeConds.push(eq(patients.branchId, scope.branchId));
        if (scopeConds.length === 0) {
          res.json({ patients: [] });
          return;
        }
        conditions.push(or(...scopeConds)!);
      }

      const rows = await db
        .select({
          id: patients.id,
          patientCode: patients.patientCode,
          fullName: patients.fullName,
          dateOfBirth: patients.dateOfBirth,
          gender: patients.gender,
          phone: patients.phone,
          email: patients.email,
          address: patients.address,
          emergencyContactName: patients.emergencyContactName,
          emergencyContactPhone: patients.emergencyContactPhone,
          classification: patients.classification,
          accountStatus: patients.accountStatus,
          isSyntheticDemo: patients.isSyntheticDemo,
          registeredAt: patients.registeredAt,
        })
        .from(patients)
        .where(and(...conditions))
        .orderBy(desc(patients.registeredAt))
        .limit(200);

      res.json({ patients: rows });
    } catch (error) {
      handleServerError(res, error, 'Unable to search patients');
    }
  }
);

app.post(
  '/api/patients/check-duplicates',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'receptionist'),
  async (req: AuthRequest, res: Response) => {
    try {
      const schema = z.object({
        phone: z.string().trim().optional(),
        email: z.string().trim().optional(),
        nationalIdLast4: z.string().trim().optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid input' });
        return;
      }

      const matchConds = [];
      if (parsed.data.phone && parsed.data.phone.length >= 7) {
        matchConds.push(eq(patients.phone, parsed.data.phone));
      }
      if (parsed.data.email && parsed.data.email.includes('@')) {
        matchConds.push(eq(patients.email, parsed.data.email));
      }
      if (parsed.data.nationalIdLast4 && parsed.data.nationalIdLast4.length === 4) {
        matchConds.push(eq(patients.nationalIdLast4, parsed.data.nationalIdLast4));
      }

      if (matchConds.length === 0) {
        res.json({ matches: [] });
        return;
      }

      const matches = await db
        .select({
          id: patients.id,
          patientCode: patients.patientCode,
          fullName: patients.fullName,
          phone: patients.phone,
          email: patients.email,
          dateOfBirth: patients.dateOfBirth,
          classification: patients.classification,
        })
        .from(patients)
        .where(and(ne(patients.accountStatus, 'archived'), or(...matchConds)!))
        .limit(10);

      res.json({ matches });
    } catch (error) {
      handleServerError(res, error, 'Duplicate verification failed');
    }
  }
);

const createPatientSchema = z.object({
  fullName: z.string().trim().min(2).max(120),
  dateOfBirth: z.string().regex(/^\d{4}-\d{2}-\d{2}$/).optional().or(z.literal('')),
  gender: z.enum(['male', 'female', 'unspecified']).default('unspecified'),
  phone: z.string().trim().min(7).max(30),
  email: z.string().trim().email().optional().or(z.literal('')),
  address: z.string().trim().max(300).optional(),
  emergencyContactName: z.string().trim().max(120).optional(),
  emergencyContactPhone: z.string().trim().max(30).optional(),
  nationalIdLast4: z.string().trim().max(4).optional(),
  classification: z.enum(['new', 'returning', 'active', 'inactive']).default('new'),
});

app.post(
  '/api/patients',
  registrationRateLimit,
  requireAuth,
  requireRoles('super_admin', 'doctor', 'receptionist'),
  async (req: AuthRequest, res: Response) => {
    try {
      await ensureClinicSeeded();
      const parsed = createPatientSchema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid patient registration details', details: parsed.error.flatten() });
        return;
      }

      const primaryDoctorId = await getPrimaryDoctorId();
      const branchId = await getPrimaryBranchId();
      const patientCode = makeCode('CLN');

      const [created] = await db
        .insert(patients)
        .values({
          patientCode,
          primaryDoctorId,
          branchId,
          fullName: parsed.data.fullName,
          dateOfBirth: parsed.data.dateOfBirth || null,
          gender: parsed.data.gender,
          phone: parsed.data.phone,
          email: parsed.data.email || null,
          address: parsed.data.address ?? null,
          emergencyContactName: parsed.data.emergencyContactName ?? null,
          emergencyContactPhone: parsed.data.emergencyContactPhone ?? null,
          nationalIdLast4: parsed.data.nationalIdLast4 || null,
          classification: parsed.data.classification,
          accountStatus: 'active',
        })
        .returning();

      await db.insert(medicalHistories).values({ patientId: created.id }).onConflictDoNothing();
      await logAudit(req.profile, 'CREATE_PATIENT', 'patient', created.id, { patientCode });

      res.status(201).json({ patient: created });
    } catch (error) {
      handleServerError(res, error, 'Unable to register patient');
    }
  }
);

app.get('/api/patients/:id', requireAuth, async (req: AuthRequest, res: Response) => {
  try {
    const id = req.params.id;
    if (!isUuid(id)) {
      res.status(400).json({ error: 'Invalid patient ID' });
      return;
    }

    const [patient] = await db.select().from(patients).where(eq(patients.id, id)).limit(1);
    if (!patient) {
      res.status(404).json({ error: 'Patient not found' });
      return;
    }

    const role = req.profile!.roleCode;
    const allowedIntent = role === 'receptionist' ? 'basic_demographics' : 'clinical_read';
    if (!(await canAccessPatient(req.profile!, patient, allowedIntent))) {
      res.status(403).json({ error: 'Access denied to this patient record' });
      return;
    }

    // Receptionist gets strictly basic demographics & appointments — NO confidential EMR!
    if (role === 'receptionist') {
      const patientAppts = await db
        .select()
        .from(appointments)
        .where(eq(appointments.patientId, patient.id))
        .orderBy(desc(appointments.appointmentDate));
      res.json({
        patient,
        accessLevel: 'reception_basic',
        appointments: patientAppts,
      });
      return;
    }

    // Doctor, Super Admin, or owning Patient gets longitudinal EMR
    const [history] = await db.select().from(medicalHistories).where(eq(medicalHistories.patientId, patient.id)).limit(1);
    const patientVisits = await db.select().from(visits).where(eq(visits.patientId, patient.id)).orderBy(desc(visits.visitDate));
    const patientVitals = await db.select().from(vitalSigns).where(eq(vitalSigns.patientId, patient.id)).orderBy(desc(vitalSigns.recordedAt));
    const patientDiagnoses = await db.select().from(diagnoses).where(eq(diagnoses.patientId, patient.id)).orderBy(desc(diagnoses.diagnosedAt));
    const patientRx = await db.select().from(prescriptions).where(eq(prescriptions.patientId, patient.id)).orderBy(desc(prescriptions.prescribedAt));
    const rxIds = patientRx.map((r) => r.id);
    const rxItems = rxIds.length > 0 ? await db.select().from(prescriptionItems).where(inArray(prescriptionItems.prescriptionId, rxIds)) : [];
    const patientLabOrders = await db.select().from(labOrders).where(eq(labOrders.patientId, patient.id)).orderBy(desc(labOrders.requestedAt));
    const patientLabResults = await db.select().from(labResults).where(eq(labResults.patientId, patient.id)).orderBy(desc(labResults.resultDate));
    const patientFollowUps = await db.select().from(followUps).where(eq(followUps.patientId, patient.id)).orderBy(desc(followUps.dueDate));
    const patientAppts = await db.select().from(appointments).where(eq(appointments.patientId, patient.id)).orderBy(desc(appointments.appointmentDate));
    const patientAttachments = await db
      .select({
        id: attachments.id,
        originalName: attachments.originalName,
        mimeType: attachments.mimeType,
        sizeBytes: attachments.sizeBytes,
        category: attachments.category,
        visitId: attachments.visitId,
        labResultId: attachments.labResultId,
        createdAt: attachments.createdAt,
      })
      .from(attachments)
      .where(eq(attachments.patientId, patient.id))
      .orderBy(desc(attachments.createdAt));

    res.json({
      patient,
      accessLevel: role === 'patient' ? 'patient_self' : 'clinical_full',
      medicalHistory: history ?? null,
      visits: patientVisits,
      vitalSigns: patientVitals,
      diagnoses: patientDiagnoses,
      prescriptions: patientRx.map((r) => ({
        ...r,
        items: rxItems.filter((item) => item.prescriptionId === r.id),
      })),
      labOrders: patientLabOrders,
      labResults: patientLabResults,
      followUps: patientFollowUps,
      appointments: patientAppts,
      attachments: patientAttachments,
    });
  } catch (error) {
    handleServerError(res, error, 'Unable to load patient profile');
  }
});

app.patch(
  '/api/patients/:id',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'receptionist'),
  async (req: AuthRequest, res: Response) => {
    try {
      const id = req.params.id;
      if (!isUuid(id)) {
        res.status(400).json({ error: 'Invalid patient ID' });
        return;
      }

      const schema = z.object({
        fullName: z.string().trim().min(2).max(120).optional(),
        phone: z.string().trim().min(7).max(30).optional(),
        email: z.string().trim().email().optional().or(z.literal('')),
        address: z.string().trim().max(300).optional(),
        emergencyContactName: z.string().trim().max(120).optional(),
        emergencyContactPhone: z.string().trim().max(30).optional(),
        classification: z.enum(['new', 'returning', 'active', 'inactive']).optional(),
        accountStatus: z.enum(['active', 'inactive', 'archived']).optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid update payload' });
        return;
      }

      const existingPatient = await getPatientByIdForAccess(id);
      if (!existingPatient) {
        res.status(404).json({ error: 'Patient not found' });
        return;
      }
      if (!(await canAccessPatient(req.profile!, existingPatient, 'basic_demographics'))) {
        res.status(403).json({ error: 'Access denied to this patient record.' });
        return;
      }

      const updates: Record<string, unknown> = { updatedAt: new Date() };
      for (const [k, v] of Object.entries(parsed.data)) {
        if (v !== undefined) updates[k] = v === '' ? null : v;
      }
      if (parsed.data.accountStatus === 'archived') {
        if (!(await canAccessPatient(req.profile!, existingPatient, 'archive'))) {
          res.status(403).json({ error: 'Only authorized doctors or administrators may archive patient records.' });
          return;
        }
        updates.archivedAt = new Date();
      }

      const [updated] = await db.update(patients).set(updates).where(eq(patients.id, id)).returning();
      if (!updated) {
        res.status(404).json({ error: 'Patient not found' });
        return;
      }

      await logAudit(req.profile, 'UPDATE_PATIENT', 'patient', id, { fields: Object.keys(parsed.data) });
      res.json({ patient: updated });
    } catch (error) {
      handleServerError(res, error, 'Unable to update patient record');
    }
  }
);

// Patient Consents (granular GDPR/clinic compliance record — never auto-assumed)
app.get(
  '/api/patients/:id/consents',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'patient'),
  async (req: AuthRequest, res: Response) => {
    try {
      const patientId = req.params.id;
      if (!isUuid(patientId)) {
        res.status(400).json({ error: 'Invalid patient ID' });
        return;
      }
      const patient = await getPatientByIdForAccess(patientId);
      if (!patient) {
        res.status(404).json({ error: 'Patient not found' });
        return;
      }
      if (!(await canAccessPatient(req.profile!, patient, 'clinical_read'))) {
        res.status(403).json({ error: 'Access denied to patient consent records.' });
        return;
      }

      const history = await db
        .select()
        .from(patientConsents)
        .where(eq(patientConsents.patientId, patientId))
        .orderBy(desc(patientConsents.createdAt));

      const latestByType: Record<string, (typeof history)[number]> = {};
      for (const row of history) {
        if (!latestByType[row.consentType]) {
          latestByType[row.consentType] = row;
        }
      }

      res.json({
        consentVersion: CURRENT_CONSENT_VERSION,
        current: CONSENT_TYPES.map((type) => {
          const rec = latestByType[type];
          return {
            consentType: type,
            consentVersion: rec?.consentVersion ?? CURRENT_CONSENT_VERSION,
            accepted: rec ? rec.accepted && rec.revokedAt === null : false,
            acceptedAt: rec?.acceptedAt ?? null,
            revokedAt: rec?.revokedAt ?? null,
            source: rec?.source ?? null,
          };
        }),
        history,
      });
    } catch (error) {
      handleServerError(res, error, 'Unable to load patient consents');
    }
  }
);

app.post(
  '/api/patients/:id/consents',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'patient'),
  async (req: AuthRequest, res: Response) => {
    try {
      const patientId = req.params.id;
      if (!isUuid(patientId)) {
        res.status(400).json({ error: 'Invalid patient ID' });
        return;
      }
      const patient = await getPatientByIdForAccess(patientId);
      if (!patient) {
        res.status(404).json({ error: 'Patient not found' });
        return;
      }
      const role = req.profile!.roleCode;
      if (role === 'patient' && patient.profileId !== req.profile!.id) {
        res.status(403).json({ error: 'Access denied.' });
        return;
      }
      if (role === 'doctor' && !(await canAccessPatient(req.profile!, patient, 'clinical_write'))) {
        res.status(403).json({ error: 'Access denied to this patient.' });
        return;
      }

      const schema = z.object({
        consentType: z.enum(CONSENT_TYPES),
        accepted: z.boolean(),
        source: z.enum(['patient_portal', 'staff_registration', 'public_booking']).optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid consent payload.' });
        return;
      }

      const now = new Date();
      const source = parsed.data.source ?? (role === 'patient' ? 'patient_portal' : 'staff_registration');
      const [record] = await db
        .insert(patientConsents)
        .values({
          patientId,
          consentType: parsed.data.consentType,
          consentVersion: CURRENT_CONSENT_VERSION,
          accepted: parsed.data.accepted,
          acceptedAt: parsed.data.accepted ? now : null,
          revokedAt: parsed.data.accepted ? null : now,
          source,
        })
        .returning();

      await logAudit(req.profile, parsed.data.accepted ? 'GRANT_PATIENT_CONSENT' : 'REVOKE_PATIENT_CONSENT', 'patient_consent', record.id, {
        patientId,
        consentType: record.consentType,
        consentVersion: record.consentVersion,
        source,
      });

      res.status(201).json({ consent: record });
    } catch (error) {
      handleServerError(res, error, 'Unable to record consent update');
    }
  }
);

// ==================================================
// EMR: MEDICAL HISTORY, VITALS, VISITS, DIAGNOSES, RX, LABS
// STRICTLY super_admin & doctor!
// ==================================================

app.put(
  '/api/patients/:id/medical-history',
  requireAuth,
  requireRoles('super_admin', 'doctor'),
  async (req: AuthRequest, res: Response) => {
    try {
      const patientId = req.params.id;
      if (!isUuid(patientId)) {
        res.status(400).json({ error: 'Invalid patient ID' });
        return;
      }
      const patient = await getPatientByIdForAccess(patientId);
      if (!patient) {
        res.status(404).json({ error: 'Patient not found' });
        return;
      }
      if (!(await canAccessPatient(req.profile!, patient, 'clinical_write'))) {
        res.status(403).json({ error: 'Access denied to this patient record' });
        return;
      }

      const schema = z.object({
        previousDiseases: z.string().max(2000).optional().nullable(),
        chronicConditions: z.string().max(2000).optional().nullable(),
        previousSurgeries: z.string().max(2000).optional().nullable(),
        familyHistory: z.string().max(2000).optional().nullable(),
        allergies: z.string().max(2000).optional().nullable(),
        currentMedications: z.string().max(2000).optional().nullable(),
        smokingStatus: z.enum(['never', 'former', 'current', 'not_collected']).optional().nullable(),
        additionalNotes: z.string().max(2000).optional().nullable(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid medical history payload' });
        return;
      }

      const [saved] = await db
        .insert(medicalHistories)
        .values({
          patientId,
          ...parsed.data,
          updatedByProfileId: req.profile!.id,
          updatedAt: new Date(),
        })
        .onConflictDoUpdate({
          target: medicalHistories.patientId,
          set: {
            ...parsed.data,
            updatedByProfileId: req.profile!.id,
            updatedAt: new Date(),
          },
        })
        .returning();

      await logAudit(req.profile, 'UPDATE_MEDICAL_HISTORY', 'medical_history', saved.id, { patientId });
      res.json({ medicalHistory: saved });
    } catch (error) {
      handleServerError(res, error, 'Unable to save medical history');
    }
  }
);

app.post(
  '/api/patients/:id/vitals',
  requireAuth,
  requireRoles('super_admin', 'doctor'),
  async (req: AuthRequest, res: Response) => {
    try {
      const patientId = req.params.id;
      if (!isUuid(patientId)) {
        res.status(400).json({ error: 'Invalid patient ID' });
        return;
      }
      const patient = await getPatientByIdForAccess(patientId);
      if (!patient) {
        res.status(404).json({ error: 'Patient not found' });
        return;
      }
      if (!(await canAccessPatient(req.profile!, patient, 'clinical_write'))) {
        res.status(403).json({ error: 'Access denied to this patient record' });
        return;
      }

      const schema = z.object({
        visitId: z.string().uuid().optional().nullable(),
        bloodPressureSystolic: z.number().int().min(40).max(300).optional().nullable(),
        bloodPressureDiastolic: z.number().int().min(20).max(200).optional().nullable(),
        heartRate: z.number().int().min(20).max(250).optional().nullable(),
        temperatureC: z.number().min(30).max(45).optional().nullable(),
        respiratoryRate: z.number().int().min(5).max(80).optional().nullable(),
        oxygenSaturation: z.number().int().min(50).max(100).optional().nullable(),
        weightKg: z.number().min(1).max(350).optional().nullable(),
        heightCm: z.number().min(30).max(260).optional().nullable(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid vital signs values' });
        return;
      }

      let bmi: string | null = null;
      if (parsed.data.weightKg && parsed.data.heightCm && parsed.data.heightCm > 0) {
        const hm = parsed.data.heightCm / 100;
        bmi = (parsed.data.weightKg / (hm * hm)).toFixed(1);
      }

      const [saved] = await db
        .insert(vitalSigns)
        .values({
          patientId,
          visitId: parsed.data.visitId ?? null,
          bloodPressureSystolic: parsed.data.bloodPressureSystolic ?? null,
          bloodPressureDiastolic: parsed.data.bloodPressureDiastolic ?? null,
          heartRate: parsed.data.heartRate ?? null,
          temperatureC: parsed.data.temperatureC != null ? String(parsed.data.temperatureC) : null,
          respiratoryRate: parsed.data.respiratoryRate ?? null,
          oxygenSaturation: parsed.data.oxygenSaturation ?? null,
          weightKg: parsed.data.weightKg != null ? String(parsed.data.weightKg) : null,
          heightCm: parsed.data.heightCm != null ? String(parsed.data.heightCm) : null,
          bmi,
          recordedByProfileId: req.profile!.id,
        })
        .returning();

      await logAudit(req.profile, 'RECORD_VITALS', 'vital_signs', saved.id, { patientId });
      res.status(201).json({ vitalSigns: saved });
    } catch (error) {
      handleServerError(res, error, 'Unable to record vital signs');
    }
  }
);

app.post(
  '/api/patients/:id/visits',
  requireAuth,
  requireRoles('super_admin', 'doctor'),
  async (req: AuthRequest, res: Response) => {
    try {
      const patientId = req.params.id;
      if (!isUuid(patientId)) {
        res.status(400).json({ error: 'Invalid patient ID' });
        return;
      }
      const patient = await getPatientByIdForAccess(patientId);
      if (!patient) {
        res.status(404).json({ error: 'Patient not found' });
        return;
      }
      if (!(await canAccessPatient(req.profile!, patient, 'clinical_write'))) {
        res.status(403).json({ error: 'Access denied to this patient record' });
        return;
      }

      const schema = z.object({
        appointmentId: z.string().uuid().optional().nullable(),
        chiefComplaint: z.string().trim().min(2).max(1000),
        symptoms: z.string().max(2000).optional(),
        clinicalExamination: z.string().max(3000).optional(),
        treatmentPlan: z.string().max(3000).optional(),
        doctorNotes: z.string().max(3000).optional(),
        followUpDate: z.string().regex(/^\d{4}-\d{2}-\d{2}$/).optional().or(z.literal('')),
        diagnosisTitle: z.string().max(300).optional(),
        diagnosisIcd: z.string().max(40).optional(),
        vitals: z
          .object({
            bloodPressureSystolic: z.number().int().min(40).max(300).optional().nullable(),
            bloodPressureDiastolic: z.number().int().min(20).max(200).optional().nullable(),
            heartRate: z.number().int().min(20).max(250).optional().nullable(),
            temperatureC: z.number().min(30).max(45).optional().nullable(),
            respiratoryRate: z.number().int().min(5).max(80).optional().nullable(),
            oxygenSaturation: z.number().int().min(50).max(100).optional().nullable(),
            weightKg: z.number().min(1).max(350).optional().nullable(),
            heightCm: z.number().min(30).max(260).optional().nullable(),
          })
          .optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Please provide a valid chief complaint and visit details.' });
        return;
      }

      const doctorId = await getPrimaryDoctorId();
      const visitCode = makeCode('VST');

      const [visit] = await db
        .insert(visits)
        .values({
          visitCode,
          patientId,
          doctorId,
          appointmentId: parsed.data.appointmentId ?? null,
          chiefComplaint: parsed.data.chiefComplaint,
          symptoms: parsed.data.symptoms ?? null,
          clinicalExamination: parsed.data.clinicalExamination ?? null,
          treatmentPlan: parsed.data.treatmentPlan ?? null,
          doctorNotes: parsed.data.doctorNotes ?? null,
          followUpDate: parsed.data.followUpDate || null,
          isLocked: true,
        })
        .returning();

      // Update returning classification safely without overwriting historical visits
      await db
        .update(patients)
        .set({ classification: 'returning', updatedAt: new Date() })
        .where(eq(patients.id, patientId));

      if (parsed.data.vitals) {
        const v = parsed.data.vitals;
        let bmi: string | null = null;
        if (v.weightKg && v.heightCm && v.heightCm > 0) {
          const hm = v.heightCm / 100;
          bmi = (v.weightKg / (hm * hm)).toFixed(1);
        }
        await db.insert(vitalSigns).values({
          patientId,
          visitId: visit.id,
          bloodPressureSystolic: v.bloodPressureSystolic ?? null,
          bloodPressureDiastolic: v.bloodPressureDiastolic ?? null,
          heartRate: v.heartRate ?? null,
          temperatureC: v.temperatureC != null ? String(v.temperatureC) : null,
          respiratoryRate: v.respiratoryRate ?? null,
          oxygenSaturation: v.oxygenSaturation ?? null,
          weightKg: v.weightKg != null ? String(v.weightKg) : null,
          heightCm: v.heightCm != null ? String(v.heightCm) : null,
          bmi,
          recordedByProfileId: req.profile!.id,
        });
      }

      if (parsed.data.diagnosisTitle && parsed.data.diagnosisTitle.trim()) {
        await db.insert(diagnoses).values({
          patientId,
          visitId: visit.id,
          doctorId,
          title: parsed.data.diagnosisTitle.trim(),
          icdCode: parsed.data.diagnosisIcd?.trim() || null,
          status: 'active',
        });
      }

      if (parsed.data.followUpDate) {
        await db.insert(followUps).values({
          patientId,
          doctorId,
          previousVisitId: visit.id,
          dueDate: parsed.data.followUpDate,
          reason: `Follow-up for visit ${visitCode}: ${parsed.data.chiefComplaint.slice(0, 120)}`,
          status: 'scheduled',
        });
      }

      if (parsed.data.appointmentId) {
        await db
          .update(appointments)
          .set({ status: 'completed', updatedAt: new Date() })
          .where(eq(appointments.id, parsed.data.appointmentId));
      }

      await logAudit(req.profile, 'CREATE_VISIT', 'visit', visit.id, { patientId, visitCode });
      res.status(201).json({ visit });
    } catch (error) {
      handleServerError(res, error, 'Unable to save clinical visit');
    }
  }
);

// Preserve original clinical visit by appending immutable addendums
app.post(
  '/api/visits/:visitId/addendum',
  requireAuth,
  requireRoles('super_admin', 'doctor'),
  async (req: AuthRequest, res: Response) => {
    try {
      const visitId = req.params.visitId;
      if (!isUuid(visitId)) {
        res.status(400).json({ error: 'Invalid visit ID' });
        return;
      }

      const schema = z.object({ note: z.string().trim().min(2).max(2000) });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Addendum note is required' });
        return;
      }

      const [existing] = await db.select().from(visits).where(eq(visits.id, visitId)).limit(1);
      if (!existing) {
        res.status(404).json({ error: 'Visit not found' });
        return;
      }
      const visitPatient = await getPatientByIdForAccess(existing.patientId);
      if (!visitPatient || !(await canAccessPatient(req.profile!, visitPatient, 'clinical_write'))) {
        res.status(403).json({ error: 'Access denied to this clinical visit' });
        return;
      }

      const addendum = {
        id: crypto.randomUUID(),
        note: parsed.data.note,
        authorName: req.profile!.fullName,
        createdAt: new Date().toISOString(),
      };
      const updatedList = [...(existing.addendumsJson ?? []), addendum];

      const [updated] = await db
        .update(visits)
        .set({ addendumsJson: updatedList, updatedAt: new Date() })
        .where(eq(visits.id, visitId))
        .returning();

      await logAudit(req.profile, 'ADD_VISIT_ADDENDUM', 'visit', visitId, { addendumId: addendum.id });
      res.json({ visit: updated });
    } catch (error) {
      handleServerError(res, error, 'Unable to add clinical addendum');
    }
  }
);

app.post(
  '/api/patients/:id/prescriptions',
  requireAuth,
  requireRoles('super_admin', 'doctor'),
  async (req: AuthRequest, res: Response) => {
    try {
      const patientId = req.params.id;
      if (!isUuid(patientId)) {
        res.status(400).json({ error: 'Invalid patient ID' });
        return;
      }
      const patient = await getPatientByIdForAccess(patientId);
      if (!patient) {
        res.status(404).json({ error: 'Patient not found' });
        return;
      }
      if (!(await canAccessPatient(req.profile!, patient, 'clinical_write'))) {
        res.status(403).json({ error: 'Access denied to this patient record' });
        return;
      }

      const schema = z.object({
        visitId: z.string().uuid().optional().nullable(),
        generalInstructions: z.string().max(1500).optional(),
        items: z
          .array(
            z.object({
              medicationName: z.string().trim().min(1).max(200),
              dosage: z.string().trim().min(1).max(120),
              frequency: z.string().trim().min(1).max(120),
              duration: z.string().trim().min(1).max(120),
              instructions: z.string().max(500).optional(),
            })
          )
          .min(1),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Add at least one medication with dosage, frequency, and duration.' });
        return;
      }

      const doctorId = await getPrimaryDoctorId();
      const prescriptionCode = makeCode('RX');

      const [rx] = await db
        .insert(prescriptions)
        .values({
          prescriptionCode,
          patientId,
          visitId: parsed.data.visitId ?? null,
          doctorId,
          generalInstructions: parsed.data.generalInstructions ?? null,
        })
        .returning();

      const insertedItems = [];
      for (const item of parsed.data.items) {
        const [savedItem] = await db
          .insert(prescriptionItems)
          .values({
            prescriptionId: rx.id,
            medicationName: item.medicationName,
            dosage: item.dosage,
            frequency: item.frequency,
            duration: item.duration,
            instructions: item.instructions ?? null,
          })
          .returning();
        insertedItems.push(savedItem);
      }

      await logAudit(req.profile, 'CREATE_PRESCRIPTION', 'prescription', rx.id, { patientId, prescriptionCode, itemCount: insertedItems.length });
      res.status(201).json({ prescription: { ...rx, items: insertedItems } });
    } catch (error) {
      handleServerError(res, error, 'Unable to create prescription');
    }
  }
);

app.post(
  '/api/patients/:id/lab-orders',
  requireAuth,
  requireRoles('super_admin', 'doctor'),
  async (req: AuthRequest, res: Response) => {
    try {
      const patientId = req.params.id;
      if (!isUuid(patientId)) {
        res.status(400).json({ error: 'Invalid patient ID' });
        return;
      }
      const patient = await getPatientByIdForAccess(patientId);
      if (!patient) {
        res.status(404).json({ error: 'Patient not found' });
        return;
      }
      if (!(await canAccessPatient(req.profile!, patient, 'clinical_write'))) {
        res.status(403).json({ error: 'Access denied to this patient record' });
        return;
      }
      const schema = z.object({
        visitId: z.string().uuid().optional().nullable(),
        testName: z.string().trim().min(2).max(200),
        priority: z.enum(['routine', 'urgent']).default('routine'),
        notes: z.string().max(500).optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid lab order' });
        return;
      }
      const doctorId = await getPrimaryDoctorId();
      const [order] = await db
        .insert(labOrders)
        .values({
          patientId,
          visitId: parsed.data.visitId ?? null,
          doctorId,
          testName: parsed.data.testName,
          priority: parsed.data.priority,
          notes: parsed.data.notes ?? null,
          status: 'requested',
        })
        .returning();

      await logAudit(req.profile, 'CREATE_LAB_ORDER', 'lab_order', order.id, { patientId, testName: order.testName });
      res.status(201).json({ labOrder: order });
    } catch (error) {
      handleServerError(res, error, 'Unable to create lab order');
    }
  }
);

app.post(
  '/api/patients/:id/lab-results',
  requireAuth,
  async (req: AuthRequest, res: Response) => {
    try {
      const patientId = req.params.id;
      if (!isUuid(patientId)) {
        res.status(400).json({ error: 'Invalid patient ID' });
        return;
      }

      const role = req.profile!.roleCode;
      if (role === 'receptionist') {
        res.status(403).json({ error: 'Receptionists cannot record laboratory results.' });
        return;
      }
      const patient = await getPatientByIdForAccess(patientId);
      if (!patient) {
        res.status(404).json({ error: 'Patient not found' });
        return;
      }
      if (role === 'patient' && patient.profileId !== req.profile!.id) {
        res.status(403).json({ error: 'Access denied' });
        return;
      }
      if (role === 'doctor' && !(await canAccessPatient(req.profile!, patient, 'clinical_write'))) {
        res.status(403).json({ error: 'Access denied to this patient record' });
        return;
      }

      const schema = z.object({
        labOrderId: z.string().uuid().optional().nullable(),
        visitId: z.string().uuid().optional().nullable(),
        testName: z.string().trim().min(2).max(200),
        resultValue: z.string().trim().min(1).max(120),
        unit: z.string().max(60).optional(),
        referenceRange: z.string().max(120).optional(),
        flag: z.enum(['normal', 'high', 'low', 'critical']).default('normal'),
        resultDate: z.string().regex(/^\d{4}-\d{2}-\d{2}$/),
        doctorComments: z.string().max(1500).optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid laboratory result fields' });
        return;
      }

      const isDoctor = role === 'super_admin' || role === 'doctor';
      const doctorId = isDoctor ? await getPrimaryDoctorId() : null;

      const [result] = await db
        .insert(labResults)
        .values({
          patientId,
          labOrderId: parsed.data.labOrderId ?? null,
          visitId: parsed.data.visitId ?? null,
          testName: parsed.data.testName,
          resultValue: parsed.data.resultValue,
          unit: parsed.data.unit ?? null,
          referenceRange: parsed.data.referenceRange ?? null,
          flag: parsed.data.flag,
          resultDate: parsed.data.resultDate,
          doctorComments: isDoctor ? parsed.data.doctorComments ?? null : null,
          reviewedByDoctorId: doctorId,
          reviewedAt: isDoctor ? new Date() : null,
          uploadedByProfileId: req.profile!.id,
        })
        .returning();

      if (parsed.data.labOrderId) {
        await db
          .update(labOrders)
          .set({ status: isDoctor ? 'reviewed' : 'completed' })
          .where(eq(labOrders.id, parsed.data.labOrderId));
      }

      await logAudit(req.profile, 'ADD_LAB_RESULT', 'lab_result', result.id, { patientId, testName: result.testName });
      res.status(201).json({ labResult: result });
    } catch (error) {
      handleServerError(res, error, 'Unable to save laboratory result');
    }
  }
);

// ==================================================
// APPOINTMENTS MANAGEMENT
// ==================================================

app.get(
  '/api/appointments',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'receptionist'),
  async (req: AuthRequest, res: Response) => {
    try {
      await ensureClinicSeeded();
      const from = typeof req.query.from === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(req.query.from) ? req.query.from : null;
      const to = typeof req.query.to === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(req.query.to) ? req.query.to : null;
      const status = typeof req.query.status === 'string' ? req.query.status.trim() : '';
      const conds = [];

      if (from) conds.push(gte(appointments.appointmentDate, from));
      if (to) conds.push(lte(appointments.appointmentDate, to));
      if (status && status !== 'all') conds.push(eq(appointments.status, status));

      const rows = conds.length > 0
        ? await db.select().from(appointments).where(and(...conds)).orderBy(appointments.appointmentDate, appointments.startTime)
        : await db.select().from(appointments).orderBy(appointments.appointmentDate, appointments.startTime);

      res.json({ appointments: rows });
    } catch (error) {
      handleServerError(res, error, 'Unable to fetch appointments');
    }
  }
);

app.post(
  '/api/appointments',
  requireAuth,
  authBookingRateLimit,
  requireRoles('super_admin', 'doctor', 'receptionist'),
  async (req: AuthRequest, res: Response) => {
    try {
      const schema = z.object({
        patientId: z.string().uuid().optional().nullable(),
        patientName: z.string().trim().min(2).max(120),
        patientPhone: z.string().trim().min(7).max(30),
        patientEmail: z.string().trim().email().optional().or(z.literal('')),
        appointmentDate: z.string().regex(/^\d{4}-\d{2}-\d{2}$/),
        startTime: z.string().regex(/^\d{2}:\d{2}$/),
        visitType: z.enum(['consultation', 'follow_up', 'chronic_care']).default('consultation'),
        status: z.enum(['pending', 'confirmed']).default('confirmed'),
        isWaitingList: z.boolean().default(false),
        reason: z.string().max(500).optional(),
        receptionNotes: z.string().max(500).optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid appointment details' });
        return;
      }

      const doctorId = await getPrimaryDoctorId();
      const branchId = await getPrimaryBranchId();
      const [doc] = await db.select().from(doctors).where(eq(doctors.id, doctorId)).limit(1);
      const duration = doc?.consultationDurationMinutes ?? 30;
      const endTime = addMinutesToTime(parsed.data.startTime, duration);

      if (!parsed.data.isWaitingList) {
        const conflict = await db
          .select({ id: appointments.id })
          .from(appointments)
          .where(
            and(
              eq(appointments.doctorId, doctorId),
              eq(appointments.appointmentDate, parsed.data.appointmentDate),
              eq(appointments.startTime, parsed.data.startTime),
              eq(appointments.isWaitingList, false),
              ne(appointments.status, 'cancelled')
            )
          )
          .limit(1);

        if (conflict.length > 0) {
          res.status(409).json({ error: 'Time slot conflict: another active appointment occupies this slot.' });
          return;
        }
      }

      const [created] = await db
        .insert(appointments)
        .values({
          bookingCode: makeCode('BK'),
          patientId: parsed.data.patientId ?? null,
          doctorId,
          branchId,
          patientNameSnapshot: parsed.data.patientName,
          patientPhoneSnapshot: parsed.data.patientPhone,
          patientEmailSnapshot: parsed.data.patientEmail || null,
          appointmentDate: parsed.data.appointmentDate,
          startTime: parsed.data.startTime,
          endTime,
          durationMinutes: duration,
          visitType: parsed.data.visitType,
          status: parsed.data.status,
          isWaitingList: parsed.data.isWaitingList,
          reason: parsed.data.reason ?? null,
          receptionNotes: parsed.data.receptionNotes ?? null,
          createdByProfileId: req.profile!.id,
        })
        .returning();

      await logAudit(req.profile, 'CREATE_APPOINTMENT', 'appointment', created.id, {
        date: created.appointmentDate,
        startTime: created.startTime,
      });

      res.status(201).json({ appointment: created });
    } catch (error) {
      if (isUniqueConstraintError(error)) {
        res.status(409).json({ error: 'Time slot conflict: another active appointment occupies this slot.' });
        return;
      }
      handleServerError(res, error, 'Unable to schedule appointment');
    }
  }
);

app.patch(
  '/api/appointments/:id',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'receptionist'),
  async (req: AuthRequest, res: Response) => {
    try {
      const id = req.params.id;
      if (!isUuid(id)) {
        res.status(400).json({ error: 'Invalid appointment ID' });
        return;
      }

      const schema = z.object({
        status: z
          .enum(['pending', 'confirmed', 'checked_in', 'in_progress', 'completed', 'cancelled', 'no_show'])
          .optional(),
        appointmentDate: z.string().regex(/^\d{4}-\d{2}-\d{2}$/).optional(),
        startTime: z.string().regex(/^\d{2}:\d{2}$/).optional(),
        isWaitingList: z.boolean().optional(),
        receptionNotes: z.string().max(500).optional(),
        patientId: z.string().uuid().optional().nullable(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid appointment update' });
        return;
      }

      const [existing] = await db.select().from(appointments).where(eq(appointments.id, id)).limit(1);
      if (!existing) {
        res.status(404).json({ error: 'Appointment not found' });
        return;
      }

      const targetDate = parsed.data.appointmentDate ?? existing.appointmentDate;
      const targetStart = parsed.data.startTime ?? existing.startTime;
      const targetWait = parsed.data.isWaitingList ?? existing.isWaitingList;
      const targetStatus = parsed.data.status ?? existing.status;

      if (!targetWait && targetStatus !== 'cancelled' && (parsed.data.appointmentDate || parsed.data.startTime || parsed.data.isWaitingList === false)) {
        const conflict = await db
          .select({ id: appointments.id })
          .from(appointments)
          .where(
            and(
              ne(appointments.id, id),
              eq(appointments.doctorId, existing.doctorId),
              eq(appointments.appointmentDate, targetDate),
              eq(appointments.startTime, targetStart),
              eq(appointments.isWaitingList, false),
              ne(appointments.status, 'cancelled')
            )
          )
          .limit(1);
        if (conflict.length > 0) {
          res.status(409).json({ error: 'Cannot reschedule: target slot is already occupied.' });
          return;
        }
      }

      const [updated] = await db
        .update(appointments)
        .set({
          ...parsed.data,
          endTime: parsed.data.startTime ? addMinutesToTime(parsed.data.startTime, existing.durationMinutes) : existing.endTime,
          updatedAt: new Date(),
        })
        .where(eq(appointments.id, id))
        .returning();

      await logAudit(req.profile, 'UPDATE_APPOINTMENT', 'appointment', id, {
        status: updated.status,
        date: updated.appointmentDate,
        startTime: updated.startTime,
      });

      res.json({ appointment: updated });
    } catch (error) {
      if (isUniqueConstraintError(error)) {
        res.status(409).json({ error: 'Cannot reschedule: target slot is already occupied.' });
        return;
      }
      handleServerError(res, error, 'Unable to update appointment');
    }
  }
);

// ==================================================
// FOLLOW-UPS
// ==================================================

app.get(
  '/api/follow-ups',
  requireAuth,
  requireRoles('super_admin', 'doctor'),
  async (_req: AuthRequest, res: Response) => {
    try {
      const rows = await db
        .select({
          id: followUps.id,
          patientId: followUps.patientId,
          patientName: patients.fullName,
          patientCode: patients.patientCode,
          patientPhone: patients.phone,
          previousVisitId: followUps.previousVisitId,
          dueDate: followUps.dueDate,
          reason: followUps.reason,
          status: followUps.status,
          reminderSent: followUps.reminderSent,
          notes: followUps.notes,
        })
        .from(followUps)
        .innerJoin(patients, eq(followUps.patientId, patients.id))
        .orderBy(followUps.dueDate);
      res.json({ followUps: rows });
    } catch (error) {
      handleServerError(res, error, 'Unable to load follow-ups');
    }
  }
);

app.post(
  '/api/follow-ups',
  requireAuth,
  requireRoles('super_admin', 'doctor'),
  async (req: AuthRequest, res: Response) => {
    try {
      const schema = z.object({
        patientId: z.string().uuid(),
        previousVisitId: z.string().uuid().optional().nullable(),
        dueDate: z.string().regex(/^\d{4}-\d{2}-\d{2}$/),
        reason: z.string().trim().min(2).max(500),
        notes: z.string().max(1000).optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid follow-up details' });
        return;
      }
      const doctorId = await getPrimaryDoctorId();
      const [created] = await db
        .insert(followUps)
        .values({
          patientId: parsed.data.patientId,
          doctorId,
          previousVisitId: parsed.data.previousVisitId ?? null,
          dueDate: parsed.data.dueDate,
          reason: parsed.data.reason,
          notes: parsed.data.notes ?? null,
          status: 'scheduled',
        })
        .returning();
      await logAudit(req.profile, 'CREATE_FOLLOW_UP', 'follow_up', created.id, { patientId: created.patientId });
      res.status(201).json({ followUp: created });
    } catch (error) {
      handleServerError(res, error, 'Unable to schedule follow-up');
    }
  }
);

app.patch(
  '/api/follow-ups/:id',
  requireAuth,
  requireRoles('super_admin', 'doctor'),
  async (req: AuthRequest, res: Response) => {
    try {
      const id = req.params.id;
      if (!isUuid(id)) {
        res.status(400).json({ error: 'Invalid follow-up ID' });
        return;
      }
      const schema = z.object({
        status: z.enum(['scheduled', 'completed', 'missed', 'cancelled']).optional(),
        dueDate: z.string().regex(/^\d{4}-\d{2}-\d{2}$/).optional(),
        reminderSent: z.boolean().optional(),
        notes: z.string().max(1000).optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid follow-up update' });
        return;
      }
      const [updated] = await db
        .update(followUps)
        .set({ ...parsed.data, updatedAt: new Date() })
        .where(eq(followUps.id, id))
        .returning();
      if (!updated) {
        res.status(404).json({ error: 'Follow-up not found' });
        return;
      }
      res.json({ followUp: updated });
    } catch (error) {
      handleServerError(res, error, 'Unable to update follow-up');
    }
  }
);

// ==================================================
// PRIVATE MESSAGING & ATTACHMENTS (No Receptionist Access!)
// ==================================================

app.get(
  '/api/conversations',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'patient'),
  async (req: AuthRequest, res: Response) => {
    try {
      const profile = req.profile!;
      let convRows;
      if (profile.roleCode === 'patient') {
        const [pat] = await db.select().from(patients).where(eq(patients.profileId, profile.id)).limit(1);
        if (!pat) {
          res.json({ conversations: [] });
          return;
        }
        convRows = await db
          .select({
            id: conversations.id,
            patientId: conversations.patientId,
            patientName: patients.fullName,
            patientCode: patients.patientCode,
            subject: conversations.subject,
            status: conversations.status,
            lastMessageAt: conversations.lastMessageAt,
          })
          .from(conversations)
          .innerJoin(patients, eq(conversations.patientId, patients.id))
          .where(eq(conversations.patientId, pat.id))
          .orderBy(desc(conversations.lastMessageAt));
      } else if (profile.roleCode === 'doctor') {
        const scope = await getDoctorScopeForProfile(profile);
        if (!scope.linked) {
          res.json({ conversations: [] });
          return;
        }
        const scopeConds = [];
        if (scope.doctorId) scopeConds.push(eq(patients.primaryDoctorId, scope.doctorId));
        if (scope.branchId) scopeConds.push(eq(patients.branchId, scope.branchId));
        if (scopeConds.length === 0) {
          res.json({ conversations: [] });
          return;
        }
        convRows = await db
          .select({
            id: conversations.id,
            patientId: conversations.patientId,
            patientName: patients.fullName,
            patientCode: patients.patientCode,
            subject: conversations.subject,
            status: conversations.status,
            lastMessageAt: conversations.lastMessageAt,
          })
          .from(conversations)
          .innerJoin(patients, eq(conversations.patientId, patients.id))
          .where(or(...scopeConds)!)
          .orderBy(desc(conversations.lastMessageAt));
      } else {
        convRows = await db
          .select({
            id: conversations.id,
            patientId: conversations.patientId,
            patientName: patients.fullName,
            patientCode: patients.patientCode,
            subject: conversations.subject,
            status: conversations.status,
            lastMessageAt: conversations.lastMessageAt,
          })
          .from(conversations)
          .innerJoin(patients, eq(conversations.patientId, patients.id))
          .orderBy(desc(conversations.lastMessageAt));
      }

      const enriched = await Promise.all(
        convRows.map(async (c) => {
          const [lastMsg] = await db
            .select({ body: messages.body, createdAt: messages.createdAt })
            .from(messages)
            .where(eq(messages.conversationId, c.id))
            .orderBy(desc(messages.createdAt))
            .limit(1);

          const [unreadRow] = await db
            .select({ cnt: sql<number>`count(*)::int` })
            .from(messages)
            .where(
              and(
                eq(messages.conversationId, c.id),
                profile.roleCode === 'patient'
                  ? eq(messages.isReadByPatient, false)
                  : eq(messages.isReadByDoctor, false)
              )
            );

          return {
            ...c,
            lastMessagePreview: lastMsg?.body?.slice(0, 80) ?? '',
            unreadCount: unreadRow?.cnt ?? 0,
          };
        })
      );

      res.json({ conversations: enriched });
    } catch (error) {
      handleServerError(res, error, 'Unable to load conversations');
    }
  }
);

app.post(
  '/api/conversations',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'patient'),
  async (req: AuthRequest, res: Response) => {
    try {
      const schema = z.object({
        patientId: z.string().uuid().optional(),
        subject: z.string().trim().max(200).optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid conversation request' });
        return;
      }

      let targetPatientId = parsed.data.patientId;
      if (req.profile!.roleCode === 'patient') {
        const [pat] = await db.select().from(patients).where(eq(patients.profileId, req.profile!.id)).limit(1);
        if (!pat) {
          res.status(400).json({ error: 'Please complete your patient profile first.' });
          return;
        }
        targetPatientId = pat.id;
      }

      if (!targetPatientId) {
        res.status(400).json({ error: 'Patient ID is required' });
        return;
      }

      const targetPatient = await getPatientByIdForAccess(targetPatientId);
      if (!targetPatient) {
        res.status(404).json({ error: 'Patient not found' });
        return;
      }
      if (!(await canAccessPatient(req.profile!, targetPatient, 'clinical_read'))) {
        res.status(403).json({ error: 'Access denied to start conversation for this patient.' });
        return;
      }

      const [existing] = await db
        .select()
        .from(conversations)
        .where(eq(conversations.patientId, targetPatientId))
        .limit(1);

      if (existing) {
        res.json({ conversation: existing });
        return;
      }

      const doctorId = targetPatient.primaryDoctorId ?? (await getPrimaryDoctorId());
      const [created] = await db
        .insert(conversations)
        .values({
          patientId: targetPatientId,
          doctorId,
          subject: parsed.data.subject ?? 'Private Medical Inquiry',
          status: 'open',
        })
        .returning();

      await db
        .insert(conversationParticipants)
        .values({ conversationId: created.id, profileId: req.profile!.id })
        .onConflictDoNothing();

      if (targetPatient.profileId && targetPatient.profileId !== req.profile!.id) {
        await db
          .insert(conversationParticipants)
          .values({ conversationId: created.id, profileId: targetPatient.profileId })
          .onConflictDoNothing();
      }
      const [docProfile] = await db
        .select({ profileId: doctors.profileId })
        .from(doctors)
        .where(eq(doctors.id, doctorId))
        .limit(1);
      if (docProfile?.profileId && docProfile.profileId !== req.profile!.id) {
        await db
          .insert(conversationParticipants)
          .values({ conversationId: created.id, profileId: docProfile.profileId })
          .onConflictDoNothing();
      }

      res.status(201).json({ conversation: created });
    } catch (error) {
      handleServerError(res, error, 'Unable to open conversation');
    }
  }
);

app.get(
  '/api/conversations/:id/messages',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'patient'),
  async (req: AuthRequest, res: Response) => {
    try {
      const convId = req.params.id;
      if (!isUuid(convId)) {
        res.status(400).json({ error: 'Invalid conversation ID' });
        return;
      }

      const [conv] = await db.select().from(conversations).where(eq(conversations.id, convId)).limit(1);
      if (!conv) {
        res.status(404).json({ error: 'Conversation not found' });
        return;
      }

      const convPatient = await getPatientByIdForAccess(conv.patientId);
      if (!convPatient || !(await canAccessPatient(req.profile!, convPatient, 'clinical_read'))) {
        res.status(403).json({ error: 'Access denied to this conversation' });
        return;
      }

      const rows = await db
        .select({
          id: messages.id,
          conversationId: messages.conversationId,
          senderProfileId: messages.senderProfileId,
          senderName: profiles.fullName,
          senderRole: profiles.roleCode,
          body: messages.body,
          attachmentId: messages.attachmentId,
          attachmentName: attachments.originalName,
          attachmentMime: attachments.mimeType,
          isReadByDoctor: messages.isReadByDoctor,
          isReadByPatient: messages.isReadByPatient,
          createdAt: messages.createdAt,
        })
        .from(messages)
        .innerJoin(profiles, eq(messages.senderProfileId, profiles.id))
        .leftJoin(attachments, eq(messages.attachmentId, attachments.id))
        .where(eq(messages.conversationId, convId))
        .orderBy(messages.createdAt);

      // Mark messages as read
      if (req.profile!.roleCode === 'patient') {
        await db.update(messages).set({ isReadByPatient: true }).where(eq(messages.conversationId, convId));
      } else {
        await db.update(messages).set({ isReadByDoctor: true }).where(eq(messages.conversationId, convId));
      }

      res.json({ messages: rows });
    } catch (error) {
      handleServerError(res, error, 'Unable to fetch messages');
    }
  }
);

app.post(
  '/api/conversations/:id/messages',
  requireAuth,
  messagingRateLimit,
  requireRoles('super_admin', 'doctor', 'patient'),
  async (req: AuthRequest, res: Response) => {
    try {
      const convId = req.params.id;
      if (!isUuid(convId)) {
        res.status(400).json({ error: 'Invalid conversation ID' });
        return;
      }
      const schema = z.object({
        body: z.string().trim().min(1).max(3000),
        attachmentId: z.string().uuid().optional().nullable(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Message body is required' });
        return;
      }

      const [conv] = await db.select().from(conversations).where(eq(conversations.id, convId)).limit(1);
      if (!conv) {
        res.status(404).json({ error: 'Conversation not found' });
        return;
      }

      const convPatient = await getPatientByIdForAccess(conv.patientId);
      if (!convPatient || !(await canAccessPatient(req.profile!, convPatient, 'clinical_read'))) {
        res.status(403).json({ error: 'Access denied' });
        return;
      }

      const isPatient = req.profile!.roleCode === 'patient';
      if (isPatient) {
        const consented = await hasActiveConsent(convPatient.id, 'electronic_communication');
        if (!consented) {
          res.status(403).json({
            error: 'Electronic communication consent is required before sending messages. Enable it in your Profile settings.',
            missingConsent: 'electronic_communication',
          });
          return;
        }
      }

      if (parsed.data.attachmentId) {
        const [att] = await db
          .select({ id: attachments.id, patientId: attachments.patientId, uploadedByProfileId: attachments.uploadedByProfileId })
          .from(attachments)
          .where(eq(attachments.id, parsed.data.attachmentId))
          .limit(1);
        if (!att || att.patientId !== conv.patientId) {
          res.status(403).json({ error: 'Invalid or unauthorized attachment reference.' });
          return;
        }
      }

      const [saved] = await db
        .insert(messages)
        .values({
          conversationId: convId,
          senderProfileId: req.profile!.id,
          body: parsed.data.body,
          attachmentId: parsed.data.attachmentId ?? null,
          isReadByDoctor: !isPatient,
          isReadByPatient: isPatient,
        })
        .returning();

      await db.update(conversations).set({ lastMessageAt: new Date() }).where(eq(conversations.id, convId));

      // Notify recipient if linked
      if (isPatient) {
        const adminStaff = await db
          .select({ id: profiles.id })
          .from(profiles)
          .where(inArray(profiles.roleCode, ['super_admin', 'doctor']));
        for (const s of adminStaff) {
          await db.insert(notifications).values({
            profileId: s.id,
            type: 'message',
            titleAr: 'رسالة جديدة من مريض',
            titleEn: 'New patient message',
            bodyAr: parsed.data.body.slice(0, 100),
            bodyEn: parsed.data.body.slice(0, 100),
            linkTarget: 'messages',
          });
        }
      } else {
        const [pat] = await db.select().from(patients).where(eq(patients.id, conv.patientId)).limit(1);
        if (pat?.profileId) {
          await db.insert(notifications).values({
            profileId: pat.profileId,
            type: 'message',
            titleAr: 'رد جديد من الطبيب',
            titleEn: 'New reply from your doctor',
            bodyAr: parsed.data.body.slice(0, 100),
            bodyEn: parsed.data.body.slice(0, 100),
            linkTarget: 'messages',
          });
        }
      }

      res.status(201).json({ message: saved });
    } catch (error) {
      handleServerError(res, error, 'Unable to send message');
    }
  }
);

// Private Attachments Upload & Download (Google Cloud Storage when configured)
app.post(
  '/api/attachments',
  requireAuth,
  uploadRateLimit,
  requireRoles('super_admin', 'doctor', 'patient'),
  (req: AuthRequest, res: Response, next: NextFunction) => {
    upload.single('file')(req, res, (err: unknown) => {
      if (err) {
        const msg = err instanceof Error ? err.message : 'File upload rejected';
        res.status(400).json({ error: msg });
        return;
      }
      next();
    });
  },
  async (req: AuthRequest, res: Response) => {
    try {
      if (!req.file || !req.file.buffer) {
        res.status(400).json({ error: 'No file provided' });
        return;
      }

      const metaErr = validateUploadMetadata(req.file.originalname, req.file.mimetype, req.file.size);
      if (metaErr) {
        res.status(400).json({ error: metaErr });
        return;
      }

      if (!hasValidMagicBytesBuffer(req.file.buffer, req.file.mimetype)) {
        res.status(400).json({ error: 'File content does not match an allowed PDF or image format.' });
        return;
      }

      let patientId = typeof req.body.patientId === 'string' && isUuid(req.body.patientId) ? req.body.patientId : null;
      const visitId = typeof req.body.visitId === 'string' && isUuid(req.body.visitId) ? req.body.visitId : null;
      const labResultId = typeof req.body.labResultId === 'string' && isUuid(req.body.labResultId) ? req.body.labResultId : null;

      if (req.profile!.roleCode === 'patient') {
        const [pat] = await db.select().from(patients).where(eq(patients.profileId, req.profile!.id)).limit(1);
        if (!pat) {
          res.status(400).json({ error: 'Patient profile required to upload medical files.' });
          return;
        }
        const consented = await hasActiveConsent(pat.id, 'medical_document_uploads');
        if (!consented) {
          res.status(403).json({
            error: 'Medical document upload consent is required before uploading files. Enable it in your Profile settings.',
            missingConsent: 'medical_document_uploads',
          });
          return;
        }
        patientId = pat.id;
      } else if (patientId) {
        const targetPatient = await getPatientByIdForAccess(patientId);
        if (!targetPatient) {
          res.status(404).json({ error: 'Patient not found' });
          return;
        }
        if (!(await canAccessPatient(req.profile!, targetPatient, 'clinical_write'))) {
          res.status(403).json({ error: 'Access denied to upload files for this patient.' });
          return;
        }
      }

      if (visitId) {
        const [v] = await db.select({ patientId: visits.patientId }).from(visits).where(eq(visits.id, visitId)).limit(1);
        if (!v || (patientId && v.patientId !== patientId)) {
          res.status(403).json({ error: 'Access denied to referenced visit.' });
          return;
        }
        if (!patientId) patientId = v.patientId;
      }
      if (labResultId) {
        const [lr] = await db.select({ patientId: labResults.patientId }).from(labResults).where(eq(labResults.id, labResultId)).limit(1);
        if (!lr || (patientId && lr.patientId !== patientId)) {
          res.status(403).json({ error: 'Access denied to referenced lab result.' });
          return;
        }
        if (!patientId) patientId = lr.patientId;
      }

      const category = ['lab_report', 'prescription_scan', 'message_attachment', 'medical_document'].includes(
        String(req.body.category ?? '')
      )
        ? String(req.body.category)
        : 'medical_document';

      const stored = await storePrivateAttachment(
        req.file.buffer,
        req.file.mimetype,
        req.file.originalname,
        patientId
      );

      const [record] = await db
        .insert(attachments)
        .values({
          patientId,
          visitId,
          labResultId,
          uploadedByProfileId: req.profile!.id,
          originalName: path.basename(req.file.originalname).slice(0, 200),
          storedFilename: stored.storedFilename,
          storageProvider: stored.storageProvider,
          storageBucket: stored.storageBucket,
          objectKey: stored.objectKey,
          sha256: stored.sha256,
          mimeType: req.file.mimetype,
          sizeBytes: req.file.size,
          category,
        })
        .returning();

      await logAudit(req.profile, 'UPLOAD_ATTACHMENT', 'attachment', record.id, {
        patientId,
        category,
        mimeType: record.mimeType,
        sizeBytes: record.sizeBytes,
        storageProvider: record.storageProvider,
        sha256: record.sha256,
      });

      res.status(201).json({
        attachment: {
          id: record.id,
          originalName: record.originalName,
          mimeType: record.mimeType,
          sizeBytes: record.sizeBytes,
          category: record.category,
          storageProvider: record.storageProvider,
          createdAt: record.createdAt,
        },
      });
    } catch (error) {
      handleServerError(res, error, 'Unable to store uploaded file');
    }
  }
);

app.get(
  '/api/attachments/:id/download',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'patient'),
  async (req: AuthRequest, res: Response) => {
    try {
      const id = req.params.id;
      if (!isUuid(id)) {
        res.status(400).json({ error: 'Invalid attachment ID' });
        return;
      }

      const [att] = await db.select().from(attachments).where(eq(attachments.id, id)).limit(1);
      if (!att) {
        res.status(404).json({ error: 'Attachment not found' });
        return;
      }

      if (att.patientId) {
        const pat = await getPatientByIdForAccess(att.patientId);
        if (!pat || !(await canAccessPatient(req.profile!, pat, 'clinical_read'))) {
          res.status(403).json({ error: 'Access denied to this medical file' });
          return;
        }
      } else if (req.profile!.roleCode === 'patient' && att.uploadedByProfileId !== req.profile!.id) {
        res.status(403).json({ error: 'Access denied to this medical file' });
        return;
      }

      const opened = await openAttachmentReadStream({
        storageProvider: att.storageProvider,
        storageBucket: att.storageBucket,
        objectKey: att.objectKey,
        storedFilename: att.storedFilename,
      });
      if (!opened) {
        res.status(404).json({ error: 'Stored file not available' });
        return;
      }

      res.setHeader('X-Content-Type-Options', 'nosniff');
      res.setHeader('Cache-Control', 'private, no-store');
      res.setHeader('Content-Type', att.mimeType);
      res.setHeader('Content-Disposition', `attachment; filename="${encodeURIComponent(att.originalName)}"`);
      if (opened.size) res.setHeader('Content-Length', String(opened.size));

      await logAudit(req.profile, 'DOWNLOAD_ATTACHMENT', 'attachment', att.id, {
        patientId: att.patientId,
        storageProvider: att.storageProvider,
      });

      opened.stream.on('error', (err) => {
        console.error('Attachment stream error:', err);
        if (!res.headersSent) res.status(500).json({ error: 'Failed to stream file' });
      });
      opened.stream.pipe(res);
    } catch (error) {
      handleServerError(res, error, 'Unable to download attachment');
    }
  }
);

app.get(
  '/api/attachments/:id/signed-url',
  requireAuth,
  requireRoles('super_admin', 'doctor', 'patient'),
  async (req: AuthRequest, res: Response) => {
    try {
      const id = req.params.id;
      if (!isUuid(id)) {
        res.status(400).json({ error: 'Invalid attachment ID' });
        return;
      }
      const [att] = await db.select().from(attachments).where(eq(attachments.id, id)).limit(1);
      if (!att) {
        res.status(404).json({ error: 'Attachment not found' });
        return;
      }
      if (att.patientId) {
        const pat = await getPatientByIdForAccess(att.patientId);
        if (!pat || !(await canAccessPatient(req.profile!, pat, 'clinical_read'))) {
          res.status(403).json({ error: 'Access denied to this medical file' });
          return;
        }
      } else if (req.profile!.roleCode === 'patient' && att.uploadedByProfileId !== req.profile!.id) {
        res.status(403).json({ error: 'Access denied to this medical file' });
        return;
      }

      const signedUrl = await getAttachmentSignedUrl({
        storageProvider: att.storageProvider,
        storageBucket: att.storageBucket,
        objectKey: att.objectKey,
        originalName: att.originalName,
      });
      if (!signedUrl) {
        res.json({
          signedUrl: null,
          fallbackDownloadPath: `/api/attachments/${att.id}/download`,
          storageProvider: att.storageProvider,
        });
        return;
      }

      const ttlSeconds = Math.min(900, Math.max(60, Number(process.env['GCS_SIGNED_URL_TTL_SECONDS'] ?? 300) || 300));
      res.setHeader('Cache-Control', 'private, no-store');
      res.json({ signedUrl, expiresInSeconds: ttlSeconds, storageProvider: 'gcs' });
    } catch (error) {
      handleServerError(res, error, 'Unable to generate signed download URL');
    }
  }
);

// ==================================================
// PATIENT PORTAL SCOPED ROUTES
// ==================================================

app.get('/api/portal/overview', requireAuth, async (req: AuthRequest, res: Response) => {
  try {
    await ensureClinicSeeded();
    const profile = req.profile!;
    const [pat] = await db.select().from(patients).where(eq(patients.profileId, profile.id)).limit(1);
    if (!pat) {
      res.json({ patient: null, appointments: [], visits: [], prescriptions: [], labResults: [], attachments: [], followUps: [] });
      return;
    }

    const myAppts = await db.select().from(appointments).where(eq(appointments.patientId, pat.id)).orderBy(desc(appointments.appointmentDate));
    const myVisits = await db
      .select({
        id: visits.id,
        visitCode: visits.visitCode,
        visitDate: visits.visitDate,
        chiefComplaint: visits.chiefComplaint,
        treatmentPlan: visits.treatmentPlan,
        followUpDate: visits.followUpDate,
      })
      .from(visits)
      .where(eq(visits.patientId, pat.id))
      .orderBy(desc(visits.visitDate));
    const myRx = await db.select().from(prescriptions).where(eq(prescriptions.patientId, pat.id)).orderBy(desc(prescriptions.prescribedAt));
    const rxIds = myRx.map((r) => r.id);
    const rxItems = rxIds.length > 0 ? await db.select().from(prescriptionItems).where(inArray(prescriptionItems.prescriptionId, rxIds)) : [];
    const myLabs = await db.select().from(labResults).where(eq(labResults.patientId, pat.id)).orderBy(desc(labResults.resultDate));
    const myFollowUps = await db.select().from(followUps).where(eq(followUps.patientId, pat.id)).orderBy(desc(followUps.dueDate));
    const myAttachments = await db
      .select({
        id: attachments.id,
        originalName: attachments.originalName,
        mimeType: attachments.mimeType,
        sizeBytes: attachments.sizeBytes,
        category: attachments.category,
        createdAt: attachments.createdAt,
      })
      .from(attachments)
      .where(eq(attachments.patientId, pat.id))
      .orderBy(desc(attachments.createdAt));

    res.json({
      patient: pat,
      appointments: myAppts,
      visits: myVisits,
      prescriptions: myRx.map((r) => ({ ...r, items: rxItems.filter((i) => i.prescriptionId === r.id) })),
      labResults: myLabs,
      followUps: myFollowUps,
      attachments: myAttachments,
    });
  } catch (error) {
    handleServerError(res, error, 'Unable to load patient portal');
  }
});

app.post('/api/portal/appointments', requireAuth, authBookingRateLimit, async (req: AuthRequest, res: Response) => {
  try {
    const [pat] = await db.select().from(patients).where(eq(patients.profileId, req.profile!.id)).limit(1);
    if (!pat) {
      res.status(400).json({ error: 'Please complete your patient profile first.' });
      return;
    }
    const schema = z.object({
      appointmentDate: z.string().regex(/^\d{4}-\d{2}-\d{2}$/),
      startTime: z.string().regex(/^\d{2}:\d{2}$/),
      visitType: z.enum(['consultation', 'follow_up', 'chronic_care']).default('consultation'),
      reason: z.string().max(500).optional(),
    });
    const parsed = schema.safeParse(req.body);
    if (!parsed.success) {
      res.status(400).json({ error: 'Invalid booking input' });
      return;
    }

    const doctorId = await getPrimaryDoctorId();
    const branchId = await getPrimaryBranchId();
    const [doc] = await db.select().from(doctors).where(eq(doctors.id, doctorId)).limit(1);
    const duration = doc?.consultationDurationMinutes ?? 30;
    const endTime = addMinutesToTime(parsed.data.startTime, duration);

    const conflict = await db
      .select({ id: appointments.id })
      .from(appointments)
      .where(
        and(
          eq(appointments.doctorId, doctorId),
          eq(appointments.appointmentDate, parsed.data.appointmentDate),
          eq(appointments.startTime, parsed.data.startTime),
          eq(appointments.isWaitingList, false),
          ne(appointments.status, 'cancelled')
        )
      )
      .limit(1);

    if (conflict.length > 0) {
      res.status(409).json({ error: 'That time slot is no longer available.' });
      return;
    }

    const [created] = await db
      .insert(appointments)
      .values({
        bookingCode: makeCode('BK'),
        patientId: pat.id,
        doctorId,
        branchId,
        patientNameSnapshot: pat.fullName,
        patientPhoneSnapshot: pat.phone,
        patientEmailSnapshot: pat.email,
        appointmentDate: parsed.data.appointmentDate,
        startTime: parsed.data.startTime,
        endTime,
        durationMinutes: duration,
        visitType: parsed.data.visitType,
        status: 'pending',
        reason: parsed.data.reason ?? null,
        createdByProfileId: req.profile!.id,
      })
      .returning();

    res.status(201).json({ appointment: created });
  } catch (error) {
    if (isUniqueConstraintError(error)) {
      res.status(409).json({ error: 'That time slot is no longer available.' });
      return;
    }
    handleServerError(res, error, 'Unable to book appointment');
  }
});

app.patch('/api/portal/appointments/:id/cancel', requireAuth, async (req: AuthRequest, res: Response) => {
  try {
    const id = req.params.id;
    if (!isUuid(id)) {
      res.status(400).json({ error: 'Invalid appointment ID' });
      return;
    }
    const [pat] = await db.select().from(patients).where(eq(patients.profileId, req.profile!.id)).limit(1);
    if (!pat) {
      res.status(403).json({ error: 'Access denied' });
      return;
    }
    const [updated] = await db
      .update(appointments)
      .set({ status: 'cancelled', updatedAt: new Date() })
      .where(and(eq(appointments.id, id), eq(appointments.patientId, pat.id)))
      .returning();
    if (!updated) {
      res.status(404).json({ error: 'Appointment not found' });
      return;
    }
    res.json({ appointment: updated });
  } catch (error) {
    handleServerError(res, error, 'Unable to cancel appointment');
  }
});

// Notifications
app.get('/api/notifications', requireAuth, async (req: AuthRequest, res: Response) => {
  try {
    const rows = await db
      .select()
      .from(notifications)
      .where(eq(notifications.profileId, req.profile!.id))
      .orderBy(desc(notifications.createdAt))
      .limit(30);
    res.json({ notifications: rows });
  } catch (error) {
    handleServerError(res, error, 'Unable to load notifications');
  }
});

app.patch('/api/notifications/:id/read', requireAuth, async (req: AuthRequest, res: Response) => {
  try {
    const id = req.params.id;
    if (!isUuid(id)) {
      res.status(400).json({ error: 'Invalid notification ID' });
      return;
    }
    await db
      .update(notifications)
      .set({ isRead: true })
      .where(and(eq(notifications.id, id), eq(notifications.profileId, req.profile!.id)));
    res.json({ ok: true });
  } catch (error) {
    handleServerError(res, error, 'Unable to update notification');
  }
});

// ==================================================
// SUPER ADMIN ROUTES
// ==================================================

app.get(
  '/api/admin/overview',
  requireAuth,
  requireRoles('super_admin'),
  async (_req: AuthRequest, res: Response) => {
    try {
      await ensureClinicSeeded();
      const [allUsers, allRoles, allDoctors, allBranches, allLogs, settingsRows, allInquiries] = await Promise.all([
        db.select().from(profiles).orderBy(desc(profiles.createdAt)),
        db.select().from(roles),
        db.select().from(doctors),
        db.select().from(branches),
        db.select().from(auditLogs).orderBy(desc(auditLogs.createdAt)).limit(80),
        db.select().from(clinicSettings).where(eq(clinicSettings.key, 'general')).limit(1),
        db.select().from(contactInquiries).orderBy(desc(contactInquiries.createdAt)).limit(50),
      ]);

      res.json({
        users: allUsers,
        roles: allRoles,
        doctors: allDoctors,
        branches: allBranches,
        auditLogs: allLogs,
        settings: settingsRows[0]?.valueJson ?? {},
        inquiries: allInquiries,
      });
    } catch (error) {
      handleServerError(res, error, 'Unable to load admin overview');
    }
  }
);

app.patch(
  '/api/admin/users/:profileId/role',
  requireAuth,
  requireRoles('super_admin'),
  async (req: AuthRequest, res: Response) => {
    try {
      const profileId = req.params.profileId;
      if (!isUuid(profileId)) {
        res.status(400).json({ error: 'Invalid user ID' });
        return;
      }
      const schema = z.object({ roleCode: z.enum(['super_admin', 'doctor', 'receptionist', 'patient']) });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid role' });
        return;
      }
      const roleMap = await ensureBaseRoles();
      const [updated] = await db
        .update(profiles)
        .set({ roleCode: parsed.data.roleCode, roleId: roleMap[parsed.data.roleCode as ClinicRole], updatedAt: new Date() })
        .where(eq(profiles.id, profileId))
        .returning();
      if (!updated) {
        res.status(404).json({ error: 'User not found' });
        return;
      }
      await logAudit(req.profile, 'UPDATE_USER_ROLE', 'profile', profileId, { newRole: parsed.data.roleCode });
      res.json({ user: updated });
    } catch (error) {
      handleServerError(res, error, 'Unable to update user role');
    }
  }
);

app.patch(
  '/api/admin/doctors/:id',
  requireAuth,
  requireRoles('super_admin'),
  async (req: AuthRequest, res: Response) => {
    try {
      const id = req.params.id;
      if (!isUuid(id)) {
        res.status(400).json({ error: 'Invalid doctor ID' });
        return;
      }
      const schema = z.object({
        fullNameEn: z.string().trim().min(2).max(120).optional(),
        fullNameAr: z.string().trim().min(2).max(120).optional(),
        specialtyEn: z.string().trim().min(2).max(120).optional(),
        specialtyAr: z.string().trim().min(2).max(120).optional(),
        bioEn: z.string().max(2000).optional(),
        bioAr: z.string().max(2000).optional(),
        experiencePlaceholder: z.string().max(2000).optional(),
        qualificationsPlaceholder: z.array(z.string().max(300)).optional(),
        achievementsPlaceholder: z.array(z.string().max(300)).optional(),
        consultationDurationMinutes: z.number().int().min(10).max(120).optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid doctor details' });
        return;
      }
      const [updated] = await db
        .update(doctors)
        .set({ ...parsed.data, updatedAt: new Date() })
        .where(eq(doctors.id, id))
        .returning();
      await logAudit(req.profile, 'UPDATE_DOCTOR_PROFILE', 'doctor', id);
      res.json({ doctor: updated });
    } catch (error) {
      handleServerError(res, error, 'Unable to update doctor profile');
    }
  }
);

app.patch(
  '/api/admin/branches/:id',
  requireAuth,
  requireRoles('super_admin'),
  async (req: AuthRequest, res: Response) => {
    try {
      const id = req.params.id;
      if (!isUuid(id)) {
        res.status(400).json({ error: 'Invalid branch ID' });
        return;
      }
      const schema = z.object({
        nameEn: z.string().trim().min(2).max(160).optional(),
        nameAr: z.string().trim().min(2).max(160).optional(),
        addressEn: z.string().trim().min(2).max(300).optional(),
        addressAr: z.string().trim().min(2).max(300).optional(),
        phone: z.string().trim().min(5).max(40).optional(),
        whatsapp: z.string().max(40).optional(),
      });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid branch details' });
        return;
      }
      const [updated] = await db.update(branches).set(parsed.data).where(eq(branches.id, id)).returning();
      await logAudit(req.profile, 'UPDATE_BRANCH', 'branch', id);
      res.json({ branch: updated });
    } catch (error) {
      handleServerError(res, error, 'Unable to update branch');
    }
  }
);

app.put(
  '/api/admin/settings',
  requireAuth,
  requireRoles('super_admin'),
  async (req: AuthRequest, res: Response) => {
    try {
      const valueJson = req.body?.valueJson;
      if (!valueJson || typeof valueJson !== 'object') {
        res.status(400).json({ error: 'Invalid settings object' });
        return;
      }
      const [saved] = await db
        .insert(clinicSettings)
        .values({
          key: 'general',
          valueJson,
          updatedByProfileId: req.profile!.id,
          updatedAt: new Date(),
        })
        .onConflictDoUpdate({
          target: clinicSettings.key,
          set: { valueJson, updatedByProfileId: req.profile!.id, updatedAt: new Date() },
        })
        .returning();
      await logAudit(req.profile, 'UPDATE_CLINIC_SETTINGS', 'clinic_settings', saved.id);
      res.json({ settings: saved.valueJson });
    } catch (error) {
      handleServerError(res, error, 'Unable to save clinic settings');
    }
  }
);

app.patch(
  '/api/admin/inquiries/:id',
  requireAuth,
  requireRoles('super_admin'),
  async (req: AuthRequest, res: Response) => {
    try {
      const id = req.params.id;
      if (!isUuid(id)) {
        res.status(400).json({ error: 'Invalid inquiry ID' });
        return;
      }
      const schema = z.object({ status: z.enum(['new', 'reviewed', 'resolved']) });
      const parsed = schema.safeParse(req.body);
      if (!parsed.success) {
        res.status(400).json({ error: 'Invalid status' });
        return;
      }
      const [updated] = await db
        .update(contactInquiries)
        .set({ status: parsed.data.status })
        .where(eq(contactInquiries.id, id))
        .returning();
      res.json({ inquiry: updated });
    } catch (error) {
      handleServerError(res, error, 'Unable to update inquiry');
    }
  }
);

// Catch-all for unknown /api routes
app.all('/api/*', (_req: Request, res: Response) => {
  res.status(404).json({ error: 'API endpoint not found' });
});

async function startServer() {
  if (process.env['NODE_ENV'] !== 'production') {
    const vite = await createViteServer({
      server: { middlewareMode: true },
      appType: 'spa',
    });
    app.use(vite.middlewares);
  } else {
    const distDir = path.resolve(process.cwd(), 'dist');
    app.use(express.static(distDir));
    app.get('*', (_req, res) => {
      res.sendFile(path.resolve(distDir, 'index.html'));
    });
  }

  app.listen(PORT, '0.0.0.0', () => {
    console.log(`Dr. Osama El-Gebaly Clinic server running on http://0.0.0.0:${PORT}`);
  });
}

startServer().catch((err) => {
  console.error('Failed to start server:', err);
  process.exit(1);
});
