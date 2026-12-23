-- =====================================================================
-- Migration 0002: PostgreSQL Row Level Security (Defense-in-Depth)
-- Target: Cloud SQL PostgreSQL (non-owner application role `clinic_app`)
--
-- IMPORTANT:
-- Do NOT enable RLS blindly on the table-owner role or before testing
-- `withDbContext(...)` in `src/db/context.ts` on every Express route.
-- Verify with a dedicated non-superuser, non-bypassrls `clinic_app` role
-- in staging before enabling in production.
--
-- Privileged backend-only tables (intentionally NOT exposed to patients):
--   - roles              (read-only lookup via backend)
--   - audit_logs         (append-only by backend, SELECT by super_admin)
--   - clinic_settings    (public read of non-PII JSON via backend, write by super_admin)
--   - contact_inquiries  (INSERT by public backend route, SELECT/UPDATE by super_admin)
--   - branches           (public non-PII info, write by super_admin)
--   - doctors            (public non-PII profile, write by super_admin)
-- =====================================================================

-- Helper predicates reading transaction-local settings from set_config(..., true)
CREATE OR REPLACE FUNCTION app_current_role() RETURNS text LANGUAGE sql STABLE AS $$
  SELECT COALESCE(NULLIF(current_setting('app.current_role', true), ''), 'public');
$$;

CREATE OR REPLACE FUNCTION app_current_profile_id() RETURNS uuid LANGUAGE sql STABLE AS $$
  SELECT NULLIF(current_setting('app.current_profile_id', true), '')::uuid;
$$;

CREATE OR REPLACE FUNCTION app_current_doctor_id() RETURNS uuid LANGUAGE sql STABLE AS $$
  SELECT NULLIF(current_setting('app.current_doctor_id', true), '')::uuid;
$$;

CREATE OR REPLACE FUNCTION app_current_branch_id() RETURNS uuid LANGUAGE sql STABLE AS $$
  SELECT NULLIF(current_setting('app.current_branch_id', true), '')::uuid;
$$;

CREATE OR REPLACE FUNCTION app_is_super_admin() RETURNS boolean LANGUAGE sql STABLE AS $$
  SELECT app_current_role() = 'super_admin';
$$;

CREATE OR REPLACE FUNCTION app_owns_patient(target_patient_id uuid) RETURNS boolean LANGUAGE sql STABLE AS $$
  SELECT EXISTS (
    SELECT 1 FROM patients p
    WHERE p.id = target_patient_id
      AND p.profile_id = app_current_profile_id()
  );
$$;

CREATE OR REPLACE FUNCTION app_doctor_assigned_to_patient(target_patient_id uuid) RETURNS boolean LANGUAGE sql STABLE AS $$
  SELECT app_current_role() = 'doctor' AND EXISTS (
    SELECT 1 FROM patients p
    WHERE p.id = target_patient_id
      AND (
        p.primary_doctor_id = app_current_doctor_id()
        OR (app_current_branch_id() IS NOT NULL AND p.branch_id = app_current_branch_id())
      )
  );
$$;

-- Enable & force RLS on sensitive patient / clinical tables
ALTER TABLE patients ENABLE ROW LEVEL SECURITY;
ALTER TABLE patients FORCE ROW LEVEL SECURITY;
ALTER TABLE medical_histories ENABLE ROW LEVEL SECURITY;
ALTER TABLE medical_histories FORCE ROW LEVEL SECURITY;
ALTER TABLE visits ENABLE ROW LEVEL SECURITY;
ALTER TABLE visits FORCE ROW LEVEL SECURITY;
ALTER TABLE vital_signs ENABLE ROW LEVEL SECURITY;
ALTER TABLE vital_signs FORCE ROW LEVEL SECURITY;
ALTER TABLE diagnoses ENABLE ROW LEVEL SECURITY;
ALTER TABLE diagnoses FORCE ROW LEVEL SECURITY;
ALTER TABLE prescriptions ENABLE ROW LEVEL SECURITY;
ALTER TABLE prescriptions FORCE ROW LEVEL SECURITY;
ALTER TABLE prescription_items ENABLE ROW LEVEL SECURITY;
ALTER TABLE prescription_items FORCE ROW LEVEL SECURITY;
ALTER TABLE lab_orders ENABLE ROW LEVEL SECURITY;
ALTER TABLE lab_orders FORCE ROW LEVEL SECURITY;
ALTER TABLE lab_results ENABLE ROW LEVEL SECURITY;
ALTER TABLE lab_results FORCE ROW LEVEL SECURITY;
ALTER TABLE attachments ENABLE ROW LEVEL SECURITY;
ALTER TABLE attachments FORCE ROW LEVEL SECURITY;
ALTER TABLE conversations ENABLE ROW LEVEL SECURITY;
ALTER TABLE conversations FORCE ROW LEVEL SECURITY;
ALTER TABLE conversation_participants ENABLE ROW LEVEL SECURITY;
ALTER TABLE conversation_participants FORCE ROW LEVEL SECURITY;
ALTER TABLE messages ENABLE ROW LEVEL SECURITY;
ALTER TABLE messages FORCE ROW LEVEL SECURITY;
ALTER TABLE follow_ups ENABLE ROW LEVEL SECURITY;
ALTER TABLE follow_ups FORCE ROW LEVEL SECURITY;
ALTER TABLE patient_consents ENABLE ROW LEVEL SECURITY;
ALTER TABLE patient_consents FORCE ROW LEVEL SECURITY;
ALTER TABLE notifications ENABLE ROW LEVEL SECURITY;
ALTER TABLE notifications FORCE ROW LEVEL SECURITY;
ALTER TABLE audit_logs ENABLE ROW LEVEL SECURITY;
ALTER TABLE audit_logs FORCE ROW LEVEL SECURITY;

-- PATIENTS
CREATE POLICY patients_select_policy ON patients FOR SELECT USING (
  app_is_super_admin()
  OR (app_current_role() = 'receptionist' AND account_status <> 'archived')
  OR app_doctor_assigned_to_patient(id)
  OR (app_current_role() = 'patient' AND profile_id = app_current_profile_id())
);
CREATE POLICY patients_insert_policy ON patients FOR INSERT WITH CHECK (
  app_is_super_admin()
  OR app_current_role() IN ('doctor', 'receptionist')
  OR (app_current_role() = 'patient' AND profile_id = app_current_profile_id())
);
CREATE POLICY patients_update_policy ON patients FOR UPDATE USING (
  app_is_super_admin()
  OR app_doctor_assigned_to_patient(id)
  OR (app_current_role() = 'receptionist' AND account_status <> 'archived')
) WITH CHECK (
  app_is_super_admin()
  OR app_doctor_assigned_to_patient(id)
  OR (app_current_role() = 'receptionist' AND account_status <> 'archived')
);

-- CONFIDENTIAL CLINICAL TABLES (Zero receptionist access)
CREATE POLICY medical_histories_select_policy ON medical_histories FOR SELECT USING (
  app_is_super_admin()
  OR app_doctor_assigned_to_patient(patient_id)
  OR (app_current_role() = 'patient' AND app_owns_patient(patient_id))
);
CREATE POLICY medical_histories_insert_policy ON medical_histories FOR INSERT WITH CHECK (
  app_is_super_admin()
  OR app_doctor_assigned_to_patient(patient_id)
  OR (app_current_role() = 'patient' AND app_owns_patient(patient_id))
);
CREATE POLICY medical_histories_update_policy ON medical_histories FOR UPDATE USING (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id)
) WITH CHECK (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id)
);

CREATE POLICY visits_select_policy ON visits FOR SELECT USING (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id) OR app_owns_patient(patient_id)
);
CREATE POLICY visits_write_policy ON visits FOR INSERT WITH CHECK (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id)
);
CREATE POLICY visits_update_policy ON visits FOR UPDATE USING (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id)
);

CREATE POLICY vital_signs_select_policy ON vital_signs FOR SELECT USING (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id) OR app_owns_patient(patient_id)
);
CREATE POLICY vital_signs_write_policy ON vital_signs FOR INSERT WITH CHECK (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id)
);

CREATE POLICY diagnoses_select_policy ON diagnoses FOR SELECT USING (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id) OR app_owns_patient(patient_id)
);
CREATE POLICY diagnoses_write_policy ON diagnoses FOR INSERT WITH CHECK (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id)
);

CREATE POLICY prescriptions_select_policy ON prescriptions FOR SELECT USING (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id) OR app_owns_patient(patient_id)
);
CREATE POLICY prescriptions_write_policy ON prescriptions FOR INSERT WITH CHECK (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id)
);

CREATE POLICY prescription_items_select_policy ON prescription_items FOR SELECT USING (
  EXISTS (
    SELECT 1 FROM prescriptions rx
    WHERE rx.id = prescription_items.prescription_id
      AND (app_is_super_admin() OR app_doctor_assigned_to_patient(rx.patient_id) OR app_owns_patient(rx.patient_id))
  )
);
CREATE POLICY prescription_items_write_policy ON prescription_items FOR INSERT WITH CHECK (
  EXISTS (
    SELECT 1 FROM prescriptions rx
    WHERE rx.id = prescription_items.prescription_id
      AND (app_is_super_admin() OR app_doctor_assigned_to_patient(rx.patient_id))
  )
);

CREATE POLICY lab_orders_select_policy ON lab_orders FOR SELECT USING (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id) OR app_owns_patient(patient_id)
);
CREATE POLICY lab_orders_write_policy ON lab_orders FOR INSERT WITH CHECK (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id)
);

CREATE POLICY lab_results_select_policy ON lab_results FOR SELECT USING (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id) OR app_owns_patient(patient_id)
);
CREATE POLICY lab_results_write_policy ON lab_results FOR INSERT WITH CHECK (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id) OR app_owns_patient(patient_id)
);

-- ATTACHMENTS (private object metadata)
CREATE POLICY attachments_select_policy ON attachments FOR SELECT USING (
  app_is_super_admin()
  OR (patient_id IS NOT NULL AND (app_doctor_assigned_to_patient(patient_id) OR app_owns_patient(patient_id)))
  OR uploaded_by_profile_id = app_current_profile_id()
);
CREATE POLICY attachments_insert_policy ON attachments FOR INSERT WITH CHECK (
  app_is_super_admin()
  OR (app_current_role() = 'doctor' AND patient_id IS NOT NULL AND app_doctor_assigned_to_patient(patient_id))
  OR (app_current_role() = 'patient' AND patient_id IS NOT NULL AND app_owns_patient(patient_id) AND uploaded_by_profile_id = app_current_profile_id())
);

-- CONVERSATIONS & MESSAGES
CREATE POLICY conversations_policy ON conversations FOR ALL USING (
  app_is_super_admin()
  OR (app_current_role() = 'doctor' AND app_doctor_assigned_to_patient(patient_id))
  OR (app_current_role() = 'patient' AND app_owns_patient(patient_id))
);

CREATE POLICY conversation_participants_policy ON conversation_participants FOR ALL USING (
  app_is_super_admin()
  OR profile_id = app_current_profile_id()
  OR EXISTS (
    SELECT 1 FROM conversations c
    WHERE c.id = conversation_participants.conversation_id
      AND (app_doctor_assigned_to_patient(c.patient_id) OR app_owns_patient(c.patient_id))
  )
);

CREATE POLICY messages_policy ON messages FOR ALL USING (
  app_is_super_admin()
  OR EXISTS (
    SELECT 1 FROM conversations c
    WHERE c.id = messages.conversation_id
      AND (
        (app_current_role() = 'doctor' AND app_doctor_assigned_to_patient(c.patient_id))
        OR (app_current_role() = 'patient' AND app_owns_patient(c.patient_id))
      )
  )
);

-- FOLLOW-UPS & CONSENTS & NOTIFICATIONS & AUDIT LOGS
CREATE POLICY follow_ups_policy ON follow_ups FOR ALL USING (
  app_is_super_admin()
  OR app_doctor_assigned_to_patient(patient_id)
  OR (app_current_role() = 'patient' AND app_owns_patient(patient_id))
) WITH CHECK (
  app_is_super_admin() OR app_doctor_assigned_to_patient(patient_id)
);

CREATE POLICY patient_consents_policy ON patient_consents FOR ALL USING (
  app_is_super_admin()
  OR app_doctor_assigned_to_patient(patient_id)
  OR app_owns_patient(patient_id)
) WITH CHECK (
  app_is_super_admin()
  OR app_doctor_assigned_to_patient(patient_id)
  OR app_owns_patient(patient_id)
);

CREATE POLICY notifications_policy ON notifications FOR ALL USING (
  app_is_super_admin() OR profile_id = app_current_profile_id()
);

-- Audit logs: append-only, read strictly by super_admin
CREATE POLICY audit_logs_insert_policy ON audit_logs FOR INSERT WITH CHECK (true);
CREATE POLICY audit_logs_select_policy ON audit_logs FOR SELECT USING (app_is_super_admin());
