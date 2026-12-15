import { ApiError, colors, type PilotState, radius } from '@mva/shared';
import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ErrorText } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const P = t.pilot;

/** Sprint 15C: the pilot's starting and 8-week checks, and the feedback questions, on Today. */
export function PilotCard({ state }: { state: PilotState }) {
  const { api } = useSession();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const check = state.check;
  if (!state.pilot || (!check && !state.feedback)) return null;

  async function start() {
    if (!check) return;
    if (check.attempt_id && check.state === 'in_progress') {
      router.push({ pathname: '/exam', params: { id: String(check.attempt_id) } });
      return;
    }
    setBusy(true);
    setError(null);
    try {
      const r = await api.startPilotCheck();
      router.push({ pathname: '/exam', params: { id: String(r.test.id) } });
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  const closes = check ? new Date(check.closes_on).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' }) : '';
  return (
    <View style={styles.card} accessibilityRole="summary">
      {check && check.state !== 'done' ? (
        <>
          <Text style={styles.title}>{P.checkTitle[check.kind]}</Text>
          <Text style={styles.line}>{P.checkLead(check.questions, check.minutes, closes)}</Text>
          {check.kind === 'endline' ? <Text style={styles.line}>{P.endlineLead}</Text> : null}
          <Pressable accessibilityRole="button" disabled={busy} onPress={start} style={styles.primary}>
            <Text style={styles.primaryText}>{check.state === 'in_progress' ? P.resume : P.start}</Text>
          </Pressable>
        </>
      ) : check ? (
        <Text style={styles.line}>{P.done}</Text>
      ) : null}
      {state.feedback ? (
        <Pressable accessibilityRole="button" onPress={() => router.push('/pilot-feedback')} style={styles.ghost}>
          <Text style={styles.ghostText}>{P.open}</Text>
        </Pressable>
      ) : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { gap: 6, padding: 18, borderRadius: radius.lg, backgroundColor: '#EEF0FD' },
  title: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 19 },
  line: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  primary: {
    marginTop: 8,
    minHeight: 48,
    borderRadius: radius.md,
    backgroundColor: colors.primaryDeep,
    alignItems: 'center',
    justifyContent: 'center',
  },
  primaryText: { color: '#fff', fontFamily: fonts.strong, fontSize: 15 },
  ghost: {
    marginTop: 6,
    minHeight: 44,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.primary,
    alignItems: 'center',
    justifyContent: 'center',
  },
  ghostText: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14 },
});
