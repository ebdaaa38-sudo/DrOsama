import { useCallback, useEffect, useState } from 'react';
import {
  LayoutDashboard,
  Users,
  Calendar,
  Clock,
  MessageSquare,
  Settings,
  Globe,
  LogOut,
  Menu,
  X,
  Search,
  UserPlus,
  AlertCircle,
  CheckCircle2,
  Home,
} from 'lucide-react';
import {
  ResponsiveContainer,
  BarChart,
  Bar,
  XAxis,
  YAxis,
  Tooltip,
  CartesianGrid,
} from 'recharts';
import { authFetch } from '../lib/firebase';
import { formatDateTime, formatShortDate, ROLE_LABELS, STATUS_LABELS, tr } from '../lib/i18n';
import type {
  Appointment,
  Branch,
  ClinicRole,
  Doctor,
  FollowUpRecord,
  Lang,
  Patient,
  Profile,
} from '../lib/types';
import { AppointmentsModule } from './AppointmentsModule';
import { EmrPatientView } from './EmrPatientView';
import { MessagingPanel } from './MessagingPanel';

interface ClinicDashboardProps {
  lang: Lang;
  onToggleLang: () => void;
  profile: Profile;
  onGoPublic: () => void;
  onSignOut: () => Promise<void>;
  onClinicUpdated: () => void;
}

type Section = 'overview' | 'patients' | 'appointments' | 'followups' | 'messages' | 'admin';

export function ClinicDashboard({
  lang,
  onToggleLang,
  profile,
  onGoPublic,
  onSignOut,
  onClinicUpdated,
}: ClinicDashboardProps) {
  const [section, setSection] = useState<Section>('overview');
  const [selectedPatientId, setSelectedPatientId] = useState<string | null>(null);
  const [sidebarOpen, setSidebarOpen] = useState(false);

  const isReception = profile.roleCode === 'receptionist';
  const isSuperAdmin = profile.roleCode === 'super_admin';

  // Overview state
  const [overview, setOverview] = useState<{
    stats: Record<string, number | null>;
    todaySchedule: Appointment[];
    pendingRequests: Appointment[];
    recentPatients: Patient[];
    recentVisits: Array<{ id: string; visitCode: string; patientId: string; patientName: string; visitDate: string; chiefComplaint: string }>;
    followUpReminders: FollowUpRecord[];
    charts: {
      appointmentsTrend: Array<{ date: string; count: number }>;
      statusDistribution: Array<{ status: string; value: number }>;
    };
  } | null>(null);

  // Patients state
  const [patients, setPatients] = useState<Patient[]>([]);
  const [patientQuery, setPatientQuery] = useState('');
  const [patientClassFilter, setPatientClassFilter] = useState('all');
  const [showRegister, setShowRegister] = useState(false);
  const [dupMatches, setDupMatches] = useState<Patient[]>([]);
  const [regForm, setRegForm] = useState({
    fullName: '',
    dateOfBirth: '',
    gender: 'unspecified',
    phone: '',
    email: '',
    address: '',
    emergencyContactName: '',
    emergencyContactPhone: '',
    nationalIdLast4: '',
    classification: 'new',
  });
  const [regError, setRegError] = useState('');
  const [regSuccess, setRegSuccess] = useState('');

  // Follow-ups state
  const [followUps, setFollowUps] = useState<FollowUpRecord[]>([]);

  // Admin state
  const [adminData, setAdminData] = useState<{
    users: Profile[];
    doctors: Doctor[];
    branches: Branch[];
    auditLogs: Array<{ id: string; actorEmail: string; actorRole: string; action: string; entityType: string; createdAt: string }>;
    inquiries: Array<{ id: string; fullName: string; phone: string; message: string; status: string; createdAt: string }>;
  } | null>(null);
  const [adminNotice, setAdminNotice] = useState('');

  const [doctorEdit, setDoctorEdit] = useState<{
    id: string;
    bioAr: string;
    bioEn: string;
    experiencePlaceholder: string;
    qualificationsText: string;
    achievementsText: string;
    consultationDurationMinutes: number;
  } | null>(null);

  const [branchEdit, setBranchEdit] = useState<{
    id: string;
    addressAr: string;
    addressEn: string;
    phone: string;
    whatsapp: string;
  } | null>(null);

  const loadOverview = useCallback(async () => {
    const res = await authFetch('/api/dashboard/stats');
    if (res.ok) setOverview(await res.json());
  }, []);

  const loadPatients = useCallback(async () => {
    const qs = new URLSearchParams();
    if (patientQuery.trim()) qs.set('q', patientQuery.trim());
    if (patientClassFilter !== 'all') qs.set('classification', patientClassFilter);
    const res = await authFetch(`/api/patients?${qs.toString()}`);
    if (res.ok) {
      const data = await res.json();
      setPatients(data.patients ?? []);
    }
  }, [patientQuery, patientClassFilter]);

  const loadFollowUps = useCallback(async () => {
    if (isReception) return;
    const res = await authFetch('/api/follow-ups');
    if (res.ok) {
      const data = await res.json();
      setFollowUps(data.followUps ?? []);
    }
  }, [isReception]);

  const loadAdmin = useCallback(async () => {
    if (!isSuperAdmin) return;
    const res = await authFetch('/api/admin/overview');
    if (res.ok) {
      const data = await res.json();
      setAdminData(data);
      const doc = data.doctors?.[0];
      if (doc) {
        setDoctorEdit((prev) =>
          prev ?? {
            id: doc.id,
            bioAr: doc.bioAr ?? '',
            bioEn: doc.bioEn ?? '',
            experiencePlaceholder: doc.experiencePlaceholder ?? '',
            qualificationsText: (doc.qualificationsPlaceholder ?? []).join('\n'),
            achievementsText: (doc.achievementsPlaceholder ?? []).join('\n'),
            consultationDurationMinutes: doc.consultationDurationMinutes ?? 30,
          }
        );
      }
      const br = data.branches?.[0];
      if (br) {
        setBranchEdit((prev) =>
          prev ?? {
            id: br.id,
            addressAr: br.addressAr ?? '',
            addressEn: br.addressEn ?? '',
            phone: br.phone ?? '',
            whatsapp: br.whatsapp ?? '',
          }
        );
      }
    }
  }, [isSuperAdmin]);

  useEffect(() => {
    loadOverview();
    loadPatients();
  }, [loadOverview, loadPatients]);

  useEffect(() => {
    if (section === 'followups') loadFollowUps();
    if (section === 'admin') loadAdmin();
  }, [section, loadFollowUps, loadAdmin]);

  const handleCheckDuplicates = async () => {
    setRegError('');
    const res = await authFetch('/api/patients/check-duplicates', {
      method: 'POST',
      body: JSON.stringify({
        phone: regForm.phone.trim(),
        email: regForm.email.trim(),
        nationalIdLast4: regForm.nationalIdLast4.trim(),
      }),
    });
    if (res.ok) {
      const data = await res.json();
      setDupMatches(data.matches ?? []);
    }
  };

  const handleRegisterPatient = async (e: React.FormEvent) => {
    e.preventDefault();
    setRegError('');
    setRegSuccess('');
    try {
      const res = await authFetch('/api/patients', {
        method: 'POST',
        body: JSON.stringify(regForm),
      });
      const data = await res.json();
      if (!res.ok) {
        setRegError(data.error || tr(lang, 'تعذر تسجيل المريض.', 'Unable to register patient.'));
        return;
      }
      setShowRegister(false);
      setDupMatches([]);
      setRegForm({
        fullName: '', dateOfBirth: '', gender: 'unspecified', phone: '', email: '',
        address: '', emergencyContactName: '', emergencyContactPhone: '', nationalIdLast4: '', classification: 'new',
      });
      setRegSuccess(tr(lang, `تم تسجيل المريض برقم ملف دائم: ${data.patient.patientCode}`, `Registered with permanent ID: ${data.patient.patientCode}`));
      await loadPatients();
      await loadOverview();
    } catch {
      setRegError(tr(lang, 'خطأ أثناء التسجيل.', 'Registration failed.'));
    }
  };

  const handleQuickAppointmentStatus = async (id: string, status: 'confirmed' | 'cancelled') => {
    const res = await authFetch(`/api/appointments/${id}`, {
      method: 'PATCH',
      body: JSON.stringify({ status }),
    });
    if (res.ok) loadOverview();
  };

  const handleFollowUpStatus = async (id: string, status: 'completed' | 'missed' | 'scheduled') => {
    const res = await authFetch(`/api/follow-ups/${id}`, {
      method: 'PATCH',
      body: JSON.stringify({ status, reminderSent: true }),
    });
    if (res.ok) {
      loadFollowUps();
      loadOverview();
    }
  };

  const handleRoleChange = async (profileId: string, roleCode: ClinicRole) => {
    const res = await authFetch(`/api/admin/users/${profileId}/role`, {
      method: 'PATCH',
      body: JSON.stringify({ roleCode }),
    });
    if (res.ok) {
      setAdminNotice(tr(lang, 'تم تحديث صلاحية المستخدم بنجاح.', 'User role updated.'));
      loadAdmin();
    }
  };

  const handleSaveDoctor = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!doctorEdit) return;
    const res = await authFetch(`/api/admin/doctors/${doctorEdit.id}`, {
      method: 'PATCH',
      body: JSON.stringify({
        bioAr: doctorEdit.bioAr,
        bioEn: doctorEdit.bioEn,
        experiencePlaceholder: doctorEdit.experiencePlaceholder,
        qualificationsPlaceholder: doctorEdit.qualificationsText.split('\n').map((s) => s.trim()).filter(Boolean),
        achievementsPlaceholder: doctorEdit.achievementsText.split('\n').map((s) => s.trim()).filter(Boolean),
        consultationDurationMinutes: Number(doctorEdit.consultationDurationMinutes),
      }),
    });
    if (res.ok) {
      setAdminNotice(tr(lang, 'تم تحديث بيانات الطبيب المعتمدة.', 'Doctor profile updated.'));
      onClinicUpdated();
      loadAdmin();
    }
  };

  const handleSaveBranch = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!branchEdit) return;
    const res = await authFetch(`/api/admin/branches/${branchEdit.id}`, {
      method: 'PATCH',
      body: JSON.stringify({
        addressAr: branchEdit.addressAr,
        addressEn: branchEdit.addressEn,
        phone: branchEdit.phone,
        whatsapp: branchEdit.whatsapp,
      }),
    });
    if (res.ok) {
      setAdminNotice(tr(lang, 'تم تحديث بيانات الفرع.', 'Branch details updated.'));
      onClinicUpdated();
      loadAdmin();
    }
  };

  const openPatient = (id: string) => {
    setSelectedPatientId(id);
    setSection('patients');
    setSidebarOpen(false);
  };

  const navItems: Array<{ key: Section; icon: typeof LayoutDashboard; label: string; hide?: boolean }> = [
    { key: 'overview', icon: LayoutDashboard, label: tr(lang, 'لوحة المعلومات', 'Overview') },
    { key: 'patients', icon: Users, label: tr(lang, 'إدارة المرضى والملف الطبي', 'Patients & EMR') },
    { key: 'appointments', icon: Calendar, label: tr(lang, 'المواعيد والجدول', 'Appointments') },
    { key: 'followups', icon: Clock, label: tr(lang, 'المتابعات الدورية', 'Follow-Ups'), hide: isReception },
    { key: 'messages', icon: MessageSquare, label: tr(lang, 'رسائل المرضى', 'Messages'), hide: isReception },
    { key: 'admin', icon: Settings, label: tr(lang, 'الإدارة والإعدادات', 'Admin & Audit'), hide: !isSuperAdmin },
  ];

  const roleInfo = ROLE_LABELS[profile.roleCode] ?? { ar: profile.roleCode, en: profile.roleCode };

  return (
    <div className="min-h-screen bg-[#F7FAFC] text-[#153B5B] flex">
      {/* Sidebar */}
      <aside
        className={`fixed inset-y-0 z-40 w-64 bg-[#153B5B] text-white flex flex-col transition-transform lg:static lg:translate-x-0 ${
          sidebarOpen ? 'translate-x-0' : lang === 'ar' ? 'translate-x-full' : '-translate-x-full'
        }`}
        style={{ [lang === 'ar' ? 'right' : 'left']: 0 }}
      >
        <div className="h-16 px-5 border-b border-white/10 flex items-center justify-between">
          <div className="truncate">
            <p className="text-sm font-bold truncate">{tr(lang, 'عيادة د. أسامة الجبالي', 'Dr. Osama Clinic')}</p>
            <p className="text-[11px] text-white/65 truncate">{tr(lang, roleInfo.ar, roleInfo.en)}</p>
          </div>
          <button onClick={() => setSidebarOpen(false)} className="lg:hidden p-1 text-white/75 cursor-pointer">
            <X className="w-5 h-5" />
          </button>
        </div>

        <nav className="flex-1 p-3 space-y-1">
          {navItems.filter((n) => !n.hide).map((item) => {
            const active = section === item.key && !(item.key === 'patients' && selectedPatientId && false);
            return (
              <button
                key={item.key}
                onClick={() => {
                  setSection(item.key);
                  if (item.key !== 'patients') setSelectedPatientId(null);
                  setSidebarOpen(false);
                }}
                className={`w-full flex items-center gap-3 px-3.5 py-2.5 rounded-lg text-sm font-medium transition-colors cursor-pointer ${
                  active ? 'bg-white/15 text-white' : 'text-white/75 hover:bg-white/10 hover:text-white'
                }`}
              >
                <item.icon className="w-4 h-4 shrink-0" />
                <span className="truncate">{item.label}</span>
              </button>
            );
          })}
        </nav>

        <div className="p-3 border-t border-white/10 space-y-1 text-xs">
          <button
            onClick={onGoPublic}
            className="w-full flex items-center gap-2.5 px-3.5 py-2 rounded-lg text-white/75 hover:bg-white/10 hover:text-white cursor-pointer"
          >
            <Home className="w-4 h-4" />
            {tr(lang, 'الموقع العام للعيادة', 'Public Website')}
          </button>
          <button
            onClick={onToggleLang}
            className="w-full flex items-center gap-2.5 px-3.5 py-2 rounded-lg text-white/75 hover:bg-white/10 hover:text-white cursor-pointer"
          >
            <Globe className="w-4 h-4" />
            {lang === 'ar' ? 'English (LTR)' : 'العربية (RTL)'}
          </button>
          <button
            onClick={onSignOut}
            className="w-full flex items-center gap-2.5 px-3.5 py-2 rounded-lg text-rose-200 hover:bg-rose-500/20 cursor-pointer"
          >
            <LogOut className="w-4 h-4" />
            {tr(lang, 'تسجيل الخروج', 'Sign Out')}
          </button>
        </div>
      </aside>

      {/* Main Content */}
      <div className="flex-1 flex flex-col min-w-0">
        <header className="h-16 bg-white border-b border-slate-200 px-5 md:px-8 flex items-center justify-between gap-4 sticky top-0 z-30">
          <div className="flex items-center gap-3 min-w-0">
            <button onClick={() => setSidebarOpen(true)} className="lg:hidden p-2 rounded-lg hover:bg-slate-100 cursor-pointer">
              <Menu className="w-5 h-5" />
            </button>
            <h1 className="text-base font-bold text-[#153B5B] truncate">
              {navItems.find((n) => n.key === section)?.label}
            </h1>
          </div>
          <div className="text-xs text-slate-600 truncate shrink-0">
            <span className="font-semibold text-[#153B5B]">{profile.fullName}</span>
            <span className="mx-2 text-slate-300">·</span>
            <span>{tr(lang, roleInfo.ar, roleInfo.en)}</span>
          </div>
        </header>

        <main className="flex-1 p-5 md:p-8 max-w-7xl w-full mx-auto space-y-6">
          {/* OVERVIEW */}
          {section === 'overview' && overview && (
            <>
              <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4">
                {[
                  { label: tr(lang, 'إجمالي المرضى', 'Total Patients'), val: overview.stats.totalPatients },
                  { label: tr(lang, 'مرضى جدد', 'New Patients'), val: overview.stats.newPatients },
                  { label: tr(lang, 'مرضى مترددون', 'Returning'), val: overview.stats.returningPatients },
                  { label: tr(lang, 'مواعيد اليوم', "Today's Appts"), val: overview.stats.todayAppointments },
                  { label: tr(lang, 'طلبات قيد التأكيد', 'Pending Bookings'), val: overview.stats.pendingBookings },
                  ...(!isReception
                    ? [
                        { label: tr(lang, 'الزيارات المكتملة', 'Completed Visits'), val: overview.stats.completedVisits },
                        { label: tr(lang, 'رسائل غير مقروءة', 'Unread Messages'), val: overview.stats.unreadMessages },
                        { label: tr(lang, 'متابعات مطلوبة', 'Follow-Ups Due'), val: overview.stats.followUpRequired },
                      ]
                    : []),
                ].map((kpi, idx) => (
                  <div key={idx} className="bg-white border border-slate-200 rounded-xl p-4">
                    <p className="text-xs text-slate-500 mb-1.5">{kpi.label}</p>
                    <p className="text-2xl font-bold text-[#153B5B] font-data">{kpi.val ?? 0}</p>
                  </div>
                ))}
              </div>

              <div className="grid lg:grid-cols-12 gap-6">
                {/* Today's Schedule */}
                <div className="lg:col-span-7 bg-white border border-slate-200 rounded-2xl p-5">
                  <div className="flex items-center justify-between mb-4">
                    <h2 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'جدول مواعيد اليوم', "Today's Schedule")}</h2>
                    <button onClick={() => setSection('appointments')} className="text-xs font-semibold text-[#2584B5] cursor-pointer">
                      {tr(lang, 'عرض الجدول الكامل', 'View Calendar')}
                    </button>
                  </div>
                  {overview.todaySchedule.length === 0 ? (
                    <p className="text-xs text-slate-500 py-6 text-center">{tr(lang, 'لا توجد مواعيد مجدولة اليوم.', 'No appointments scheduled today.')}</p>
                  ) : (
                    <div className="divide-y divide-slate-100">
                      {overview.todaySchedule.map((a) => {
                        const st = STATUS_LABELS[a.status] ?? { ar: a.status, en: a.status, cls: '' };
                        return (
                          <div key={a.id} className="py-3 flex items-center justify-between gap-3 text-sm">
                            <div>
                              <button
                                onClick={() => a.patientId && openPatient(a.patientId)}
                                className="font-semibold text-[#153B5B] hover:text-[#2584B5] text-start cursor-pointer"
                              >
                                {a.patientNameSnapshot}
                              </button>
                              <p className="text-xs text-slate-500 font-data">{a.startTime} – {a.endTime} · {a.patientPhoneSnapshot}</p>
                            </div>
                            <span className={`text-xs font-semibold ${st.cls.replace(/bg-[^\s]+/g, '')}`}>
                              {tr(lang, st.ar, st.en)}
                            </span>
                          </div>
                        );
                      })}
                    </div>
                  )}
                </div>

                {/* Appointments Trend Chart */}
                <div className="lg:col-span-5 bg-white border border-slate-200 rounded-2xl p-5">
                  <h2 className="text-sm font-bold text-[#153B5B] mb-4">{tr(lang, 'توزيع المواعيد خلال الأسبوع', 'Appointment Volume')}</h2>
                  <div className="h-56">
                    <ResponsiveContainer width="100%" height="100%">
                      <BarChart data={overview.charts.appointmentsTrend}>
                        <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" />
                        <XAxis dataKey="date" tickFormatter={(d) => String(d).slice(5)} tick={{ fontSize: 11 }} />
                        <YAxis allowDecimals={false} tick={{ fontSize: 11 }} />
                        <Tooltip />
                        <Bar dataKey="count" fill="#2584B5" radius={[6, 6, 0, 0]} />
                      </BarChart>
                    </ResponsiveContainer>
                  </div>
                </div>
              </div>

              <div className="grid lg:grid-cols-2 gap-6">
                {/* Pending Booking Requests */}
                <div className="bg-white border border-slate-200 rounded-2xl p-5">
                  <h2 className="text-sm font-bold text-[#153B5B] mb-3">{tr(lang, 'طلبات الحجز الجديدة', 'Pending Booking Requests')}</h2>
                  {overview.pendingRequests.length === 0 ? (
                    <p className="text-xs text-slate-500 py-4">{tr(lang, 'لا توجد طلبات بانتظار التأكيد.', 'No pending requests.')}</p>
                  ) : (
                    <div className="divide-y divide-slate-100">
                      {overview.pendingRequests.map((req) => (
                        <div key={req.id} className="py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                          <div>
                            <p className="font-semibold text-[#153B5B]">{req.patientNameSnapshot}</p>
                            <p className="font-data text-slate-500">{req.appointmentDate} · {req.startTime} · {req.patientPhoneSnapshot}</p>
                          </div>
                          <div className="flex gap-2">
                            <button onClick={() => handleQuickAppointmentStatus(req.id, 'confirmed')} className="px-2.5 py-1 rounded bg-[#36A89A] text-white font-semibold cursor-pointer">
                              {tr(lang, 'تأكيد', 'Confirm')}
                            </button>
                            <button onClick={() => handleQuickAppointmentStatus(req.id, 'cancelled')} className="px-2.5 py-1 rounded border border-slate-300 text-slate-600 cursor-pointer">
                              {tr(lang, 'إلغاء', 'Cancel')}
                            </button>
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </div>

                {/* Recent Patients or Follow-ups */}
                <div className="bg-white border border-slate-200 rounded-2xl p-5">
                  <h2 className="text-sm font-bold text-[#153B5B] mb-3">
                    {isReception ? tr(lang, 'أحدث المرضى المسجلين', 'Recent Patients') : tr(lang, 'تذكيرات المتابعة القادمة', 'Follow-Up Reminders')}
                  </h2>
                  {isReception ? (
                    <div className="divide-y divide-slate-100">
                      {overview.recentPatients.map((p) => (
                        <div key={p.id} className="py-2.5 flex items-center justify-between text-xs">
                          <button onClick={() => openPatient(p.id)} className="font-semibold text-[#153B5B] hover:text-[#2584B5] cursor-pointer">
                            {p.fullName}
                          </button>
                          <span className="font-data text-slate-500">{p.patientCode}</span>
                        </div>
                      ))}
                    </div>
                  ) : overview.followUpReminders.length === 0 ? (
                    <p className="text-xs text-slate-500 py-4">{tr(lang, 'لا توجد متابعات قادمة.', 'No upcoming follow-ups.')}</p>
                  ) : (
                    <div className="divide-y divide-slate-100">
                      {overview.followUpReminders.map((fu) => (
                        <div key={fu.id} className="py-2.5 flex items-center justify-between gap-2 text-xs">
                          <div>
                            <button onClick={() => openPatient(fu.patientId)} className="font-semibold text-[#153B5B] hover:text-[#2584B5] cursor-pointer">
                              {fu.patientName}
                            </button>
                            <p className="text-slate-500 truncate max-w-xs">{fu.reason}</p>
                          </div>
                          <span className="font-data text-[#2584B5] whitespace-nowrap">{formatShortDate(fu.dueDate, lang)}</span>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              </div>
            </>
          )}

          {/* PATIENTS & EMR */}
          {section === 'patients' && (
            selectedPatientId ? (
              <EmrPatientView
                lang={lang}
                patientId={selectedPatientId}
                onBack={() => {
                  setSelectedPatientId(null);
                  loadPatients();
                }}
                roleCode={profile.roleCode}
              />
            ) : (
              <div className="space-y-5">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                  <div>
                    <h2 className="text-xl font-bold text-[#153B5B]">{tr(lang, 'إدارة المرضى والبحث بالملف', 'Patient Directory & EMR')}</h2>
                    <p className="text-xs text-slate-500 mt-1">{tr(lang, 'لكل مريض رقم ملف دائم فريد مع التحقق من عدم التكرار قبل التسجيل.', 'Every patient holds a permanent ID with duplicate verification before creation.')}</p>
                  </div>
                  <button
                    onClick={() => setShowRegister((v) => !v)}
                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer whitespace-nowrap"
                  >
                    <UserPlus className="w-4 h-4" />
                    {tr(lang, 'تسجيل مريض جديد', 'Register Patient')}
                  </button>
                </div>

                {regSuccess && (
                  <div className="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 shrink-0" />
                    {regSuccess}
                  </div>
                )}

                {showRegister && (
                  <form onSubmit={handleRegisterPatient} className="bg-white border border-slate-200 rounded-2xl p-6 space-y-4">
                    <h3 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'تسجيل ملف مريض جديد', 'Register New Patient')}</h3>
                    {regError && <div className="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs">{regError}</div>}
                    <div className="grid sm:grid-cols-3 gap-4">
                      <input required placeholder={tr(lang, 'الاسم الكامل *', 'Full Name *')} value={regForm.fullName} onChange={(e) => setRegForm({ ...regForm, fullName: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                      <input required placeholder={tr(lang, 'رقم الهاتف *', 'Phone *')} value={regForm.phone} onChange={(e) => setRegForm({ ...regForm, phone: e.target.value })} onBlur={handleCheckDuplicates} className="px-3 py-2 rounded-lg border border-slate-300 text-sm font-data" />
                      <input type="email" placeholder={tr(lang, 'البريد الإلكتروني', 'Email')} value={regForm.email} onChange={(e) => setRegForm({ ...regForm, email: e.target.value })} onBlur={handleCheckDuplicates} className="px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                      <input type="date" value={regForm.dateOfBirth} onChange={(e) => setRegForm({ ...regForm, dateOfBirth: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 text-sm font-data" />
                      <select value={regForm.gender} onChange={(e) => setRegForm({ ...regForm, gender: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 text-sm bg-white">
                        <option value="unspecified">{tr(lang, 'النوع (غير محدد)', 'Gender (Unspecified)')}</option>
                        <option value="male">{tr(lang, 'ذكر', 'Male')}</option>
                        <option value="female">{tr(lang, 'أنثى', 'Female')}</option>
                      </select>
                      <input maxLength={4} placeholder={tr(lang, 'آخر 4 أرقام من الرقم القومي', 'Last 4 of National ID')} value={regForm.nationalIdLast4} onChange={(e) => setRegForm({ ...regForm, nationalIdLast4: e.target.value })} onBlur={handleCheckDuplicates} className="px-3 py-2 rounded-lg border border-slate-300 text-sm font-data" />
                      <input placeholder={tr(lang, 'العنوان', 'Address')} value={regForm.address} onChange={(e) => setRegForm({ ...regForm, address: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                      <input placeholder={tr(lang, 'اسم جهة اتصال الطوارئ', 'Emergency Contact Name')} value={regForm.emergencyContactName} onChange={(e) => setRegForm({ ...regForm, emergencyContactName: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 text-sm" />
                      <input placeholder={tr(lang, 'هاتف الطوارئ', 'Emergency Contact Phone')} value={regForm.emergencyContactPhone} onChange={(e) => setRegForm({ ...regForm, emergencyContactPhone: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 text-sm font-data" />
                    </div>

                    {dupMatches.length > 0 && (
                      <div className="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs space-y-2">
                        <div className="flex items-center gap-2 font-semibold">
                          <AlertCircle className="w-4 h-4" />
                          {tr(lang, 'تم العثور على سجلات مطابقة لبيانات التواصل (لن يتم الدمج تلقائياً):', 'Matching records found by verified contact identifiers (never auto-merged):')}
                        </div>
                        {dupMatches.map((m) => (
                          <div key={m.id} className="flex items-center justify-between">
                            <span>{m.patientCode} · {m.fullName} · {m.phone}</span>
                            <button type="button" onClick={() => openPatient(m.id)} className="underline font-semibold cursor-pointer">
                              {tr(lang, 'فتح الملف الحالي', 'Open Existing')}
                            </button>
                          </div>
                        ))}
                      </div>
                    )}

                    <div className="flex gap-2">
                      <button type="button" onClick={handleCheckDuplicates} className="px-4 py-2 rounded-lg border border-[#2584B5] text-[#2584B5] text-xs font-semibold cursor-pointer">
                        {tr(lang, 'فحص التكرار أولاً', 'Check Duplicates')}
                      </button>
                      <button type="submit" className="px-5 py-2 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer">
                        {tr(lang, 'إنشاء ملف دائم', 'Create Permanent Record')}
                      </button>
                    </div>
                  </form>
                )}

                <div className="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center gap-3">
                  <div className="relative flex-1 min-w-[220px]">
                    <Search className="w-4 h-4 text-slate-400 absolute top-1/2 -translate-y-1/2 start-3" />
                    <input
                      value={patientQuery}
                      onChange={(e) => setPatientQuery(e.target.value)}
                      placeholder={tr(lang, 'ابحث برقم الملف أو الاسم أو رقم الهاتف...', 'Search by Patient ID, name, or phone...')}
                      className="w-full ps-9 pe-3 py-2 rounded-lg border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                    />
                  </div>
                  <select
                    value={patientClassFilter}
                    onChange={(e) => setPatientClassFilter(e.target.value)}
                    className="px-3 py-2 rounded-lg border border-slate-300 text-xs bg-white"
                  >
                    <option value="all">{tr(lang, 'جميع التصنيفات', 'All Classifications')}</option>
                    <option value="new">{tr(lang, 'مريض جديد', 'New')}</option>
                    <option value="returning">{tr(lang, 'مريض متردد', 'Returning')}</option>
                    <option value="active">{tr(lang, 'نشط', 'Active')}</option>
                    <option value="inactive">{tr(lang, 'غير نشط', 'Inactive')}</option>
                  </select>
                </div>

                <div className="bg-white border border-slate-200 rounded-2xl overflow-x-auto">
                  <table className="w-full text-sm">
                    <thead className="bg-[#F7FAFC] border-b border-slate-200 text-xs text-slate-600">
                      <tr>
                        <th className="text-start py-3 px-4">{tr(lang, 'رقم الملف', 'Patient ID')}</th>
                        <th className="text-start py-3 px-4">{tr(lang, 'الاسم الكامل', 'Full Name')}</th>
                        <th className="text-start py-3 px-4">{tr(lang, 'الهاتف', 'Phone')}</th>
                        <th className="text-start py-3 px-4">{tr(lang, 'التصنيف', 'Classification')}</th>
                        <th className="text-end py-3 px-4">{tr(lang, 'الملف الطبي', 'Record')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {patients.map((p) => {
                        const cl = STATUS_LABELS[p.classification] ?? { ar: p.classification, en: p.classification, cls: '' };
                        return (
                          <tr key={p.id} className="hover:bg-[#F7FAFC]/80">
                            <td className="py-3 px-4 font-data text-xs font-semibold text-[#153B5B]">{p.patientCode}</td>
                            <td className="py-3 px-4 font-semibold text-[#153B5B]">{p.fullName}</td>
                            <td className="py-3 px-4 font-data text-xs text-slate-600">{p.phone}</td>
                            <td className={`py-3 px-4 text-xs font-semibold ${cl.cls}`}>{tr(lang, cl.ar, cl.en)}</td>
                            <td className="py-3 px-4 text-end">
                              <button
                                onClick={() => openPatient(p.id)}
                                className="px-3 py-1.5 rounded-lg border border-[#2584B5] text-[#2584B5] hover:bg-[#2584B5]/10 text-xs font-semibold cursor-pointer"
                              >
                                {isReception ? tr(lang, 'بيانات التواصل', 'View Profile') : tr(lang, 'فتح الملف الطبي', 'Open EMR')}
                              </button>
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>
            )
          )}

          {/* APPOINTMENTS */}
          {section === 'appointments' && (
            <AppointmentsModule lang={lang} patients={patients} onSelectPatient={openPatient} />
          )}

          {/* FOLLOW-UPS */}
          {section === 'followups' && !isReception && (
            <div className="space-y-5">
              <h2 className="text-xl font-bold text-[#153B5B]">{tr(lang, 'إدارة المتابعات الدورية', 'Follow-Up Management')}</h2>
              <div className="bg-white border border-slate-200 rounded-2xl overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="bg-[#F7FAFC] border-b border-slate-200 text-xs text-slate-600">
                    <tr>
                      <th className="text-start py-3 px-4">{tr(lang, 'المريض', 'Patient')}</th>
                      <th className="text-start py-3 px-4">{tr(lang, 'موعد المتابعة', 'Due Date')}</th>
                      <th className="text-start py-3 px-4">{tr(lang, 'السبب', 'Reason')}</th>
                      <th className="text-start py-3 px-4">{tr(lang, 'الحالة', 'Status')}</th>
                      <th className="text-end py-3 px-4">{tr(lang, 'إجراء', 'Actions')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {followUps.map((fu) => {
                      const st = STATUS_LABELS[fu.status] ?? { ar: fu.status, en: fu.status, cls: '' };
                      return (
                        <tr key={fu.id}>
                          <td className="py-3 px-4">
                            <button onClick={() => openPatient(fu.patientId)} className="font-semibold text-[#153B5B] hover:text-[#2584B5] cursor-pointer">
                              {fu.patientName}
                            </button>
                            <p className="font-data text-xs text-slate-500">{fu.patientCode} · {fu.patientPhone}</p>
                          </td>
                          <td className="py-3 px-4 font-data text-xs">{formatShortDate(fu.dueDate, lang)}</td>
                          <td className="py-3 px-4 text-xs text-slate-600">{fu.reason}</td>
                          <td className={`py-3 px-4 text-xs font-semibold ${st.cls.replace(/bg-[^\s]+/g, '')}`}>{tr(lang, st.ar, st.en)}</td>
                          <td className="py-3 px-4 text-end space-x-2 space-x-reverse">
                            {fu.status !== 'completed' && (
                              <button onClick={() => handleFollowUpStatus(fu.id, 'completed')} className="text-xs font-semibold text-[#2B897E] cursor-pointer">
                                {tr(lang, 'تمت', 'Complete')}
                              </button>
                            )}
                            {fu.status === 'scheduled' && (
                              <button onClick={() => handleFollowUpStatus(fu.id, 'missed')} className="text-xs font-semibold text-rose-700 cursor-pointer">
                                {tr(lang, 'فائتة', 'Missed')}
                              </button>
                            )}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </div>
          )}

          {/* MESSAGES */}
          {section === 'messages' && !isReception && <MessagingPanel lang={lang} profile={profile} />}

          {/* SUPER ADMIN */}
          {section === 'admin' && isSuperAdmin && adminData && (
            <div className="space-y-6">
              {adminNotice && (
                <div className="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs">{adminNotice}</div>
              )}

              {/* Users & Roles */}
              <div className="bg-white border border-slate-200 rounded-2xl p-6 space-y-4">
                <h2 className="text-base font-bold text-[#153B5B]">{tr(lang, 'المستخدمون والصلاحيات (RBAC)', 'Users & Role Management')}</h2>
                <div className="overflow-x-auto">
                  <table className="w-full text-xs">
                    <thead className="bg-[#F7FAFC] border-b border-slate-200 text-slate-600">
                      <tr>
                        <th className="text-start py-2.5 px-3">{tr(lang, 'الاسم', 'Name')}</th>
                        <th className="text-start py-2.5 px-3">{tr(lang, 'البريد', 'Email')}</th>
                        <th className="text-start py-2.5 px-3">{tr(lang, 'الصلاحية', 'Role')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {adminData.users.map((u) => (
                        <tr key={u.id}>
                          <td className="py-2.5 px-3 font-semibold text-[#153B5B]">{u.fullName}</td>
                          <td className="py-2.5 px-3 font-data text-slate-600">{u.email}</td>
                          <td className="py-2.5 px-3">
                            <select
                              value={u.roleCode}
                              onChange={(e) => handleRoleChange(u.id, e.target.value as ClinicRole)}
                              className="px-2.5 py-1 rounded border border-slate-300 bg-white text-xs"
                            >
                              <option value="super_admin">{tr(lang, 'مدير النظام', 'Super Admin')}</option>
                              <option value="doctor">{tr(lang, 'طبيب', 'Doctor')}</option>
                              <option value="receptionist">{tr(lang, 'موظف استقبال', 'Receptionist')}</option>
                              <option value="patient">{tr(lang, 'مريض', 'Patient')}</option>
                            </select>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>

              {/* Editable Doctor Profile & Branch Info */}
              <div className="grid lg:grid-cols-2 gap-6">
                {doctorEdit && (
                  <form onSubmit={handleSaveDoctor} className="bg-white border border-slate-200 rounded-2xl p-6 space-y-3">
                    <h3 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'تحديث بيانات د. أسامة الجبالي والمؤهلات المعتمدة', 'Edit Physician Profile & Verified Credentials')}</h3>
                    <textarea rows={2} placeholder={tr(lang, 'السيرة الذاتية (عربي)', 'Biography (AR)')} value={doctorEdit.bioAr} onChange={(e) => setDoctorEdit({ ...doctorEdit, bioAr: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs" />
                    <textarea rows={2} placeholder={tr(lang, 'السيرة الذاتية (إنجليزي)', 'Biography (EN)')} value={doctorEdit.bioEn} onChange={(e) => setDoctorEdit({ ...doctorEdit, bioEn: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs" />
                    <textarea rows={3} placeholder={tr(lang, 'المؤهلات (سطر لكل مؤهل)', 'Qualifications (one per line)')} value={doctorEdit.qualificationsText} onChange={(e) => setDoctorEdit({ ...doctorEdit, qualificationsText: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs" />
                    <textarea rows={2} placeholder={tr(lang, 'الخبرة الطبية', 'Experience')} value={doctorEdit.experiencePlaceholder} onChange={(e) => setDoctorEdit({ ...doctorEdit, experiencePlaceholder: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs" />
                    <div className="flex items-center gap-3">
                      <label className="text-xs font-semibold">{tr(lang, 'مدة الكشف (دقيقة):', 'Slot Duration (min):')}</label>
                      <input type="number" min={10} max={120} value={doctorEdit.consultationDurationMinutes} onChange={(e) => setDoctorEdit({ ...doctorEdit, consultationDurationMinutes: Number(e.target.value) })} className="w-20 px-2.5 py-1.5 rounded border border-slate-300 text-xs font-data" />
                    </div>
                    <button type="submit" className="px-4 py-2 rounded-lg bg-[#153B5B] text-white text-xs font-semibold cursor-pointer">
                      {tr(lang, 'حفظ بيانات الطبيب', 'Save Doctor Profile')}
                    </button>
                  </form>
                )}

                {branchEdit && (
                  <form onSubmit={handleSaveBranch} className="bg-white border border-slate-200 rounded-2xl p-6 space-y-3">
                    <h3 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'تحديث بيانات الفرع والتواصل', 'Edit Branch & Contact Details')}</h3>
                    <input placeholder={tr(lang, 'العنوان بالعربية', 'Address (AR)')} value={branchEdit.addressAr} onChange={(e) => setBranchEdit({ ...branchEdit, addressAr: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs" />
                    <input placeholder={tr(lang, 'العنوان بالإنجليزية', 'Address (EN)')} value={branchEdit.addressEn} onChange={(e) => setBranchEdit({ ...branchEdit, addressEn: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs" />
                    <input placeholder={tr(lang, 'رقم الهاتف', 'Phone')} value={branchEdit.phone} onChange={(e) => setBranchEdit({ ...branchEdit, phone: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs font-data" />
                    <input placeholder={tr(lang, 'رقم واتساب', 'WhatsApp')} value={branchEdit.whatsapp} onChange={(e) => setBranchEdit({ ...branchEdit, whatsapp: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs font-data" />
                    <button type="submit" className="px-4 py-2 rounded-lg bg-[#153B5B] text-white text-xs font-semibold cursor-pointer">
                      {tr(lang, 'حفظ بيانات الفرع', 'Save Branch Info')}
                    </button>
                  </form>
                )}
              </div>

              {/* Public Contact Inquiries */}
              <div className="bg-white border border-slate-200 rounded-2xl p-6 space-y-3">
                <h3 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'رسائل واستفسارات الموقع العام', 'Public Contact Inquiries')}</h3>
                {adminData.inquiries.length === 0 ? (
                  <p className="text-xs text-slate-500">{tr(lang, 'لا توجد استفسارات جديدة.', 'No inquiries yet.')}</p>
                ) : (
                  <div className="divide-y divide-slate-100 text-xs">
                    {adminData.inquiries.map((inq) => (
                      <div key={inq.id} className="py-3 flex flex-wrap justify-between gap-2">
                        <div>
                          <p className="font-semibold text-[#153B5B]">{inq.fullName} · <span className="font-data">{inq.phone}</span></p>
                          <p className="text-slate-600 mt-1">{inq.message}</p>
                        </div>
                        <span className="font-data text-slate-400">{formatDateTime(inq.createdAt, lang)}</span>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              {/* Audit Logs */}
              <div className="bg-white border border-slate-200 rounded-2xl p-6 space-y-3">
                <h3 className="text-sm font-bold text-[#153B5B]">{tr(lang, 'سجل التدقيق والعمليات (Audit Logs)', 'Audit Trail Logs')}</h3>
                <div className="overflow-x-auto max-h-72">
                  <table className="w-full text-xs">
                    <thead className="bg-[#F7FAFC] border-b border-slate-200 text-slate-600 sticky top-0">
                      <tr>
                        <th className="text-start py-2 px-3">{tr(lang, 'التوقيت', 'Timestamp')}</th>
                        <th className="text-start py-2 px-3">{tr(lang, 'المستخدم', 'Actor')}</th>
                        <th className="text-start py-2 px-3">{tr(lang, 'الإجراء', 'Action')}</th>
                        <th className="text-start py-2 px-3">{tr(lang, 'الكيان', 'Entity')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 font-data">
                      {adminData.auditLogs.map((l) => (
                        <tr key={l.id}>
                          <td className="py-2 px-3 whitespace-nowrap">{formatDateTime(l.createdAt, lang)}</td>
                          <td className="py-2 px-3">{l.actorEmail} ({l.actorRole})</td>
                          <td className="py-2 px-3 font-semibold text-[#153B5B]">{l.action}</td>
                          <td className="py-2 px-3 text-slate-500">{l.entityType}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          )}
        </main>
      </div>
    </div>
  );
}
