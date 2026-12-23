import type { Request, Response, NextFunction } from 'express';
import type { DecodedIdToken } from 'firebase-admin/auth';
import { eq } from 'drizzle-orm';
import { adminAuth } from '../lib/firebase-admin.ts';
import { db } from '../db/index.ts';
import { profiles, roles } from '../db/schema.ts';

export type ClinicRole = 'super_admin' | 'doctor' | 'receptionist' | 'patient';

export interface ProfileRecord {
  id: string;
  uid: string;
  email: string;
  fullName: string;
  phone: string | null;
  roleId: string;
  roleCode: ClinicRole;
  avatarUrl: string | null;
  preferredLanguage: string;
  isActive: boolean;
}

export interface AuthRequest extends Request {
  firebaseUser?: DecodedIdToken;
  profile?: ProfileRecord;
}

const INITIAL_ADMIN_EMAILS = new Set(['elgebalya6@gmail.com']);

export async function ensureBaseRoles(): Promise<Record<ClinicRole, string>> {
  const roleDefs: Array<{ code: ClinicRole; nameEn: string; nameAr: string; description: string }> = [
    {
      code: 'super_admin',
      nameEn: 'Super Administrator',
      nameAr: 'مدير النظام',
      description: 'Full access to clinic settings, users, doctors, branches, permissions, and audit logs.',
    },
    {
      code: 'doctor',
      nameEn: 'Doctor',
      nameAr: 'طبيب',
      description: 'Access to assigned patients, full EMR, clinical visits, diagnoses, prescriptions, labs, and messaging.',
    },
    {
      code: 'receptionist',
      nameEn: 'Receptionist',
      nameAr: 'موظف استقبال',
      description: 'Patient registration, search, appointment scheduling, waiting list, and basic contact management.',
    },
    {
      code: 'patient',
      nameEn: 'Patient',
      nameAr: 'مريض',
      description: 'Personal portal access for appointments, authorized records, prescriptions, labs, and private messaging.',
    },
  ];

  for (const r of roleDefs) {
    await db
      .insert(roles)
      .values(r)
      .onConflictDoNothing({ target: roles.code });
  }

  const allRoles = await db.select().from(roles);
  const map = {} as Record<ClinicRole, string>;
  for (const row of allRoles) {
    map[row.code as ClinicRole] = row.id;
  }
  return map;
}

export async function upsertProfileForFirebaseUser(user: DecodedIdToken): Promise<ProfileRecord> {
  const roleMap = await ensureBaseRoles();
  const email = (user.email ?? '').toLowerCase().trim();
  const displayName = user.name ?? (email ? email.split('@')[0] : 'Clinic User');

  const existing = await db.select().from(profiles).where(eq(profiles.uid, user.uid)).limit(1);
  if (existing[0]) {
    const row = existing[0];
    // Preserve assigned role; only update basic display/email fields if needed
    const updated = await db
      .update(profiles)
      .set({
        email: email || row.email,
        avatarUrl: user.picture ?? row.avatarUrl,
        updatedAt: new Date(),
      })
      .where(eq(profiles.id, row.id))
      .returning();
    const p = updated[0] ?? row;
    return {
      ...p,
      roleCode: p.roleCode as ClinicRole,
    };
  }

  // First-time sign-in: initial clinic owner gets super_admin; others get patient role
  const assignedRole: ClinicRole = INITIAL_ADMIN_EMAILS.has(email) ? 'super_admin' : 'patient';

  const inserted = await db
    .insert(profiles)
    .values({
      uid: user.uid,
      email: email || `${user.uid}@unknown.local`,
      fullName: displayName,
      avatarUrl: user.picture ?? null,
      roleId: roleMap[assignedRole],
      roleCode: assignedRole,
      preferredLanguage: 'ar',
      isActive: true,
    })
    .onConflictDoUpdate({
      target: profiles.uid,
      set: {
        email: email || `${user.uid}@unknown.local`,
        updatedAt: new Date(),
      },
    })
    .returning();

  const p = inserted[0];
  return {
    ...p,
    roleCode: p.roleCode as ClinicRole,
  };
}

export const requireAuth = async (
  req: AuthRequest,
  res: Response,
  next: NextFunction
): Promise<void> => {
  const authHeader = req.headers.authorization;
  if (!authHeader || !authHeader.startsWith('Bearer ')) {
    res.status(401).json({ error: 'Authentication required' });
    return;
  }

  const token = authHeader.slice('Bearer '.length).trim();
  if (!token) {
    res.status(401).json({ error: 'Authentication required' });
    return;
  }

  try {
    const decoded = await adminAuth.verifyIdToken(token);
    req.firebaseUser = decoded;
    req.profile = await upsertProfileForFirebaseUser(decoded);
    if (!req.profile.isActive) {
      res.status(403).json({ error: 'Account is deactivated' });
      return;
    }
    next();
  } catch (error) {
    console.error('Auth verification failed:', error);
    res.status(401).json({ error: 'Invalid or expired session token' });
  }
};

export const requireRoles = (...allowed: ClinicRole[]) => {
  return (req: AuthRequest, res: Response, next: NextFunction): void => {
    if (!req.profile) {
      res.status(401).json({ error: 'Authentication required' });
      return;
    }
    if (!allowed.includes(req.profile.roleCode)) {
      res.status(403).json({ error: 'Insufficient permissions for this clinical resource' });
      return;
    }
    next();
  };
};
