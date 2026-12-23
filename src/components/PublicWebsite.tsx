import { useEffect, useState } from 'react';
import {
  Calendar,
  Clock,
  Globe,
  MapPin,
  Menu,
  Phone,
  Stethoscope,
  X,
  CheckCircle2,
  AlertCircle,
  MessageSquare,
  FileText,
  ArrowLeft,
  ArrowRight,
  LogIn,
} from 'lucide-react';
import type { Branch, ClinicSettingsData, Doctor, Lang, Profile } from '../lib/types';
import { tr } from '../lib/i18n';

interface PublicWebsiteProps {
  lang: Lang;
  onToggleLang: () => void;
  settings: ClinicSettingsData | null;
  branch: Branch | null;
  doctor: Doctor | null;
  profile: Profile | null;
  onSignIn: () => Promise<void>;
  onOpenWorkspace: () => void;
  signingIn: boolean;
}

type PublicPage = 'home' | 'about' | 'services' | 'booking' | 'contact';

const HERO_IMG = '/src/assets/images/hero_clinic_interior_1797860179617.jpg';
const DIAGNOSTIC_IMG = '/src/assets/images/diagnostic_tools_1797860179885.jpg';
const SUITE_IMG = '/src/assets/images/consultation_room_1797860179975.jpg';
const EXTERIOR_IMG = '/src/assets/images/clinic_exterior_1797860179331.jpg';

function ImageWithFallback({
  src,
  alt,
  className,
}: {
  src: string;
  alt: string;
  className?: string;
}) {
  const [failed, setFailed] = useState(false);
  if (failed) {
    return (
      <div
        className={`flex items-center justify-center bg-gradient-to-br from-[#153B5B]/10 via-[#2584B5]/10 to-[#36A89A]/15 text-[#153B5B]/60 ${className ?? ''}`}
      >
        <Stethoscope className="w-10 h-10" strokeWidth={1.5} />
      </div>
    );
  }
  return (
    <img
      src={src}
      alt={alt}
      referrerPolicy="no-referrer"
      onError={() => setFailed(true)}
      className={className}
    />
  );
}

export function PublicWebsite({
  lang,
  onToggleLang,
  settings,
  branch,
  doctor,
  profile,
  onSignIn,
  onOpenWorkspace,
  signingIn,
}: PublicWebsiteProps) {
  const [page, setPage] = useState<PublicPage>('home');
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  // Booking form state
  const todayIso = new Date().toISOString().slice(0, 10);
  const [bookingDate, setBookingDate] = useState(todayIso);
  const [slots, setSlots] = useState<Array<{ startTime: string; endTime: string; available: boolean }>>([]);
  const [slotsClosed, setSlotsClosed] = useState(false);
  const [slotsLoading, setSlotsLoading] = useState(false);
  const [selectedSlot, setSelectedSlot] = useState('');
  const [visitType, setVisitType] = useState<'consultation' | 'follow_up' | 'chronic_care'>('consultation');
  const [bookingName, setBookingName] = useState('');
  const [bookingPhone, setBookingPhone] = useState('');
  const [bookingEmail, setBookingEmail] = useState('');
  const [bookingReason, setBookingReason] = useState('');
  const [allowWaitingList, setAllowWaitingList] = useState(false);
  const [bookingSubmitting, setBookingSubmitting] = useState(false);
  const [bookingError, setBookingError] = useState('');
  const [bookingConfirmation, setBookingConfirmation] = useState<{
    bookingCode: string;
    appointmentDate: string;
    startTime: string;
    isWaitingList: boolean;
  } | null>(null);

  // Contact form state
  const [contactName, setContactName] = useState('');
  const [contactPhone, setContactPhone] = useState('');
  const [contactEmail, setContactEmail] = useState('');
  const [contactMessage, setContactMessage] = useState('');
  const [contactSubmitting, setContactSubmitting] = useState(false);
  const [contactDone, setContactDone] = useState(false);
  const [contactError, setContactError] = useState('');

  const isAr = lang === 'ar';
  const ArrowIcon = isAr ? ArrowLeft : ArrowRight;

  useEffect(() => {
    if (page !== 'booking') return;
    let active = true;
    setSlotsLoading(true);
    setBookingError('');
    const qs = new URLSearchParams({ date: bookingDate });
    if (doctor?.id) qs.set('doctorId', doctor.id);
    fetch(`/api/public/slots?${qs.toString()}`)
      .then((r) => r.json())
      .then((data) => {
        if (!active) return;
        setSlots(Array.isArray(data.slots) ? data.slots : []);
        setSlotsClosed(Boolean(data.closed));
        setSelectedSlot('');
      })
      .catch(() => {
        if (active) setBookingError(tr(lang, 'تعذر تحميل المواعيد المتاحة.', 'Unable to load available time slots.'));
      })
      .finally(() => {
        if (active) setSlotsLoading(false);
      });
    return () => {
      active = false;
    };
  }, [bookingDate, page, doctor?.id, lang]);

  const navigateTo = (target: PublicPage) => {
    setPage(target);
    setMobileMenuOpen(false);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const handleBookingSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBookingError('');
    if (!selectedSlot) {
      setBookingError(tr(lang, 'يرجى اختيار وقت مناسب للموعد.', 'Please select a time slot.'));
      return;
    }
    setBookingSubmitting(true);
    try {
      const res = await fetch('/api/public/appointments', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          fullName: bookingName.trim(),
          phone: bookingPhone.trim(),
          email: bookingEmail.trim(),
          appointmentDate: bookingDate,
          startTime: selectedSlot,
          visitType,
          reason: bookingReason.trim(),
          doctorId: doctor?.id,
          allowWaitingList,
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        setBookingError(data.error || tr(lang, 'تعذر إتمام طلب الحجز.', 'Unable to complete booking request.'));
        return;
      }
      setBookingConfirmation(data.booking);
      setBookingName('');
      setBookingPhone('');
      setBookingEmail('');
      setBookingReason('');
      setSelectedSlot('');
    } catch {
      setBookingError(tr(lang, 'حدث خطأ في الاتصال بالخادم.', 'Network error while submitting booking.'));
    } finally {
      setBookingSubmitting(false);
    }
  };

  const handleContactSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setContactError('');
    setContactDone(false);
    setContactSubmitting(true);
    try {
      const res = await fetch('/api/public/contact', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          fullName: contactName.trim(),
          phone: contactPhone.trim(),
          email: contactEmail.trim(),
          message: contactMessage.trim(),
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        setContactError(data.error || tr(lang, 'تعذر إرسال الرسالة.', 'Unable to send message.'));
        return;
      }
      setContactDone(true);
      setContactName('');
      setContactPhone('');
      setContactEmail('');
      setContactMessage('');
    } catch {
      setContactError(tr(lang, 'حدث خطأ أثناء الإرسال.', 'Failed to send inquiry.'));
    } finally {
      setContactSubmitting(false);
    }
  };

  const navItems: Array<{ key: PublicPage; label: string }> = [
    { key: 'home', label: tr(lang, 'الرئيسية', 'Home') },
    { key: 'about', label: tr(lang, 'عن الطبيب', 'About') },
    { key: 'services', label: tr(lang, 'الخدمات', 'Services') },
    { key: 'contact', label: tr(lang, 'تواصل معنا', 'Contact') },
  ];

  const servicesList = settings?.services ?? [];
  const clinicName = tr(lang, settings?.clinicNameAr ?? 'عيادة د. أسامة الجبالي', settings?.clinicNameEn ?? 'Dr. Osama El-Gebaly Clinic');

  return (
    <div className="min-h-screen flex flex-col bg-[#F7FAFC] text-[#153B5B]">
      {/* Strict 3-zone Top Bar Contract */}
      <header className="sticky top-0 z-40 bg-white/95 backdrop-blur border-b border-slate-200/80">
        <div className="max-w-7xl mx-auto px-5 md:px-8 h-16 flex items-center justify-between gap-8">
          {/* Zone 1: Single-line Brand Wordmark */}
          <button
            onClick={() => navigateTo('home')}
            className="text-base md:text-lg font-bold tracking-tight text-[#153B5B] whitespace-nowrap shrink-0 cursor-pointer"
          >
            {clinicName}
          </button>

          {/* Zone 2: 4 concise single-line nav links */}
          <nav className="hidden md:flex items-center gap-7 text-sm font-medium text-slate-600">
            {navItems.map((item) => (
              <button
                key={item.key}
                onClick={() => navigateTo(item.key)}
                className={`whitespace-nowrap shrink-0 py-1 border-b-2 transition-colors cursor-pointer ${
                  page === item.key
                    ? 'border-[#2584B5] text-[#153B5B] font-semibold'
                    : 'border-transparent hover:text-[#153B5B]'
                }`}
              >
                {item.label}
              </button>
            ))}
          </nav>

          {/* Zone 3: Primary CTA */}
          <div className="flex items-center gap-3 shrink-0">
            <button
              onClick={() => navigateTo('booking')}
              className="hidden sm:inline-flex px-4 py-2 text-xs md:text-sm font-semibold text-white bg-[#153B5B] hover:bg-[#0F2B44] rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer"
            >
              {tr(lang, 'احجز موعداً', 'Book Appointment')}
            </button>
            <button
              onClick={() => setMobileMenuOpen((v) => !v)}
              aria-label="Toggle Menu"
              className="md:hidden p-2 rounded-lg text-[#153B5B] hover:bg-slate-100 cursor-pointer"
            >
              {mobileMenuOpen ? <X className="w-5 h-5" /> : <Menu className="w-5 h-5" />}
            </button>
          </div>
        </div>

        {/* Mobile Menu */}
        {mobileMenuOpen && (
          <div className="md:hidden border-t border-slate-200 bg-white px-5 py-4 space-y-2">
            {navItems.map((item) => (
              <button
                key={item.key}
                onClick={() => navigateTo(item.key)}
                className={`block w-full text-start px-3 py-2.5 rounded-lg text-sm font-medium cursor-pointer ${
                  page === item.key ? 'bg-[#2584B5]/10 text-[#153B5B]' : 'text-slate-600'
                }`}
              >
                {item.label}
              </button>
            ))}
            <button
              onClick={() => navigateTo('booking')}
              className="block w-full text-center px-4 py-2.5 rounded-lg text-sm font-semibold bg-[#153B5B] text-white cursor-pointer"
            >
              {tr(lang, 'احجز موعداً', 'Book Appointment')}
            </button>
            <div className="pt-2 border-t border-slate-100 flex items-center justify-between gap-2">
              <button
                onClick={onToggleLang}
                className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-slate-700 cursor-pointer"
              >
                <Globe className="w-4 h-4" />
                {isAr ? 'English' : 'العربية'}
              </button>
              <button
                onClick={profile ? onOpenWorkspace : onSignIn}
                className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-[#2584B5] cursor-pointer"
              >
                <LogIn className="w-4 h-4" />
                {profile
                  ? tr(lang, 'دخول البوابة', 'Open Portal')
                  : tr(lang, 'تسجيل الدخول', 'Sign In')}
              </button>
            </div>
          </div>
        )}
      </header>

      {/* Main Content */}
      <main className="flex-1">
        {page === 'home' && (
          <>
            {/* Hero Section */}
            <section className="bg-white border-b border-slate-200/70">
              <div className="max-w-7xl mx-auto px-5 md:px-8 py-12 lg:py-20">
                <div className="grid lg:grid-cols-12 gap-10 lg:gap-12 items-stretch">
                  <div className="lg:col-span-6 flex flex-col justify-center">
                    <div className="flex items-center gap-2 text-xs md:text-sm font-medium text-[#2584B5] mb-4">
                      <span>{tr(lang, 'عيادة الباطنة العامة', 'Internal Medicine Clinic')}</span>
                      <span aria-hidden="true">·</span>
                      <span>{tr(lang, 'رعاية طبية منظمة', 'Structured Longitudinal Care')}</span>
                    </div>
                    <h1 className="text-3xl sm:text-4xl lg:text-5xl font-bold text-[#153B5B] leading-[1.2] tracking-tight mb-5">
                      {tr(
                        lang,
                        'رعاية طبية متكاملة في الباطنة العامة ومتابعة الأمراض المزمنة',
                        'Comprehensive Internal Medicine & Chronic Disease Care'
                      )}
                    </h1>
                    <p className="text-base text-slate-600 leading-relaxed max-w-xl mb-8">
                      {tr(
                        lang,
                        'في عيادة د. أسامة الجبالي، يمتد الاهتمام بكل مريض من حجز الموعد الأول والفحص الطبي الدقيق، وحتى متابعة الملف الطبي الإلكتروني ونتائج التحاليل والوصفات الطبية في بيئة آمنة وهادئة.',
                        'At Dr. Osama El-Gebaly Clinic, patient care spans every step—from effortless appointment scheduling and thorough clinical assessment to a permanent electronic medical record, lab tracking, and ongoing follow-up.'
                      )}
                    </p>
                    <div className="flex flex-wrap items-center gap-3">
                      <button
                        onClick={() => navigateTo('booking')}
                        className="inline-flex items-center gap-2 px-6 py-3 rounded-lg bg-[#153B5B] hover:bg-[#0F2B44] text-white text-sm font-semibold transition-colors whitespace-nowrap cursor-pointer"
                      >
                        <Calendar className="w-4 h-4" />
                        {tr(lang, 'احجز موعد الكشف', 'Schedule Consultation')}
                      </button>
                      <button
                        onClick={profile ? onOpenWorkspace : onSignIn}
                        disabled={signingIn}
                        className="inline-flex items-center gap-2 px-5 py-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-[#153B5B] text-sm font-semibold transition-colors whitespace-nowrap cursor-pointer disabled:opacity-60"
                      >
                        <LogIn className="w-4 h-4 text-[#2584B5]" />
                        {profile
                          ? tr(lang, 'فتح لوحة التحكم / البوابة', 'Open Portal / Dashboard')
                          : tr(lang, 'دخول المرضى والطاقم الطبي', 'Patient & Staff Sign In')}
                      </button>
                    </div>
                  </div>
                  <div className="lg:col-span-6">
                    <div className="relative rounded-2xl overflow-hidden border border-slate-200 bg-slate-100 h-72 sm:h-96 lg:h-full lg:min-h-[420px]">
                      <ImageWithFallback
                        src={HERO_IMG}
                        alt={tr(lang, 'المدخل الداخلي لعيادة د. أسامة الجبالي للباطنة العامة', 'Dr. Osama El-Gebaly Clinic interior')}
                        className="w-full h-full object-cover"
                      />
                    </div>
                  </div>
                </div>

                {/* 4-column clinic pillar strip below hero split */}
                <div className="mt-12 pt-8 border-t border-slate-200 grid sm:grid-cols-2 lg:grid-cols-4 gap-8">
                  <div>
                    <p className="font-data text-xs text-[#36A89A] font-medium mb-1">01</p>
                    <h2 className="text-sm font-bold text-[#153B5B] mb-1">
                      {tr(lang, 'ملف طبي إلكتروني دائم', 'Permanent Medical Record')}
                    </h2>
                    <p className="text-xs text-slate-600 leading-relaxed">
                      {tr(lang, 'حفظ كامل لتاريخ الزيارات والفحوصات بدون فقدان أو استبدال للسجلات السابقة.', 'Every consultation, vital sign, and report preserved chronologically.')}
                    </p>
                  </div>
                  <div>
                    <p className="font-data text-xs text-[#36A89A] font-medium mb-1">02</p>
                    <h2 className="text-sm font-bold text-[#153B5B] mb-1">
                      {tr(lang, 'حجز دقيق بدون تعارض', 'Conflict-Free Scheduling')}
                    </h2>
                    <p className="text-xs text-slate-600 leading-relaxed">
                      {tr(lang, 'مواعيد محددة مع منع الحجز المزدوج وإدارة واضحة لقائمة الانتظار.', 'Verified time slots backed by database-level double-booking prevention.')}
                    </p>
                  </div>
                  <div>
                    <p className="font-data text-xs text-[#36A89A] font-medium mb-1">03</p>
                    <h2 className="text-sm font-bold text-[#153B5B] mb-1">
                      {tr(lang, 'تواصل خاص وآمن مع الطبيب', 'Private Doctor Messaging')}
                    </h2>
                    <p className="text-xs text-slate-600 leading-relaxed">
                      {tr(lang, 'قناة مراسلة محمية لإرفاق التقارير والتحاليل ومتابعة التوصيات الطبية.', 'Protected messaging and private document uploads restricted to authorized care.')}
                    </p>
                  </div>
                  <div>
                    <p className="font-data text-xs text-[#36A89A] font-medium mb-1">04</p>
                    <h2 className="text-sm font-bold text-[#153B5B] mb-1">
                      {tr(lang, 'متابعة مستمرة للحالات المزمنة', 'Structured Follow-Up')}
                    </h2>
                    <p className="text-xs text-slate-600 leading-relaxed">
                      {tr(lang, 'تنبيهات مجدولة لمتابعة ضغط الدم والسكري والتحاليل الدورية.', 'Scheduled follow-up milestones linked directly to prior clinical visits.')}
                    </p>
                  </div>
                </div>
              </div>
            </section>

            {/* Doctor Introduction */}
            <section className="max-w-7xl mx-auto px-5 md:px-8 py-16 lg:py-20">
              <div className="grid lg:grid-cols-12 gap-10 items-center">
                <div className="lg:col-span-5">
                  <div className="aspect-[4/5] max-w-sm mx-auto lg:mx-0 rounded-2xl bg-gradient-to-br from-[#153B5B] to-[#2584B5] p-8 flex flex-col justify-between text-white border border-[#153B5B]/20">
                    <div className="flex items-center justify-between text-xs text-white/75">
                      <span>{tr(lang, 'الباطنة العامة', 'Internal Medicine')}</span>
                      <Stethoscope className="w-5 h-5" />
                    </div>
                    <div className="text-center py-8">
                      <div className="w-24 h-24 rounded-full bg-white/15 border border-white/30 mx-auto flex items-center justify-center text-3xl font-bold mb-5">
                        {isAr ? 'د.أ' : 'OE'}
                      </div>
                      <p className="text-xl font-bold mb-1">
                        {tr(lang, doctor?.fullNameAr ?? 'د. أسامة الجبالي', doctor?.fullNameEn ?? 'Dr. Osama El-Gebaly')}
                      </p>
                      <p className="text-xs text-white/80">
                        {tr(lang, 'مساحة مخصصة للصورة الشخصية المعتمدة للطبيب', 'Placeholder for verified physician portrait')}
                      </p>
                    </div>
                    <div className="text-[11px] text-white/65 border-t border-white/15 pt-4">
                      {tr(lang, 'يمكن تحديث الصورة والمؤهلات من لوحة الإدارة.', 'Portrait and credentials editable via Admin Settings.')}
                    </div>
                  </div>
                </div>
                <div className="lg:col-span-7">
                  <p className="text-xs font-semibold text-[#2584B5] mb-2">
                    {tr(lang, 'الطبيب المعالج', 'Attending Physician')}
                  </p>
                  <h2 className="text-2xl sm:text-3xl font-bold text-[#153B5B] mb-4">
                    {tr(lang, doctor?.fullNameAr ?? 'د. أسامة الجبالي', doctor?.fullNameEn ?? 'Dr. Osama El-Gebaly')}
                  </h2>
                  <p className="text-slate-600 leading-relaxed mb-6">
                    {tr(
                      lang,
                      doctor?.bioAr ??
                        'استشارات الباطنة العامة والمتابعة الدورية للأمراض المزمنة وفق ملف طبي إلكتروني موثق.',
                      doctor?.bioEn ??
                        'Dedicated internal medicine consultation and longitudinal chronic disease care backed by documented clinical records.'
                    )}
                  </p>
                  <div className="text-xs text-slate-500 border border-slate-200 bg-white rounded-xl p-4 mb-6">
                    {tr(
                      lang,
                      'ملاحظة شفافية: لا يتم عرض أي شهادات أو مؤهلات غير معتمدة. الحقول المخصصة للمؤهلات والخبرات جاهزة للإضافة والتعديل بعد تزويد البيانات الموثقة.',
                      'Verification notice: No unverified credentials or degrees are displayed. Editable credential fields are ready in the Admin Dashboard once verified details are provided.'
                    )}
                  </div>
                  <button
                    onClick={() => navigateTo('about')}
                    className="inline-flex items-center gap-2 text-sm font-semibold text-[#153B5B] hover:text-[#2584B5] transition-colors cursor-pointer"
                  >
                    {tr(lang, 'عرض الملف الكامل للطبيب', 'View full physician profile')}
                    <ArrowIcon className="w-4 h-4" />
                  </button>
                </div>
              </div>
            </section>

            {/* Medical Services Section */}
            <section className="bg-white border-y border-slate-200/80 py-16 lg:py-20">
              <div className="max-w-7xl mx-auto px-5 md:px-8">
                <div className="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-10">
                  <div>
                    <p className="text-xs font-semibold text-[#36A89A] mb-2">
                      {tr(lang, 'الخدمات الطبية', 'Clinical Services')}
                    </p>
                    <h2 className="text-2xl sm:text-3xl font-bold text-[#153B5B]">
                      {tr(lang, 'خدمات الباطنة العامة بالعيادة', 'Internal Medicine Services')}
                    </h2>
                  </div>
                  <button
                    onClick={() => navigateTo('services')}
                    className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#2584B5] hover:text-[#153B5B] cursor-pointer whitespace-nowrap"
                  >
                    {tr(lang, 'جميع الخدمات', 'All Services')}
                    <ArrowIcon className="w-4 h-4" />
                  </button>
                </div>

                <div className="grid md:grid-cols-2 lg:grid-cols-12 gap-6 items-stretch">
                  <div className="lg:col-span-5 rounded-2xl overflow-hidden border border-slate-200 bg-slate-50">
                    <ImageWithFallback
                      src={DIAGNOSTIC_IMG}
                      alt={tr(lang, 'أدوات الفحص الطبي للباطنة العامة', 'Internal medicine diagnostic tools')}
                      className="w-full h-64 lg:h-full object-cover"
                    />
                  </div>
                  <div className="lg:col-span-7 divide-y divide-slate-200 border border-slate-200 rounded-2xl bg-white overflow-hidden">
                    {servicesList.map((svc, idx) => (
                      <div key={svc.id} className="p-6 hover:bg-[#F7FAFC] transition-colors">
                        <div className="flex items-start gap-4">
                          <span className="font-data text-sm font-semibold text-[#36A89A] pt-0.5">
                            {String(idx + 1).padStart(2, '0')}.
                          </span>
                          <div>
                            <h3 className="text-base font-bold text-[#153B5B] mb-1">
                              {tr(lang, svc.titleAr, svc.titleEn)}
                            </h3>
                            <p className="text-sm text-slate-600 leading-relaxed">
                              {tr(lang, svc.descAr, svc.descEn)}
                            </p>
                          </div>
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              </div>
            </section>

            {/* Quick Contact & Booking CTA Band */}
            <section className="max-w-7xl mx-auto px-5 md:px-8 py-16">
              <div className="rounded-2xl bg-[#153B5B] text-white p-8 md:p-12 grid lg:grid-cols-12 gap-8 items-center">
                <div className="lg:col-span-8">
                  <h2 className="text-2xl sm:text-3xl font-bold mb-3">
                    {tr(lang, 'هل تحتاج إلى حجز استشارة أو متابعة دورية؟', 'Ready to book a consultation or follow-up?')}
                  </h2>
                  <p className="text-white/80 text-sm sm:text-base max-w-2xl">
                    {tr(
                      lang,
                      'اختر اليوم والوقت المتاحين مباشرة من جدول العيادة، أو سجّل الدخول عبر بوابة المرضى للاطلاع على زياراتك السابقة ونتائج التحاليل.',
                      'Choose an available slot directly from the clinic schedule, or sign in to the Patient Portal to review past visits, prescriptions, and lab results.'
                    )}
                  </p>
                </div>
                <div className="lg:col-span-4 flex flex-wrap lg:justify-end gap-3">
                  <button
                    onClick={() => navigateTo('booking')}
                    className="px-6 py-3 rounded-lg bg-[#36A89A] hover:bg-[#2B897E] text-white text-sm font-semibold transition-colors whitespace-nowrap cursor-pointer"
                  >
                    {tr(lang, 'احجز الآن', 'Book Now')}
                  </button>
                  <button
                    onClick={() => navigateTo('contact')}
                    className="px-6 py-3 rounded-lg border border-white/25 hover:bg-white/10 text-white text-sm font-semibold transition-colors whitespace-nowrap cursor-pointer"
                  >
                    {tr(lang, 'بيانات التواصل', 'Contact Info')}
                  </button>
                </div>
              </div>
            </section>
          </>
        )}

        {page === 'about' && (
          <section className="max-w-5xl mx-auto px-5 md:px-8 py-14">
            <p className="text-xs font-semibold text-[#2584B5] mb-2">
              {tr(lang, 'عن الطبيب والعيادة', 'About the Physician')}
            </p>
            <h1 className="text-3xl font-bold text-[#153B5B] mb-8">
              {tr(lang, doctor?.fullNameAr ?? 'د. أسامة الجبالي', doctor?.fullNameEn ?? 'Dr. Osama El-Gebaly')}
            </h1>
            <div className="grid md:grid-cols-12 gap-8 items-start">
              <div className="md:col-span-4 rounded-2xl bg-gradient-to-br from-[#153B5B] to-[#2584B5] p-6 text-white">
                <div className="w-20 h-20 rounded-full bg-white/15 border border-white/30 flex items-center justify-center text-2xl font-bold mb-5">
                  {isAr ? 'د.أ' : 'OE'}
                </div>
                <p className="font-bold text-lg">{tr(lang, doctor?.fullNameAr ?? 'د. أسامة الجبالي', doctor?.fullNameEn ?? 'Dr. Osama El-Gebaly')}</p>
                <p className="text-sm text-white/80 mt-1">{tr(lang, doctor?.specialtyAr ?? 'الباطنة العامة', doctor?.specialtyEn ?? 'Internal Medicine')}</p>
                <p className="text-xs text-white/65 mt-6 pt-4 border-t border-white/15">
                  {tr(lang, 'صورة شخصية تجريبية — قابلة للاستبدال من لوحة الإدارة.', 'Portrait placeholder — replace from Admin Settings.')}
                </p>
              </div>
              <div className="md:col-span-8 space-y-6">
                <div className="bg-white border border-slate-200 rounded-2xl p-6">
                  <h2 className="text-base font-bold text-[#153B5B] mb-2">{tr(lang, 'السيرة المهنية', 'Biography')}</h2>
                  <p className="text-sm text-slate-600 leading-relaxed">
                    {tr(lang, doctor?.bioAr ?? '', doctor?.bioEn ?? '')}
                  </p>
                </div>
                <div className="bg-white border border-slate-200 rounded-2xl p-6">
                  <h2 className="text-base font-bold text-[#153B5B] mb-3">{tr(lang, 'المؤهلات العلمية (حقول قابلة للتحديث)', 'Qualifications (Editable Placeholders)')}</h2>
                  <ul className="space-y-2 text-sm text-slate-600 list-disc list-inside">
                    {(doctor?.qualificationsPlaceholder ?? []).map((q, i) => (
                      <li key={i}>{q}</li>
                    ))}
                  </ul>
                </div>
                <div className="bg-white border border-slate-200 rounded-2xl p-6">
                  <h2 className="text-base font-bold text-[#153B5B] mb-2">{tr(lang, 'الخبرة الطبية', 'Medical Experience')}</h2>
                  <p className="text-sm text-slate-600 leading-relaxed">{doctor?.experiencePlaceholder}</p>
                </div>
                <div className="bg-white border border-slate-200 rounded-2xl p-6">
                  <h2 className="text-base font-bold text-[#153B5B] mb-3">{tr(lang, 'الإنجازات والعضويات (قابلة للتحديث)', 'Achievements & Memberships (Editable)')}</h2>
                  <ul className="space-y-2 text-sm text-slate-600 list-disc list-inside">
                    {(doctor?.achievementsPlaceholder ?? []).map((a, i) => (
                      <li key={i}>{a}</li>
                    ))}
                  </ul>
                </div>
              </div>
            </div>
          </section>
        )}

        {page === 'services' && (
          <section className="max-w-7xl mx-auto px-5 md:px-8 py-14">
            <div className="max-w-2xl mb-10">
              <p className="text-xs font-semibold text-[#36A89A] mb-2">{tr(lang, 'نطاق الرعاية الطبية', 'Scope of Practice')}</p>
              <h1 className="text-3xl font-bold text-[#153B5B] mb-3">{tr(lang, 'الخدمات الطبية بالعيادة', 'Clinic Medical Services')}</h1>
              <p className="text-sm text-slate-600">
                {tr(
                  lang,
                  'تركّز العيادة على تخصص الباطنة العامة ومتابعة الأمراض المزمنة. يمكن لمدير النظام إضافة أو تعديل الخدمات المعتمدة من لوحة الإدارة.',
                  'The clinic focuses strictly on Internal Medicine and structured chronic disease follow-up. Verified services can be added or updated from Admin Settings.'
                )}
              </p>
            </div>
            <div className="grid lg:grid-cols-12 gap-8 items-start">
              <div className="lg:col-span-7 grid sm:grid-cols-2 gap-5">
                {servicesList.map((svc, idx) => (
                  <div key={svc.id} className="bg-white border border-slate-200 rounded-2xl p-6">
                    <p className="font-data text-xs text-[#36A89A] font-semibold mb-2">
                      {String(idx + 1).padStart(2, '0')}
                    </p>
                    <h2 className="text-base font-bold text-[#153B5B] mb-2">{tr(lang, svc.titleAr, svc.titleEn)}</h2>
                    <p className="text-sm text-slate-600 leading-relaxed">{tr(lang, svc.descAr, svc.descEn)}</p>
                  </div>
                ))}
              </div>
              <div className="lg:col-span-5 rounded-2xl overflow-hidden border border-slate-200 bg-white">
                <ImageWithFallback
                  src={SUITE_IMG}
                  alt={tr(lang, 'غرفة الاستشارات الطبية بالعيادة', 'Modern consultation room')}
                  className="w-full h-72 object-cover"
                />
                <div className="p-6">
                  <h3 className="text-base font-bold text-[#153B5B] mb-2">
                    {tr(lang, 'بيئة كشف منظمة وهادئة', 'Calm, Evidence-Based Visits')}
                  </h3>
                  <p className="text-sm text-slate-600 mb-5">
                    {tr(
                      lang,
                      `مدة الكشف الافتراضية ${doctor?.consultationDurationMinutes ?? 30} دقيقة لضمان فحص ومراجعة تاريخ المريض بعناية.`,
                      `Default consultation slot duration is ${doctor?.consultationDurationMinutes ?? 30} minutes to support thorough clinical assessment.`
                    )}
                  </p>
                  <button
                    onClick={() => navigateTo('booking')}
                    className="w-full py-2.5 px-4 rounded-lg bg-[#153B5B] hover:bg-[#0F2B44] text-white text-sm font-semibold cursor-pointer"
                  >
                    {tr(lang, 'حجز موعد كشف', 'Book a Consultation')}
                  </button>
                </div>
              </div>
            </div>
          </section>
        )}

        {page === 'booking' && (
          <section className="max-w-4xl mx-auto px-5 md:px-8 py-14">
            <p className="text-xs font-semibold text-[#2584B5] mb-2">{tr(lang, 'نظام حجز المواعيد', 'Online Scheduling')}</p>
            <h1 className="text-3xl font-bold text-[#153B5B] mb-2">{tr(lang, 'احجز موعدك بالعيادة', 'Book Your Appointment')}</h1>
            <p className="text-sm text-slate-600 mb-8">
              {tr(
                lang,
                'اختر التاريخ والوقت المتاحين وأدخل بياناتك لإرسال طلب الحجز. سيتم تأكيد الموعد من مكتب الاستقبال.',
                'Select an available date and time slot to submit your booking request. Our reception desk will confirm your appointment.'
              )}
            </p>

            {bookingConfirmation ? (
              <div className="bg-white border border-slate-200 rounded-2xl p-8 text-center">
                <CheckCircle2 className="w-12 h-12 text-[#36A89A] mx-auto mb-4" />
                <h2 className="text-xl font-bold text-[#153B5B] mb-2">
                  {bookingConfirmation.isWaitingList
                    ? tr(lang, 'تم إضافتك إلى قائمة الانتظار بنجاح', 'Added to Waiting List')
                    : tr(lang, 'تم استلام طلب الحجز بنجاح', 'Booking Request Submitted')}
                </h2>
                <p className="text-sm text-slate-600 mb-6">
                  {tr(lang, 'احتفظ برقم الحجز المرجعي التالي:', 'Please keep this booking reference code:')}
                </p>
                <div className="inline-block font-data text-lg font-bold text-[#153B5B] bg-[#F7FAFC] border border-slate-200 px-6 py-3 rounded-xl mb-6">
                  {bookingConfirmation.bookingCode}
                </div>
                <div className="flex justify-center gap-6 text-sm text-slate-600 mb-8 tabular-nums">
                  <span>{bookingConfirmation.appointmentDate}</span>
                  <span>·</span>
                  <span>{bookingConfirmation.startTime}</span>
                </div>
                <button
                  onClick={() => setBookingConfirmation(null)}
                  className="px-6 py-2.5 rounded-lg bg-[#153B5B] text-white text-sm font-semibold cursor-pointer"
                >
                  {tr(lang, 'حجز موعد آخر', 'Book Another Appointment')}
                </button>
              </div>
            ) : (
              <form onSubmit={handleBookingSubmit} className="bg-white border border-slate-200 rounded-2xl p-6 md:p-8 space-y-6">
                {bookingError && (
                  <div className="flex items-start gap-2.5 p-3.5 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
                    <AlertCircle className="w-4 h-4 mt-0.5 shrink-0" />
                    <span>{bookingError}</span>
                  </div>
                )}

                <div className="grid sm:grid-cols-2 gap-5">
                  <div>
                    <label className="block text-xs font-semibold text-[#153B5B] mb-2">
                      {tr(lang, 'تاريخ الموعد', 'Appointment Date')}
                    </label>
                    <input
                      type="date"
                      min={todayIso}
                      value={bookingDate}
                      onChange={(e) => setBookingDate(e.target.value)}
                      required
                      className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white text-sm font-data focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-[#153B5B] mb-2">
                      {tr(lang, 'نوع الزيارة', 'Visit Type')}
                    </label>
                    <select
                      value={visitType}
                      onChange={(e) => setVisitType(e.target.value as 'consultation' | 'follow_up' | 'chronic_care')}
                      className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white text-sm focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                    >
                      <option value="consultation">{tr(lang, 'استشارة باطنة جديدة', 'New Consultation')}</option>
                      <option value="follow_up">{tr(lang, 'إعادة / متابعة', 'Follow-Up')}</option>
                      <option value="chronic_care">{tr(lang, 'متابعة أمراض مزمنة', 'Chronic Disease Follow-Up')}</option>
                    </select>
                  </div>
                </div>

                <div>
                  <div className="flex items-center justify-between mb-2">
                    <label className="text-xs font-semibold text-[#153B5B]">
                      {tr(lang, 'المواعيد المتاحة', 'Available Time Slots')}
                    </label>
                    <label className="inline-flex items-center gap-1.5 text-xs text-slate-600 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={allowWaitingList}
                        onChange={(e) => setAllowWaitingList(e.target.checked)}
                        className="rounded border-slate-300"
                      />
                      {tr(lang, 'السماح بقائمة الانتظار للأوقات المحجوزة', 'Allow waiting list for booked slots')}
                    </label>
                  </div>
                  {slotsLoading ? (
                    <div className="text-sm text-slate-500 py-4">{tr(lang, 'جارٍ تحميل المواعيد...', 'Loading slots...')}</div>
                  ) : slotsClosed ? (
                    <div className="p-4 rounded-lg bg-slate-50 border border-slate-200 text-sm text-slate-600">
                      {tr(lang, 'العيادة مغلقة في هذا اليوم. يرجى اختيار يوم آخر.', 'The clinic is closed on this day. Please pick another date.')}
                    </div>
                  ) : (
                    <div className="grid grid-cols-3 sm:grid-cols-5 gap-2.5">
                      {slots.map((slot) => {
                        const disabled = !slot.available && !allowWaitingList;
                        const active = selectedSlot === slot.startTime;
                        return (
                          <button
                            key={slot.startTime}
                            type="button"
                            disabled={disabled}
                            onClick={() => setSelectedSlot(slot.startTime)}
                            className={`py-2.5 px-2 rounded-lg text-xs font-data font-medium border transition-colors cursor-pointer disabled:cursor-not-allowed ${
                              active
                                ? 'bg-[#153B5B] text-white border-[#153B5B]'
                                : disabled
                                ? 'bg-slate-100 text-slate-400 border-slate-200 line-through'
                                : !slot.available
                                ? 'bg-amber-50 text-amber-800 border-amber-200'
                                : 'bg-white text-[#153B5B] border-slate-300 hover:border-[#2584B5]'
                            }`}
                          >
                            {slot.startTime}
                          </button>
                        );
                      })}
                    </div>
                  )}
                </div>

                <div className="grid sm:grid-cols-2 gap-5 pt-2 border-t border-slate-100">
                  <div>
                    <label className="block text-xs font-semibold text-[#153B5B] mb-1.5">
                      {tr(lang, 'الاسم الكامل للمريض *', 'Patient Full Name *')}
                    </label>
                    <input
                      type="text"
                      required
                      value={bookingName}
                      onChange={(e) => setBookingName(e.target.value)}
                      className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-[#153B5B] mb-1.5">
                      {tr(lang, 'رقم الهاتف *', 'Phone Number *')}
                    </label>
                    <input
                      type="tel"
                      required
                      value={bookingPhone}
                      onChange={(e) => setBookingPhone(e.target.value)}
                      className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm font-data focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                    />
                  </div>
                </div>

                <div className="grid sm:grid-cols-2 gap-5">
                  <div>
                    <label className="block text-xs font-semibold text-[#153B5B] mb-1.5">
                      {tr(lang, 'البريد الإلكتروني (اختياري)', 'Email (optional)')}
                    </label>
                    <input
                      type="email"
                      value={bookingEmail}
                      onChange={(e) => setBookingEmail(e.target.value)}
                      className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-[#153B5B] mb-1.5">
                      {tr(lang, 'سبب الزيارة (اختياري)', 'Reason for Visit (optional)')}
                    </label>
                    <input
                      type="text"
                      value={bookingReason}
                      onChange={(e) => setBookingReason(e.target.value)}
                      className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                    />
                  </div>
                </div>

                <button
                  type="submit"
                  disabled={bookingSubmitting}
                  className="w-full sm:w-auto px-8 py-3 rounded-lg bg-[#153B5B] hover:bg-[#0F2B44] text-white text-sm font-semibold transition-colors disabled:opacity-60 cursor-pointer"
                >
                  {bookingSubmitting
                    ? tr(lang, 'جارٍ إرسال الطلب...', 'Submitting...')
                    : tr(lang, 'تأكيد طلب الحجز', 'Submit Booking Request')}
                </button>
              </form>
            )}
          </section>
        )}

        {page === 'contact' && (
          <section className="max-w-7xl mx-auto px-5 md:px-8 py-14">
            <div className="grid lg:grid-cols-12 gap-10 items-start">
              <div className="lg:col-span-5 space-y-6">
                <div>
                  <p className="text-xs font-semibold text-[#36A89A] mb-2">{tr(lang, 'تواصل معنا', 'Get in Touch')}</p>
                  <h1 className="text-3xl font-bold text-[#153B5B] mb-3">{tr(lang, 'بيانات العيادة والموقع', 'Clinic Location & Contact')}</h1>
                </div>

                <div className="rounded-2xl overflow-hidden border border-slate-200 bg-white">
                  <ImageWithFallback
                    src={EXTERIOR_IMG}
                    alt={tr(lang, 'مبنى عيادة د. أسامة الجبالي', 'Clinic building exterior')}
                    className="w-full h-48 object-cover"
                  />
                  <div className="p-6 space-y-4 text-sm">
                    <div className="flex items-start gap-3">
                      <Phone className="w-4 h-4 text-[#2584B5] mt-0.5 shrink-0" />
                      <div>
                        <p className="text-xs text-slate-500">{tr(lang, 'الهاتف', 'Phone')}</p>
                        <p className="font-data font-medium text-[#153B5B]" dir="ltr">{branch?.phone ?? '+20 100 000 0000'}</p>
                      </div>
                    </div>
                    <div className="flex items-start gap-3">
                      <MessageSquare className="w-4 h-4 text-[#36A89A] mt-0.5 shrink-0" />
                      <div>
                        <p className="text-xs text-slate-500">{tr(lang, 'واتساب العيادة', 'WhatsApp')}</p>
                        <p className="font-data font-medium text-[#153B5B]" dir="ltr">{branch?.whatsapp ?? '+20 100 000 0000'}</p>
                      </div>
                    </div>
                    <div className="flex items-start gap-3">
                      <MapPin className="w-4 h-4 text-[#2584B5] mt-0.5 shrink-0" />
                      <div>
                        <p className="text-xs text-slate-500">{tr(lang, 'العنوان (قابل للتحديث)', 'Address (Editable Placeholder)')}</p>
                        <p className="text-[#153B5B]">{tr(lang, branch?.addressAr ?? '', branch?.addressEn ?? '')}</p>
                      </div>
                    </div>
                    <div className="flex items-start gap-3">
                      <Clock className="w-4 h-4 text-[#2584B5] mt-0.5 shrink-0" />
                      <div>
                        <p className="text-xs text-slate-500">{tr(lang, 'ساعات العمل', 'Working Hours')}</p>
                        <p className="text-[#153B5B]">
                          {tr(lang, 'السبت – الخميس: 4:00 م – 9:00 م · الجمعة: إجازة', 'Sat – Thu: 4:00 PM – 9:00 PM · Friday: Closed')}
                        </p>
                      </div>
                    </div>
                  </div>
                </div>

                <div className="rounded-xl border border-dashed border-slate-300 bg-white p-5 text-xs text-slate-600">
                  <p className="font-semibold text-[#153B5B] mb-1">
                    {tr(lang, 'خريطة Google Maps (مساحة مخصصة)', 'Google Maps Embed Placeholder')}
                  </p>
                  <p className="font-data text-slate-500">
                    {branch?.mapsEmbedPlaceholder ?? '30.0444, 31.2357'}
                  </p>
                </div>
              </div>

              <div className="lg:col-span-7 bg-white border border-slate-200 rounded-2xl p-6 md:p-8">
                <h2 className="text-xl font-bold text-[#153B5B] mb-2">{tr(lang, 'أرسل استفساراً للعيادة', 'Send an Inquiry')}</h2>
                <p className="text-sm text-slate-600 mb-6">
                  {tr(lang, 'للاستفسارات غير الطارئة، يرجى تعبئة النموذج التالي وسيتواصل معك فريق الاستقبال.', 'For non-emergency inquiries, submit the form below and our team will respond.')}
                </p>

                {contactDone && (
                  <div className="mb-5 p-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 shrink-0" />
                    {tr(lang, 'تم استلام رسالتك بنجاح.', 'Your inquiry has been received.')}
                  </div>
                )}
                {contactError && (
                  <div className="mb-5 p-4 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
                    {contactError}
                  </div>
                )}

                <form onSubmit={handleContactSubmit} className="space-y-4">
                  <div className="grid sm:grid-cols-2 gap-4">
                    <div>
                      <label className="block text-xs font-semibold text-[#153B5B] mb-1.5">{tr(lang, 'الاسم *', 'Full Name *')}</label>
                      <input
                        required
                        value={contactName}
                        onChange={(e) => setContactName(e.target.value)}
                        className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-semibold text-[#153B5B] mb-1.5">{tr(lang, 'رقم الهاتف *', 'Phone *')}</label>
                      <input
                        required
                        value={contactPhone}
                        onChange={(e) => setContactPhone(e.target.value)}
                        className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm font-data focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                      />
                    </div>
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-[#153B5B] mb-1.5">{tr(lang, 'البريد الإلكتروني', 'Email')}</label>
                    <input
                      type="email"
                      value={contactEmail}
                      onChange={(e) => setContactEmail(e.target.value)}
                      className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-[#153B5B] mb-1.5">{tr(lang, 'الرسالة *', 'Message *')}</label>
                    <textarea
                      required
                      rows={5}
                      value={contactMessage}
                      onChange={(e) => setContactMessage(e.target.value)}
                      className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                    />
                  </div>
                  <button
                    type="submit"
                    disabled={contactSubmitting}
                    className="px-6 py-2.5 rounded-lg bg-[#153B5B] hover:bg-[#0F2B44] text-white text-sm font-semibold disabled:opacity-60 cursor-pointer"
                  >
                    {contactSubmitting ? tr(lang, 'جارٍ الإرسال...', 'Sending...') : tr(lang, 'إرسال الرسالة', 'Send Message')}
                  </button>
                </form>

                <div className="mt-6 pt-5 border-t border-slate-100 flex items-start gap-2 text-xs text-amber-800">
                  <FileText className="w-4 h-4 shrink-0 mt-0.5" />
                  <span>{tr(lang, settings?.emergencyNoticeAr ?? '', settings?.emergencyNoticeEn ?? '')}</span>
                </div>
              </div>
            </div>
          </section>
        )}
      </main>

      {/* Quiet Footer */}
      <footer className="bg-white border-t border-slate-200 mt-auto">
        <div className="max-w-7xl mx-auto px-5 md:px-8 py-8 flex flex-col md:flex-row items-center justify-between gap-4 text-xs text-slate-500">
          <div className="flex flex-wrap items-center gap-3">
            <span className="font-semibold text-[#153B5B]">{clinicName}</span>
            <span aria-hidden="true">·</span>
            <span>{tr(lang, 'الباطنة العامة', 'Internal Medicine')}</span>
            <span aria-hidden="true">·</span>
            <span>© {new Date().getFullYear()}</span>
          </div>
          <div className="flex flex-wrap items-center gap-5">
            <button onClick={onToggleLang} className="inline-flex items-center gap-1.5 hover:text-[#153B5B] cursor-pointer">
              <Globe className="w-3.5 h-3.5" />
              {isAr ? 'English (LTR)' : 'العربية (RTL)'}
            </button>
            <button
              onClick={profile ? onOpenWorkspace : onSignIn}
              className="font-semibold text-[#2584B5] hover:text-[#153B5B] cursor-pointer"
            >
              {profile ? tr(lang, 'الدخول للوحة التحكم / البوابة', 'Open Workspace') : tr(lang, 'تسجيل دخول المرضى والطبيب', 'Sign In')}
            </button>
          </div>
        </div>
      </footer>
    </div>
  );
}
