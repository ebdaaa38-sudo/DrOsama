import { useCallback, useEffect, useMemo, useState } from 'react';
import { Calendar, Plus, Clock, AlertCircle, Check } from 'lucide-react';
import { authFetch } from '../lib/firebase';
import { formatShortDate, STATUS_LABELS, tr, VISIT_TYPE_LABELS } from '../lib/i18n';
import type { Appointment, Lang, Patient } from '../lib/types';

interface AppointmentsModuleProps {
  lang: Lang;
  patients: Patient[];
  onSelectPatient?: (patientId: string) => void;
}

type ViewMode = 'daily' | 'weekly' | 'monthly';

export function AppointmentsModule({ lang, patients, onSelectPatient }: AppointmentsModuleProps) {
  const [appointments, setAppointments] = useState<Appointment[]>([]);
  const [loading, setLoading] = useState(true);
  const [viewMode, setViewMode] = useState<ViewMode>('weekly');
  const [statusFilter, setStatusFilter] = useState('all');
  const [showWaitingOnly, setShowWaitingOnly] = useState(false);
  const [anchorDate, setAnchorDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [error, setError] = useState('');
  const [feedback, setFeedback] = useState('');

  // New booking drawer state
  const [creating, setCreating] = useState(false);
  const [patientId, setPatientId] = useState('');
  const [patientName, setPatientName] = useState('');
  const [patientPhone, setPatientPhone] = useState('');
  const [bookingDate, setBookingDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [startTime, setStartTime] = useState('16:00');
  const [visitType, setVisitType] = useState<'consultation' | 'follow_up' | 'chronic_care'>('consultation');
  const [isWaitingList, setIsWaitingList] = useState(false);
  const [reason, setReason] = useState('');
  const [submitting, setSubmitting] = useState(false);

  // Reschedule state
  const [rescheduleTarget, setRescheduleTarget] = useState<Appointment | null>(null);
  const [newDate, setNewDate] = useState('');
  const [newTime, setNewTime] = useState('');

  const loadAppointments = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const qs = new URLSearchParams();
      if (statusFilter !== 'all') qs.set('status', statusFilter);
      const res = await authFetch(`/api/appointments?${qs.toString()}`);
      if (!res.ok) throw new Error('failed');
      const data = await res.json();
      setAppointments(data.appointments ?? []);
    } catch {
      setError(tr(lang, 'تعذر تحميل جدول المواعيد.', 'Unable to load appointments.'));
    } finally {
      setLoading(false);
    }
  }, [lang, statusFilter]);

  useEffect(() => {
    loadAppointments();
  }, [loadAppointments]);

  const dateBounds = useMemo(() => {
    const base = new Date(`${anchorDate}T00:00:00`);
    if (viewMode === 'daily') {
      return { from: anchorDate, to: anchorDate };
    }
    if (viewMode === 'weekly') {
      const end = new Date(base);
      end.setDate(end.getDate() + 6);
      return { from: base.toISOString().slice(0, 10), to: end.toISOString().slice(0, 10) };
    }
    const y = base.getFullYear();
    const m = base.getMonth();
    const first = new Date(y, m, 1).toISOString().slice(0, 10);
    const last = new Date(y, m + 1, 0).toISOString().slice(0, 10);
    return { from: first, to: last };
  }, [anchorDate, viewMode]);

  const visibleAppointments = useMemo(() => {
    return appointments.filter((a) => {
      if (showWaitingOnly && !a.isWaitingList) return false;
      if (!showWaitingOnly && a.appointmentDate < dateBounds.from) return false;
      if (!showWaitingOnly && a.appointmentDate > dateBounds.to) return false;
      return true;
    });
  }, [appointments, dateBounds, showWaitingOnly]);

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    setError('');
    setFeedback('');
    try {
      const res = await authFetch('/api/appointments', {
        method: 'POST',
        body: JSON.stringify({
          patientId: patientId || null,
          patientName: patientName.trim(),
          patientPhone: patientPhone.trim(),
          appointmentDate: bookingDate,
          startTime,
          visitType,
          status: 'confirmed',
          isWaitingList,
          reason: reason.trim(),
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        setError(data.error || tr(lang, 'تعذر إضافة الموعد.', 'Unable to create appointment.'));
        return;
      }
      setCreating(false);
      setPatientId('');
      setPatientName('');
      setPatientPhone('');
      setReason('');
      setFeedback(tr(lang, 'تم تسجيل الموعد بنجاح.', 'Appointment scheduled.'));
      await loadAppointments();
    } catch {
      setError(tr(lang, 'خطأ في الاتصال.', 'Network error.'));
    } finally {
      setSubmitting(false);
    }
  };

  const updateStatus = async (id: string, status: Appointment['status'], extra?: Record<string, unknown>) => {
    setError('');
    setFeedback('');
    try {
      const res = await authFetch(`/api/appointments/${id}`, {
        method: 'PATCH',
        body: JSON.stringify({ status, ...extra }),
      });
      const data = await res.json();
      if (!res.ok) {
        setError(data.error || tr(lang, 'تعذر تحديث الموعد.', 'Unable to update appointment.'));
        return;
      }
      await loadAppointments();
    } catch {
      setError(tr(lang, 'خطأ أثناء تحديث الحالة.', 'Update failed.'));
    }
  };

  const handleReschedule = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!rescheduleTarget) return;
    setError('');
    try {
      const res = await authFetch(`/api/appointments/${rescheduleTarget.id}`, {
        method: 'PATCH',
        body: JSON.stringify({
          appointmentDate: newDate,
          startTime: newTime,
          isWaitingList: false,
          status: 'confirmed',
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        setError(data.error || tr(lang, 'تعذر إعادة الجدولة.', 'Unable to reschedule.'));
        return;
      }
      setRescheduleTarget(null);
      setFeedback(tr(lang, 'تم تحديث موعد الحجز.', 'Appointment rescheduled.'));
      await loadAppointments();
    } catch {
      setError(tr(lang, 'حدث خطأ أثناء إعادة الجدولة.', 'Reschedule error.'));
    }
  };

  const handlePickPatient = (id: string) => {
    setPatientId(id);
    const p = patients.find((x) => x.id === id);
    if (p) {
      setPatientName(p.fullName);
      setPatientPhone(p.phone);
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-xl font-bold text-[#153B5B]">
            {tr(lang, 'إدارة المواعيد وجدول العيادة', 'Appointment Scheduling')}
          </h2>
          <p className="text-xs text-slate-500 mt-1">
            {tr(lang, 'مع منع الحجز المزدوج تلقائياً وإدارة قائمة الانتظار.', 'Database-enforced conflict prevention and waiting list management.')}
          </p>
        </div>
        <button
          onClick={() => setCreating((v) => !v)}
          className="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-[#153B5B] hover:bg-[#0F2B44] text-white text-sm font-semibold whitespace-nowrap cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          {tr(lang, 'حجز موعد جديد', 'New Appointment')}
        </button>
      </div>

      {error && (
        <div className="flex items-center gap-2 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs">
          <AlertCircle className="w-4 h-4 shrink-0" />
          {error}
        </div>
      )}
      {feedback && (
        <div className="flex items-center gap-2 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs">
          <Check className="w-4 h-4 shrink-0" />
          {feedback}
        </div>
      )}

      {/* New Appointment Form */}
      {creating && (
        <form onSubmit={handleCreate} className="bg-white border border-slate-200 rounded-2xl p-6 space-y-4">
          <h3 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'إضافة موعد جديد', 'Schedule New Appointment')}</h3>
          <div className="grid sm:grid-cols-3 gap-4">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">{tr(lang, 'ربط بمريض مسجل (اختياري)', 'Link Registered Patient')}</label>
              <select
                value={patientId}
                onChange={(e) => handlePickPatient(e.target.value)}
                className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm bg-white"
              >
                <option value="">{tr(lang, '— مريض جديد / إدخال يدوي —', '— Manual Entry —')}</option>
                {patients.map((p) => (
                  <option key={p.id} value={p.id}>
                    {p.patientCode} · {p.fullName}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">{tr(lang, 'اسم المريض *', 'Patient Name *')}</label>
              <input
                required
                value={patientName}
                onChange={(e) => setPatientName(e.target.value)}
                className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">{tr(lang, 'رقم الهاتف *', 'Phone *')}</label>
              <input
                required
                value={patientPhone}
                onChange={(e) => setPatientPhone(e.target.value)}
                className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm font-data"
              />
            </div>
          </div>
          <div className="grid sm:grid-cols-4 gap-4">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">{tr(lang, 'التاريخ *', 'Date *')}</label>
              <input
                type="date"
                required
                value={bookingDate}
                onChange={(e) => setBookingDate(e.target.value)}
                className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm font-data"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">{tr(lang, 'الوقت *', 'Start Time *')}</label>
              <input
                type="time"
                required
                value={startTime}
                onChange={(e) => setStartTime(e.target.value)}
                className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm font-data"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">{tr(lang, 'نوع الزيارة', 'Visit Type')}</label>
              <select
                value={visitType}
                onChange={(e) => setVisitType(e.target.value as 'consultation' | 'follow_up' | 'chronic_care')}
                className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm bg-white"
              >
                <option value="consultation">{tr(lang, 'استشارة', 'Consultation')}</option>
                <option value="follow_up">{tr(lang, 'متابعة', 'Follow-Up')}</option>
                <option value="chronic_care">{tr(lang, 'أمراض مزمنة', 'Chronic Care')}</option>
              </select>
            </div>
            <div className="flex items-end pb-2">
              <label className="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                <input
                  type="checkbox"
                  checked={isWaitingList}
                  onChange={(e) => setIsWaitingList(e.target.checked)}
                />
                {tr(lang, 'إضافة لقائمة الانتظار', 'Waiting List')}
              </label>
            </div>
          </div>
          <div className="flex items-center gap-3">
            <button
              type="submit"
              disabled={submitting}
              className="px-5 py-2 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer disabled:opacity-60"
            >
              {submitting ? tr(lang, 'جارٍ الحفظ...', 'Saving...') : tr(lang, 'حفظ الموعد', 'Save Appointment')}
            </button>
            <button
              type="button"
              onClick={() => setCreating(false)}
              className="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-sm cursor-pointer"
            >
              {tr(lang, 'إلغاء', 'Cancel')}
            </button>
          </div>
        </form>
      )}

      {/* Toolbar: View Mode + Anchor Date + Status Filter */}
      <div className="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2">
          <div className="inline-flex items-center p-1 bg-slate-100 rounded-lg">
            {(['daily', 'weekly', 'monthly'] as ViewMode[]).map((mode) => (
              <button
                key={mode}
                onClick={() => {
                  setShowWaitingOnly(false);
                  setViewMode(mode);
                }}
                className={`px-3 py-1.5 rounded-md text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap ${
                  !showWaitingOnly && viewMode === mode ? 'bg-white text-[#153B5B] shadow-sm' : 'text-slate-600'
                }`}
              >
                {mode === 'daily'
                  ? tr(lang, 'يومي', 'Daily')
                  : mode === 'weekly'
                  ? tr(lang, 'أسبوعي', 'Weekly')
                  : tr(lang, 'شهري', 'Monthly')}
              </button>
            ))}
            <button
              onClick={() => setShowWaitingOnly(true)}
              className={`px-3 py-1.5 rounded-md text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap ${
                showWaitingOnly ? 'bg-white text-amber-800 shadow-sm' : 'text-slate-600'
              }`}
            >
              {tr(lang, 'قائمة الانتظار', 'Waiting List')}
            </button>
          </div>
          <input
            type="date"
            value={anchorDate}
            onChange={(e) => setAnchorDate(e.target.value)}
            className="px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-data bg-white"
          />
        </div>
        <select
          value={statusFilter}
          onChange={(e) => setStatusFilter(e.target.value)}
          className="px-3 py-1.5 rounded-lg border border-slate-300 text-xs bg-white"
        >
          <option value="all">{tr(lang, 'كل الحالات', 'All Statuses')}</option>
          <option value="pending">{tr(lang, 'قيد الانتظار', 'Pending')}</option>
          <option value="confirmed">{tr(lang, 'مؤكد', 'Confirmed')}</option>
          <option value="checked_in">{tr(lang, 'حضر للعيادة', 'Checked In')}</option>
          <option value="in_progress">{tr(lang, 'قيد الكشف', 'In Progress')}</option>
          <option value="completed">{tr(lang, 'مكتمل', 'Completed')}</option>
          <option value="cancelled">{tr(lang, 'ملغي', 'Cancelled')}</option>
          <option value="no_show">{tr(lang, 'لم يحضر', 'No Show')}</option>
        </select>
      </div>

      {/* Appointments Table */}
      <div className="bg-white border border-slate-200 rounded-2xl overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-[#F7FAFC] border-b border-slate-200 text-xs text-slate-600">
              <tr>
                <th className="text-start py-3 px-4 font-semibold">{tr(lang, 'الموعد', 'Date & Time')}</th>
                <th className="text-start py-3 px-4 font-semibold">{tr(lang, 'المريض', 'Patient')}</th>
                <th className="text-start py-3 px-4 font-semibold">{tr(lang, 'النوع', 'Visit Type')}</th>
                <th className="text-start py-3 px-4 font-semibold">{tr(lang, 'الحالة', 'Status')}</th>
                <th className="text-end py-3 px-4 font-semibold">{tr(lang, 'إجراءات', 'Actions')}</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <tr>
                  <td colSpan={5} className="py-10 text-center text-xs text-slate-500">
                    {tr(lang, 'جارٍ تحميل المواعيد...', 'Loading schedule...')}
                  </td>
                </tr>
              ) : visibleAppointments.length === 0 ? (
                <tr>
                  <td colSpan={5} className="py-10 text-center text-xs text-slate-500">
                    <Calendar className="w-7 h-7 mx-auto text-slate-300 mb-2" />
                    {tr(lang, 'لا توجد مواعيد في هذه الفترة.', 'No appointments in this range.')}
                  </td>
                </tr>
              ) : (
                visibleAppointments.map((a) => {
                  const st = STATUS_LABELS[a.status] ?? { ar: a.status, en: a.status, cls: 'text-slate-700' };
                  const vt = VISIT_TYPE_LABELS[a.visitType] ?? { ar: a.visitType, en: a.visitType };
                  return (
                    <tr key={a.id} className="hover:bg-[#F7FAFC]/80">
                      <td className="py-3 px-4 whitespace-nowrap">
                        <div className="font-data text-xs font-semibold text-[#153B5B]">
                          {formatShortDate(a.appointmentDate, lang)}
                        </div>
                        <div className="font-data text-xs text-slate-500 flex items-center gap-1 mt-0.5">
                          <Clock className="w-3 h-3" />
                          {a.startTime} – {a.endTime}
                        </div>
                      </td>
                      <td className="py-3 px-4">
                        {a.patientId && onSelectPatient ? (
                          <button
                            onClick={() => onSelectPatient(a.patientId!)}
                            className="font-semibold text-[#153B5B] hover:text-[#2584B5] text-start cursor-pointer"
                          >
                            {a.patientNameSnapshot}
                          </button>
                        ) : (
                          <span className="font-semibold text-[#153B5B]">{a.patientNameSnapshot}</span>
                        )}
                        <div className="text-xs text-slate-500 font-data mt-0.5">
                          {a.patientPhoneSnapshot} · {a.bookingCode}
                        </div>
                      </td>
                      <td className="py-3 px-4 text-xs text-slate-600">
                        {tr(lang, vt.ar, vt.en)}
                        {a.isWaitingList && (
                          <span className="block text-amber-700 font-semibold mt-0.5">
                            {tr(lang, 'قائمة انتظار', 'Waiting List')}
                          </span>
                        )}
                      </td>
                      <td className="py-3 px-4 text-xs font-semibold">
                        <span className={st.cls.replace(/bg-[^\s]+/g, '').trim()}>{tr(lang, st.ar, st.en)}</span>
                      </td>
                      <td className="py-3 px-4 text-end">
                        <div className="inline-flex flex-wrap justify-end gap-1.5">
                          {a.status === 'pending' && (
                            <button
                              onClick={() => updateStatus(a.id, 'confirmed')}
                              className="px-2.5 py-1 rounded text-xs font-medium border border-[#2584B5] text-[#2584B5] hover:bg-[#2584B5]/10 cursor-pointer"
                            >
                              {tr(lang, 'تأكيد', 'Confirm')}
                            </button>
                          )}
                          {a.status === 'confirmed' && (
                            <button
                              onClick={() => updateStatus(a.id, 'checked_in')}
                              className="px-2.5 py-1 rounded text-xs font-medium border border-[#36A89A] text-[#2B897E] hover:bg-[#36A89A]/10 cursor-pointer"
                            >
                              {tr(lang, 'تسجيل حضور', 'Check In')}
                            </button>
                          )}
                          {(a.status === 'checked_in' || a.status === 'in_progress') && (
                            <button
                              onClick={() => updateStatus(a.id, a.status === 'checked_in' ? 'in_progress' : 'completed')}
                              className="px-2.5 py-1 rounded text-xs font-medium bg-[#153B5B] text-white cursor-pointer"
                            >
                              {a.status === 'checked_in'
                                ? tr(lang, 'بدء الكشف', 'Start Visit')
                                : tr(lang, 'إنهاء', 'Complete')}
                            </button>
                          )}
                          {a.status !== 'completed' && a.status !== 'cancelled' && (
                            <>
                              <button
                                onClick={() => {
                                  setRescheduleTarget(a);
                                  setNewDate(a.appointmentDate);
                                  setNewTime(a.startTime);
                                }}
                                className="px-2.5 py-1 rounded text-xs border border-slate-300 text-slate-600 hover:bg-slate-100 cursor-pointer"
                              >
                                {tr(lang, 'تعديل الموعد', 'Reschedule')}
                              </button>
                              <button
                                onClick={() => updateStatus(a.id, 'cancelled')}
                                className="px-2.5 py-1 rounded text-xs text-rose-700 hover:bg-rose-50 cursor-pointer"
                              >
                                {tr(lang, 'إلغاء', 'Cancel')}
                              </button>
                            </>
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Inline Reschedule Panel */}
      {rescheduleTarget && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 flex items-center justify-center p-4">
          <form onSubmit={handleReschedule} className="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 space-y-4">
            <h3 className="text-base font-bold text-[#153B5B]">
              {tr(lang, 'إعادة جدولة الموعد', 'Reschedule Appointment')}
            </h3>
            <p className="text-xs text-slate-600">{rescheduleTarget.patientNameSnapshot}</p>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold mb-1">{tr(lang, 'التاريخ الجديد', 'New Date')}</label>
                <input
                  type="date"
                  required
                  value={newDate}
                  onChange={(e) => setNewDate(e.target.value)}
                  className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm font-data"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold mb-1">{tr(lang, 'الوقت الجديد', 'New Time')}</label>
                <input
                  type="time"
                  required
                  value={newTime}
                  onChange={(e) => setNewTime(e.target.value)}
                  className="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm font-data"
                />
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button
                type="button"
                onClick={() => setRescheduleTarget(null)}
                className="px-4 py-2 rounded-lg border border-slate-300 text-xs font-semibold cursor-pointer"
              >
                {tr(lang, 'إلغاء', 'Cancel')}
              </button>
              <button
                type="submit"
                className="px-4 py-2 rounded-lg bg-[#153B5B] text-white text-xs font-semibold cursor-pointer"
              >
                {tr(lang, 'حفظ الموعد الجديد', 'Save New Slot')}
              </button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}
