import { colors, radius, spacing } from '@mva/shared';
import { useMemo, useState } from 'react';
import { type LayoutChangeEvent, PanResponder, StyleSheet, Text, View } from 'react-native';
import Svg, { Circle, Line, Path, Text as SvgText } from 'react-native-svg';
import { t } from '@/i18n/en';
import { labImage, type Optic } from '@/lib/opticsLab';
import { fonts } from '@/lib/theme';

const D = t.practice.drag;
const H = 230;
const AXIS = 130;
const OBJ = 46; // object height on screen (px)

/**
 * Sprint 21C: drag the object along the bench and watch the image move, with the two principal
 * rays always drawn from the formula. Flat (2D), big labels, no turn hint. Shown after the answer,
 * so it never gives the answer away.
 */
export function DragBench({ optic, f, u0 }: { optic: Optic; f: number; u0: number }) {
  const [w, setW] = useState(340);
  const [u, setU] = useState(Math.abs(u0));
  const isMirror = optic.endsWith('mirror');
  const x0 = isMirror ? w * 0.78 : w * 0.5;
  const range = Math.max(3.2 * f, Math.abs(u0) * 1.3);
  const s = (x0 - 16) / range; // px per cm on the object side
  const img = labImage(optic, f, u);

  // The object follows the finger: its position on the bench sets u (no state kept during the drag).
  const pan = useMemo(() => {
    const place = (x: number) => setU(Math.min(range, Math.max(0.15 * f, (x0 - x) / s)));
    return PanResponder.create({
      onStartShouldSetPanResponder: () => true,
      onMoveShouldSetPanResponder: () => true,
      onPanResponderGrant: (e) => place(e.nativeEvent.locationX),
      onPanResponderMove: (e) => place(e.nativeEvent.locationX),
    });
  }, [x0, s, range, f]);

  const ox = x0 - u * s;
  const top: [number, number] = [ox, AXIS - OBJ];
  // Image point (screen). Lens: image at x0 + v·s. Mirror: real images (v < 0) sit in front (left).
  const ix = x0 + img.v * s;
  const iy = AXIS - OBJ * img.m;
  const hit1: [number, number] = [x0, AXIS - OBJ]; // ray parallel to the axis meets the optic
  const hit2: [number, number] = [x0, AXIS]; // ray through the centre (lens) or to the pole (mirror)
  const far = (from: [number, number], dir: [number, number]): [number, number] => {
    const len = Math.hypot(dir[0], dir[1]) || 1;
    return [from[0] + (dir[0] / len) * 2000, from[1] + (dir[1] / len) * 2000];
  };
  const out = (hit: [number, number]): { solid: [number, number]; dashed: [number, number] | null } => {
    if (img.atInfinity) return { solid: far(hit, isMirror ? [-1, 0] : [1, (hit[1] - AXIS) / (f * s) || 0]), dashed: null };
    if (img.real) return { solid: far(hit, [ix - hit[0], iy - hit[1]]), dashed: null };
    return { solid: far(hit, [hit[0] - ix, hit[1] - iy]), dashed: [ix, iy] };
  };
  const r1 = out(hit1);
  const r2 = out(hit2);
  const fx = (k: number) => x0 + (isMirror ? -1 : 1) * k * f * s;
  const fl = (k: number) => x0 + (optic === 'convex_mirror' ? 1 : -1) * k * f * s;
  const showImage = !img.atInfinity && ix > -50 && ix < w + 50 && Math.abs(iy - AXIS) < H;
  const nature = img.atInfinity
    ? D.atInfinity
    : [
        img.real ? D.real : D.virtual,
        img.upright ? D.erect : D.inverted,
        img.larger ? D.larger : Math.abs(Math.abs(img.m) - 1) < 0.01 ? D.same : D.smaller,
      ].join(' · ');

  return (
    <View style={styles.wrap}>
      <Text style={styles.title}>{D.title}</Text>
      <Text style={styles.lead}>{D.lead}</Text>
      <View style={styles.stage} onLayout={(e: LayoutChangeEvent) => setW(e.nativeEvent.layout.width)} {...pan.panHandlers}>
        <Svg width={w} height={H} pointerEvents="none">
          <Line x1={0} y1={AXIS} x2={w} y2={AXIS} stroke="#A7D3D8" strokeWidth={1.5} />
          {/* The optic */}
          {isMirror ? (
            <Path
              d={`M ${x0} ${AXIS - 80} Q ${x0 + (optic === 'concave_mirror' ? 14 : -14)} ${AXIS} ${x0} ${AXIS + 80}`}
              stroke="#4FE3DC"
              strokeWidth={4}
              fill="none"
            />
          ) : (
            <Path
              d={
                optic === 'convex_lens'
                  ? `M ${x0} ${AXIS - 80} Q ${x0 + 14} ${AXIS} ${x0} ${AXIS + 80} Q ${x0 - 14} ${AXIS} ${x0} ${AXIS - 80}`
                  : `M ${x0 - 8} ${AXIS - 80} L ${x0 + 8} ${AXIS - 80} Q ${x0} ${AXIS} ${x0 + 8} ${AXIS + 80} L ${x0 - 8} ${AXIS + 80} Q ${x0} ${AXIS} ${x0 - 8} ${AXIS - 80}`
              }
              stroke="#4FE3DC"
              strokeWidth={2}
              fill="rgba(79,227,220,0.25)"
            />
          )}
          {/* F and 2F marks (both sides for a lens) */}
          {[1, 2].map((k) => (
            <SvgText key={`l${k}`} x={fl(k)} y={AXIS + 22} fill="#FFFFFF" fontSize={15} fontWeight="bold" textAnchor="middle">
              {k === 1 ? 'F' : '2F'}
            </SvgText>
          ))}
          {!isMirror
            ? [1, 2].map((k) => (
                <SvgText key={`r${k}`} x={fx(k)} y={AXIS + 22} fill="#FFFFFF" fontSize={15} fontWeight="bold" textAnchor="middle">
                  {k === 1 ? 'F' : '2F'}
                </SvgText>
              ))
            : null}
          {[1, 2].map((k) => (
            <Circle key={`d${k}`} cx={fl(k)} cy={AXIS} r={3} fill="#FFFFFF" />
          ))}
          {/* Rays */}
          <Line x1={top[0]} y1={top[1]} x2={hit1[0]} y2={hit1[1]} stroke="#F7C548" strokeWidth={2.5} />
          <Line x1={hit1[0]} y1={hit1[1]} x2={r1.solid[0]} y2={r1.solid[1]} stroke="#F7C548" strokeWidth={2.5} />
          {r1.dashed ? (
            <Line x1={hit1[0]} y1={hit1[1]} x2={r1.dashed[0]} y2={r1.dashed[1]} stroke="#F7C548" strokeWidth={1.5} strokeDasharray="6 5" />
          ) : null}
          <Line x1={top[0]} y1={top[1]} x2={hit2[0]} y2={hit2[1]} stroke="#5EEAD4" strokeWidth={2.5} />
          <Line x1={hit2[0]} y1={hit2[1]} x2={r2.solid[0]} y2={r2.solid[1]} stroke="#5EEAD4" strokeWidth={2.5} />
          {r2.dashed ? (
            <Line x1={hit2[0]} y1={hit2[1]} x2={r2.dashed[0]} y2={r2.dashed[1]} stroke="#5EEAD4" strokeWidth={1.5} strokeDasharray="6 5" />
          ) : null}
          {/* Object (draggable) and image */}
          <Line x1={ox} y1={AXIS} x2={top[0]} y2={top[1]} stroke="#BCC5FF" strokeWidth={5} strokeLinecap="round" />
          <Circle cx={ox} cy={AXIS - OBJ - 12} r={11} fill="#BCC5FF" opacity={0.9} />
          <SvgText x={ox} y={AXIS - OBJ - 8} fill="#0B2F3A" fontSize={13} fontWeight="bold" textAnchor="middle">
            ↔
          </SvgText>
          {showImage ? (
            <Line
              x1={ix}
              y1={AXIS}
              x2={ix}
              y2={iy}
              stroke="#FF9E90"
              strokeWidth={5}
              strokeLinecap="round"
              strokeDasharray={img.real ? undefined : '7 5'}
            />
          ) : null}
        </Svg>
      </View>
      <View style={styles.readouts}>
        <Text style={styles.read}>{D.u(Math.round(u * 10) / 10)}</Text>
        <Text style={styles.read}>{img.atInfinity ? D.vInf : D.v(Math.round(img.v * 10) / 10)}</Text>
        <Text style={styles.read}>{img.atInfinity ? '' : D.m(Math.round(img.m * 100) / 100)}</Text>
      </View>
      <Text style={styles.nature}>{nature}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 6 },
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  lead: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  stage: { height: H, borderRadius: radius.md, overflow: 'hidden', backgroundColor: '#0B2F3A' },
  readouts: { flexDirection: 'row', justifyContent: 'space-between', gap: spacing.sm, flexWrap: 'wrap' },
  read: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 15 },
  nature: { color: colors.primary, fontFamily: fonts.strong, fontSize: 15 },
});
