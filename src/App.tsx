import { useCallback, useEffect, useState } from 'react';
import { onAuthStateChanged } from 'firebase/auth';
import { auth, authFetch, logOut, signInWithGoogle } from './lib/firebase';
import type { Branch, ClinicSettingsData, Doctor, Lang, Profile } from './lib/types';
import { PublicWebsite } from './components/PublicWebsite';
import { ClinicDashboard } from './components/ClinicDashboard';
import { PatientPortal } from './components/PatientPortal';

type AppView = 'public' | 'workspace';

export default function App() {
  const [lang, setLang] = useState<Lang>('ar');
  const [view, setView] = useState<AppView>('public');
  const [signingIn, setSigningIn] = useState(false);
  const [authError, setAuthError] = useState('');

  const [settings, setSettings] = useState<ClinicSettingsData | null>(null);
  const [branch, setBranch] = useState<Branch | null>(null);
  const [doctor, setDoctor] = useState<Doctor | null>(null);
  const [profile, setProfile] = useState<Profile | null>(null);
  const [authChecked, setAuthChecked] = useState(false);

  // Sync HTML lang & RTL/LTR direction
  useEffect(() => {
    document.documentElement.lang = lang;
    document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr';
  }, [lang]);

  const loadPublicClinic = useCallback(async () => {
    try {
      const res = await fetch('/api/public/clinic');
      if (!res.ok) return;
      const data = await res.json();
      setSettings(data.settings ?? null);
      setBranch(data.branches?.[0] ?? null);
      setDoctor(data.doctors?.[0] ?? null);
    } catch {
      // handled gracefully by fallback UI text
    }
  }, []);

  const loadCurrentProfile = useCallback(async () => {
    try {
      const res = await authFetch('/api/me');
      if (res.ok) {
        const data = await res.json();
        setProfile(data.profile ?? null);
      }
    } catch {
      setProfile(null);
    }
  }, []);

  useEffect(() => {
    loadPublicClinic();
  }, [loadPublicClinic]);

  useEffect(() => {
    const unsub = onAuthStateChanged(auth, async (user) => {
      if (user) {
        await loadCurrentProfile();
      } else {
        setProfile(null);
        setView('public');
      }
      setAuthChecked(true);
    });
    return () => unsub();
  }, [loadCurrentProfile]);

  const handleSignIn = async () => {
    setAuthError('');
    setSigningIn(true);
    try {
      await signInWithGoogle();
      await loadCurrentProfile();
      setView('workspace');
    } catch (err) {
      console.error('Sign-in failed:', err);
      setAuthError(
        lang === 'ar'
          ? 'تعذر إتمام تسجيل الدخول عبر Google. يرجى المحاولة مرة أخرى.'
          : 'Unable to sign in with Google. Please try again.'
      );
    } finally {
      setSigningIn(false);
    }
  };

  const handleSignOut = async () => {
    await logOut();
    setProfile(null);
    setView('public');
  };

  const toggleLang = () => setLang((prev) => (prev === 'ar' ? 'en' : 'ar'));

  if (!authChecked) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-[#F7FAFC] text-[#153B5B] text-sm">
        {lang === 'ar' ? 'جارٍ تحميل منصة العيادة...' : 'Loading clinic platform...'}
      </div>
    );
  }

  return (
    <>
      {authError && (
        <div className="fixed bottom-4 inset-x-4 max-w-md mx-auto z-50 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs shadow-sm flex items-center justify-between gap-3">
          <span>{authError}</span>
          <button onClick={() => setAuthError('')} className="font-bold cursor-pointer">×</button>
        </div>
      )}

      {view === 'workspace' && profile ? (
        profile.roleCode === 'patient' ? (
          <PatientPortal
            lang={lang}
            onToggleLang={toggleLang}
            profile={profile}
            onGoPublic={() => setView('public')}
            onSignOut={handleSignOut}
            onProfileUpdated={loadCurrentProfile}
          />
        ) : (
          <ClinicDashboard
            lang={lang}
            onToggleLang={toggleLang}
            profile={profile}
            onGoPublic={() => setView('public')}
            onSignOut={handleSignOut}
            onClinicUpdated={loadPublicClinic}
          />
        )
      ) : (
        <PublicWebsite
          lang={lang}
          onToggleLang={toggleLang}
          settings={settings}
          branch={branch}
          doctor={doctor}
          profile={profile}
          onSignIn={handleSignIn}
          onOpenWorkspace={() => setView('workspace')}
          signingIn={signingIn}
        />
      )}
    </>
  );
}
