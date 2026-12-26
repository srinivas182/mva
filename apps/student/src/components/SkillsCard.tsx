import { colors, radius, type SkillFocus, type SkillsOverview, spacing } from '@mva/shared';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const S = t.skills;

function focusText(f: SkillFocus | null): string | null {
  if (!f) return null;
  if (f.kind === 'misses') return S.focusMisses(f.pattern, f.wrong, f.of);
  if (f.kind === 'unmet') return S.focusUnmet(f.pattern);
  return S.focusClimb(f.level);
}

/**
 * Sprint 20E: My skills on Today: exam readiness out of 100 and the one chapter to work on next.
 * Never compared with other students.
 */
export function SkillsCard() {
  const { api } = useSession();
  const [data, setData] = useState<SkillsOverview | null>(null);
  useEffect(() => {
    api.skills().then(setData, () => null);
  }, [api]);
  const exam = data?.exams[0];
  if (!exam) return null;
  const tried = exam.chapters.filter((c) => (c.score10 ?? 0) > 0 || c.focus);
  const next = [...tried].sort((a, b) => (a.score10 ?? 0) - (b.score10 ?? 0))[0];
  return (
    <Pressable accessibilityRole="button" onPress={() => router.push('/skills')} style={styles.card}>
      <View style={styles.row}>
        <View style={styles.flex}>
          <Text style={styles.kicker}>{S.tile}</Text>
          <Text style={styles.label}>{S.readiness}</Text>
        </View>
        <Text style={styles.value}>
          {exam.readiness}
          <Text style={styles.of}> {S.outOf}</Text>
        </Text>
      </View>
      {/* Sprint 25F: readiness counts the whole syllabus, so a low number early on is explained, not alarming. */}
      <Text style={styles.coverage}>{S.coverage(exam.chapters.filter((c) => c.answers > 0).length, exam.chapters.length)}</Text>
      {next ? (
        <Text style={styles.next}>
          {t.home.skillsNext(next.chapter, (next.score10 ?? 0).toFixed(1))} {focusText(next.focus) ?? ''}
        </Text>
      ) : (
        <Text style={styles.next}>{S.early}</Text>
      )}
      <Text style={styles.open}>{t.home.skillsOpen}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    padding: spacing.lg,
    gap: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  flex: { flex: 1 },
  kicker: { color: colors.primary, fontFamily: fonts.bodyBold, fontSize: 13 },
  label: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  value: { color: colors.primary, fontFamily: fonts.heading, fontSize: 28 },
  of: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  coverage: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  next: { color: colors.text, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  open: { color: colors.primary, fontFamily: fonts.bodyBold, fontSize: 13 },
});
