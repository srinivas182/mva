import type { PlanTask, PracticeOverview } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Ladder } from '@/components/practice/Ladder';
import { Card, Chip, Chips, ErrorText, HeroLead, HeroTitle, Label, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const T = t.practise;

/**
 * Practise: today's practice and revision from the plan, then every chapter that has approved
 * questions, with the level reached and how many of the examiner's question types are met.
 */
export default function Practise() {
  const { api } = useSession();
  const [today, setToday] = useState<PlanTask[] | null>(null);
  const [overview, setOverview] = useState<PracticeOverview | null>(null);
  const [pick, setPick] = useState<string | null>(null);
  const subjectsOf = [...new Set((overview?.chapters ?? []).map((c) => c.subject))];
  const [error, setError] = useState<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      api.planToday().then(
        (d) => setToday(d.tasks.filter((x) => x.kind !== 'lesson')),
        () => setError(t.common.offline),
      );
      api.practice().then(setOverview, () => setError(t.common.offline));
    }, [api]),
  );

  const open = (params: Record<string, string>) => router.push({ pathname: '/practice', params });

  return (
    <Screen
      tabbed
      hero={
        <>
          <HeroTitle>{T.title}</HeroTitle>
          <HeroLead>{T.lead}</HeroLead>
        </>
      }
    >
      {error ? <ErrorText>{error}</ErrorText> : null}

      {overview ? (
        <View style={styles.tiles}>
          <Pressable
            accessibilityRole="button"
            onPress={() => router.push({ pathname: '/practice', params: { kind: 'recap_week' } })}
            style={styles.tile}
          >
            <Text style={styles.title}>{t.habit.recap}</Text>
            <Text style={styles.small}>{t.habit.recapSub}</Text>
          </Pressable>
          <Pressable accessibilityRole="button" onPress={() => router.push('/drills')} style={styles.tile}>
            <Text style={styles.title}>{t.drills.tile}</Text>
            <Text style={styles.small}>{t.drills.tileSub}</Text>
          </Pressable>
          <Pressable accessibilityRole="button" onPress={() => router.push('/skills')} style={styles.tile}>
            <Text style={styles.title}>{t.skills.tile}</Text>
            <Text style={styles.small}>{t.skills.tileSub}</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            onPress={() => router.push('/notebook')}
            style={[styles.tile, overview.mistakes.due > 0 && styles.tileDue]}
          >
            <Text style={styles.tileValue}>{overview.mistakes.due}</Text>
            <Text style={styles.title}>{t.notebook.tile}</Text>
            <Text style={styles.small}>
              {overview.mistakes.due ? t.notebook.due(overview.mistakes.due) : t.notebook.open(overview.mistakes.open)}
            </Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            onPress={() => router.push('/flashcards')}
            style={[styles.tile, overview.flashcards_due > 0 && styles.tileDue]}
          >
            <Text style={styles.tileValue}>{overview.flashcards_due}</Text>
            <Text style={styles.title}>{t.flashcards.tile}</Text>
            <Text style={styles.small}>{t.flashcards.due(overview.flashcards_due)}</Text>
          </Pressable>
        </View>
      ) : null}

      <Pressable accessibilityRole="button" onPress={() => router.push('/tests')} style={styles.testsBanner}>
        <View style={styles.flex}>
          <Text style={styles.testsTitle}>{t.tests.tile}</Text>
          <Text style={styles.testsLead}>{t.tests.lead}</Text>
        </View>
        <Text style={styles.testsGo}>{T.start}</Text>
      </Pressable>

      <Pressable accessibilityRole="button" onPress={() => router.push('/rehearsals')} style={[styles.testsBanner, styles.rehearsalBanner]}>
        <View style={styles.flex}>
          <Text style={styles.testsTitle}>{t.rehearsals.home}</Text>
          <Text style={styles.testsLead}>{t.rehearsals.homeSub}</Text>
        </View>
        <Text style={styles.testsGo}>{t.rehearsals.openShort}</Text>
      </Pressable>

      {today && today.length > 0 ? (
        <View style={styles.group}>
          <Label>{T.today}</Label>
          {today.map((task) => (
            <View key={task.id} style={[styles.row, task.status === 'done' && styles.done]}>
              <View style={styles.flex}>
                <Text style={styles.title}>
                  {t.home.kinds[task.kind]}: {task.title}
                </Text>
                <Text style={styles.small}>{task.reason ?? `${task.subject} · ${T.minutes(task.minutes)}`}</Text>
              </View>
              {task.status === 'done' ? (
                <Text style={styles.tick}>✓</Text>
              ) : (
                <Pressable
                  accessibilityRole="button"
                  onPress={() =>
                    task.kind === 'test'
                      ? router.push({ pathname: '/exam', params: { kind: 'weekly', task: String(task.id) } })
                      : open({ kind: task.kind, task: String(task.id), unit: String(task.unit_id) })
                  }
                  style={styles.go}
                >
                  <Text style={styles.goText}>{T.start}</Text>
                </Pressable>
              )}
            </View>
          ))}
        </View>
      ) : null}

      <View style={styles.group}>
        <Label>{T.chapters}</Label>
        {overview && overview.chapters.length === 0 ? (
          <Card>
            <Lead muted>{T.none}</Lead>
          </Card>
        ) : (
          <Lead muted>{T.chaptersLead}</Lead>
        )}
        {subjectsOf.length > 1 ? (
          <Chips>
            {subjectsOf.map((sub) => (
              <Chip key={sub} label={sub} selected={(pick ?? subjectsOf[0]) === sub} onPress={() => setPick(sub)} />
            ))}
          </Chips>
        ) : null}
        {/* One subject at a time (Sprint 8D), so a low-end phone draws a short list. */}
        {overview?.chapters
          .filter((c) => subjectsOf.length < 2 || c.subject === (pick ?? subjectsOf[0]))
          .map((c) => (
            <View key={c.unit_id} style={styles.chapter}>
              <View style={styles.chapterHead}>
                <View style={styles.flex}>
                  <Text style={styles.title}>{c.title}</Text>
                  <Text style={styles.small}>
                    {c.subject} · {t.mastery[c.mastery]}
                    {c.level ? ` · ${T.levelNow(c.level)}` : ''}
                  </Text>
                </View>
                <Ladder level={c.level ?? 0} max={overview.max_level} dark={false} small />
              </View>
              {c.types_total > 0 ? (
                <View style={styles.typesRow}>
                  <View style={styles.track}>
                    <View style={[styles.fill, { width: `${Math.round((c.types_met / c.types_total) * 100)}%` }]} />
                  </View>
                  <Text style={styles.small}>{T.types(c.types_met, c.types_total)}</Text>
                </View>
              ) : null}
              <View style={styles.actions}>
                <Pressable
                  accessibilityRole="button"
                  onPress={() => open({ kind: 'practice', unit: String(c.unit_id) })}
                  style={[styles.action, styles.actionMain]}
                >
                  <Text style={[styles.actionText, styles.actionMainText]}>{T.practiseThis}</Text>
                </Pressable>
                <Pressable
                  accessibilityRole="button"
                  onPress={() => router.push({ pathname: '/examiner/[unit]', params: { unit: String(c.unit_id) } })}
                  style={styles.action}
                >
                  <Text style={styles.actionText}>{T.examiner}</Text>
                </Pressable>
                <Pressable
                  accessibilityRole="button"
                  onPress={() => router.push({ pathname: '/exam', params: { kind: 'chapter', unit: String(c.unit_id) } })}
                  style={styles.action}
                >
                  <Text style={styles.actionText}>{t.tests.chapterTest}</Text>
                </Pressable>
              </View>
            </View>
          ))}
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  group: { gap: spacing.sm },
  tiles: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  tile: {
    flexGrow: 1,
    flexBasis: '46%', // two tiles a row: long words never break on small phones (learner walkthrough, Sprint 17)
    gap: 2,
    padding: spacing.lg,
    borderRadius: radius.lg,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.surface,
  },
  tileDue: { borderColor: colors.gold },
  tileTests: { backgroundColor: colors.primaryDeep, borderColor: colors.primaryDeep, justifyContent: 'flex-end' },
  tileTestsText: { color: '#fff' },
  tileTestsSmall: { color: '#A9C3C5' },
  tileValue: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 26 },
  flex: { flex: 1, gap: 2 },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    padding: spacing.lg,
  },
  done: { opacity: 0.6 },
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 15 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  tick: { color: colors.success, fontFamily: fonts.display, fontSize: 18 },
  go: { paddingHorizontal: 16, paddingVertical: 10, borderRadius: 99, backgroundColor: colors.primaryDeep },
  goText: { color: '#fff', fontFamily: fonts.strong, fontSize: 13 },
  chapter: { gap: spacing.md, backgroundColor: colors.surface, borderRadius: radius.lg, padding: spacing.lg },
  chapterHead: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  typesRow: { gap: 6 },
  track: { height: 6, borderRadius: 9, backgroundColor: '#E6F0F1', overflow: 'hidden' },
  fill: { height: 6, borderRadius: 9, backgroundColor: colors.lagoon },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  action: {
    flexGrow: 1,
    flexBasis: '40%',
    minHeight: 44,
    borderRadius: 99,
    borderWidth: 1,
    borderColor: '#C7D8DA',
    alignItems: 'center',
    justifyContent: 'center',
  },
  actionMain: { flexBasis: '100%', backgroundColor: colors.primaryDeep, borderColor: colors.primaryDeep },
  testsBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: spacing.lg,
    borderRadius: radius.lg,
    backgroundColor: colors.primaryDeep,
  },
  rehearsalBanner: { backgroundColor: colors.primary },
  testsTitle: { color: '#fff', fontFamily: fonts.heading, fontSize: 17 },
  testsLead: { color: '#A9C3C5', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  testsGo: {
    color: colors.primaryDeep,
    backgroundColor: colors.gold,
    fontFamily: fonts.strong,
    fontSize: 13,
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderRadius: 99,
    overflow: 'hidden',
  },
  actionText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
  actionMainText: { color: '#fff' },
});
