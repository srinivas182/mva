import type { ChapterRow } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Chip, Chips, ErrorText, HeroLead, HeroTitle, Label, Loading, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

/** Where the student stands in each chapter (Sprint 6 mastery): never a score. */
const PILL: Record<ChapterRow['mastery'], { bg: string; fg: string }> = {
  mastered: { bg: '#0E6B73', fg: '#FFFFFF' },
  strong: { bg: '#E3F7E8', fg: '#1E7A43' },
  practising: { bg: '#FDF0D2', fg: '#8A5A00' },
  learning: { bg: '#E8EAFB', fg: '#3B4AB8' },
  needs_refresh: { bg: '#FFE9DF', fg: '#B2401A' },
  not_started: { bg: '#EEF3F4', fg: '#4B6670' },
};

/** Learn: every chapter of the student's exam, by subject, with where they stand (never a score). */
export default function Learn() {
  const { api } = useSession();
  const [subjects, setSubjects] = useState<{ subject: string; chapters: ChapterRow[] }[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [pick, setPick] = useState<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      api.planChapters().then(
        (r) => setSubjects(r.subjects),
        () => setError(t.common.offline),
      );
    }, [api]),
  );

  return (
    <Screen
      tabbed
      hero={
        <>
          <HeroTitle>{t.learn.title}</HeroTitle>
          <HeroLead>{t.learn.lead}</HeroLead>
        </>
      }
    >
      {error ? <ErrorText>{error}</ErrorText> : null}
      {!subjects && !error ? <Loading /> : null}
      {subjects && subjects.length > 1 ? (
        <Chips>
          {subjects.map((s) => (
            <Chip
              key={s.subject}
              label={s.subject}
              selected={(pick ?? subjects[0].subject) === s.subject}
              onPress={() => setPick(s.subject)}
            />
          ))}
        </Chips>
      ) : null}
      {/* One subject at a time (Sprint 8D): about 30–45 rows instead of 130 on a low-end phone. */}
      {subjects
        ?.filter((s) => s.subject === (pick ?? subjects[0]?.subject))
        .map((s) => (
          <View key={s.subject} style={styles.group}>
            <Label>
              {s.subject} · {t.learn.teacherOf(s.subject)}
            </Label>
            {s.chapters.map((c) => {
              const open = !!c.lesson_id;
              return (
                <Pressable
                  key={c.unit_id}
                  accessibilityRole="button"
                  // Sprint 19A: a chapter opens its topics and their packs.
                  onPress={() => router.push({ pathname: '/chapter/[id]', params: { id: String(c.unit_id) } })}
                  style={styles.row}
                >
                  <View style={styles.flex}>
                    <Text style={styles.title}>{c.title}</Text>
                    <Text style={styles.small}>{c.lesson_done ? t.learn.lessonDone : open ? t.learn.lessonReady : t.learn.lessonSoon}</Text>
                  </View>
                  <View style={[styles.pill, { backgroundColor: PILL[c.mastery].bg }]}>
                    <Text style={[styles.pillText, { color: PILL[c.mastery].fg }]}>{t.mastery[c.mastery]}</Text>
                  </View>
                </Pressable>
              );
            })}
          </View>
        ))}
    </Screen>
  );
}

const styles = StyleSheet.create({
  group: { gap: spacing.sm },
  flex: { flex: 1, gap: 2 },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    padding: spacing.lg,
  },
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 15 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  pill: { borderRadius: 99, paddingHorizontal: 10, paddingVertical: 4 },
  pillText: { fontFamily: fonts.strong, fontSize: 12 },
});
