import type { LevelLadderView } from '@mva/shared';
import { colors, radius } from '@mva/shared';
import { StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

const L = t.ladder;

/**
 * Sprint 19F: the topic's depth ladder — seven levels from recall to JEE Advanced, the score out of 10
 * that rises with every level cleared, and the next step in words. Levels above the student's exam are
 * marked "Beyond NEET": open to try, never counted against them.
 */
export function LevelLadder({ ladder }: { ladder: LevelLadderView }) {
  return (
    <View style={styles.card}>
      <View style={styles.head}>
        <Text style={styles.title}>{L.title}</Text>
        <Text style={styles.score}>{L.score(ladder.score)}</Text>
      </View>
      <View style={styles.bar}>
        <View style={[styles.fill, { width: `${Math.max(2, ladder.score * 10)}%` }]} />
      </View>
      <View style={styles.levels}>
        {ladder.levels.map((l) => (
          <View
            key={l.level}
            accessible
            accessibilityLabel={L.levelA11y(l.level, l.name, L.state[l.state])}
            style={[styles.level, l.state === 'cleared' && styles.cleared, l.state === 'next' && styles.next, l.beyond && styles.beyond]}
          >
            <Text style={[styles.num, l.state === 'cleared' && styles.numOn]}>L{l.level}</Text>
            <Text style={[styles.mark, l.state === 'cleared' && styles.numOn]}>
              {l.state === 'cleared' ? '✓' : l.state === 'next' ? '↑' : ''}
            </Text>
          </View>
        ))}
      </View>
      {ladder.levels.some((l) => l.beyond) ? <Text style={styles.small}>{`L${ladder.top + 1}–L7: ${L.beyond}`}</Text> : null}
      <Text style={styles.message}>{ladder.message}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: '#fff', borderRadius: radius.lg, padding: 16, borderWidth: 1, borderColor: '#E1EAEA', marginTop: 10, gap: 10 },
  head: { flexDirection: 'row', alignItems: 'baseline' },
  title: { flex: 1, color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  score: { color: colors.primary, fontFamily: fonts.heading, fontSize: 22 },
  bar: { height: 8, borderRadius: radius.pill, backgroundColor: '#E1EAEA', overflow: 'hidden' },
  fill: { height: 8, backgroundColor: colors.primary },
  levels: { flexDirection: 'row', gap: 5 },
  level: {
    flex: 1,
    alignItems: 'center',
    paddingVertical: 8,
    borderRadius: radius.md,
    backgroundColor: '#EEF3F4',
    borderWidth: 1.5,
    borderColor: 'transparent',
  },
  cleared: { backgroundColor: colors.primary },
  next: { borderColor: colors.gold, backgroundColor: '#FFF8E8' },
  beyond: { borderStyle: 'dashed', borderColor: '#B9C9CC' },
  num: { color: colors.text, fontFamily: fonts.strong, fontSize: 13 },
  mark: { color: colors.text, fontFamily: fonts.strong, fontSize: 12, minHeight: 15 },
  numOn: { color: '#fff' },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 12 },
  message: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
});
