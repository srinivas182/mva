import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { colors, type Habit, radius } from '@mva/shared';
import { Card } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const H = t.habit;

/** Sprint 17D: the student's chosen daily goal and a forgiving streak. No shame, ever. */
export function HabitCard() {
  const { api } = useSession();
  const [habit, setHabit] = useState<Habit | null>(null);
  const [picking, setPicking] = useState(false);
  const [open, setOpen] = useState(false);
  useEffect(() => {
    api.habit().then(setHabit, () => undefined);
  }, [api]);
  if (!habit) return null;
  const pct = Math.min(100, Math.round((habit.today / habit.goal) * 100));

  return (
    <Card>
      <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={() => setOpen(!open)} style={styles.row}>
        <Text style={styles.title}>{H.title}</Text>
        <Text style={styles.streak}>{H.streak(habit.streak)}</Text>
      </Pressable>
      <Text style={styles.body}>{habit.done_today ? H.doneToday : H.progress(habit.today, habit.goal)}</Text>
      <View style={styles.bar}>
        <View style={[styles.fill, { width: `${Math.max(3, pct)}%` }]} />
      </View>
      <View style={styles.week} accessibilityLabel={habit.week.map((d) => (d.kept ? '✓' : '·')).join(' ')}>
        {habit.week.map((d) => (
          <View key={d.day} style={[styles.dot, d.kept && styles.dotOn]} />
        ))}
      </View>
      {open ? (
        <>
          <Text style={styles.small}>{habit.spare_day ? H.spare : H.spareUsed}</Text>
          <Pressable accessibilityRole="button" onPress={() => setPicking(!picking)} style={styles.link}>
            <Text style={styles.linkText}>{H.change}</Text>
          </Pressable>
        </>
      ) : null}
      {open && picking ? (
        <View style={styles.goals}>
          {habit.goals.map((g) => (
            <Pressable
              key={g}
              accessibilityRole="radio"
              accessibilityState={{ selected: g === habit.goal }}
              onPress={() => {
                setPicking(false);
                api.setDailyGoal(g).then(setHabit, () => undefined);
              }}
              style={[styles.goal, g === habit.goal && styles.goalOn]}
            >
              <Text style={styles.small}>{H.perDay(g)}</Text>
            </Pressable>
          ))}
        </View>
      ) : null}
    </Card>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  streak: { color: colors.gold, fontFamily: fonts.bodyBold, fontSize: 14 },
  body: { color: colors.text, fontFamily: fonts.body, fontSize: 15 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  bar: { height: 8, borderRadius: 4, backgroundColor: '#E3EEEE', overflow: 'hidden', marginVertical: 6 },
  fill: { height: 8, borderRadius: 4, backgroundColor: colors.lagoon },
  week: { flexDirection: 'row', gap: 8, marginVertical: 4 },
  dot: { width: 14, height: 14, borderRadius: 7, backgroundColor: '#E3EEEE' },
  dotOn: { backgroundColor: colors.gold },
  link: { alignSelf: 'flex-start', paddingVertical: 6 },
  linkText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14, textDecorationLine: 'underline' },
  goals: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  goal: { paddingVertical: 8, paddingHorizontal: 12, borderRadius: radius.pill, borderWidth: 1, borderColor: '#D5E3E3' },
  goalOn: { borderColor: colors.primary, backgroundColor: '#E8F5F4' },
});
