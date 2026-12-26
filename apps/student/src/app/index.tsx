import { Redirect } from 'expo-router';
import { Loading } from '@/components/ui';
import { routeFor } from '@/lib/rules';
import { useSession } from '@/lib/session';

/** Start: signed out → sign in; signed in → wherever the server says comes next. */
export default function Start() {
  const { ready, student, mode } = useSession();
  if (!ready) return <Loading />;
  // Sprint 23F: a shared tablet opens on "Who is studying?"; a lab computer on the lab sign-in.
  const signedOut = mode === 'family' ? '/shared' : mode === 'lab' ? '/college-lab' : '/sign-in';
  return <Redirect href={student ? routeFor(student.next) : signedOut} />;
}
