import { colors } from '@mva/shared';
import { useEffect, useState } from 'react';
import { AccessibilityInfo, Animated, Pressable, StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

const EVERY_MS = 4500;

/** Welcome headline that changes every few seconds, like the website hero. Tap a dot to choose; still when reduce-motion is on. */
export function WelcomeCarousel() {
  const slides = t.signIn.slides;
  const [i, setI] = useState(0);
  const [fade] = useState(() => new Animated.Value(1));
  const [still, setStill] = useState(false);

  useEffect(() => {
    AccessibilityInfo.isReduceMotionEnabled().then(setStill, () => undefined);
  }, []);

  useEffect(() => {
    if (still) return;
    const id = setInterval(() => {
      Animated.timing(fade, { toValue: 0, duration: 250, useNativeDriver: true }).start(() => {
        setI((n) => (n + 1) % slides.length);
        Animated.timing(fade, { toValue: 1, duration: 350, useNativeDriver: true }).start();
      });
    }, EVERY_MS);
    return () => clearInterval(id);
  }, [fade, slides.length, still, i]);

  const s = slides[i];
  return (
    <View>
      <Animated.View style={{ opacity: fade }} accessibilityLiveRegion="polite">
        <Text accessibilityRole="header" style={styles.title}>
          {s.top}
          {'\n'}
          <Text style={styles.gold}>{s.bottom}</Text>
        </Text>
        <Text style={styles.lead}>{s.lead}</Text>
      </Animated.View>
      <View style={styles.dots}>
        {slides.map((_, n) => (
          <Pressable
            key={n}
            accessibilityRole="button"
            accessibilityLabel={t.signIn.slideLabel(n + 1, slides.length)}
            accessibilityState={{ selected: n === i }}
            hitSlop={8}
            onPress={() => setI(n)}
            style={[styles.dot, n === i && styles.dotOn]}
          />
        ))}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  title: { marginTop: 28, color: '#fff', fontFamily: fonts.display, fontSize: 40, lineHeight: 42, letterSpacing: -1.4, minHeight: 126 },
  gold: { color: colors.gold },
  lead: { marginTop: 16, color: '#A9C3C5', fontFamily: fonts.body, fontSize: 16, lineHeight: 25, minHeight: 50 },
  dots: { flexDirection: 'row', gap: 8, marginTop: 18 },
  dot: { width: 22, height: 6, borderRadius: 9, backgroundColor: 'rgba(255,255,255,0.25)' },
  dotOn: { width: 44, backgroundColor: colors.gold },
});
