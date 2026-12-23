import { useCallback, useEffect, useState } from 'react';
import {
  ArrowLeft,
  ArrowRight,
  Plus,
  FileText,
  Activity,
  Pill,
  FlaskConical,
  Paperclip,
  Download,
  ShieldAlert,
  Lock,
  CheckCircle2,
  AlertCircle,
} from 'lucide-react';
import {
  ResponsiveContainer,
  LineChart,
  Line,
  XAxis,
  YAxis,
  Tooltip,
  CartesianGrid,
} from 'recharts';
import { authFetch } from '../lib/firebase';
import { formatBytes, formatDateTime, formatShortDate, STATUS_LABELS, tr } from '../lib/i18n';
import type {
  Appointment,
  AttachmentRecord,
  DiagnosisRecord,
  FollowUpRecord,
  LabOrder,
  LabResult,
  Lang,
  MedicalHistory,
  Patient,
  PrescriptionRecord,
  VisitRecord,
  VitalSign,
} from '../lib/types';

interface EmrPatientViewProps {
  lang: Lang;
  patientId: string;
  onBack: () => void;
  roleCode: string;
}

type EmrTab = 'timeline' | 'history' | 'vitals' | 'prescriptions' | 'labs';

interface PatientBundle {
  patient: Patient;
  accessLevel: 'reception_basic' | 'clinical_full' | 'patient_self';
  medicalHistory?: MedicalHistory | null;
  visits?: VisitRecord[];
  vitalSigns?: VitalSign[];
  diagnoses?: DiagnosisRecord[];
  prescriptions?: PrescriptionRecord[];
  labOrders?: LabOrder[];
  labResults?: LabResult[];
  followUps?: FollowUpRecord[];
  appointments?: Appointment[];
  attachments?: AttachmentRecord[];
}

export function EmrPatientView({ lang, patientId, onBack, roleCode }: EmrPatientViewProps) {
  const [bundle, setBundle] = useState<PatientBundle | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [tab, setTab] = useState<EmrTab>('timeline');

  const isReception = roleCode === 'receptionist';
  const BackIcon = lang === 'ar' ? ArrowRight : ArrowLeft;

  // Medical history draft
  const [historyDraft, setHistoryDraft] = useState({
    previousDiseases: '',
    chronicConditions: '',
    previousSurgeries: '',
    familyHistory: '',
    allergies: '',
    currentMedications: '',
    smokingStatus: 'not_collected',
    additionalNotes: '',
  });

  // New clinical visit state
  const [showNewVisit, setShowNewVisit] = useState(false);
  const [visitForm, setVisitForm] = useState({
    chiefComplaint: '',
    symptoms: '',
    clinicalExamination: '',
    treatmentPlan: '',
    doctorNotes: '',
    followUpDate: '',
    diagnosisTitle: '',
    diagnosisIcd: '',
    sys: '',
    dia: '',
    hr: '',
    temp: '',
    rr: '',
    spo2: '',
    wt: '',
    ht: '',
  });

  // Addendum state
  const [addendumVisitId, setAddendumVisitId] = useState<string | null>(null);
  const [addendumText, setAddendumText] = useState('');

  // Standalone vital signs form
  const [vitalForm, setVitalForm] = useState({ sys: '', dia: '', hr: '', temp: '', rr: '', spo2: '', wt: '', ht: '' });

  // Prescription builder state
  const [rxInstructions, setRxInstructions] = useState('');
  const [rxItems, setRxItems] = useState([{ medicationName: '', dosage: '', frequency: '', duration: '', instructions: '' }]);

  // Lab order & result state
  const [labOrderName, setLabOrderName] = useState('');
  const [labResultForm, setLabResultForm] = useState({
    testName: '',
    resultValue: '',
    unit: '',
    referenceRange: '',
    flag: 'normal',
    resultDate: new Date().toISOString().slice(0, 10),
    doctorComments: '',
  });
  const [uploadingFile, setUploadingFile] = useState(false);

  // Reception contact edit
  const [editPhone, setEditPhone] = useState('');
  const [editClassification, setEditClassification] = useState<Patient['classification']>('new');

  const loadPatient = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const res = await authFetch(`/api/patients/${patientId}`);
      const data = await res.json();
      if (!res.ok) {
        setError(data.error || tr(lang, 'تعذر تحميل ملف المريض.', 'Unable to load patient record.'));
        return;
      }
      setBundle(data);
      setEditPhone(data.patient.phone ?? '');
      setEditClassification(data.patient.classification ?? 'new');
      if (data.medicalHistory) {
        setHistoryDraft({
          previousDiseases: data.medicalHistory.previousDiseases ?? '',
          chronicConditions: data.medicalHistory.chronicConditions ?? '',
          previousSurgeries: data.medicalHistory.previousSurgeries ?? '',
          familyHistory: data.medicalHistory.familyHistory ?? '',
          allergies: data.medicalHistory.allergies ?? '',
          currentMedications: data.medicalHistory.currentMedications ?? '',
          smokingStatus: data.medicalHistory.smokingStatus ?? 'not_collected',
          additionalNotes: data.medicalHistory.additionalNotes ?? '',
        });
      }
    } catch {
      setError(tr(lang, 'خطأ في الاتصال بالخادم.', 'Connection error.'));
    } finally {
      setLoading(false);
    }
  }, [lang, patientId]);

  useEffect(() => {
    loadPatient();
  }, [loadPatient]);

  const showSaved = (msg: string) => {
    setNotice(msg);
    setError('');
    window.setTimeout(() => setNotice(''), 3500);
  };

  const handleUpdateDemographics = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await authFetch(`/api/patients/${patientId}`, {
        method: 'PATCH',
        body: JSON.stringify({ phone: editPhone, classification: editClassification }),
      });
      if (!res.ok) throw new Error();
      showSaved(tr(lang, 'تم تحديث البيانات الأساسية بنجاح.', 'Patient details updated.'));
      await loadPatient();
    } catch {
      setError(tr(lang, 'تعذر تحديث البيانات.', 'Update failed.'));
    }
  };

  const handleSaveHistory = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await authFetch(`/api/patients/${patientId}/medical-history`, {
        method: 'PUT',
        body: JSON.stringify(historyDraft),
      });
      if (!res.ok) throw new Error();
      showSaved(tr(lang, 'تم حفظ التاريخ المرضي بنجاح.', 'Medical history saved.'));
      await loadPatient();
    } catch {
      setError(tr(lang, 'تعذر حفظ التاريخ المرضي.', 'Unable to save medical history.'));
    }
  };

  const handleSaveVisit = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const numOrNull = (v: string) => (v.trim() === '' ? null : Number(v));
      const res = await authFetch(`/api/patients/${patientId}/visits`, {
        method: 'POST',
        body: JSON.stringify({
          chiefComplaint: visitForm.chiefComplaint,
          symptoms: visitForm.symptoms,
          clinicalExamination: visitForm.clinicalExamination,
          treatmentPlan: visitForm.treatmentPlan,
          doctorNotes: visitForm.doctorNotes,
          followUpDate: visitForm.followUpDate,
          diagnosisTitle: visitForm.diagnosisTitle,
          diagnosisIcd: visitForm.diagnosisIcd,
          vitals: {
            bloodPressureSystolic: numOrNull(visitForm.sys),
            bloodPressureDiastolic: numOrNull(visitForm.dia),
            heartRate: numOrNull(visitForm.hr),
            temperatureC: numOrNull(visitForm.temp),
            respiratoryRate: numOrNull(visitForm.rr),
            oxygenSaturation: numOrNull(visitForm.spo2),
            weightKg: numOrNull(visitForm.wt),
            heightCm: numOrNull(visitForm.ht),
          },
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        setError(data.error || tr(lang, 'تعذر حفظ الزيارة.', 'Failed to save visit.'));
        return;
      }
      setShowNewVisit(false);
      setVisitForm({
        chiefComplaint: '', symptoms: '', clinicalExamination: '', treatmentPlan: '',
        doctorNotes: '', followUpDate: '', diagnosisTitle: '', diagnosisIcd: '',
        sys: '', dia: '', hr: '', temp: '', rr: '', spo2: '', wt: '', ht: '',
      });
      showSaved(tr(lang, 'تم تسجيل الزيارة الطبية الجديدة في السجل الدائم.', 'Clinical visit added permanently to timeline.'));
      await loadPatient();
    } catch {
      setError(tr(lang, 'حدث خطأ أثناء حفظ الزيارة.', 'Error saving visit.'));
    }
  };

  const handleAddAddendum = async (visitId: string) => {
    if (!addendumText.trim()) return;
    try {
      const res = await authFetch(`/api/visits/${visitId}/addendum`, {
        method: 'POST',
        body: JSON.stringify({ note: addendumText.trim() }),
      });
      if (!res.ok) throw new Error();
      setAddendumVisitId(null);
      setAddendumText('');
      showSaved(tr(lang, 'تم إضافة الملحق الطبي مع الحفاظ على السجل الأصلي.', 'Addendum appended; original visit preserved.'));
      await loadPatient();
    } catch {
      setError(tr(lang, 'تعذر إضافة الملحق.', 'Unable to append addendum.'));
    }
  };

  const handleSaveVitals = async (e: React.FormEvent) => {
    e.preventDefault();
    const numOrNull = (v: string) => (v.trim() === '' ? null : Number(v));
    try {
      const res = await authFetch(`/api/patients/${patientId}/vitals`, {
        method: 'POST',
        body: JSON.stringify({
          bloodPressureSystolic: numOrNull(vitalForm.sys),
          bloodPressureDiastolic: numOrNull(vitalForm.dia),
          heartRate: numOrNull(vitalForm.hr),
          temperatureC: numOrNull(vitalForm.temp),
          respiratoryRate: numOrNull(vitalForm.rr),
          oxygenSaturation: numOrNull(vitalForm.spo2),
          weightKg: numOrNull(vitalForm.wt),
          heightCm: numOrNull(vitalForm.ht),
        }),
      });
      if (!res.ok) throw new Error();
      setVitalForm({ sys: '', dia: '', hr: '', temp: '', rr: '', spo2: '', wt: '', ht: '' });
      showSaved(tr(lang, 'تم تسجيل العلامات الحيوية.', 'Vital signs recorded.'));
      await loadPatient();
    } catch {
      setError(tr(lang, 'تعذر حفظ العلامات الحيوية.', 'Unable to save vital signs.'));
    }
  };

  const handleSaveRx = async (e: React.FormEvent) => {
    e.preventDefault();
    const cleanItems = rxItems.filter((i) => i.medicationName.trim() && i.dosage.trim() && i.frequency.trim() && i.duration.trim());
    if (cleanItems.length === 0) {
      setError(tr(lang, 'أدخل دواءً واحداً كاملاً على الأقل.', 'Add at least one complete medication item.'));
      return;
    }
    try {
      const res = await authFetch(`/api/patients/${patientId}/prescriptions`, {
        method: 'POST',
        body: JSON.stringify({ generalInstructions: rxInstructions, items: cleanItems }),
      });
      if (!res.ok) throw new Error();
      setRxInstructions('');
      setRxItems([{ medicationName: '', dosage: '', frequency: '', duration: '', instructions: '' }]);
      showSaved(tr(lang, 'تم إصدار الروشتة الطبية بنجاح.', 'Prescription created.'));
      await loadPatient();
    } catch {
      setError(tr(lang, 'تعذر حفظ الروشتة.', 'Unable to create prescription.'));
    }
  };

  const handleAddLabOrder = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!labOrderName.trim()) return;
    try {
      const res = await authFetch(`/api/patients/${patientId}/lab-orders`, {
        method: 'POST',
        body: JSON.stringify({ testName: labOrderName.trim() }),
      });
      if (!res.ok) throw new Error();
      setLabOrderName('');
      showSaved(tr(lang, 'تم تسجيل طلب التحليل.', 'Lab order requested.'));
      await loadPatient();
    } catch {
      setError(tr(lang, 'تعذر تسجيل طلب التحليل.', 'Failed to create lab order.'));
    }
  };

  const handleAddLabResult = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await authFetch(`/api/patients/${patientId}/lab-results`, {
        method: 'POST',
        body: JSON.stringify(labResultForm),
      });
      if (!res.ok) throw new Error();
      setLabResultForm({
        testName: '', resultValue: '', unit: '', referenceRange: '',
        flag: 'normal', resultDate: new Date().toISOString().slice(0, 10), doctorComments: '',
      });
      showSaved(tr(lang, 'تم تسجيل نتيجة التحليل في السجل التاريخي.', 'Laboratory result saved.'));
      await loadPatient();
    } catch {
      setError(tr(lang, 'تعذر حفظ النتيجة.', 'Failed to save lab result.'));
    }
  };

  const handleFileUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setUploadingFile(true);
    try {
      const fd = new FormData();
      fd.append('file', file);
      fd.append('patientId', patientId);
      fd.append('category', 'lab_report');
      const res = await authFetch('/api/attachments', { method: 'POST', body: fd });
      const data = await res.json();
      if (!res.ok) {
        setError(data.error || tr(lang, 'تم رفض الملف.', 'Upload failed.'));
        return;
      }
      showSaved(tr(lang, 'تم رفع التقرير الطبي بأمان.', 'Medical report uploaded privately.'));
      await loadPatient();
    } catch {
      setError(tr(lang, 'حدث خطأ أثناء الرفع.', 'Upload error.'));
    } finally {
      setUploadingFile(false);
    }
  };

  const downloadAttachment = async (att: AttachmentRecord) => {
    try {
      const res = await authFetch(`/api/attachments/${att.id}/download`);
      if (!res.ok) throw new Error();
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = att.originalName;
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
    } catch {
      setError(tr(lang, 'تعذر تنزيل الملف.', 'Download failed.'));
    }
  };

  if (loading) {
    return <div className="p-8 text-sm text-slate-500">{tr(lang, 'جارٍ تحميل الملف الطبي...', 'Loading medical record...')}</div>;
  }

  if (!bundle) {
    return (
      <div className="space-y-4">
        <button onClick={onBack} className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#2584B5] cursor-pointer">
          <BackIcon className="w-4 h-4" />
          {tr(lang, 'العودة لقائمة المرضى', 'Back to Patients')}
        </button>
        <div className="p-6 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">{error}</div>
      </div>
    );
  }

  const { patient } = bundle;
  const chartVitals = [...(bundle.vitalSigns ?? [])]
    .reverse()
    .map((v) => ({
      date: formatShortDate(v.recordedAt, lang),
      systolic: v.bloodPressureSystolic,
      diastolic: v.bloodPressureDiastolic,
      heartRate: v.heartRate,
    }));

  return (
    <div className="space-y-5">
      <button onClick={onBack} className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#2584B5] hover:text-[#153B5B] cursor-pointer">
        <BackIcon className="w-4 h-4" />
        {tr(lang, 'العودة لقائمة المرضى', 'Back to Patients')}
      </button>

      {/* Patient Identity Banner */}
      <div className="bg-white border border-slate-200 rounded-2xl p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500 mb-1">
            <span className="font-data font-semibold text-[#153B5B]">{patient.patientCode}</span>
            <span>·</span>
            <span>{tr(lang, STATUS_LABELS[patient.classification]?.ar ?? patient.classification, STATUS_LABELS[patient.classification]?.en ?? patient.classification)}</span>
            {patient.isSyntheticDemo && (
              <>
                <span>·</span>
                <span className="text-amber-700 font-medium">{tr(lang, 'بيانات تجريبية', 'Synthetic Demo')}</span>
              </>
            )}
          </div>
          <h2 className="text-2xl font-bold text-[#153B5B]">{patient.fullName}</h2>
          <p className="text-xs text-slate-600 mt-1 font-data">
            {patient.phone}
            {patient.dateOfBirth ? ` · ${patient.dateOfBirth}` : ''}
            {patient.email ? ` · ${patient.email}` : ''}
          </p>
        </div>
        {!isReception && (
          <button
            onClick={() => setShowNewVisit((v) => !v)}
            className="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg bg-[#153B5B] hover:bg-[#0F2B44] text-white text-sm font-semibold cursor-pointer whitespace-nowrap"
          >
            <Plus className="w-4 h-4" />
            {tr(lang, 'تسجيل زيارة طبية جديدة', 'New Clinical Visit')}
          </button>
        )}
      </div>

      {/* Allergy Alert if recorded */}
      {!isReception && bundle.medicalHistory?.allergies && bundle.medicalHistory.allergies !== 'لا توجد حساسية دوائية معروفة' && (
        <div className="flex items-start gap-2.5 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 text-xs">
          <ShieldAlert className="w-4 h-4 shrink-0 mt-0.5" />
          <span>
            <strong>{tr(lang, 'تنبيه الحساسية: ', 'Allergy Alert: ')}</strong>
            {bundle.medicalHistory.allergies}
          </span>
        </div>
      )}

      {error && (
        <div className="flex items-center gap-2 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs">
          <AlertCircle className="w-4 h-4 shrink-0" />
          {error}
        </div>
      )}
      {notice && (
        <div className="flex items-center gap-2 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs">
          <CheckCircle2 className="w-4 h-4 shrink-0" />
          {notice}
        </div>
      )}

      {/* Receptionist Restricted View */}
      {isReception ? (
        <div className="space-y-5">
          <div className="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-center gap-2.5">
            <Lock className="w-4 h-4 shrink-0" />
            {tr(
              lang,
              'صلاحيات الاستقبال: يمكنك تحديث بيانات التواصل وإدارة المواعيد فقط. الملاحظات الطبية والتشخيصات والروشتات سرية ومقتصرة على الطبيب المعالج.',
              'Reception access: You may update contact info and manage appointments. Clinical notes, diagnoses, and prescriptions are restricted to physicians.'
            )}
          </div>
          <form onSubmit={handleUpdateDemographics} className="bg-white border border-slate-200 rounded-2xl p-6 max-w-xl space-y-4">
            <h3 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'تحديث بيانات التواصل', 'Update Contact Info')}</h3>
            <div>
              <label className="block text-xs font-semibold mb-1">{tr(lang, 'رقم الهاتف', 'Phone')}</label>
              <input value={editPhone} onChange={(e) => setEditPhone(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm font-data" />
            </div>
            <div>
              <label className="block text-xs font-semibold mb-1">{tr(lang, 'التصنيف', 'Classification')}</label>
              <select
                value={editClassification}
                onChange={(e) => setEditClassification(e.target.value as Patient['classification'])}
                className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm bg-white"
              >
                <option value="new">{tr(lang, 'جديد', 'New')}</option>
                <option value="returning">{tr(lang, 'متردد', 'Returning')}</option>
                <option value="active">{tr(lang, 'نشط', 'Active')}</option>
                <option value="inactive">{tr(lang, 'غير نشط', 'Inactive')}</option>
              </select>
            </div>
            <button type="submit" className="px-5 py-2 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer">
              {tr(lang, 'حفظ التغييرات', 'Save Changes')}
            </button>
          </form>
        </div>
      ) : (
        <>
          {/* New Clinical Visit Form */}
          {showNewVisit && (
            <form onSubmit={handleSaveVisit} className="bg-white border border-slate-200 rounded-2xl p-6 space-y-4">
              <h3 className="text-base font-bold text-[#153B5B]">
                {tr(lang, 'زيارة طبية جديدة (سجل دائم غير قابل للحذف)', 'New Clinical Visit (Immutable Record)')}
              </h3>
              <div className="grid md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'الشكوى الرئيسية *', 'Chief Complaint *')}</label>
                  <input required value={visitForm.chiefComplaint} onChange={(e) => setVisitForm({ ...visitForm, chiefComplaint: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'التشخيص (يدوي بواسطة الطبيب)', 'Diagnosis (Physician Entry)')}</label>
                  <div className="flex gap-2">
                    <input placeholder={tr(lang, 'التشخيص', 'Diagnosis')} value={visitForm.diagnosisTitle} onChange={(e) => setVisitForm({ ...visitForm, diagnosisTitle: e.target.value })} className="flex-1 px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                    <input placeholder="ICD" value={visitForm.diagnosisIcd} onChange={(e) => setVisitForm({ ...visitForm, diagnosisIcd: e.target.value })} className="w-20 px-2 py-2 rounded-lg border border-slate-300 text-sm font-data" />
                  </div>
                </div>
              </div>
              <div className="grid md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'الأعراض', 'Symptoms')}</label>
                  <textarea rows={2} value={visitForm.symptoms} onChange={(e) => setVisitForm({ ...visitForm, symptoms: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'الفحص الإكلينيكي', 'Clinical Examination')}</label>
                  <textarea rows={2} value={visitForm.clinicalExamination} onChange={(e) => setVisitForm({ ...visitForm, clinicalExamination: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
              </div>
              <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2.5 pt-2 border-t border-slate-100">
                <input placeholder="Sys BP" type="number" value={visitForm.sys} onChange={(e) => setVisitForm({ ...visitForm, sys: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                <input placeholder="Dia BP" type="number" value={visitForm.dia} onChange={(e) => setVisitForm({ ...visitForm, dia: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                <input placeholder="HR bpm" type="number" value={visitForm.hr} onChange={(e) => setVisitForm({ ...visitForm, hr: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                <input placeholder="Temp °C" type="number" step="0.1" value={visitForm.temp} onChange={(e) => setVisitForm({ ...visitForm, temp: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                <input placeholder="RR" type="number" value={visitForm.rr} onChange={(e) => setVisitForm({ ...visitForm, rr: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                <input placeholder="SpO2 %" type="number" value={visitForm.spo2} onChange={(e) => setVisitForm({ ...visitForm, spo2: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                <input placeholder="Weight kg" type="number" step="0.1" value={visitForm.wt} onChange={(e) => setVisitForm({ ...visitForm, wt: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                <input placeholder="Height cm" type="number" step="0.1" value={visitForm.ht} onChange={(e) => setVisitForm({ ...visitForm, ht: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
              </div>
              <div className="grid md:grid-cols-3 gap-4">
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'خطة العلاج', 'Treatment Plan')}</label>
                  <textarea rows={2} value={visitForm.treatmentPlan} onChange={(e) => setVisitForm({ ...visitForm, treatmentPlan: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'ملاحظات الطبيب', 'Doctor Notes')}</label>
                  <textarea rows={2} value={visitForm.doctorNotes} onChange={(e) => setVisitForm({ ...visitForm, doctorNotes: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'موعد المتابعة القادم (اختياري)', 'Follow-up Date')}</label>
                  <input type="date" value={visitForm.followUpDate} onChange={(e) => setVisitForm({ ...visitForm, followUpDate: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm font-data" />
                </div>
              </div>
              <div className="flex gap-2">
                <button type="submit" className="px-5 py-2 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer">
                  {tr(lang, 'حفظ الزيارة في السجل', 'Save Clinical Visit')}
                </button>
                <button type="button" onClick={() => setShowNewVisit(false)} className="px-4 py-2 rounded-lg border border-slate-300 text-sm cursor-pointer">
                  {tr(lang, 'إلغاء', 'Cancel')}
                </button>
              </div>
            </form>
          )}

          {/* Segmented EMR Tabs */}
          <div className="flex flex-wrap gap-1 p-1 bg-slate-200/70 rounded-xl w-fit">
            {[
              { key: 'timeline', icon: FileText, label: tr(lang, 'السجل الزمني للزيارات', 'Timeline & Visits') },
              { key: 'history', icon: ShieldAlert, label: tr(lang, 'التاريخ المرضي', 'Medical History') },
              { key: 'vitals', icon: Activity, label: tr(lang, 'العلامات الحيوية', 'Vital Signs') },
              { key: 'prescriptions', icon: Pill, label: tr(lang, 'الروشتات', 'Prescriptions') },
              { key: 'labs', icon: FlaskConical, label: tr(lang, 'التحاليل والمرفقات', 'Labs & Files') },
            ].map((t) => (
              <button
                key={t.key}
                onClick={() => setTab(t.key as EmrTab)}
                className={`inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-semibold transition-colors whitespace-nowrap cursor-pointer ${
                  tab === t.key ? 'bg-white text-[#153B5B] shadow-sm' : 'text-slate-600 hover:text-[#153B5B]'
                }`}
              >
                <t.icon className="w-3.5 h-3.5" />
                {t.label}
              </button>
            ))}
          </div>

          {tab === 'timeline' && (
            <div className="space-y-4">
              {(bundle.visits ?? []).length === 0 ? (
                <div className="bg-white border border-slate-200 rounded-2xl p-8 text-center text-sm text-slate-500">
                  {tr(lang, 'لا توجد زيارات مسجلة بعد لهذا المريض.', 'No clinical visits recorded for this patient yet.')}
                </div>
              ) : (
                (bundle.visits ?? []).map((v) => {
                  const visitDx = (bundle.diagnoses ?? []).filter((d) => d.visitId === v.id);
                  const visitVitals = (bundle.vitalSigns ?? []).find((vs) => vs.visitId === v.id);
                  return (
                    <div key={v.id} className="bg-white border border-slate-200 rounded-2xl p-6 space-y-4">
                      <div className="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
                        <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                          <span className="font-data font-semibold text-[#153B5B]">{v.visitCode}</span>
                          <span>·</span>
                          <span className="font-data">{formatDateTime(v.visitDate, lang)}</span>
                          <span>·</span>
                          <span className="inline-flex items-center gap-1 text-[#2B897E]">
                            <Lock className="w-3 h-3" />
                            {tr(lang, 'سجل محفوظ', 'Preserved')}
                          </span>
                        </div>
                        {v.followUpDate && (
                          <span className="text-xs font-medium text-[#2584B5] font-data">
                            {tr(lang, 'متابعة: ', 'Follow-up: ')}
                            {formatShortDate(v.followUpDate, lang)}
                          </span>
                        )}
                      </div>

                      <div>
                        <h4 className="text-base font-bold text-[#153B5B] mb-1">{v.chiefComplaint}</h4>
                        {visitDx.length > 0 && (
                          <p className="text-xs font-semibold text-[#2B897E]">
                            {tr(lang, 'التشخيص: ', 'Diagnosis: ')}
                            {visitDx.map((d) => `${d.title}${d.icdCode ? ` (${d.icdCode})` : ''}`).join(' · ')}
                          </p>
                        )}
                      </div>

                      {visitVitals && (
                        <div className="flex flex-wrap gap-x-6 gap-y-1 text-xs text-slate-600 font-data bg-[#F7FAFC] px-4 py-2.5 rounded-lg">
                          <span>BP: {visitVitals.bloodPressureSystolic ?? '—'}/{visitVitals.bloodPressureDiastolic ?? '—'}</span>
                          <span>HR: {visitVitals.heartRate ?? '—'} bpm</span>
                          <span>Temp: {visitVitals.temperatureC ?? '—'} °C</span>
                          <span>SpO2: {visitVitals.oxygenSaturation ?? '—'}%</span>
                          <span>BMI: {visitVitals.bmi ?? '—'}</span>
                        </div>
                      )}

                      <div className="grid md:grid-cols-2 gap-4 text-sm text-slate-700">
                        {v.symptoms && (
                          <div>
                            <p className="text-xs font-semibold text-slate-500 mb-0.5">{tr(lang, 'الأعراض', 'Symptoms')}</p>
                            <p>{v.symptoms}</p>
                          </div>
                        )}
                        {v.clinicalExamination && (
                          <div>
                            <p className="text-xs font-semibold text-slate-500 mb-0.5">{tr(lang, 'الفحص الإكلينيكي', 'Examination')}</p>
                            <p>{v.clinicalExamination}</p>
                          </div>
                        )}
                        {v.treatmentPlan && (
                          <div>
                            <p className="text-xs font-semibold text-slate-500 mb-0.5">{tr(lang, 'خطة العلاج', 'Treatment Plan')}</p>
                            <p>{v.treatmentPlan}</p>
                          </div>
                        )}
                        {v.doctorNotes && (
                          <div>
                            <p className="text-xs font-semibold text-slate-500 mb-0.5">{tr(lang, 'ملاحظات الطبيب', 'Doctor Notes')}</p>
                            <p>{v.doctorNotes}</p>
                          </div>
                        )}
                      </div>

                      {/* Immutable Addendums */}
                      {(v.addendumsJson ?? []).length > 0 && (
                        <div className="pt-3 border-t border-slate-100 space-y-2">
                          <p className="text-xs font-semibold text-slate-500">{tr(lang, 'ملحقات الزيارة (سجل التدقيق)', 'Visit Addendums (Audit Preserved)')}</p>
                          {(v.addendumsJson ?? []).map((ad) => (
                            <div key={ad.id} className="text-xs bg-slate-50 rounded-lg px-3.5 py-2.5 border border-slate-100">
                              <p className="text-[#153B5B]">{ad.note}</p>
                              <p className="text-slate-400 font-data mt-1">{ad.authorName} · {formatDateTime(ad.createdAt, lang)}</p>
                            </div>
                          ))}
                        </div>
                      )}

                      {addendumVisitId === v.id ? (
                        <div className="flex gap-2 pt-2">
                          <input
                            value={addendumText}
                            onChange={(e) => setAddendumText(e.target.value)}
                            placeholder={tr(lang, 'اكتب ملاحظة ملحقة بدون تعديل الزيارة الأصلية...', 'Write an addendum without altering the original visit...')}
                            className="flex-1 px-3 py-2 rounded-lg border border-slate-300 text-xs"
                          />
                          <button
                            onClick={() => handleAddAddendum(v.id)}
                            className="px-3.5 py-2 rounded-lg bg-[#153B5B] text-white text-xs font-semibold cursor-pointer"
                          >
                            {tr(lang, 'حفظ الملحق', 'Append')}
                          </button>
                          <button
                            onClick={() => setAddendumVisitId(null)}
                            className="px-3 py-2 rounded-lg border border-slate-300 text-xs cursor-pointer"
                          >
                            {tr(lang, 'إلغاء', 'Cancel')}
                          </button>
                        </div>
                      ) : (
                        <button
                          onClick={() => setAddendumVisitId(v.id)}
                          className="text-xs font-semibold text-[#2584B5] hover:text-[#153B5B] cursor-pointer"
                        >
                          {tr(lang, '+ إضافة ملحق طبي للزيارة', '+ Append Clinical Addendum')}
                        </button>
                      )}
                    </div>
                  );
                })
              )}
            </div>
          )}

          {tab === 'history' && (
            <form onSubmit={handleSaveHistory} className="bg-white border border-slate-200 rounded-2xl p-6 space-y-4">
              <div className="grid md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'الأمراض المزمنة', 'Chronic Conditions')}</label>
                  <textarea rows={2} value={historyDraft.chronicConditions} onChange={(e) => setHistoryDraft({ ...historyDraft, chronicConditions: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'الأمراض السابقة', 'Previous Diseases')}</label>
                  <textarea rows={2} value={historyDraft.previousDiseases} onChange={(e) => setHistoryDraft({ ...historyDraft, previousDiseases: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'الحساسية الدوائية والغذائية', 'Allergies')}</label>
                  <textarea rows={2} value={historyDraft.allergies} onChange={(e) => setHistoryDraft({ ...historyDraft, allergies: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'الأدوية الحالية', 'Current Medications')}</label>
                  <textarea rows={2} value={historyDraft.currentMedications} onChange={(e) => setHistoryDraft({ ...historyDraft, currentMedications: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'العمليات الجراحية السابقة', 'Previous Surgeries')}</label>
                  <textarea rows={2} value={historyDraft.previousSurgeries} onChange={(e) => setHistoryDraft({ ...historyDraft, previousSurgeries: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'التاريخ العائلي', 'Family Medical History')}</label>
                  <textarea rows={2} value={historyDraft.familyHistory} onChange={(e) => setHistoryDraft({ ...historyDraft, familyHistory: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
              </div>
              <div className="grid md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'حالة التدخين', 'Smoking Status')}</label>
                  <select value={historyDraft.smokingStatus} onChange={(e) => setHistoryDraft({ ...historyDraft, smokingStatus: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm bg-white">
                    <option value="not_collected">{tr(lang, 'غير محدد', 'Not Collected')}</option>
                    <option value="never">{tr(lang, 'غير مدخن', 'Never')}</option>
                    <option value="former">{tr(lang, 'مدخن سابق', 'Former')}</option>
                    <option value="current">{tr(lang, 'مدخن حالياً', 'Current')}</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">{tr(lang, 'ملاحظات إضافية', 'Additional Notes')}</label>
                  <input value={historyDraft.additionalNotes} onChange={(e) => setHistoryDraft({ ...historyDraft, additionalNotes: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                </div>
              </div>
              <button type="submit" className="px-6 py-2.5 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer">
                {tr(lang, 'حفظ التاريخ المرضي', 'Save Medical History')}
              </button>
            </form>
          )}

          {tab === 'vitals' && (
            <div className="space-y-5">
              <form onSubmit={handleSaveVitals} className="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                <h4 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'تسجيل قراءات جديدة', 'Log Vital Signs')}</h4>
                <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2.5">
                  <input placeholder="Sys BP" type="number" value={vitalForm.sys} onChange={(e) => setVitalForm({ ...vitalForm, sys: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                  <input placeholder="Dia BP" type="number" value={vitalForm.dia} onChange={(e) => setVitalForm({ ...vitalForm, dia: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                  <input placeholder="HR" type="number" value={vitalForm.hr} onChange={(e) => setVitalForm({ ...vitalForm, hr: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                  <input placeholder="Temp" type="number" step="0.1" value={vitalForm.temp} onChange={(e) => setVitalForm({ ...vitalForm, temp: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                  <input placeholder="RR" type="number" value={vitalForm.rr} onChange={(e) => setVitalForm({ ...vitalForm, rr: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                  <input placeholder="SpO2%" type="number" value={vitalForm.spo2} onChange={(e) => setVitalForm({ ...vitalForm, spo2: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                  <input placeholder="kg" type="number" step="0.1" value={vitalForm.wt} onChange={(e) => setVitalForm({ ...vitalForm, wt: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                  <input placeholder="cm" type="number" step="0.1" value={vitalForm.ht} onChange={(e) => setVitalForm({ ...vitalForm, ht: e.target.value })} className="px-2.5 py-2 rounded border border-slate-300 text-xs font-data" />
                </div>
                <button type="submit" className="px-4 py-2 rounded-lg bg-[#153B5B] text-white text-xs font-semibold cursor-pointer">
                  {tr(lang, 'حفظ القراءة (يحسب مؤشر الكتلة تلقائياً)', 'Save Vitals (Auto BMI)')}
                </button>
              </form>

              {chartVitals.length > 0 && (
                <div className="bg-white border border-slate-200 rounded-2xl p-5">
                  <h4 className="text-sm font-bold text-[#153B5B] mb-4">{tr(lang, 'مخطط ضغط الدم والنبض', 'Blood Pressure & Heart Rate Trend')}</h4>
                  <div className="h-56">
                    <ResponsiveContainer width="100%" height="100%">
                      <LineChart data={chartVitals}>
                        <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" />
                        <XAxis dataKey="date" tick={{ fontSize: 11 }} />
                        <YAxis tick={{ fontSize: 11 }} />
                        <Tooltip />
                        <Line type="monotone" dataKey="systolic" stroke="#153B5B" strokeWidth={2} name="Systolic" />
                        <Line type="monotone" dataKey="diastolic" stroke="#2584B5" strokeWidth={2} name="Diastolic" />
                        <Line type="monotone" dataKey="heartRate" stroke="#36A89A" strokeWidth={2} name="HR" />
                      </LineChart>
                    </ResponsiveContainer>
                  </div>
                </div>
              )}

              <div className="bg-white border border-slate-200 rounded-2xl overflow-x-auto">
                <table className="w-full text-xs">
                  <thead className="bg-[#F7FAFC] border-b border-slate-200 text-slate-600">
                    <tr>
                      <th className="text-start py-2.5 px-4">{tr(lang, 'التاريخ', 'Date')}</th>
                      <th className="text-start py-2.5 px-4">BP</th>
                      <th className="text-start py-2.5 px-4">HR</th>
                      <th className="text-start py-2.5 px-4">Temp</th>
                      <th className="text-start py-2.5 px-4">SpO2</th>
                      <th className="text-start py-2.5 px-4">BMI</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 font-data">
                    {(bundle.vitalSigns ?? []).map((v) => (
                      <tr key={v.id}>
                        <td className="py-2.5 px-4">{formatDateTime(v.recordedAt, lang)}</td>
                        <td className="py-2.5 px-4">{v.bloodPressureSystolic ?? '—'}/{v.bloodPressureDiastolic ?? '—'}</td>
                        <td className="py-2.5 px-4">{v.heartRate ?? '—'}</td>
                        <td className="py-2.5 px-4">{v.temperatureC ?? '—'}</td>
                        <td className="py-2.5 px-4">{v.oxygenSaturation ?? '—'}%</td>
                        <td className="py-2.5 px-4">{v.bmi ?? '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          )}

          {tab === 'prescriptions' && (
            <div className="space-y-5">
              <form onSubmit={handleSaveRx} className="bg-white border border-slate-200 rounded-2xl p-6 space-y-4">
                <h4 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'إنشاء روشتة طبية جديدة', 'Create New Prescription')}</h4>
                {rxItems.map((item, idx) => (
                  <div key={idx} className="grid sm:grid-cols-5 gap-2.5">
                    <input placeholder={tr(lang, 'اسم الدواء', 'Medication')} value={item.medicationName} onChange={(e) => setRxItems((arr) => arr.map((x, i) => (i === idx ? { ...x, medicationName: e.target.value } : x)))} className="px-3 py-2 rounded-lg border border-slate-300 text-xs" />
                    <input placeholder={tr(lang, 'الجرعة', 'Dosage')} value={item.dosage} onChange={(e) => setRxItems((arr) => arr.map((x, i) => (i === idx ? { ...x, dosage: e.target.value } : x)))} className="px-3 py-2 rounded-lg border border-slate-300 text-xs" />
                    <input placeholder={tr(lang, 'التكرار', 'Frequency')} value={item.frequency} onChange={(e) => setRxItems((arr) => arr.map((x, i) => (i === idx ? { ...x, frequency: e.target.value } : x)))} className="px-3 py-2 rounded-lg border border-slate-300 text-xs" />
                    <input placeholder={tr(lang, 'المدة', 'Duration')} value={item.duration} onChange={(e) => setRxItems((arr) => arr.map((x, i) => (i === idx ? { ...x, duration: e.target.value } : x)))} className="px-3 py-2 rounded-lg border border-slate-300 text-xs" />
                    <input placeholder={tr(lang, 'إرشادات', 'Instructions')} value={item.instructions} onChange={(e) => setRxItems((arr) => arr.map((x, i) => (i === idx ? { ...x, instructions: e.target.value } : x)))} className="px-3 py-2 rounded-lg border border-slate-300 text-xs" />
                  </div>
                ))}
                <div className="flex flex-wrap items-center gap-3">
                  <button type="button" onClick={() => setRxItems((arr) => [...arr, { medicationName: '', dosage: '', frequency: '', duration: '', instructions: '' }])} className="text-xs font-semibold text-[#2584B5] cursor-pointer">
                    {tr(lang, '+ إضافة صنف دوائي آخر', '+ Add Medication Row')}
                  </button>
                </div>
                <input placeholder={tr(lang, 'إرشادات عامة للروشتة', 'General prescription instructions')} value={rxInstructions} onChange={(e) => setRxInstructions(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                <button type="submit" className="px-5 py-2 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer">
                  {tr(lang, 'إصدار وحفظ الروشتة', 'Issue Prescription')}
                </button>
              </form>

              {(bundle.prescriptions ?? []).map((rx) => (
                <div key={rx.id} className="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                  <div className="flex items-center justify-between text-xs text-slate-500">
                    <span className="font-data font-semibold text-[#153B5B]">{rx.prescriptionCode}</span>
                    <span className="font-data">{formatDateTime(rx.prescribedAt, lang)}</span>
                  </div>
                  <div className="divide-y divide-slate-100">
                    {rx.items.map((item) => (
                      <div key={item.id} className="py-2 flex flex-wrap justify-between gap-2 text-sm">
                        <span className="font-semibold text-[#153B5B]">{item.medicationName} — {item.dosage}</span>
                        <span className="text-xs text-slate-600">{item.frequency} · {item.duration}{item.instructions ? ` · ${item.instructions}` : ''}</span>
                      </div>
                    ))}
                  </div>
                  {rx.generalInstructions && <p className="text-xs text-slate-500">{rx.generalInstructions}</p>}
                </div>
              ))}
            </div>
          )}

          {tab === 'labs' && (
            <div className="space-y-5">
              <div className="grid lg:grid-cols-2 gap-5">
                <form onSubmit={handleAddLabOrder} className="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                  <h4 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'طلب تحليل مخبري', 'Request Lab Test')}</h4>
                  <div className="flex gap-2">
                    <input required placeholder={tr(lang, 'اسم التحليل (مثل HbA1c, CBC)', 'Test name (e.g., HbA1c, CBC)')} value={labOrderName} onChange={(e) => setLabOrderName(e.target.value)} className="flex-1 px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                    <button type="submit" className="px-4 py-2 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer">
                      {tr(lang, 'طلب', 'Order')}
                    </button>
                  </div>
                  <div className="divide-y divide-slate-100 text-xs pt-2">
                    {(bundle.labOrders ?? []).map((o) => (
                      <div key={o.id} className="py-2 flex justify-between">
                        <span className="font-semibold text-[#153B5B]">{o.testName}</span>
                        <span className="text-slate-500 font-data">{o.status} · {formatShortDate(o.requestedAt, lang)}</span>
                      </div>
                    ))}
                  </div>
                </form>

                <form onSubmit={handleAddLabResult} className="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                  <h4 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'تسجيل نتيجة تحليل', 'Record Lab Result')}</h4>
                  <div className="grid sm:grid-cols-2 gap-2.5">
                    <input required placeholder={tr(lang, 'اسم التحليل', 'Test Name')} value={labResultForm.testName} onChange={(e) => setLabResultForm({ ...labResultForm, testName: e.target.value })} className="px-3 py-2 rounded border border-slate-300 text-xs" />
                    <input required placeholder={tr(lang, 'النتيجة', 'Result Value')} value={labResultForm.resultValue} onChange={(e) => setLabResultForm({ ...labResultForm, resultValue: e.target.value })} className="px-3 py-2 rounded border border-slate-300 text-xs font-data" />
                    <input placeholder={tr(lang, 'الوحدة', 'Unit')} value={labResultForm.unit} onChange={(e) => setLabResultForm({ ...labResultForm, unit: e.target.value })} className="px-3 py-2 rounded border border-slate-300 text-xs font-data" />
                    <input placeholder={tr(lang, 'المعدل الطبيعي', 'Reference Range')} value={labResultForm.referenceRange} onChange={(e) => setLabResultForm({ ...labResultForm, referenceRange: e.target.value })} className="px-3 py-2 rounded border border-slate-300 text-xs font-data" />
                    <select value={labResultForm.flag} onChange={(e) => setLabResultForm({ ...labResultForm, flag: e.target.value })} className="px-3 py-2 rounded border border-slate-300 text-xs bg-white">
                      <option value="normal">{tr(lang, 'طبيعي', 'Normal')}</option>
                      <option value="high">{tr(lang, 'مرتفع', 'High')}</option>
                      <option value="low">{tr(lang, 'منخفض', 'Low')}</option>
                      <option value="critical">{tr(lang, 'حرج', 'Critical')}</option>
                    </select>
                    <input type="date" value={labResultForm.resultDate} onChange={(e) => setLabResultForm({ ...labResultForm, resultDate: e.target.value })} className="px-3 py-2 rounded border border-slate-300 text-xs font-data" />
                  </div>
                  <input placeholder={tr(lang, 'تعليق الطبيب', 'Doctor Comments')} value={labResultForm.doctorComments} onChange={(e) => setLabResultForm({ ...labResultForm, doctorComments: e.target.value })} className="w-full px-3 py-2 rounded border border-slate-300 text-xs" />
                  <button type="submit" className="px-4 py-2 rounded-lg bg-[#153B5B] text-white text-xs font-semibold cursor-pointer">
                    {tr(lang, 'حفظ النتيجة', 'Save Result')}
                  </button>
                </form>
              </div>

              <div className="bg-white border border-slate-200 rounded-2xl overflow-x-auto">
                <table className="w-full text-xs">
                  <thead className="bg-[#F7FAFC] border-b border-slate-200 text-slate-600">
                    <tr>
                      <th className="text-start py-3 px-4">{tr(lang, 'التحليل', 'Test')}</th>
                      <th className="text-start py-3 px-4">{tr(lang, 'النتيجة', 'Result')}</th>
                      <th className="text-start py-3 px-4">{tr(lang, 'المعدل الطبيعي', 'Reference')}</th>
                      <th className="text-start py-3 px-4">{tr(lang, 'التقييم', 'Flag')}</th>
                      <th className="text-start py-3 px-4">{tr(lang, 'التاريخ', 'Date')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {(bundle.labResults ?? []).map((r) => {
                      const fl = STATUS_LABELS[r.flag] ?? { ar: r.flag, en: r.flag, cls: 'text-slate-600' };
                      return (
                        <tr key={r.id}>
                          <td className="py-3 px-4 font-semibold text-[#153B5B]">{r.testName}</td>
                          <td className="py-3 px-4 font-data">{r.resultValue} {r.unit ?? ''}</td>
                          <td className="py-3 px-4 font-data text-slate-500">{r.referenceRange ?? '—'}</td>
                          <td className={`py-3 px-4 font-semibold ${fl.cls.replace(/bg-[^\s]+/g, '')}`}>{tr(lang, fl.ar, fl.en)}</td>
                          <td className="py-3 px-4 font-data text-slate-500">{formatShortDate(r.resultDate, lang)}</td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>

              {/* Secure Private Attachments */}
              <div className="bg-white border border-slate-200 rounded-2xl p-5 space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <h4 className="text-sm font-bold text-[#153B5B] flex items-center gap-2">
                    <Paperclip className="w-4 h-4 text-[#2584B5]" />
                    {tr(lang, 'المرفقات والتقارير الخاصة (محمية وغير عامة)', 'Private Medical Attachments')}
                  </h4>
                  <label className="px-4 py-2 rounded-lg border border-slate-300 hover:bg-slate-50 text-xs font-semibold text-[#153B5B] cursor-pointer">
                    {uploadingFile ? tr(lang, 'جارٍ الرفع...', 'Uploading...') : tr(lang, 'رفع PDF أو صورة', 'Upload PDF / Image')}
                    <input type="file" accept="application/pdf,image/jpeg,image/png,image/webp" onChange={handleFileUpload} className="hidden" disabled={uploadingFile} />
                  </label>
                </div>
                {(bundle.attachments ?? []).length === 0 ? (
                  <p className="text-xs text-slate-500">{tr(lang, 'لا توجد مرفقات محفوظة بعد.', 'No private documents uploaded yet.')}</p>
                ) : (
                  <div className="divide-y divide-slate-100">
                    {(bundle.attachments ?? []).map((att) => (
                      <div key={att.id} className="py-2.5 flex items-center justify-between gap-3 text-xs">
                        <div>
                          <p className="font-semibold text-[#153B5B]">{att.originalName}</p>
                          <p className="text-slate-500 font-data">{formatBytes(att.sizeBytes)} · {formatDateTime(att.createdAt, lang)}</p>
                        </div>
                        <button onClick={() => downloadAttachment(att)} className="inline-flex items-center gap-1 text-[#2584B5] font-semibold cursor-pointer">
                          <Download className="w-3.5 h-3.5" />
                          {tr(lang, 'تنزيل آمن', 'Download')}
                        </button>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </div>
          )}

          {/* Future-Ready AI Safeguard Notice */}
          <div className="p-4 rounded-xl border border-dashed border-slate-300 bg-white text-xs text-slate-600">
            <strong className="text-[#153B5B]">{tr(lang, 'ملاحظة الميزات الذكية المستقبلية: ', 'Future-Ready AI Module: ')}</strong>
            {tr(
              lang,
              'تم إيقاف أي تشخيص أو وصف علاجي آلي بالذكاء الاصطناعي التزاماً بالمعايير الطبية والخصوصية. لن يتم إرسال بيانات المرضى إلى أي خدمة خارجية بدون موافقة قانونية ومراجعة الطبيب.',
              'Automated AI diagnosis and prescribing are intentionally disabled. Patient records are never sent to external AI services without authorization and mandatory physician review.'
            )}
          </div>
        </>
      )}
    </div>
  );
}
