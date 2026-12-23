import { useCallback, useEffect, useState } from 'react';
import {
  Calendar,
  FileText,
  Pill,
  FlaskConical,
  MessageSquare,
  User,
  Globe,
  LogOut,
  Home,
  Download,
  Upload,
  ShieldCheck,
} from 'lucide-react';
import { authFetch } from '../lib/firebase';
import { formatBytes, formatDateTime, formatShortDate, STATUS_LABELS, tr } from '../lib/i18n';
import type {
  Appointment,
  AttachmentRecord,
  FollowUpRecord,
  LabResult,
  Lang,
  Patient,
  PrescriptionRecord,
  Profile,
} from '../lib/types';
import { MessagingPanel } from './MessagingPanel';

interface PatientPortalProps {
  lang: Lang;
  onToggleLang: () => void;
  profile: Profile;
  onGoPublic: () => void;
  onSignOut: () => Promise<void>;
  onProfileUpdated: () => void;
}

type PortalTab = 'appointments' | 'records' | 'prescriptions' | 'labs' | 'messages' | 'profile';

export function PatientPortal({
  lang,
  onToggleLang,
  profile,
  onGoPublic,
  onSignOut,
  onProfileUpdated,
}: PatientPortalProps) {
  const [tab, setTab] = useState<PortalTab>('appointments');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const [data, setData] = useState<{
    patient: Patient | null;
    appointments: Appointment[];
    visits: Array<{ id: string; visitCode: string; visitDate: string; chiefComplaint: string; treatmentPlan: string | null; followUpDate: string | null }>;
    prescriptions: PrescriptionRecord[];
    labResults: LabResult[];
    followUps: FollowUpRecord[];
    attachments: AttachmentRecord[];
  } | null>(null);

  // Onboarding form
  const [onboard, setOnboard] = useState({
    fullName: profile.fullName || '',
    dateOfBirth: '',
    gender: 'unspecified',
    phone: profile.phone || '',
    address: '',
    emergencyContactName: '',
    emergencyContactPhone: '',
  });

  // Self booking state
  const [bookingDate, setBookingDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [slots, setSlots] = useState<Array<{ startTime: string; available: boolean }>>([]);
  const [selectedSlot, setSelectedSlot] = useState('');
  const [visitType, setVisitType] = useState<'consultation' | 'follow_up' | 'chronic_care'>('consultation');
  const [reason, setReason] = useState('');

  // Upload lab report state
  const [uploading, setUploading] = useState(false);

  // Profile update
  const [editName, setEditName] = useState(profile.fullName);
  const [editPhone, setEditPhone] = useState(profile.phone ?? '');

  // Granular consent state (optional consents start UNCHECKED — never auto-assumed)
  const [onboardConsents, setOnboardConsents] = useState({
    personal_data_processing: false,
    medical_record_storage: false,
    privacy_policy_acknowledgment: false,
    electronic_communication: false,
    medical_document_uploads: false,
  });
  const [consentsList, setConsentsList] = useState<
    Array<{
      consentType: string;
      consentVersion: string;
      accepted: boolean;
      acceptedAt: string | null;
      revokedAt: string | null;
      source: string | null;
    }>
  >([]);
  const [consentVersion, setConsentVersion] = useState('1.0');
  const [consentBusy, setConsentBusy] = useState<string | null>(null);

  const loadPortal = useCallback(async () => {
    setLoading(true);
    try {
      const res = await authFetch('/api/portal/overview');
      if (res.ok) setData(await res.json());
    } catch {
      setError(tr(lang, 'تعذر تحميل بوابة المريض.', 'Unable to load portal.'));
    } finally {
      setLoading(false);
    }
  }, [lang]);

  useEffect(() => {
    loadPortal();
  }, [loadPortal]);

  useEffect(() => {
    if (!data?.patient || tab !== 'appointments') return;
    fetch(`/api/public/slots?date=${encodeURIComponent(bookingDate)}`)
      .then((r) => r.json())
      .then((d) => {
        setSlots(Array.isArray(d.slots) ? d.slots : []);
        setSelectedSlot('');
      })
      .catch(() => {});
  }, [bookingDate, data?.patient, tab]);

  const loadConsents = useCallback(async (patientId: string) => {
    try {
      const res = await authFetch(`/api/patients/${patientId}/consents`);
      if (res.ok) {
        const out = await res.json();
        setConsentsList(Array.isArray(out.current) ? out.current : []);
        if (out.consentVersion) setConsentVersion(out.consentVersion);
      }
    } catch {
      // Non-fatal on background refresh
    }
  }, []);

  useEffect(() => {
    if (data?.patient?.id) {
      loadConsents(data.patient.id);
    }
  }, [data?.patient?.id, loadConsents]);

  const handleToggleConsent = async (consentType: string, nextAccepted: boolean) => {
    if (!data?.patient?.id) return;
    setConsentBusy(consentType);
    setError('');
    setNotice('');
    try {
      const res = await authFetch(`/api/patients/${data.patient.id}/consents`, {
        method: 'POST',
        body: JSON.stringify({ consentType, accepted: nextAccepted, source: 'patient_portal' }),
      });
      const out = await res.json();
      if (!res.ok) {
        setError(out.error || tr(lang, 'تعذر تحديث الموافقة.', 'Unable to update consent.'));
        return;
      }
      setNotice(
        nextAccepted
          ? tr(lang, 'تم تسجيل موافقتك بنجاح.', 'Consent granted and recorded.')
          : tr(lang, 'تم إلغاء الموافقة وتسجيل التحديث.', 'Consent revoked and recorded.')
      );
      await loadConsents(data.patient.id);
    } finally {
      setConsentBusy(null);
    }
  };

  const handleOnboardSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    if (
      !onboardConsents.personal_data_processing ||
      !onboardConsents.medical_record_storage ||
      !onboardConsents.privacy_policy_acknowledgment
    ) {
      setError(
        tr(
          lang,
          'يرجى الموافقة على البنود الأساسية المطلوبة لإنشاء الملف الطبي.',
          'Please accept the three required privacy and medical record consents to continue.'
        )
      );
      return;
    }
    const res = await authFetch('/api/me/patient-profile', {
      method: 'POST',
      body: JSON.stringify({ ...onboard, consents: onboardConsents }),
    });
    const out = await res.json();
    if (!res.ok) {
      setError(out.error || tr(lang, 'تعذر إنشاء الملف.', 'Unable to create profile.'));
      return;
    }
    setNotice(tr(lang, 'تم إنشاء ملفك الطبي بنجاح.', 'Your patient profile is ready.'));
    await loadPortal();
  };

  const handleBook = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedSlot) {
      setError(tr(lang, 'اختر وقتاً متاحاً.', 'Select an available slot.'));
      return;
    }
    setError('');
    const res = await authFetch('/api/portal/appointments', {
      method: 'POST',
      body: JSON.stringify({ appointmentDate: bookingDate, startTime: selectedSlot, visitType, reason }),
    });
    const out = await res.json();
    if (!res.ok) {
      setError(out.error || tr(lang, 'تعذر الحجز.', 'Booking failed.'));
      return;
    }
    setNotice(tr(lang, `تم إرسال طلب الحجز برقم ${out.appointment.bookingCode}`, `Booking submitted: ${out.appointment.bookingCode}`));
    setReason('');
    setSelectedSlot('');
    await loadPortal();
  };

  const handleCancel = async (id: string) => {
    const res = await authFetch(`/api/portal/appointments/${id}/cancel`, { method: 'PATCH' });
    if (res.ok) await loadPortal();
  };

  const handleUploadLab = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setUploading(true);
    setError('');
    try {
      const fd = new FormData();
      fd.append('file', file);
      fd.append('category', 'lab_report');
      const res = await authFetch('/api/attachments', { method: 'POST', body: fd });
      const out = await res.json();
      if (!res.ok) {
        setError(out.error || tr(lang, 'فشل الرفع.', 'Upload failed.'));
        return;
      }
      setNotice(tr(lang, 'تم رفع تقرير التحليل بأمان.', 'Lab report uploaded privately.'));
      await loadPortal();
    } finally {
      setUploading(false);
    }
  };

  const handleDownload = async (att: AttachmentRecord) => {
    const res = await authFetch(`/api/attachments/${att.id}/download`);
    if (!res.ok) return;
    const blob = await res.blob();
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = att.originalName;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
  };

  const handleSaveProfile = async (e: React.FormEvent) => {
    e.preventDefault();
    const res = await authFetch('/api/me', {
      method: 'PATCH',
      body: JSON.stringify({ fullName: editName, phone: editPhone, preferredLanguage: lang }),
    });
    if (res.ok) {
      setNotice(tr(lang, 'تم تحديث بيانات حسابك.', 'Account updated.'));
      onProfileUpdated();
    }
  };

  return (
    <div className="min-h-screen bg-[#F7FAFC] text-[#153B5B]">
      <header className="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div className="max-w-7xl mx-auto px-5 md:px-8 h-16 flex items-center justify-between gap-4">
          <button onClick={onGoPublic} className="text-base font-bold text-[#153B5B] whitespace-nowrap cursor-pointer">
            {tr(lang, 'بوابة المريض — عيادة د. أسامة الجبالي', 'Patient Portal — Dr. Osama Clinic')}
          </button>
          <div className="flex items-center gap-3 text-xs">
            <button onClick={onGoPublic} className="inline-flex items-center gap-1 text-slate-600 hover:text-[#153B5B] cursor-pointer">
              <Home className="w-4 h-4" />
              <span className="hidden sm:inline">{tr(lang, 'الرئيسية', 'Site')}</span>
            </button>
            <button onClick={onToggleLang} className="inline-flex items-center gap-1 text-slate-600 hover:text-[#153B5B] cursor-pointer">
              <Globe className="w-4 h-4" />
              {lang === 'ar' ? 'EN' : 'عربي'}
            </button>
            <button onClick={onSignOut} className="inline-flex items-center gap-1 text-rose-700 hover:text-rose-900 font-semibold cursor-pointer">
              <LogOut className="w-4 h-4" />
              <span className="hidden sm:inline">{tr(lang, 'خروج', 'Sign Out')}</span>
            </button>
          </div>
        </div>
      </header>

      <main className="max-w-6xl mx-auto px-5 md:px-8 py-8 space-y-6">
        {error && <div className="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs">{error}</div>}
        {notice && <div className="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs">{notice}</div>}

        {loading ? (
          <div className="text-sm text-slate-500 py-10">{tr(lang, 'جارٍ تحميل البوابة...', 'Loading patient portal...')}</div>
        ) : !data?.patient ? (
          <form onSubmit={handleOnboardSubmit} className="bg-white border border-slate-200 rounded-2xl p-6 md:p-8 max-w-2xl mx-auto space-y-5">
            <div>
              <h1 className="text-xl font-bold text-[#153B5B]">{tr(lang, 'استكمال ملف المريض الخاص بك', 'Complete Your Patient Profile')}</h1>
              <p className="text-sm text-slate-600 mt-1">
                {tr(lang, 'لإتاحة حجز المواعيد والاطلاع على السجلات الطبية ومراسلة الطبيب.', 'Required to book appointments, access medical records, and message the clinic.')}
              </p>
            </div>
            <div className="grid sm:grid-cols-2 gap-4">
              <input required placeholder={tr(lang, 'الاسم الكامل *', 'Full Name *')} value={onboard.fullName} onChange={(e) => setOnboard({ ...onboard, fullName: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm" />
              <input required placeholder={tr(lang, 'رقم الهاتف *', 'Phone Number *')} value={onboard.phone} onChange={(e) => setOnboard({ ...onboard, phone: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm font-data" />
              <input type="date" value={onboard.dateOfBirth} onChange={(e) => setOnboard({ ...onboard, dateOfBirth: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm font-data" />
              <select value={onboard.gender} onChange={(e) => setOnboard({ ...onboard, gender: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm bg-white">
                <option value="unspecified">{tr(lang, 'النوع (غير محدد)', 'Gender')}</option>
                <option value="male">{tr(lang, 'ذكر', 'Male')}</option>
                <option value="female">{tr(lang, 'أنثى', 'Female')}</option>
              </select>
              <input placeholder={tr(lang, 'العنوان', 'Address')} value={onboard.address} onChange={(e) => setOnboard({ ...onboard, address: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm sm:col-span-2" />
              <input placeholder={tr(lang, 'اسم جهة اتصال الطوارئ', 'Emergency Contact')} value={onboard.emergencyContactName} onChange={(e) => setOnboard({ ...onboard, emergencyContactName: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm" />
              <input placeholder={tr(lang, 'هاتف الطوارئ', 'Emergency Phone')} value={onboard.emergencyContactPhone} onChange={(e) => setOnboard({ ...onboard, emergencyContactPhone: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm font-data" />
            </div>

            <div className="border-t border-slate-200 pt-4 space-y-3">
              <div className="flex items-center gap-2 text-sm font-bold text-[#153B5B]">
                <ShieldCheck className="w-4 h-4 text-[#36A89A]" />
                {tr(lang, 'الموافقات والخصوصية', 'Privacy & Consents')}
              </div>
              <p className="text-xs text-slate-500">
                {tr(
                  lang,
                  'الموافقة على التسجيل لا تعني الموافقة التلقائية على الميزات الاختيارية؛ يمكنك تعديلها لاحقاً من حسابك.',
                  'Account creation does not auto-enable optional features. You can change optional consents anytime from Profile.'
                )}
              </p>
              {[
                { key: 'personal_data_processing', required: true, ar: 'معالجة البيانات الشخصية لإنشاء وإدارة حسابك بالعيادة *', en: 'Personal data processing for clinic account management *' },
                { key: 'medical_record_storage', required: true, ar: 'تخزين السجل الطبي والزيارات والروشتات بأمان *', en: 'Secure storage of medical records, visits, and prescriptions *' },
                { key: 'privacy_policy_acknowledgment', required: true, ar: 'الاطلاع والموافقة على سياسة الخصوصية وحماية البيانات *', en: 'Acknowledgment of the Privacy & Data Protection Policy *' },
                { key: 'electronic_communication', required: false, ar: 'المراسلة الإلكترونية مع الطبيب عبر البوابة (اختياري)', en: 'Electronic messaging with your doctor via the portal (optional)' },
                { key: 'medical_document_uploads', required: false, ar: 'رفع تقارير التحاليل والمستندات الطبية الخاصة (اختياري)', en: 'Uploading private lab reports and medical documents (optional)' },
              ].map((item) => (
                <label key={item.key} className="flex items-start gap-2.5 text-xs text-slate-700 cursor-pointer">
                  <input
                    type="checkbox"
                    required={item.required}
                    checked={onboardConsents[item.key as keyof typeof onboardConsents]}
                    onChange={(e) =>
                      setOnboardConsents((prev) => ({ ...prev, [item.key]: e.target.checked }))
                    }
                    className="mt-0.5 accent-[#153B5B]"
                  />
                  <span>{tr(lang, item.ar, item.en)}</span>
                </label>
              ))}
            </div>

            <button type="submit" className="px-6 py-2.5 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer">
              {tr(lang, 'إنشاء ملف المريض', 'Create My Patient Profile')}
            </button>
          </form>
        ) : (
          <>
            <div className="bg-white border border-slate-200 rounded-2xl p-6 flex flex-wrap items-center justify-between gap-4">
              <div>
                <p className="font-data text-xs text-[#2584B5] font-semibold">{data.patient.patientCode}</p>
                <h1 className="text-2xl font-bold text-[#153B5B]">{data.patient.fullName}</h1>
              </div>
              <div className="flex flex-wrap gap-1 p-1 bg-slate-100 rounded-xl">
                {[
                  { key: 'appointments', icon: Calendar, label: tr(lang, 'المواعيد', 'Appointments') },
                  { key: 'records', icon: FileText, label: tr(lang, 'السجل الطبي', 'Records') },
                  { key: 'prescriptions', icon: Pill, label: tr(lang, 'الروشتات', 'Prescriptions') },
                  { key: 'labs', icon: FlaskConical, label: tr(lang, 'التحاليل', 'Labs') },
                  { key: 'messages', icon: MessageSquare, label: tr(lang, 'مراسلة الطبيب', 'Messages') },
                  { key: 'profile', icon: User, label: tr(lang, 'حسابي', 'Profile') },
                ].map((t) => (
                  <button
                    key={t.key}
                    onClick={() => setTab(t.key as PortalTab)}
                    className={`inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold cursor-pointer whitespace-nowrap ${
                      tab === t.key ? 'bg-white text-[#153B5B] shadow-sm' : 'text-slate-600'
                    }`}
                  >
                    <t.icon className="w-3.5 h-3.5" />
                    {t.label}
                  </button>
                ))}
              </div>
            </div>

            {tab === 'appointments' && (
              <div className="grid lg:grid-cols-12 gap-6">
                <form onSubmit={handleBook} className="lg:col-span-5 bg-white border border-slate-200 rounded-2xl p-6 space-y-4">
                  <h2 className="text-base font-bold text-[#153B5B]">{tr(lang, 'حجز موعد جديد', 'Book New Appointment')}</h2>
                  <input type="date" min={new Date().toISOString().slice(0, 10)} value={bookingDate} onChange={(e) => setBookingDate(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm font-data" />
                  <select value={visitType} onChange={(e) => setVisitType(e.target.value as 'consultation' | 'follow_up' | 'chronic_care')} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm bg-white">
                    <option value="consultation">{tr(lang, 'استشارة جديدة', 'Consultation')}</option>
                    <option value="follow_up">{tr(lang, 'متابعة', 'Follow-Up')}</option>
                    <option value="chronic_care">{tr(lang, 'أمراض مزمنة', 'Chronic Care')}</option>
                  </select>
                  <div className="grid grid-cols-3 gap-2">
                    {slots.map((s) => (
                      <button
                        type="button"
                        key={s.startTime}
                        disabled={!s.available}
                        onClick={() => setSelectedSlot(s.startTime)}
                        className={`py-2 rounded-lg border text-xs font-data cursor-pointer disabled:opacity-40 disabled:line-through ${
                          selectedSlot === s.startTime ? 'bg-[#153B5B] text-white border-[#153B5B]' : 'border-slate-300'
                        }`}
                      >
                        {s.startTime}
                      </button>
                    ))}
                  </div>
                  <input placeholder={tr(lang, 'سبب الزيارة (اختياري)', 'Reason (optional)')} value={reason} onChange={(e) => setReason(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                  <button type="submit" className="w-full py-2.5 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer">
                    {tr(lang, 'تأكيد طلب الحجز', 'Request Appointment')}
                  </button>
                </form>

                <div className="lg:col-span-7 bg-white border border-slate-200 rounded-2xl p-6 space-y-3">
                  <h2 className="text-base font-bold text-[#153B5B]">{tr(lang, 'سجل المواعيد', 'Appointment History')}</h2>
                  {data.appointments.length === 0 ? (
                    <p className="text-xs text-slate-500 py-6">{tr(lang, 'لا توجد مواعيد مسجلة بعد.', 'No appointments yet.')}</p>
                  ) : (
                    <div className="divide-y divide-slate-100">
                      {data.appointments.map((a) => {
                        const st = STATUS_LABELS[a.status] ?? { ar: a.status, en: a.status, cls: '' };
                        return (
                          <div key={a.id} className="py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div>
                              <p className="font-data font-semibold text-[#153B5B]">{a.appointmentDate} · {a.startTime}</p>
                              <p className="text-slate-500">{a.bookingCode}</p>
                            </div>
                            <div className="flex items-center gap-3">
                              <span className={`font-semibold ${st.cls.replace(/bg-[^\s]+/g, '')}`}>{tr(lang, st.ar, st.en)}</span>
                              {(a.status === 'pending' || a.status === 'confirmed') && (
                                <button onClick={() => handleCancel(a.id)} className="text-rose-700 hover:underline cursor-pointer">
                                  {tr(lang, 'إلغاء', 'Cancel')}
                                </button>
                              )}
                            </div>
                          </div>
                        );
                      })}
                    </div>
                  )}
                </div>
              </div>
            )}

            {tab === 'records' && (
              <div className="space-y-4">
                {data.visits.length === 0 ? (
                  <div className="bg-white border border-slate-200 rounded-2xl p-8 text-center text-sm text-slate-500">
                    {tr(lang, 'لا توجد زيارات موثقة بعد في ملفك.', 'No documented visits available yet.')}
                  </div>
                ) : (
                  data.visits.map((v) => (
                    <div key={v.id} className="bg-white border border-slate-200 rounded-2xl p-5 space-y-2">
                      <div className="flex justify-between text-xs text-slate-500 font-data">
                        <span>{v.visitCode}</span>
                        <span>{formatDateTime(v.visitDate, lang)}</span>
                      </div>
                      <h3 className="text-base font-bold text-[#153B5B]">{v.chiefComplaint}</h3>
                      {v.treatmentPlan && <p className="text-sm text-slate-600">{v.treatmentPlan}</p>}
                      {v.followUpDate && <p className="text-xs text-[#2584B5] font-data">{tr(lang, 'موعد المتابعة: ', 'Follow-up: ')}{formatShortDate(v.followUpDate, lang)}</p>}
                    </div>
                  ))
                )}
              </div>
            )}

            {tab === 'prescriptions' && (
              <div className="space-y-4">
                {data.prescriptions.length === 0 ? (
                  <div className="bg-white border border-slate-200 rounded-2xl p-8 text-center text-sm text-slate-500">
                    {tr(lang, 'لا توجد روشتات طبية مسجلة.', 'No prescriptions yet.')}
                  </div>
                ) : (
                  data.prescriptions.map((rx) => (
                    <div key={rx.id} className="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                      <div className="flex justify-between text-xs font-data text-slate-500">
                        <span className="font-semibold text-[#153B5B]">{rx.prescriptionCode}</span>
                        <span>{formatShortDate(rx.prescribedAt, lang)}</span>
                      </div>
                      <div className="divide-y divide-slate-100">
                        {rx.items.map((item) => (
                          <div key={item.id} className="py-2 flex flex-wrap justify-between gap-2 text-sm">
                            <span className="font-semibold text-[#153B5B]">{item.medicationName} — {item.dosage}</span>
                            <span className="text-xs text-slate-600">{item.frequency} · {item.duration}</span>
                          </div>
                        ))}
                      </div>
                    </div>
                  ))
                )}
              </div>
            )}

            {tab === 'labs' && (
              <div className="space-y-5">
                <div className="bg-white border border-slate-200 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <h2 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'رفع تقارير التحاليل الخاصة بك', 'Upload Your Lab Reports')}</h2>
                    <p className="text-xs text-slate-500">{tr(lang, 'تُحفظ الملفات بشكل خاص وآمن ولا يراها إلا الطبيب المعالج.', 'Files are stored privately for physician review only (PDF/JPG/PNG, max 8MB).')}</p>
                  </div>
                  <label className="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-[#153B5B] text-white text-xs font-semibold cursor-pointer">
                    <Upload className="w-4 h-4" />
                    {uploading ? tr(lang, 'جارٍ الرفع...', 'Uploading...') : tr(lang, 'رفع ملف', 'Upload Report')}
                    <input type="file" accept="application/pdf,image/jpeg,image/png,image/webp" onChange={handleUploadLab} className="hidden" disabled={uploading} />
                  </label>
                </div>

                <div className="bg-white border border-slate-200 rounded-2xl overflow-x-auto">
                  <table className="w-full text-xs">
                    <thead className="bg-[#F7FAFC] border-b border-slate-200 text-slate-600">
                      <tr>
                        <th className="text-start py-3 px-4">{tr(lang, 'التحليل', 'Test')}</th>
                        <th className="text-start py-3 px-4">{tr(lang, 'النتيجة', 'Result')}</th>
                        <th className="text-start py-3 px-4">{tr(lang, 'المعدل الطبيعي', 'Reference')}</th>
                        <th className="text-start py-3 px-4">{tr(lang, 'التاريخ', 'Date')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {data.labResults.map((r) => (
                        <tr key={r.id}>
                          <td className="py-3 px-4 font-semibold text-[#153B5B]">{r.testName}</td>
                          <td className="py-3 px-4 font-data">{r.resultValue} {r.unit ?? ''}</td>
                          <td className="py-3 px-4 font-data text-slate-500">{r.referenceRange ?? '—'}</td>
                          <td className="py-3 px-4 font-data text-slate-500">{formatShortDate(r.resultDate, lang)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                {data.attachments.length > 0 && (
                  <div className="bg-white border border-slate-200 rounded-2xl p-5 divide-y divide-slate-100">
                    {data.attachments.map((att) => (
                      <div key={att.id} className="py-2.5 flex items-center justify-between text-xs">
                        <div>
                          <p className="font-semibold text-[#153B5B]">{att.originalName}</p>
                          <p className="font-data text-slate-500">{formatBytes(att.sizeBytes)}</p>
                        </div>
                        <button onClick={() => handleDownload(att)} className="inline-flex items-center gap-1 text-[#2584B5] font-semibold cursor-pointer">
                          <Download className="w-3.5 h-3.5" />
                          {tr(lang, 'تنزيل', 'Download')}
                        </button>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            )}

            {tab === 'messages' && <MessagingPanel lang={lang} profile={profile} patientId={data.patient.id} />}

            {tab === 'profile' && (
              <div className="grid lg:grid-cols-12 gap-6">
                <form onSubmit={handleSaveProfile} className="lg:col-span-5 bg-white border border-slate-200 rounded-2xl p-6 space-y-4">
                  <h2 className="text-base font-bold text-[#153B5B]">{tr(lang, 'إعدادات الحساب الشخصي', 'Personal Account Settings')}</h2>
                  <div>
                    <label className="block text-xs font-semibold mb-1">{tr(lang, 'الاسم', 'Full Name')}</label>
                    <input value={editName} onChange={(e) => setEditName(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold mb-1">{tr(lang, 'رقم الهاتف', 'Phone')}</label>
                    <input value={editPhone} onChange={(e) => setEditPhone(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm font-data" />
                  </div>
                  <button type="submit" className="px-5 py-2 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer">
                    {tr(lang, 'حفظ', 'Save')}
                  </button>
                </form>

                <div className="lg:col-span-7 bg-white border border-slate-200 rounded-2xl p-6 space-y-4">
                  <div className="flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <ShieldCheck className="w-4 h-4 text-[#36A89A]" />
                      <h2 className="text-base font-bold text-[#153B5B]">{tr(lang, 'إدارة الموافقات والخصوصية', 'Privacy & Consent Management')}</h2>
                    </div>
                    <span className="font-data text-xs text-slate-500">v{consentVersion}</span>
                  </div>
                  <div className="divide-y divide-slate-100">
                    {[
                      { key: 'personal_data_processing', optional: false, ar: 'معالجة البيانات الشخصية', en: 'Personal data processing' },
                      { key: 'medical_record_storage', optional: false, ar: 'تخزين السجل الطبي', en: 'Medical record storage' },
                      { key: 'privacy_policy_acknowledgment', optional: false, ar: 'الإقرار بسياسة الخصوصية', en: 'Privacy policy acknowledgment' },
                      { key: 'electronic_communication', optional: true, ar: 'المراسلة الإلكترونية مع الطبيب', en: 'Electronic communication' },
                      { key: 'medical_document_uploads', optional: true, ar: 'رفع المستندات وتقارير التحاليل', en: 'Medical document uploads' },
                    ].map((meta) => {
                      const rec = consentsList.find((c) => c.consentType === meta.key);
                      const isAccepted = Boolean(rec?.accepted);
                      const timestamp = isAccepted ? rec?.acceptedAt : rec?.revokedAt;
                      return (
                        <div key={meta.key} className="py-3 flex flex-wrap items-center justify-between gap-3 text-xs">
                          <div>
                            <p className="font-semibold text-[#153B5B]">{tr(lang, meta.ar, meta.en)}</p>
                            <p className="text-slate-500 font-data">
                              {isAccepted ? tr(lang, 'مفعّلة', 'Granted') : tr(lang, 'غير مفعّلة', 'Not granted / Revoked')}
                              {timestamp ? ` · ${formatDateTime(timestamp, lang)}` : ''}
                            </p>
                          </div>
                          <button
                            type="button"
                            disabled={consentBusy === meta.key}
                            onClick={() => handleToggleConsent(meta.key, !isAccepted)}
                            className={`px-3 py-1.5 rounded-lg font-semibold cursor-pointer border disabled:opacity-50 ${
                              isAccepted
                                ? 'border-rose-200 text-rose-700 hover:bg-rose-50'
                                : 'border-[#36A89A] text-[#153B5B] hover:bg-teal-50'
                            }`}
                          >
                            {consentBusy === meta.key
                              ? '...'
                              : isAccepted
                              ? tr(lang, 'إلغاء الموافقة', 'Revoke')
                              : tr(lang, 'منح الموافقة', 'Grant')}
                          </button>
                        </div>
                      );
                    })}
                  </div>
                </div>
              </div>
            )}
          </>
        )}
      </main>
    </div>
  );
}
