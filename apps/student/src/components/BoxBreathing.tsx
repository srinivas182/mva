import { colors, radius, spacing } from '@mva/shared';
import * as Speech from 'expo-speech';
import { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Animated, Easing, Pressable, StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

const SIDE = 4000; // four seconds for each side of the box
const CYCLES = 8; // 8 × 16 s ≈ two minutes
const BOX = 200;
const DOT = 22;

type Phase = 'in' | 'holdIn' | 'out' | 'holdOut';
const PHASES: Phase[] = ['in', 'holdIn', 'out', 'holdOut'];

/**
 * Sprint 20B: two minutes of box breathing (in 4, hold 4, out 4, hold 4) before a mock, a rehearsal
 * and on exam morning. A gold dot travels round a teal box, one side per phase, with a calm voice
 * that can be switched off. Reduce-motion users get the words and the count without the moving dot.
 */
export function BoxBreathing({ onDone }: { onDone: () => void }) {
  const B = t.calm;
  const [step, setStep] = useState(-1);
  const [voice, setVoice] = useState(true);
  const [reduce, setReduce] = useState(false);
  const [pos] = useState(() => new Animated.ValueXY({ x: 0, y: BOX }));
  const voiceRef = useRef(voice);
  const doneRef = useRef(onDone);
  useEffect(() => {
    voiceRef.current = voice;
    doneRef.current = onDone;
  }, [voice, onDone]);

  useEffect(() => {
    AccessibilityInfo.isReduceMotionEnabled().then(setReduce, () => undefined);
    return () => {
      Speech.stop();
    };
  }, []);

  useEffect(() => {
    if (step < 0) return;
    if (step >= CYCLES * 4) {
      if (voiceRef.current) Speech.speak(B.doneVoice, { rate: 0.85 });
      doneRef.current();
      return;
    }
    const phase = PHASES[step % 4];
    if (voiceRef.current) Speech.speak(B.phase[phase], { rate: 0.85 });
    // Corners: bottom-left → top-left (in) → top-right (hold) → bottom-right (out) → bottom-left (hold).
    const target = { in: { x: 0, y: 0 }, holdIn: { x: BOX, y: 0 }, out: { x: BOX, y: BOX }, holdOut: { x: 0, y: BOX } }[phase];
    const anim = Animated.timing(pos, { toValue: target, duration: reduce ? 1 : SIDE, easing: Easing.linear, useNativeDriver: true });
    anim.start();
    const timer = setTimeout(() => setStep((s) => s + 1), SIDE);
    return () => {
      clearTimeout(timer);
      anim.stop();
    };
  }, [step, reduce, pos, B]);

  const phase = step >= 0 ? PHASES[step % 4] : null;
  const left = Math.max(0, Math.ceil(((CYCLES * 4 - Math.max(step, 0)) * SIDE) / 1000));
  return (
    <View style={styles.wrap}>
      <View style={styles.box} accessible accessibilityLabel={phase ? B.phase[phase] : B.ready}>
        <View style={styles.inner}>
          <Text style={styles.phase} accessibilityLiveRegion="polite">
            {phase ? B.phase[phase] : B.ready}
          </Text>
          {phase ? <Text style={styles.count}>{B.left(left)}</Text> : null}
        </View>
        {!reduce ? (
          <Animated.View style={[styles.dot, { transform: [{ translateX: pos.x }, { translateY: pos.y }] }]} pointerEvents="none" />
        ) : null}
      </View>
      <View style={styles.row}>
        {step < 0 ? (
          <Pressable style={styles.primary} onPress={() => setStep(0)} accessibilityRole="button">
            <Text style={styles.primaryText}>{B.start}</Text>
          </Pressable>
        ) : null}
        <Pressable
          style={styles.chip}
          onPress={() => {
            if (voice) Speech.stop();
            setVoice((v) => !v);
          }}
          accessibilityRole="switch"
          accessibilityState={{ checked: voice }}
        >
          <Text style={styles.chipText}>{voice ? B.voiceOn : B.voiceOff}</Text>
        </Pressable>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { alignItems: 'center', gap: spacing.lg, paddingVertical: spacing.md },
  box: { width: BOX + DOT, height: BOX + DOT, padding: DOT / 2 },
  inner: {
    flex: 1,
    borderWidth: 3,
    borderColor: colors.primary,
    borderRadius: radius.md,
    backgroundColor: '#E8F3F1',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
  },
  dot: { position: 'absolute', left: 0, top: 0, width: DOT, height: DOT, borderRadius: DOT / 2, backgroundColor: colors.gold },
  phase: { fontFamily: fonts.heading, fontSize: 24, color: colors.primaryDeep, textAlign: 'center' },
  count: { fontFamily: fonts.body, fontSize: 14, color: colors.textMuted },
  row: { flexDirection: 'row', gap: spacing.sm, alignItems: 'center' },
  primary: { backgroundColor: colors.gold, borderRadius: radius.pill, paddingVertical: 14, paddingHorizontal: 28 },
  primaryText: { fontFamily: fonts.bodyBold, fontSize: 16, color: colors.primaryDeep },
  chip: { borderWidth: 1, borderColor: '#D5E3E3', borderRadius: radius.pill, paddingVertical: 10, paddingHorizontal: 16 },
  chipText: { fontFamily: fonts.bodyBold, fontSize: 14, color: colors.primaryDeep },
});
