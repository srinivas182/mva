import Svg, { Circle, Line, Path, Text as SvgText } from 'react-native-svg';
import { colors } from '@mva/shared';
import { lensImage, type LensOptic } from '@/lib/tryit';

/**
 * 2D lens diagram for phones without 3D (or when the student turns 3D off). Drawn from the
 * lens formula, so it always matches the 3D scene and the "now you try" answers.
 */
export function RayDiagram2D({ optic, f, d, height = 220 }: { optic: LensOptic; f: number; d: number; height?: number }) {
  const W = 360;
  const H = height;
  const axis = H / 2;
  const img = lensImage(optic, f, d);
  const reach = Math.max(d, 2 * Math.abs(f), Math.abs(img.v ?? 0)) * 1.25;
  const sx = (W / 2 - 16) / reach; // px per cm
  const X = (cm: number) => W / 2 + cm * sx;
  const h = Math.min(axis - 24, 2.4 * f * sx * 0.5);
  const Y = (cm: number) => axis - cm * (h / 3);
  const tipX = X(-d);
  const tipY = Y(3);
  const F = optic === 'convex_lens' ? Math.abs(f) : -Math.abs(f);
  const end = X(reach);
  // Ray 1: parallel, then through (or away from) the far focus.
  const slope1 = (axis - tipY) / (X(F) - X(0));
  const ray1 = `M${tipX},${tipY} L${X(0)},${tipY} L${end},${tipY + slope1 * (end - X(0))}`;
  // Ray 2: through the centre, straight on.
  const slope2 = (axis - tipY) / (X(0) - tipX);
  const ray2 = `M${tipX},${tipY} L${end},${tipY + slope2 * (end - tipX)}`;
  const imageX = img.v === null ? null : X(img.v);
  const imageTop = img.v === null || img.magnification === null ? null : Y(3 * img.magnification);
  return (
    <Svg width="100%" height={H} viewBox={`0 0 ${W} ${H}`} accessibilityLabel="Ray diagram">
      <Line x1={0} y1={axis} x2={W} y2={axis} stroke={colors.border} strokeWidth={1.5} />
      <Path
        d={`M${X(0)},${axis - h - 10} Q${X(0) + (optic === 'convex_lens' ? 14 : -14)},${axis} ${X(0)},${axis + h + 10}`}
        stroke={colors.lagoon}
        strokeWidth={3}
        fill="none"
      />
      {[F, -F, 2 * F, -2 * F].map((p) => (
        <Circle key={p} cx={X(p)} cy={axis} r={3} fill={colors.textMuted} />
      ))}
      <SvgText x={X(Math.abs(F))} y={axis + 16} fontSize={11} fill={colors.textMuted} textAnchor="middle">
        f
      </SvgText>
      <Line x1={tipX} y1={axis} x2={tipX} y2={tipY} stroke={colors.primaryDeep} strokeWidth={3} />
      <Path d={ray1} stroke={colors.gold} strokeWidth={2.5} fill="none" />
      <Path d={ray2} stroke={colors.primary} strokeWidth={2.5} fill="none" />
      {imageX !== null && imageTop !== null ? (
        <Line
          x1={imageX}
          y1={axis}
          x2={imageX}
          y2={imageTop}
          stroke={colors.indigo}
          strokeWidth={3}
          strokeDasharray={img.real ? undefined : '5 4'}
        />
      ) : null}
    </Svg>
  );
}
