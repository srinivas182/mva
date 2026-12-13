import { Image, Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Circle } from 'react-native-svg';
import { colors, spacing } from '@mva/shared';
import { fonts } from '@/lib/theme';

const mark = require('../../assets/logo-mark.png') as number;
const MARK_RATIO = 1579 / 1982; // height / width of the logo artwork

/** The Mayura Virtual Academy logo (six circles, four students, the open book), on no tile. */
export function LogoMark({ width = 40 }: { width?: number }) {
  return <Image source={mark} accessibilityIgnoresInvertColors style={{ width, height: width * MARK_RATIO }} resizeMode="contain" />;
}

/**
 * The logo inside a gold ring. In the starting check the ring fills as the student goes;
 * on celebration screens it is full and glows.
 */
export function LogoRing({ size = 64, progress, glow = false }: { size?: number; progress?: number; glow?: boolean }) {
  const r = 44;
  const c = 2 * Math.PI * r;
  const p = progress === undefined ? 1 : Math.max(0, Math.min(1, progress));
  return (
    <View
      style={{
        width: size,
        height: size,
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <Svg width={size} height={size} viewBox="0 0 100 100" style={StyleSheet.absoluteFill}>
        {glow ? <Circle cx={50} cy={50} r={49} fill={colors.gold} opacity={0.18} /> : null}
        <Circle cx={50} cy={50} r={r} fill="#FFFFFF" />
        {progress !== undefined ? <Circle cx={50} cy={50} r={r} stroke={colors.border} strokeWidth={6} fill="none" /> : null}
        <Circle
          cx={50}
          cy={50}
          r={r}
          stroke={colors.gold}
          strokeWidth={6}
          fill="none"
          strokeDasharray={`${c * p} ${c}`}
          strokeLinecap="round"
          transform="rotate(-90 50 50)"
        />
      </Svg>
      <LogoMark width={size * 0.56} />
    </View>
  );
}

/** Logo and name. The name is one font and one weight; the logo is what stands out. */
export function Wordmark({ light = true }: { light?: boolean }) {
  return (
    <View style={styles.row} accessibilityRole="header" accessibilityLabel="Mayura Virtual Academy">
      <LogoMark width={46} />
      <Text style={[styles.word, { color: light ? colors.surface : colors.primaryDeep }]}>Mayura Virtual Academy</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  word: { fontFamily: fonts.heading, fontSize: 17, letterSpacing: -0.3 },
  me: { width: 40, height: 40, borderRadius: 20, backgroundColor: colors.gold, alignItems: 'center', justifyContent: 'center' },
  meText: { fontFamily: fonts.display, fontSize: 17, color: colors.primaryDeep },
});

/** The student's initial, top right of the header: opens "Me" (profile, downloads, sign out). */
export function MeButton({ name, onPress }: { name: string | null; onPress: () => void }) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel="Me: profile, downloads and sign out"
      onPress={onPress}
      hitSlop={10}
      style={styles.me}
    >
      <Text style={styles.meText}>{(name ?? '?').trim().slice(0, 1).toUpperCase()}</Text>
    </Pressable>
  );
}
