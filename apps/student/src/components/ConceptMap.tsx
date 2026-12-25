import type { ChapterPackView, MapState } from '@mva/shared';
import { colors } from '@mva/shared';
import { router } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';
import Svg, { Circle, Line, Text as SvgText } from 'react-native-svg';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

const FILL: Record<MapState, string> = { new: '#E1EAEA', building: '#F4C064', good: '#7FD1C9', strong: '#0E6B73' };
const INK: Record<MapState, string> = { new: '#071A24', building: '#071A24', good: '#071A24', strong: '#FFFFFF' };

/**
 * Sprint 19B: the chapter's topics as a ring of nodes, coloured by the student's own answers in each
 * topic; lines show how the topics connect. Tap a node to open that topic's pack. A plain list of the
 * links follows for screen readers and small screens.
 */
export function ConceptMap({ map }: { map: ChapterPackView['map'] }) {
  const W = 320;
  const H = map.nodes.length > 6 ? 320 : 260;
  const r = Math.min(W, H) / 2 - 42;
  const pos = new Map(
    map.nodes.map((n, i) => {
      const a = (2 * Math.PI * i) / map.nodes.length - Math.PI / 2;
      return [n.id, { x: W / 2 + r * Math.cos(a), y: H / 2 + r * Math.sin(a) }] as const;
    }),
  );
  const label = (id: number) => map.nodes.find((n) => n.id === id)?.label ?? '';
  const short = (s: string) => (s.length > 14 ? `${s.slice(0, 13)}…` : s);
  return (
    <View>
      <Svg width="100%" height={H} viewBox={`0 0 ${W} ${H}`} accessibilityLabel={t.chapterPack.mapA11y}>
        {map.links.map((l, i) => {
          const a = pos.get(l.source);
          const b = pos.get(l.target);
          return a && b ? <Line key={i} x1={a.x} y1={a.y} x2={b.x} y2={b.y} stroke="#9FB8BD" strokeWidth={1.5} /> : null;
        })}
        {map.nodes.map((n) => {
          const p = pos.get(n.id)!;
          return (
            <Circle
              key={n.id}
              cx={p.x}
              cy={p.y}
              r={map.weakest === n.id ? 24 : 20}
              fill={FILL[n.state]}
              stroke={map.weakest === n.id ? '#E8A31A' : '#FFFFFF'}
              strokeWidth={3}
              onPress={() => router.push({ pathname: '/topic/[id]', params: { id: String(n.id) } })}
            />
          );
        })}
        {map.nodes.map((n) => {
          const p = pos.get(n.id)!;
          return (
            <SvgText key={`t${n.id}`} x={p.x} y={p.y + 36} fontSize={11} fill={colors.text} textAnchor="middle" fontFamily={fonts.strong}>
              {short(n.label)}
            </SvgText>
          );
        })}
        {map.nodes.map((n) => {
          const p = pos.get(n.id)!;
          return (
            <SvgText key={`s${n.id}`} x={p.x} y={p.y + 4} fontSize={10} fill={INK[n.state]} textAnchor="middle" fontFamily={fonts.strong}>
              {n.answered || ''}
            </SvgText>
          );
        })}
      </Svg>
      <View style={styles.legend}>
        {(['new', 'building', 'good', 'strong'] as MapState[]).map((s) => (
          <View key={s} style={styles.key}>
            <View style={[styles.dot, { backgroundColor: FILL[s] }]} />
            <Text style={styles.small}>{t.chapterPack.state[s]}</Text>
          </View>
        ))}
      </View>
      {map.weakest ? <Text style={styles.weak}>{t.chapterPack.weakest(label(map.weakest))}</Text> : null}
      {map.links.map((l, i) => (
        <Text key={i} style={styles.small}>
          {label(l.source)} → {label(l.target)}: {l.label}
        </Text>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  legend: { flexDirection: 'row', flexWrap: 'wrap', gap: 12, marginVertical: 6 },
  key: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  dot: { width: 12, height: 12, borderRadius: 6 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  weak: { color: colors.text, fontFamily: fonts.strong, fontSize: 14, marginVertical: 4 },
});
