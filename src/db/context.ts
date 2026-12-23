import { sql } from 'drizzle-orm';
import { db } from './index.ts';

export interface DbRequestContext {
  profileId?: string | null;
  roleCode?: 'super_admin' | 'doctor' | 'receptionist' | 'patient' | 'public';
  patientId?: string | null;
  doctorId?: string | null;
  branchId?: string | null;
}

/**
 * Runs a callback inside a PostgreSQL transaction with transaction-local
 * identity settings (`app.current_*`) consumed by the defense-in-depth RLS
 * policies in `drizzle/migrations/0002_rls_defense_in_depth.sql`.
 *
 * Uses `set_config(..., true)` so context is scoped strictly to the current
 * transaction and cannot leak across pooled connections.
 */
export async function withDbContext<T>(
  ctx: DbRequestContext,
  fn: (tx: Parameters<Parameters<typeof db.transaction>[0]>[0]) => Promise<T>
): Promise<T> {
  return db.transaction(async (tx) => {
    await tx.execute(sql`SELECT set_config('app.current_profile_id', ${ctx.profileId ?? ''}, true)`);
    await tx.execute(sql`SELECT set_config('app.current_role', ${ctx.roleCode ?? 'public'}, true)`);
    await tx.execute(sql`SELECT set_config('app.current_patient_id', ${ctx.patientId ?? ''}, true)`);
    await tx.execute(sql`SELECT set_config('app.current_doctor_id', ${ctx.doctorId ?? ''}, true)`);
    await tx.execute(sql`SELECT set_config('app.current_branch_id', ${ctx.branchId ?? ''}, true)`);
    return fn(tx);
  });
}
