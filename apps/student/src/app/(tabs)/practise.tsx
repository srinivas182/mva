import type { PlanTask } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Card, ErrorText, HeroLead, HeroTitle, Label, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { queue } from '@/lib/offline';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

/**
 * Practise: the practice and revision in the student's plan for the week. The question ladder
 * (harder with every right answer) opens here with the practice engine.
 */
export default function Practise() {
  const { api } = useSession();
  const [days, setDays] = useState<{ date: string; tasks: PlanTask[] }[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      api.planWeek().then(
        (r) => setDays(r.days.map((d) => ({ ...d, tasks: d.tasks.filter((x) => x.kind !== 'lesson') })).filter((d) => d.tasks.length > 0)),
        () => setError(t.common.offline),
      );
    }, [api]),
  );

  const markDone = (task: PlanTask) => {
    const done = () =>
      setDays(
        (ds) => ds?.map((d) => ({ ...d, tasks: d.tasks.map((x) => (x.id === task.id ? { ...x, status: 'done' as const } : x)) })) ?? null,
      );
    api.completeTask(task.id).then(done, () => {
      queue({ kind: 'done', task: task.id });
      done();
    });
  };

  return (
    <Screen
      hero={
        <>
          <HeroTitle>{t.practise.title}</HeroTitle>
          <HeroLead>{t.practise.lead}</HeroLead>
        </>
      }
    >
      {error ? <ErrorText>{error}</ErrorText> : null}
      <Card>
        <Lead muted>{t.practise.soon}</Lead>
      </Card>
      {days?.map((d, i) => (
        <View key={d.date} style={styles.group}>
          <Label>{i === 0 && d.date === days[0].date ? t.practise.day(d.date) : t.practise.day(d.date)}</Label>
          {d.tasks.map((task) => (
            <View key={task.id} style={[styles.row, task.status === 'done' && styles.done]}>
              <View style={styles.flex}>
                <Text style={styles.title}>
                  {t.home.kinds[task.kind]}: {task.title}
                </Text>
                <Text style={styles.small}>
                  {task.subject} · {task.minutes} min{task.level ? ` · ${t.home.level(task.level)}` : ''}
                </Text>
              </View>
              {task.status === 'done' ? (
                <Text style={styles.tick}>✓</Text>
              ) : (
                <Pressable accessibilityRole="button" onPress={() => markDone(task)} style={styles.btn}>
                  <Text style={styles.btnText}>{t.home.markDone}</Text>
                </Pressable>
              )}
            </View>
          ))}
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
  done: { opacity: 0.6 },
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 15 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  tick: { color: colors.success, fontFamily: fonts.display, fontSize: 18 },
  btn: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 99, backgroundColor: colors.background },
  btnText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 13 },
});
