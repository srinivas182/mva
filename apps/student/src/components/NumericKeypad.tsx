import { colors, radius } from '@mva/shared';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { pressKey } from '@/lib/keypad';
import { fonts } from '@/lib/theme';

const KEYS = ['7', '8', '9', '4', '5', '6', '1', '2', '3', '-', '0', '.'];

/**
 * Sprint 14A: the on-screen numeric keypad of the NTA computer-based test. In JEE Main the
 * numerical answer is entered with the mouse on this keypad, not typed, so the exam screen
 * trains exactly that.
 */
export function NumericKeypad({ value, onChange }: { value: string; onChange: (v: string) => void }) {
  const K = t.exam.keypad;
  return (
    <View style={styles.wrap}>
      <View style={styles.display} accessibilityRole="text" accessibilityLabel={K.value(value)}>
        <Text style={styles.displayText}>{value || ' '}</Text>
      </View>
      <View style={styles.grid}>
        {KEYS.map((k) => (
          <Pressable
            key={k}
            accessibilityRole="button"
            accessibilityLabel={k === '-' ? K.minus : k === '.' ? K.point : k}
            onPress={() => onChange(pressKey(value, k))}
            style={styles.key}
          >
            <Text style={styles.keyText}>{k}</Text>
          </Pressable>
        ))}
        <Pressable accessibilityRole="button" onPress={() => onChange(pressKey(value, 'back'))} style={[styles.key, styles.wide]}>
          <Text style={styles.small}>{K.back}</Text>
        </Pressable>
        <Pressable accessibilityRole="button" onPress={() => onChange(pressKey(value, 'clear'))} style={[styles.key, styles.wide]}>
          <Text style={styles.small}>{K.clear}</Text>
        </Pressable>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { maxWidth: 260, gap: 8 },
  display: {
    borderWidth: 2,
    borderColor: colors.primary,
    borderRadius: radius.md,
    paddingHorizontal: 12,
    paddingVertical: 10,
    backgroundColor: '#fff',
  },
  displayText: { fontFamily: fonts.bodyBold, fontSize: 22, color: colors.text, textAlign: 'right' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  key: {
    width: 78,
    height: 46,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: '#C7D8DA',
    backgroundColor: '#F4F8F8',
    alignItems: 'center',
    justifyContent: 'center',
  },
  wide: { width: 120 },
  keyText: { fontFamily: fonts.bodyBold, fontSize: 18, color: colors.text },
  small: { fontFamily: fonts.bodyBold, fontSize: 14, color: colors.text },
});
