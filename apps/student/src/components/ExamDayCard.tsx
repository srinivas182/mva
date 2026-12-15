import { ApiError, colors, type ExamDay, radius } from '@mva/shared';
import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ErrorText } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const E = t.examDay;

/**
 * Sprint 14C: Mayura Exam Day. A full mock at the real exam time, once a month, for every
 * student of the exam. On screen (phone or computer) or on paper. No rank.
 */
export function ExamDayCard({ day }: { day: ExamDay }) {
  const { api } = useSession();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const when = new Date(day.starts_at).toLocaleString('en-IN', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: 'numeric',
    minute: '2-digit',
  });
  const mine = day.attempt;

  async function onPaper() {
    setBusy(true);
    setError(null);
    try {
      const r = await api.startExamDay(day.id, 'paper');
      if (r.mode === 'paper') router.push({ pathname: '/paper', params: { id: String(r.paper.id) } });
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  const action = mine
    ? mine.status === 'submitted'
      ? { label: E.report, go: () => router.push({ pathname: '/result/[id]', params: { id: String(mine.id) } }) }
      : mine.mode === 'omr'
        ? { label: E.continuePaper, go: () => router.push({ pathname: '/paper', params: { id: String(mine.id) } }) }
        : { label: E.continue, go: () => router.push({ pathname: '/exam', params: { id: String(mine.id) } }) }
    : day.state === 'open'
      ? { label: E.start, go: () => router.push({ pathname: '/exam', params: { examDay: String(day.id) } }) }
      : null;

  return (
    <View style={styles.card} accessibilityRole="summary">
      <Text style={styles.kicker}>{E.kicker}</Text>
      <Text style={styles.title}>{day.title}</Text>
      <Text style={styles.line}>{E.when(when, day.minutes)}</Text>
      <Text style={styles.line}>{mine ? (mine.status === 'submitted' ? E.done : E.going) : E.states[day.state]}</Text>
      {action ? (
        <Pressable accessibilityRole="button" onPress={action.go} style={styles.primary}>
          <Text style={styles.primaryText}>{action.label}</Text>
        </Pressable>
      ) : null}
      {!mine && day.state === 'open' ? (
        <Pressable accessibilityRole="button" disabled={busy} onPress={onPaper} style={styles.ghost}>
          <Text style={styles.ghostText}>{E.paper}</Text>
        </Pressable>
      ) : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { gap: 6, padding: 18, borderRadius: radius.lg, backgroundColor: colors.primaryDeep },
  kicker: { color: colors.gold, fontFamily: fonts.strong, fontSize: 12 },
  title: { color: '#fff', fontFamily: fonts.display, fontSize: 19 },
  line: { color: '#CFE2E4', fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  primary: {
    marginTop: 8,
    minHeight: 48,
    borderRadius: radius.md,
    backgroundColor: colors.gold,
    alignItems: 'center',
    justifyContent: 'center',
  },
  primaryText: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 15 },
  ghost: { minHeight: 44, borderRadius: radius.md, borderWidth: 1, borderColor: '#3B6676', alignItems: 'center', justifyContent: 'center' },
  ghostText: { color: '#fff', fontFamily: fonts.strong, fontSize: 14 },
});
