import { colors } from '@mva/shared';
import { useEffect, useState } from 'react';
import { AccessibilityInfo, Animated, StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

/**
 * The practice ladder: five rising steps, lit up to the student's level. When the level goes
 * up, the new step lifts once (still when the phone asks for reduced motion).
 */
export function Ladder({ level, max = 5, dark = true, small = false }: { level: number; max?: number; dark?: boolean; small?: boolean }) {
  const [lift] = useState(() => new Animated.Value(0));
  useEffect(() => {
    let cancelled = false;
    AccessibilityInfo.isReduceMotionEnabled().then((reduce) => {
      if (cancelled || reduce) return;
      lift.setValue(1);
      Animated.spring(lift, { toValue: 0, useNativeDriver: true, friction: 4, tension: 120 }).start();
    });
    return () => {
      cancelled = true;
    };
  }, [level, lift]);

  const h = small ? 4 : 7;
  return (
    <View
      style={styles.wrap}
      accessibilityRole="progressbar"
      accessibilityLabel={`${t.practice.level(level)}: ${t.practice.levelNames[level] ?? ''}`}
    >
      <View style={[styles.steps, { height: h * max + 8, gap: small ? 3 : 5 }]}>
        {Array.from({ length: max }, (_, i) => {
          const on = i < level;
          const current = i === level - 1;
          const bar = (
            <View
              style={[
                styles.step,
                { height: h * (i + 1) + (small ? 2 : 4), width: small ? 6 : 11 },
                on ? styles.on : dark ? styles.offDark : styles.offLight,
                current && !small && styles.current,
              ]}
            />
          );
          return current && !small ? (
            <Animated.View key={i} style={{ transform: [{ translateY: lift.interpolate({ inputRange: [0, 1], outputRange: [0, -6] }) }] }}>
              {bar}
            </Animated.View>
          ) : (
            <View key={i}>{bar}</View>
          );
        })}
      </View>
      {small ? null : (
        <View>
          <Text style={[styles.level, !dark && styles.levelLight]}>{t.practice.level(level)}</Text>
          <Text style={[styles.name, !dark && styles.nameLight]}>{t.practice.levelNames[level]}</Text>
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { flexDirection: 'row', alignItems: 'flex-end', gap: 10 },
  steps: { flexDirection: 'row', alignItems: 'flex-end' },
  step: { borderRadius: 3 },
  on: { backgroundColor: colors.gold },
  offDark: { backgroundColor: '#23495A' },
  offLight: { backgroundColor: '#D5E3E4' },
  current: { shadowColor: colors.gold, shadowOpacity: 0.7, shadowRadius: 8, shadowOffset: { width: 0, height: 0 }, elevation: 3 },
  level: { color: '#fff', fontFamily: fonts.heading, fontSize: 15, lineHeight: 18 },
  levelLight: { color: colors.text },
  name: { color: '#8FB3B6', fontFamily: fonts.strong, fontSize: 12 },
  nameLight: { color: colors.textMuted },
});
