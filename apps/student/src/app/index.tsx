import { Redirect } from 'expo-router';
import { Loading } from '@/components/ui';
import { routeFor } from '@/lib/rules';
import { useSession } from '@/lib/session';

/** Start: signed out → sign in; signed in → wherever the server says comes next. */
export default function Start() {
  const { ready, student } = useSession();
  if (!ready) return <Loading />;
  return <Redirect href={student ? routeFor(student.next) : '/sign-in'} />;
}
