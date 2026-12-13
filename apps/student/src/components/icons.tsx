import Svg, { Circle, Path } from 'react-native-svg';

/** Tab icons from the approved app design (one stroke style, 24×24). */
type P = { color: string; size?: number };
const base = (size: number, color: string) => ({
  width: size,
  height: size,
  viewBox: '0 0 24 24',
  fill: 'none',
  stroke: color,
  strokeWidth: 2.2,
  strokeLinecap: 'round' as const,
  strokeLinejoin: 'round' as const,
});

export const TodayIcon = ({ color, size = 24 }: P) => (
  <Svg {...base(size, color)}>
    <Path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z" />
  </Svg>
);
export const LearnIcon = ({ color, size = 24 }: P) => (
  <Svg {...base(size, color)}>
    <Path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z" />
    <Path d="M4 19V5" />
  </Svg>
);
export const PractiseIcon = ({ color, size = 24 }: P) => (
  <Svg {...base(size, color)}>
    <Path d="M4 20l4-1 11-11-3-3L5 16z" />
    <Path d="M14 6l3 3" />
  </Svg>
);
export const MeIcon = ({ color, size = 24 }: P) => (
  <Svg {...base(size, color)}>
    <Circle cx={12} cy={8} r={4} />
    <Path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6" />
  </Svg>
);
