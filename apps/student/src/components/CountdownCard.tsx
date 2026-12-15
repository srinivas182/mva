import { colors, type ExamChecklist, radius } from '@mva/shared';
import { router } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

const C = t.countdown;

/** 12:30 → 12:30 pm, for the reporting time line. */
function friendly(hhmm: string): string {
  const [h, m] = hhmm.split(':').map(Number);
  return `${((h + 11) % 12) + 1}:${String(m).padStart(2, '0')} ${h >= 12 ? 'pm' : 'am'}`;
}

/**
 * Sprint 14D: days to the real exam, on Today. Shown once HQ has approved this year's date.
 * In the final week it says so plainly (revision only) and opens the exam-day checklist.
 */
export function CountdownCard({ data }: { data: ExamChecklist }) {
  if (!data.exam || data.days_left == null) return null;
  const hasList = (data.groups?.length ?? 0) > 0;
  const close = data.days_left <= 30;
  const done = data.groups?.reduce((n, g) => n + g.items.filter((i) => i.ticked).length, 0) ?? 0;
  const total = data.groups?.reduce((n, g) => n + g.items.length, 0) ?? 0;

  return (
    <View style={[styles.card, data.final_week && styles.final]} accessibilityRole="summary">
      <Text style={styles.days}>{C.days(data.days_left, data.exam.name)}</Text>
      <Text style={styles.line}>{data.final_week ? C.finalWeek : C.calm}</Text>
      {data.days_left <= 1 && data.reporting ? <Text style={styles.line}>{C.reporting(friendly(data.reporting))}</Text> : null}
      {hasList && close ? (
        <Pressable accessibilityRole="button" onPress={() => router.push('/checklist')} style={styles.button}>
          <Text style={styles.buttonText}>{C.open}</Text>
          <Text style={styles.count}>{t.checklist.progress(done, total)}</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { gap: 6, padding: 18, borderRadius: radius.lg, backgroundColor: '#E7F2F3' },
  final: { backgroundColor: '#FFF4DC' },
  days: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 22 },
  line: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  button: {
    marginTop: 8,
    minHeight: 48,
    paddingHorizontal: 16,
    borderRadius: radius.md,
    backgroundColor: colors.primaryDeep,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  buttonText: { color: '#fff', fontFamily: fonts.strong, fontSize: 15 },
  count: { color: colors.gold, fontFamily: fonts.strong, fontSize: 13 },
});
