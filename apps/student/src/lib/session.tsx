import { createContext, type ReactNode, useContext, useEffect, useState } from 'react';
import { type ApiClient, createApiClient, type StudentProfile } from '@mva/shared';
import { router } from 'expo-router';
import { apiBaseUrl } from './config';
import { wipe } from './offline';
import { storage } from './storage';

const TOKEN = 'mva.token';
const PROFILE = 'mva.student';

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
);

/** For the few files that need the sign-in outside the API client (the student's own photos). */
export const authToken = () => token.value;

type Session = {
  ready: boolean;
  student: StudentProfile | null;
  api: ApiClient;
  signedIn: (token: string, student: StudentProfile) => Promise<void>;
  setStudent: (student: StudentProfile) => void;
  signOut: () => Promise<void>;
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

  useEffect(() => {
    let active = true;
    storage.get(TOKEN).then(async (saved) => {
      token.value = saved;
      const s = await loadStudent();
      if (active) {
        setStudent(s);
        setReady(true);
      }
    });
    return () => {
      active = false;
    };
  }, []);

  const value: Session = {
    ready,
    student,
    api,
    setStudent: (s) => {
      storage.set(PROFILE, JSON.stringify(s)).catch(() => undefined);
      setStudent(s);
    },
    signedIn: async (t, s) => {
      token.value = t;
      await storage.set(TOKEN, t);
      await storage.set(PROFILE, JSON.stringify(s));
      setStudent(s);
    },
    signOut: async () => {
      try {
        await api.logout();
      } catch {
        /* signed out on this phone anyway */
      }
      token.value = null;
      await storage.remove(TOKEN);
      await storage.remove(PROFILE);
      await wipe(); // downloaded lessons belong to this account only
      setStudent(null);
    },
  };

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useSession(): Session {
  const s = useContext(Ctx);
  if (!s) throw new Error('useSession outside SessionProvider');
  return s;
}
