import 'dotenv/config';
import { after, before, describe, it } from 'node:test';
import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { eq, inArray, sql } from 'drizzle-orm';
import type { Request, Response } from 'express';
import { db, pool } from '../src/db/index.ts';
import {
  appointments,
  branches,
  doctors,
  patientConsents,
  patients,
  profiles,
} from '../src/db/schema.ts';
import { withDbContext } from '../src/db/context.ts';
import { canAccessPatient, hasActiveConsent } from '../src/lib/access-control.ts';
import {
  MAX_UPLOAD_BYTES,
  PRIVATE_UPLOAD_DIR,
  computeSha256,
  hasValidMagicBytesBuffer,
  openAttachmentReadStream,
  storePrivateAttachment,
  validateUploadMetadata,
} from '../src/lib/storage.ts';
import { closeRateLimiterRedis, createDistributedRateLimiter } from '../src/lib/rate-limit.ts';
import { ensureBaseRoles, type ProfileRecord } from '../src/middleware/auth.ts';

function makePgCode(err: unknown): string | undefined {
  if (!err || typeof err !== 'object') return undefined;
  const e = err as { code?: string; cause?: { code?: string } };
  return e.code ?? e.cause?.code;
}

describe('Phase P0 Security Integration Tests', () => {
  const tag = `p0test_${Date.now()}_${crypto.randomInt(100, 999)}`;

  let branchAId = '';
  let branchBId = '';
  let doctorAId = '';
  let doctorBId = '';
  let patientAId = '';
  let patientBId = '';
  let doctorAProfile!: ProfileRecord;
  let doctorBProfile!: ProfileRecord;
  let unlinkedDoctorProfile!: ProfileRecord;
  let receptionistProfile!: ProfileRecord;
  let superAdminProfile!: ProfileRecord;
  let patientAProfile!: ProfileRecord;
  let patientBProfile!: ProfileRecord;

  const createdProfileIds: string[] = [];
  const createdBranchIds: string[] = [];
  const createdDoctorIds: string[] = [];
  const createdPatientIds: string[] = [];
  const createdAppointmentIds: string[] = [];
  const createdLocalFiles: string[] = [];

  let roleMap!: Record<ProfileRecord['roleCode'], string>;

  async function insertProfile(roleCode: ProfileRecord['roleCode'], label: string): Promise<ProfileRecord> {
    const uid = `${tag}_${label}`;
    const [row] = await db
      .insert(profiles)
      .values({
        uid,
        email: `${uid}@synthetic.test`,
        fullName: `Synthetic ${label}`,
        roleId: roleMap[roleCode],
        roleCode,
        isActive: true,
      })
      .returning();
    createdProfileIds.push(row.id);
    return {
      id: row.id,
      uid: row.uid,
      email: row.email,
      fullName: row.fullName,
      phone: row.phone,
      roleId: row.roleId,
      roleCode: row.roleCode as ProfileRecord['roleCode'],
      avatarUrl: row.avatarUrl,
      preferredLanguage: row.preferredLanguage,
      isActive: row.isActive,
    };
  }

  before(async () => {
    roleMap = await ensureBaseRoles();
    superAdminProfile = await insertProfile('super_admin', 'admin');
    doctorAProfile = await insertProfile('doctor', 'docA');
    doctorBProfile = await insertProfile('doctor', 'docB');
    unlinkedDoctorProfile = await insertProfile('doctor', 'docUnlinked');
    receptionistProfile = await insertProfile('receptionist', 'recep');
    patientAProfile = await insertProfile('patient', 'patA');
    patientBProfile = await insertProfile('patient', 'patB');

    const [brA] = await db
      .insert(branches)
      .values({
        nameEn: `${tag} Branch A`,
        nameAr: `فرع أ ${tag}`,
        addressEn: 'Test A',
        addressAr: 'تجريبي أ',
        phone: '+201000000101',
        isActive: true,
        isPrimary: false,
      })
      .returning();
    const [brB] = await db
      .insert(branches)
      .values({
        nameEn: `${tag} Branch B`,
        nameAr: `فرع ب ${tag}`,
        addressEn: 'Test B',
        addressAr: 'تجريبي ب',
        phone: '+201000000102',
        isActive: true,
        isPrimary: false,
      })
      .returning();
    branchAId = brA.id;
    branchBId = brB.id;
    createdBranchIds.push(branchAId, branchBId);

    const [dA] = await db
      .insert(doctors)
      .values({
        profileId: doctorAProfile.id,
        branchId: branchAId,
        fullNameEn: `Dr. A ${tag}`,
        fullNameAr: `د. أ ${tag}`,
        specialtyEn: 'Internal Medicine',
        specialtyAr: 'باطنة',
        isActive: true,
        isDefault: false,
      })
      .returning();
    const [dB] = await db
      .insert(doctors)
      .values({
        profileId: doctorBProfile.id,
        branchId: branchBId,
        fullNameEn: `Dr. B ${tag}`,
        fullNameAr: `د. ب ${tag}`,
        specialtyEn: 'Internal Medicine',
        specialtyAr: 'باطنة',
        isActive: true,
        isDefault: false,
      })
      .returning();
    doctorAId = dA.id;
    doctorBId = dB.id;
    createdDoctorIds.push(doctorAId, doctorBId);

    const [pA] = await db
      .insert(patients)
      .values({
        patientCode: `TEST-A-${crypto.randomInt(10000, 99999)}`,
        profileId: patientAProfile.id,
        primaryDoctorId: doctorAId,
        branchId: branchAId,
        fullName: 'Synthetic Patient A',
        phone: '+201000000001',
        isSyntheticDemo: true,
      })
      .returning();
    const [pB] = await db
      .insert(patients)
      .values({
        patientCode: `TEST-B-${crypto.randomInt(10000, 99999)}`,
        profileId: patientBProfile.id,
        primaryDoctorId: doctorBId,
        branchId: branchBId,
        fullName: 'Synthetic Patient B',
        phone: '+201000000002',
        isSyntheticDemo: true,
      })
      .returning();
    patientAId = pA.id;
    patientBId = pB.id;
    createdPatientIds.push(patientAId, patientBId);
  });

  after(async () => {
    try {
      if (createdAppointmentIds.length > 0) {
        await db.delete(appointments).where(inArray(appointments.id, createdAppointmentIds));
      }
      if (createdPatientIds.length > 0) {
        await db.delete(patientConsents).where(inArray(patientConsents.patientId, createdPatientIds));
        await db.delete(patients).where(inArray(patients.id, createdPatientIds));
      }
      if (createdDoctorIds.length > 0) {
        await db.delete(doctors).where(inArray(doctors.id, createdDoctorIds));
      }
      if (createdBranchIds.length > 0) {
        await db.delete(branches).where(inArray(branches.id, createdBranchIds));
      }
      if (createdProfileIds.length > 0) {
        await db.delete(profiles).where(inArray(profiles.id, createdProfileIds));
      }
      for (const f of createdLocalFiles) {
        const full = path.resolve(PRIVATE_UPLOAD_DIR, f);
        if (full.startsWith(PRIVATE_UPLOAD_DIR + path.sep) && fs.existsSync(full)) {
          fs.unlinkSync(full);
        }
      }
    } finally {
      await closeRateLimiterRedis();
      await pool.end();
    }
  });

  it('enforces strict patient-to-patient isolation', async () => {
    const targetB = { id: patientBId, profileId: patientBProfile.id, primaryDoctorId: doctorBId, branchId: branchBId };
    const targetA = { id: patientAId, profileId: patientAProfile.id, primaryDoctorId: doctorAId, branchId: branchAId };

    assert.equal(await canAccessPatient(patientAProfile, targetB, 'basic_demographics'), false);
    assert.equal(await canAccessPatient(patientAProfile, targetB, 'clinical_read'), false);
    assert.equal(await canAccessPatient(patientAProfile, targetB, 'clinical_write'), false);
    assert.equal(await canAccessPatient(patientAProfile, targetB, 'archive'), false);

    assert.equal(await canAccessPatient(patientAProfile, targetA, 'clinical_read'), true);
    assert.equal(await canAccessPatient(patientAProfile, targetA, 'clinical_write'), false);
    assert.equal(await canAccessPatient(patientAProfile, targetA, 'archive'), false);
  });

  it('restricts receptionist to basic demographics and blocks clinical & archive access', async () => {
    const targetA = { id: patientAId, profileId: patientAProfile.id, primaryDoctorId: doctorAId, branchId: branchAId };

    assert.equal(await canAccessPatient(receptionistProfile, targetA, 'basic_demographics'), true);
    assert.equal(await canAccessPatient(receptionistProfile, targetA, 'clinical_read'), false);
    assert.equal(await canAccessPatient(receptionistProfile, targetA, 'clinical_write'), false);
    assert.equal(await canAccessPatient(receptionistProfile, targetA, 'archive'), false);
  });

  it('restricts doctors to assigned patients & authorized branches while granting super_admin full access', async () => {
    const targetA = { id: patientAId, profileId: patientAProfile.id, primaryDoctorId: doctorAId, branchId: branchAId };
    const targetB = { id: patientBId, profileId: patientBProfile.id, primaryDoctorId: doctorBId, branchId: branchBId };

    assert.equal(await canAccessPatient(doctorAProfile, targetA, 'clinical_read'), true);
    assert.equal(await canAccessPatient(doctorAProfile, targetA, 'clinical_write'), true);
    assert.equal(await canAccessPatient(doctorAProfile, targetB, 'clinical_read'), false);
    assert.equal(await canAccessPatient(doctorAProfile, targetB, 'clinical_write'), false);
    assert.equal(await canAccessPatient(unlinkedDoctorProfile, targetA, 'clinical_read'), false);

    assert.equal(await canAccessPatient(superAdminProfile, targetA, 'clinical_write'), true);
    assert.equal(await canAccessPatient(superAdminProfile, targetB, 'archive'), true);
  });

  it('prevents concurrent/duplicate appointment double-booking via PostgreSQL unique index', async () => {
    const testDate = '2099-06-15';
    const [first] = await db
      .insert(appointments)
      .values({
        bookingCode: `TST-1-${crypto.randomInt(1000, 9999)}`,
        patientId: patientAId,
        doctorId: doctorAId,
        branchId: branchAId,
        patientNameSnapshot: 'Synthetic A',
        patientPhoneSnapshot: '+201000000001',
        appointmentDate: testDate,
        startTime: '17:00',
        endTime: '17:30',
        status: 'confirmed',
        isWaitingList: false,
      })
      .returning();
    createdAppointmentIds.push(first.id);

    let duplicateErr: unknown = null;
    try {
      const [dup] = await db
        .insert(appointments)
        .values({
          bookingCode: `TST-2-${crypto.randomInt(1000, 9999)}`,
          patientId: patientBId,
          doctorId: doctorAId,
          branchId: branchAId,
          patientNameSnapshot: 'Synthetic B',
          patientPhoneSnapshot: '+201000000002',
          appointmentDate: testDate,
          startTime: '17:00',
          endTime: '17:30',
          status: 'pending',
          isWaitingList: false,
        })
        .returning();
      createdAppointmentIds.push(dup.id);
    } catch (err) {
      duplicateErr = err;
    }
    assert.equal(makePgCode(duplicateErr), '23505', 'Expected PostgreSQL unique violation 23505');

    // Waiting-list entry for the same slot must still succeed
    const [waitlisted] = await db
      .insert(appointments)
      .values({
        bookingCode: `TST-W-${crypto.randomInt(1000, 9999)}`,
        patientId: patientBId,
        doctorId: doctorAId,
        branchId: branchAId,
        patientNameSnapshot: 'Synthetic B Waitlist',
        patientPhoneSnapshot: '+201000000002',
        appointmentDate: testDate,
        startTime: '17:00',
        endTime: '17:30',
        status: 'pending',
        isWaitingList: true,
      })
      .returning();
    createdAppointmentIds.push(waitlisted.id);
    assert.equal(waitlisted.isWaitingList, true);
  });

  it('tracks granular patient consents and never auto-assumes optional consents', async () => {
    assert.equal(await hasActiveConsent(patientAId, 'electronic_communication'), false);
    assert.equal(await hasActiveConsent(patientAId, 'medical_document_uploads'), false);

    const t1 = new Date('2026-01-01T10:00:00.000Z');
    await db.insert(patientConsents).values({
      patientId: patientAId,
      consentType: 'electronic_communication',
      consentVersion: '1.0',
      accepted: true,
      acceptedAt: t1,
      revokedAt: null,
      source: 'patient_portal',
      createdAt: t1,
    });
    assert.equal(await hasActiveConsent(patientAId, 'electronic_communication'), true);
    assert.equal(await hasActiveConsent(patientAId, 'medical_document_uploads'), false);

    const t2 = new Date('2026-01-02T10:00:00.000Z');
    await db.insert(patientConsents).values({
      patientId: patientAId,
      consentType: 'electronic_communication',
      consentVersion: '1.0',
      accepted: false,
      acceptedAt: null,
      revokedAt: t2,
      source: 'patient_portal',
      createdAt: t2,
    });
    assert.equal(await hasActiveConsent(patientAId, 'electronic_communication'), false);

    const [rows] = await db
      .select({ cnt: sql<number>`count(*)::int` })
      .from(patientConsents)
      .where(eq(patientConsents.patientId, patientAId));
    assert.equal(rows.cnt, 2);
  });

  it('validates upload metadata, magic bytes, SHA-256 integrity, and private stream round-trip', async () => {
    assert.ok(validateUploadMetadata('report.html', 'text/html', 100));
    assert.ok(validateUploadMetadata('virus.exe', 'application/pdf', 100));
    assert.ok(validateUploadMetadata('image.svg', 'image/png', 100));
    assert.ok(validateUploadMetadata('huge.pdf', 'application/pdf', MAX_UPLOAD_BYTES + 1));
    assert.ok(validateUploadMetadata('empty.pdf', 'application/pdf', 0));
    assert.equal(validateUploadMetadata('cbc.pdf', 'application/pdf', 1024), null);

    const validPdf = Buffer.from('%PDF-1.7\n%Synthetic lab report\n');
    const spoofedPdf = Buffer.from('<html><script>alert(1)</script></html>');
    assert.equal(hasValidMagicBytesBuffer(validPdf, 'application/pdf'), true);
    assert.equal(hasValidMagicBytesBuffer(spoofedPdf, 'application/pdf'), false);

    const expectedSha = computeSha256(validPdf);
    const stored = await storePrivateAttachment(validPdf, 'application/pdf', 'cbc.pdf', patientAId);
    if (stored.storageProvider === 'local_private') {
      createdLocalFiles.push(stored.storedFilename);
    }
    assert.equal(stored.sha256, expectedSha);

    const opened = await openAttachmentReadStream(stored);
    assert.ok(opened, 'Stored attachment should be readable via private stream');
    const chunks: Buffer[] = [];
    for await (const chunk of opened.stream) {
      chunks.push(Buffer.isBuffer(chunk) ? chunk : Buffer.from(chunk));
    }
    assert.equal(computeSha256(Buffer.concat(chunks)), expectedSha);
  });

  it('enforces distributed rate limiter thresholds and returns HTTP 429', async () => {
    const limiter = createDistributedRateLimiter({
      namespace: `test_${tag}`,
      maxRequests: 2,
      windowMs: 10_000,
    });

    async function invoke(ip: string): Promise<{ status: number; passed: boolean; retryAfter?: string }> {
      let status = 200;
      let passed = false;
      let retryAfter: string | undefined;
      const req = { ip, socket: { remoteAddress: ip } } as unknown as Request;
      const res = {
        setHeader(k: string, v: string) {
          if (k === 'Retry-After') retryAfter = v;
        },
        status(code: number) {
          status = code;
          return this;
        },
        json() {
          return this;
        },
      } as unknown as Response;
      await limiter(req, res, () => {
        passed = true;
      });
      return { status, passed, retryAfter };
    }

    assert.equal((await invoke('203.0.113.10')).passed, true);
    assert.equal((await invoke('203.0.113.10')).passed, true);
    const blocked = await invoke('203.0.113.10');
    assert.equal(blocked.passed, false);
    assert.equal(blocked.status, 429);
    assert.ok(blocked.retryAfter);

    // Distinct IP remains unaffected
    assert.equal((await invoke('203.0.113.11')).passed, true);
  });

  it('sets transaction-local PostgreSQL identity context safely via withDbContext', async () => {
    const inside = await withDbContext(
      {
        profileId: doctorAProfile.id,
        roleCode: 'doctor',
        doctorId: doctorAId,
        branchId: branchAId,
      },
      async (tx) => {
        const res = await tx.execute(sql`
          SELECT
            current_setting('app.current_profile_id', true) AS pid,
            current_setting('app.current_role', true) AS role,
            current_setting('app.current_doctor_id', true) AS did,
            current_setting('app.current_branch_id', true) AS bid
        `);
        return res.rows[0] as Record<string, string>;
      }
    );

    assert.equal(inside.pid, doctorAProfile.id);
    assert.equal(inside.role, 'doctor');
    assert.equal(inside.did, doctorAId);
    assert.equal(inside.bid, branchAId);

    const outside = await db.execute(sql`SELECT current_setting('app.current_profile_id', true) AS pid`);
    const val = (outside.rows[0] as { pid: string | null }).pid;
    assert.ok(!val, 'Transaction-local context must not leak across connections');
  });

  it('has symmetric, reversible RLS SQL migrations without brittle current_query() regex checks', () => {
    const upPath = path.resolve(process.cwd(), 'drizzle/migrations/0002_rls_defense_in_depth.sql');
    const downPath = path.resolve(process.cwd(), 'drizzle/migrations/0002_rls_defense_in_depth.down.sql');
    assert.equal(fs.existsSync(upPath), true);
    assert.equal(fs.existsSync(downPath), true);

    const upSql = fs.readFileSync(upPath, 'utf8');
    const downSql = fs.readFileSync(downPath, 'utf8');

    assert.equal(/current_query\s*\(/i.test(upSql), false, 'RLS policies must not rely on current_query() regex');

    const enabledTables = [...upSql.matchAll(/ALTER TABLE\s+(\w+)\s+ENABLE ROW LEVEL SECURITY/gi)].map((m) => m[1]);
    const disabledTables = new Set(
      [...downSql.matchAll(/ALTER TABLE\s+(\w+)\s+DISABLE ROW LEVEL SECURITY/gi)].map((m) => m[1])
    );

    assert.ok(enabledTables.length >= 10, 'Expected RLS policies on core clinical/patient tables');
    for (const table of enabledTables) {
      assert.equal(disabledTables.has(table), true, `Missing DISABLE ROW LEVEL SECURITY for ${table} in down migration`);
    }
  });
});
