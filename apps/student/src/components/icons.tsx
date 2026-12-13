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
export const AskIcon = ({ color, size = 24 }: P) => (
  <Svg {...base(size, color)}>
    <Path d="M4 5h16v11H9l-5 4z" />
    <Path d="M10 9a2 2 0 1 1 2.6 1.9c-.4.2-.6.5-.6 1" />
    <Circle cx="12" cy="13.6" r="0.4" />
  </Svg>
);
export const MicIcon = ({ color, size = 24 }: P) => (
  <Svg {...base(size, color)}>
    <Path d="M9 5a3 3 0 0 1 6 0v6a3 3 0 0 1-6 0z" />
    <Path d="M5 11a7 7 0 0 0 14 0M12 18v3" />
  </Svg>
);
export const CameraIcon = ({ color, size = 24 }: P) => (
  <Svg {...base(size, color)}>
    <Path d="M3 8a2 2 0 0 1 2-2h2l2-2h6l2 2h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
    <Circle cx="12" cy="13" r="3.5" />
  </Svg>
);
export const GalleryIcon = ({ color, size = 24 }: P) => (
  <Svg {...base(size, color)}>
    <Path d="M4 4h16v16H4z" />
    <Path d="M4 16l5-5 4 4 3-3 4 4" />
    <Circle cx="15.5" cy="8.5" r="1.5" />
  </Svg>
);
