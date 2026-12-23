import type { Lang } from './types';

export const STATUS_LABELS: Record<string, { ar: string; en: string; cls: string }> = {
  pending: { ar: 'قيد الانتظار', en: 'Pending', cls: 'text-amber-700 bg-amber-50' },
  confirmed: { ar: 'مؤكد', en: 'Confirmed', cls: 'text-[#153B5B] bg-[#2584B5]/10' },
  checked_in: { ar: 'حضر للعيادة', en: 'Checked In', cls: 'text-[#2B897E] bg-[#36A89A]/12' },
  in_progress: { ar: 'قيد الكشف', en: 'In Progress', cls: 'text-[#1E6D96] bg-[#2584B5]/15' },
  completed: { ar: 'مكتمل', en: 'Completed', cls: 'text-emerald-700 bg-emerald-50' },
  cancelled: { ar: 'ملغي', en: 'Cancelled', cls: 'text-slate-600 bg-slate-100' },
  no_show: { ar: 'لم يحضر', en: 'No Show', cls: 'text-rose-700 bg-rose-50' },
  scheduled: { ar: 'مجدول', en: 'Scheduled', cls: 'text-[#153B5B] bg-[#2584B5]/10' },
  missed: { ar: 'فائتة', en: 'Missed', cls: 'text-rose-700 bg-rose-50' },
  new: { ar: 'مريض جديد', en: 'New', cls: 'text-[#1E6D96]' },
  returning: { ar: 'مريض متردد', en: 'Returning', cls: 'text-[#2B897E]' },
  active: { ar: 'نشط', en: 'Active', cls: 'text-emerald-700' },
  inactive: { ar: 'غير نشط', en: 'Inactive', cls: 'text-slate-500' },
  normal: { ar: 'طبيعي', en: 'Normal', cls: 'text-emerald-700' },
  high: { ar: 'مرتفع', en: 'High', cls: 'text-amber-700' },
  low: { ar: 'منخفض', en: 'Low', cls: 'text-[#1E6D96]' },
  critical: { ar: 'حرج', en: 'Critical', cls: 'text-rose-700' },
};

export const ROLE_LABELS: Record<string, { ar: string; en: string }> = {
  super_admin: { ar: 'مدير النظام', en: 'Super Admin' },
  doctor: { ar: 'طبيب', en: 'Doctor' },
  receptionist: { ar: 'موظف استقبال', en: 'Receptionist' },
  patient: { ar: 'مريض', en: 'Patient' },
};

export const VISIT_TYPE_LABELS: Record<string, { ar: string; en: string }> = {
  consultation: { ar: 'استشارة جديدة', en: 'Consultation' },
  follow_up: { ar: 'إعادة / متابعة', en: 'Follow-Up' },
  chronic_care: { ar: 'متابعة أمراض مزمنة', en: 'Chronic Disease Follow-Up' },
};

export function tr(lang: Lang, ar: string, en: string): string {
  return lang === 'ar' ? ar : en;
}

export function formatShortDate(iso: string | null | undefined, lang: Lang): string {
  if (!iso) return '—';
  const d = new Date(iso.length === 10 ? `${iso}T00:00:00` : iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleDateString(lang === 'ar' ? 'ar-EG' : 'en-GB', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  });
}

export function formatDateTime(iso: string | null | undefined, lang: Lang): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString(lang === 'ar' ? 'ar-EG' : 'en-GB', {
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}
