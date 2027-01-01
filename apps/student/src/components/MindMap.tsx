import type { MindMapView } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { router } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

const COLOURS = ['#0E6B73', '#3B4CCA', '#C98A0B', '#D9541E', '#1A8F91', '#7A3FB0'];

/**
 * Sprint 28D: the topic mind map for a phone — the centre idea, then a coloured card per branch.
 * A branch with a link opens that lesson part (by chunk) or practice at that level.
 */
export function MindMap({ map, unitId, lessons }: { map: MindMapView; unitId: number; lessons: { id: number; chunk?: string | null }[] }) {
  const open = (b: MindMapView['branches'][number]) => {
    const link = b.link;
    if (!link) return null;
    if (link.kind === 'lesson') {
      const lesson = lessons.find((l) => (l.chunk ?? 'concept') === link.chunk) ?? lessons[0];
      return lesson ? () => router.push({ pathname: '/lesson/[id]', params: { id: String(lesson.id) } }) : null;
    }
    if (link.kind === 'practice') return () => router.push({ pathname: '/practice', params: { kind: 'practice', unit: String(unitId) } });
    if (link.kind === 'topic' && link.topic_id)
      return () => router.push({ pathname: '/topic/[id]', params: { id: String(link.topic_id) } });
    return null;
  };
  return (
    <View style={styles.wrap} accessibilityLabel={t.packs.mindMap}>
      <Text style={styles.center}>{map.center}</Text>
      {map.branches.map((b, i) => {
        const colour = COLOURS[i % COLOURS.length];
        const go = open(b);
        const body = (
          <>
            <Text style={[styles.label, { color: colour }]}>{b.label}</Text>
            {b.children.map((c, j) => (
              <View key={j} style={styles.child}>
                <Text style={styles.childText}>
                  • {c.label}
                  {c.note ? <Text style={styles.note}> ({c.note})</Text> : null}
                </Text>
                {(c.points ?? []).map((p, k) => (
                  <Text key={k} style={styles.point}>
                    – {p}
                  </Text>
                ))}
              </View>
            ))}
            {go ? (
              <Text style={[styles.open, { color: colour }]}>
                {b.link?.kind === 'practice'
                  ? t.packs.mindMapPractise
                  : b.link?.kind === 'topic'
                    ? t.packs.mindMapTopic
                    : t.packs.mindMapWatch}{' '}
                →
              </Text>
            ) : null}
          </>
        );
        return go ? (
          <Pressable key={i} accessibilityRole="button" onPress={go} style={[styles.branch, { borderTopColor: colour }]}>
            {body}
          </Pressable>
        ) : (
          <View key={i} style={[styles.branch, { borderTopColor: colour }]}>
            {body}
          </View>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: spacing.sm },
  center: {
    alignSelf: 'center',
    textAlign: 'center',
    color: colors.text,
    fontFamily: fonts.heading,
    fontSize: 17,
    borderWidth: 2,
    borderColor: colors.primary,
    borderRadius: 999,
    paddingHorizontal: 18,
    paddingVertical: 8,
  },
  branch: { borderWidth: 1, borderColor: '#E1EAEA', borderTopWidth: 4, borderRadius: radius.md, padding: 12, gap: 4 },
  label: { fontFamily: fonts.strong, fontSize: 15 },
  child: { gap: 2 },
  childText: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  note: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  point: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13, paddingLeft: 14 },
  open: { fontFamily: fonts.strong, fontSize: 13, marginTop: 4 },
});
