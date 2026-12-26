import { createContext, type ReactNode, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { View } from 'react-native';
import { type ApiClient, createApiClient, type DeviceMode, type StudentProfile } from '@mva/shared';
import { router, usePathname } from 'expo-router';
import { getLanguage, type Lang, setLanguage, shippedDictionary } from '@/i18n/en';
import type { Translation } from '@/i18n/kn';
import { mergeStrings, nestStrings } from './strings';
import { apiBaseUrl } from './config';
import { wipe, wipePersonal } from './offline';
import { idleLimitMs } from './rules';
import { storage } from './storage';

const TOKEN = 'mva.token';
const PROFILE = 'mva.student';
const MODE = 'mva.mode';
const LANG = 'mva.lang'; // Sprint 24A: the app's language, kept on the device // Sprint 23F: own phone, shared tablet (family) or college lab

/** The sign-in token lives outside React so the API client can read it at call time. */
const token: { value: string | null } = { value: null };
const planShown = { value: false };
const api = createApiClient(
  apiBaseUrl,
  fetch,
  () => token.value,
  (e) => {
    // Sprint 7C: when the free days are over, take the student to their plans (once at a time).
    if (e.status === 402 && e.code === 'plan_needed' && !planShown.value) {
      planShown.value = true;
      setTimeout(() => {
        router.push('/plans?needed=1');
        planShown.value = false;
      }, 0);
    }
  },
  () => getLanguage(),
);

/**
 * Sprint 24D: a language's words: what the app ships, with HQ's words over them. Kept on the device
 * so the language still works without signal; refreshed in the background.
 */
async function applyLanguage(code: Lang): Promise<void> {
  if (code === 'en') return setLanguage('en');
  const key = `mva.strings.${code}`;
  const build = (flat: Record<string, string>) => mergeStrings(shippedDictionary(code) ?? {}, nestStrings(flat)) as Translation;
  try {
    const saved = JSON.parse((await storage.get(key)) ?? '{}') as Record<string, string>;
    setLanguage(code, build(saved));
  } catch {
    setLanguage(code, shippedDictionary(code));
  }
  // Refreshed in the background (a slow signal never holds up opening the app).
  api.languageStrings(code).then(
    async (r) => {
      await storage.set(key, JSON.stringify(r.strings));
      if (getLanguage() === code) setLanguage(code, build(r.strings));
    },
    () => undefined,
  );
}

/** For the few files that need the sign-in outside the API client (the student's own photos). */
export const authToken = () => token.value;

type Session = {
  ready: boolean;
  student: StudentProfile | null;
  api: ApiClient;
  /** Sprint 23F: own phone, shared tablet at home, or college lab computer. */
  mode: DeviceMode;
  signedIn: (token: string, student: StudentProfile, mode?: DeviceMode) => Promise<void>;
  setStudent: (student: StudentProfile) => void;
  /** Own phone: signs out and removes downloads. Shared tablet: locks back to "Who is studying?". Lab: signs out. */
  signOut: () => Promise<void>;
  /** Sprint 24A: the app's language; changing it redraws every screen in that language. */
  lang: Lang;
  changeLanguage: (lang: Lang) => Promise<void>;
};

const Ctx = createContext<Session | null>(null);

/** Asks the server who is signed in; a revoked token (another phone, HQ reset) signs out here. */
async function loadStudent(): Promise<StudentProfile | null> {
  if (!token.value) return null;
  try {
    const me = (await api.me()).student;
    await storage.set(PROFILE, JSON.stringify(me));
    return me;
  } catch (e) {
    if ((e as { status?: number }).status === 401) {
      token.value = null;
      await storage.remove(TOKEN);
      return null;
    }
    // No signal: keep studying with the last known profile (downloaded lessons still play).
    try {
      return JSON.parse((await storage.get(PROFILE)) ?? 'null') as StudentProfile | null;
    } catch {
      return null;
    }
  }
}

/** Holds the token (secure storage on phones) and the student's profile for every screen. */
export function SessionProvider({ children }: { children: ReactNode }) {
  const [ready, setReady] = useState(false);
  const [student, setStudent] = useState<StudentProfile | null>(null);
  const [mode, setMode] = useState<DeviceMode>('own');
  const [lang, setLang] = useState<Lang>('en');
  const lastTouch = useRef(0);
  const pathname = usePathname();

  useEffect(() => {
    let active = true;
    Promise.all([storage.get(TOKEN), storage.get(MODE), storage.get(LANG)]).then(async ([saved, savedMode, savedLang]) => {
      token.value = saved;
      if (savedLang) {
        await applyLanguage(savedLang);
        if (active) setLang(getLanguage());
      }
      const s = await loadStudent();
      if (active) {
        setMode(savedMode === 'family' || savedMode === 'lab' ? savedMode : 'own');
        setStudent(s);
        setReady(true);
      }
    });
    return () => {
      active = false;
    };
  }, []);

  const signOut = useCallback(async () => {
    if (mode !== 'own' && token.value) await wipePersonal(api); // their unsent answers go first
    try {
      await api.logout();
    } catch {
      /* signed out on this device anyway */
    }
    token.value = null;
    await storage.remove(TOKEN);
    await storage.remove(PROFILE);
    // Downloaded lessons belong to this account on an own phone; on a shared tablet they stay to save data.
    if (mode === 'own') await wipe();
    setStudent(null);
    if (mode === 'family') router.replace('/shared');
    if (mode === 'lab') router.replace('/college-lab');
  }, [mode]);

  // Sprint 23F: shared tablets lock and lab computers sign out when nobody touches them for a while.
  useEffect(() => {
    if (mode === 'own' || !student) return;
    lastTouch.current = Date.now();
    const timer = setInterval(() => {
      if (Date.now() - lastTouch.current > idleLimitMs(mode, pathname)) signOut();
    }, 15_000);
    return () => clearInterval(timer);
  }, [mode, student, pathname, signOut]);

  const value: Session = {
    ready,
    student,
    api,
    mode,
    lang,
    changeLanguage: async (l) => {
      await applyLanguage(l);
      await storage.set(LANG, getLanguage());
      setLang(getLanguage());
      if (token.value) api.setLanguage(getLanguage()).catch(() => undefined); // tips and messages follow
    },
    setStudent: (s) => {
      storage.set(PROFILE, JSON.stringify(s)).catch(() => undefined);
      setStudent(s);
    },
    signedIn: async (t, s, m = 'own') => {
      token.value = t;
      await storage.set(TOKEN, t);
      await storage.set(PROFILE, JSON.stringify(s));
      await storage.set(MODE, m);
      // Sprint 24A: a new device takes the language the student chose before.
      if (s.language && s.language !== getLanguage() && !(await storage.get(LANG))) {
        await applyLanguage(s.language);
        await storage.set(LANG, getLanguage());
        setLang(getLanguage());
      }
      setMode(m);
      setStudent(s);
    },
    signOut,
  };

  return (
    <Ctx.Provider value={value}>
      <View
        key={lang}
        style={{ flex: 1 }}
        onStartShouldSetResponderCapture={() => {
          lastTouch.current = Date.now();
          return false;
        }}
      >
        {children}
      </View>
    </Ctx.Provider>
  );
}

export function useSession(): Session {
  const s = useContext(Ctx);
  if (!s) throw new Error('useSession outside SessionProvider');
  return s;
}
