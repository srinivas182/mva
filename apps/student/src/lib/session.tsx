import { createContext, type ReactNode, useContext, useEffect, useState } from 'react';
import { type ApiClient, createApiClient, type StudentProfile } from '@mva/shared';
import { apiBaseUrl } from './config';
import { storage } from './storage';

const TOKEN = 'mva.token';

/** The sign-in token lives outside React so the API client can read it at call time. */
const token: { value: string | null } = { value: null };
const api = createApiClient(apiBaseUrl, fetch, () => token.value);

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
    return (await api.me()).student;
  } catch (e) {
    if ((e as { status?: number }).status === 401) {
      token.value = null;
      await storage.remove(TOKEN);
    }
    return null;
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
    setStudent,
    signedIn: async (t, s) => {
      token.value = t;
      await storage.set(TOKEN, t);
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
