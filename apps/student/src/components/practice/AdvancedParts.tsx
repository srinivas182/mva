import { colors, type MarkingCoach, type MatchLists, radius, spacing } from '@mva/shared';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

const A = t.advanced;

/**
 * Sprint 21A: a JEE Advanced passage ("question stem") shared by two or more questions. Open by
 * default; the student can fold it once read, as on the real screen where it stays above.
 */
export function PassageCard({ body }: { body: string }) {
  const [open, setOpen] = useState(true);
  return (
    <View style={styles.passage}>
      <Pressable
        accessibilityRole="button"
        accessibilityState={{ expanded: open }}
        onPress={() => setOpen((o) => !o)}
        style={styles.passageHead}
      >
        <Text style={styles.passageTitle}>{A.passage}</Text>
        <Text style={styles.passageToggle}>{open ? A.fold : A.unfold}</Text>
      </Pressable>
      {open ? <Text style={styles.passageBody}>{body}</Text> : null}
    </View>
  );
}

/** Sprint 21A: List-I and List-II side by side, as IIT prints them. */
export function MatchListsView({ lists }: { lists: MatchLists }) {
  return (
    <View style={styles.lists} accessibilityLabel={A.listsLabel}>
      <View style={styles.listCol}>
        <Text style={styles.listHead}>{A.listOne}</Text>
        {lists.left.map((r) => (
          <View key={r.key} style={styles.listRow}>
            <Text style={styles.listKey}>{r.key}</Text>
            <Text style={styles.listText}>{r.text}</Text>
          </View>
        ))}
      </View>
      <View style={styles.listCol}>
        <Text style={styles.listHead}>{A.listTwo}</Text>
        {lists.right.map((r) => (
          <View key={r.key} style={styles.listRow}>
            <Text style={[styles.listKey, styles.listKeyTwo]}>{r.key}</Text>
            <Text style={styles.listText}>{r.text}</Text>
          </View>
        ))}
      </View>
    </View>
  );
}

/**
 * Sprint 21A: the partial-marking coach. Shows the marks IIT would give for this tick pattern and
 * which tick would have changed it, so the "tick one more?" decision is trained, not guessed.
 */
export function MarkingCoachCard({ coach }: { coach: MarkingCoach }) {
  const tone = coach.marks === coach.best ? styles.coachFull : coach.marks < 0 ? styles.coachOver : styles.coachPart;
  return (
    <View style={[styles.coach, tone]} accessibilityRole="summary">
      <View style={styles.coachTop}>
        <Text style={styles.coachTitle}>{A.coachTitle}</Text>
        <Text style={styles.coachMarks}>{A.marks(coach.marks)}</Text>
      </View>
      <Text style={styles.coachLine}>{coach.line}</Text>
      <View style={styles.scale}>
        {[-1, 0, 1, 2, 3, 4].map((m) => (
          <View key={m} style={[styles.step, m === coach.marks && styles.stepOn]}>
            <Text style={[styles.stepText, m === coach.marks && styles.stepTextOn]}>{m > 0 ? `+${m}` : m}</Text>
          </View>
        ))}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  passage: {
    backgroundColor: '#EEF6F6',
    borderLeftColor: colors.primary,
    borderLeftWidth: 4,
    borderRadius: radius.sm,
    padding: spacing.md,
    gap: spacing.xs,
  },
  passageHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  passageTitle: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
  passageToggle: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  passageBody: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 23 },
  lists: { flexDirection: 'row', gap: spacing.sm, flexWrap: 'wrap' },
  listCol: {
    flex: 1,
    minWidth: 150,
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderWidth: 1,
    borderRadius: radius.sm,
    padding: spacing.sm,
    gap: spacing.xs,
  },
  listHead: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 13 },
  listRow: { flexDirection: 'row', gap: spacing.sm, alignItems: 'flex-start' },
  listKey: {
    width: 24,
    textAlign: 'center',
    color: colors.surface,
    backgroundColor: colors.primary,
    borderRadius: 6,
    overflow: 'hidden',
    fontFamily: fonts.strong,
    fontSize: 13,
    paddingVertical: 1,
  },
  listKeyTwo: { backgroundColor: colors.indigo },
  listText: { flex: 1, color: colors.text, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  coach: { borderRadius: radius.md, padding: spacing.md, gap: spacing.sm, borderWidth: 1 },
  coachFull: { backgroundColor: '#ECFDF3', borderColor: '#A7E3BD' },
  coachPart: { backgroundColor: '#FFF8E6', borderColor: '#F6D88A' },
  coachOver: { backgroundColor: '#FDF0F3', borderColor: '#F3B7C4' },
  coachTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  coachTitle: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14 },
  coachMarks: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 18 },
  coachLine: { color: colors.text, fontFamily: fonts.body, fontSize: 14, lineHeight: 21 },
  scale: { flexDirection: 'row', gap: 6 },
  step: { flex: 1, alignItems: 'center', paddingVertical: 4, borderRadius: 8, backgroundColor: 'rgba(7,26,36,0.06)' },
  stepOn: { backgroundColor: colors.primary },
  stepText: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 12 },
  stepTextOn: { color: colors.surface },
});
