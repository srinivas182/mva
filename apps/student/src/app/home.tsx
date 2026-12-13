import type { PlanDay, PlanTask } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { MeButton } from '@/components/brand';
import { Card, ErrorText, HeroLead, HeroTitle, Label, Lead, Screen } from '@/components/ui';
import { cachePlan, cachedPlan, downloadAhead, flush, listDownloads, queue } from '@/lib/offline';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

/** Today: Gargi's note, today's one focus, and the plan. Lessons open from here. */
export default function Home() {
  const { api, student } = useSession();
  const [offline, setOffline] = useState(false);
  const [saved, setSaved] = useState<number[]>([]);
  const [day, setDay] = useState<PlanDay | null>(null);
  const [error, setError] = useState<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      let active = true;
      (async () => {
        await flush(api); // progress made offline goes first
        try {
          const today = await api.planToday();
          cachePlan(today);
          if (active) {
            setDay(today);
            setOffline(false);
          }
          await downloadAhead(api); // on Wi-Fi (or allowed mobile data) the next days' lessons are saved now
        } catch (e) {
          const cached = cachedPlan();
          if (!active) return;
          if (cached && (e as { status?: number }).status === undefined) {
            setDay(cached);
            setOffline(true);
          } else setError(t.common.somethingWrong);
        }
        if (active) setSaved(listDownloads().map((m) => m.id));
      })();
      return () => {
        active = false;
      };
    }, [api]),
  );

  const open = (task: PlanTask) => {
    if (task.kind === 'lesson' && task.lesson_id) router.push({ pathname: '/lesson/[id]', params: { id: String(task.lesson_id) } });
  };

  return (
    <Screen
      action={<MeButton name={student?.name ?? null} onPress={() => router.push('/me')} />}
      hero={
        <>
          <HeroTitle>{t.home.greeting(student?.name ?? null)}</HeroTitle>
          <HeroLead>{day?.focus ?? t.home.partOfDay(new Date().getHours())}</HeroLead>
        </>
      }
    >
      {error ? <ErrorText>{error}</ErrorText> : null}
      {offline ? (
        <Card>
          <Lead muted>{t.home.offline}</Lead>
        </Card>
      ) : null}
      {day?.note ? (
        <View style={styles.note}>
          <Text style={styles.noteFrom}>Gargi</Text>
          <Text style={styles.noteText}>{day.note}</Text>
        </View>
      ) : null}
      {day ? (
        <>
          <View style={styles.row}>
            <Label>{t.home.today}</Label>
            <Text style={styles.small}>{t.home.planned(day.minutes.done, day.minutes.planned)}</Text>
          </View>
          {day.tasks.length === 0 ? (
            <Card>
              <Lead muted>{t.home.empty}</Lead>
            </Card>
          ) : null}
          {day.tasks.map((task) => {
            const done = task.status === 'done';
            const canOpen = task.kind === 'lesson' && !!task.lesson_id && !done && (!offline || saved.includes(task.lesson_id));
            return (
              <Pressable
                key={task.id}
                accessibilityRole="button"
                disabled={!canOpen}
                onPress={() => open(task)}
                style={[styles.task, canOpen && styles.taskLive, done && styles.taskDone]}
              >
                <View style={[styles.badge, styles[task.kind]]}>
                  <Text style={styles.badgeText}>{done ? '✓' : t.home.kinds[task.kind].slice(0, 1)}</Text>
                </View>
                <View style={styles.flex}>
                  <Text style={[styles.taskTitle, canOpen && styles.light, done && styles.struck]}>
                    {t.home.kinds[task.kind]}: {task.title}
                  </Text>
                  <Text style={[styles.small, canOpen && styles.lightMuted]}>
                    {task.subject} · {task.minutes} min
                    {task.level ? ` · ${t.home.level(task.level)}` : ''}
                    {task.moved_from ? ` · ${t.home.moved}` : ''}
                    {task.lesson_id && saved.includes(task.lesson_id) ? ` · ${t.home.saved}` : ''}
                  </Text>
                  {task.kind === 'lesson' && !task.lesson_id && !done ? <Text style={styles.small}>{t.home.noLessonYet}</Text> : null}
                </View>
                {!done && task.kind !== 'lesson' ? (
                  <Pressable
                    accessibilityRole="button"
                    onPress={() =>
                      api.completeTask(task.id).then(setDay, () => {
                        queue({ kind: 'done', task: task.id }); // offline: sent later
                        setDay({ ...day, tasks: day.tasks.map((x) => (x.id === task.id ? { ...x, status: 'done' } : x)) });
                      })
                    }
                    style={styles.doneBtn}
                  >
                    <Text style={styles.doneText}>{t.home.markDone}</Text>
                  </Pressable>
                ) : null}
              </Pressable>
            );
          })}
        </>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1, gap: 2 },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  note: { backgroundColor: colors.primaryDeep, borderRadius: radius.lg, padding: spacing.xl, gap: 6 },
  noteFrom: { color: colors.gold, fontFamily: fonts.strong, fontSize: 13 },
  noteText: { color: '#fff', fontFamily: fonts.bodyBold, fontSize: 16, lineHeight: 23 },
  task: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    padding: spacing.lg,
  },
  taskLive: { backgroundColor: colors.primary },
  taskDone: { opacity: 0.6 },
  badge: { width: 40, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  lesson: { backgroundColor: colors.gold },
  practice: { backgroundColor: '#E1F1F1' },
  revise: { backgroundColor: '#E8EAFB' },
  badgeText: { fontFamily: fonts.heading, fontSize: 16, color: colors.primaryDeep },
  taskTitle: { color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  light: { color: '#fff' },
  lightMuted: { color: '#CDE6E7' },
  struck: { textDecorationLine: 'line-through' },
  doneBtn: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 99, backgroundColor: colors.background },
  doneText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 13 },
});
