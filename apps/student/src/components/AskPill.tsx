import { colors } from '@mva/shared';
import { router } from 'expo-router';
import { Pressable, StyleSheet, Text, useWindowDimensions } from 'react-native';
import { AskIcon } from '@/components/icons';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

/**
 * Sprint 20 (Srini, 25 Dec 2026): Ask Mayura sits at the top of every tab, in the header, so it never
 * covers what the student is reading. The AI teacher coaches (what did you try? what do you think?)
 * before showing a full solution.
 */
/** Wide screens (laptops, desktop browsers) get the floating Ask button instead (AskFab). */
export const WIDE = 900;

export function AskPill({ dark = true }: { dark?: boolean }) {
  const { width } = useWindowDimensions();
  if (width >= WIDE) return null;
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={t.mayura.button}
      onPress={() => router.push('/ask')}
      hitSlop={8}
      style={[styles.pill, dark ? styles.onDark : styles.onLight]}
    >
      <AskIcon color={dark ? colors.primaryDeep : '#fff'} size={16} />
      <Text style={[styles.text, dark ? styles.textDark : styles.textLight]}>{t.mayura.short}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  pill: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 14, paddingVertical: 9, borderRadius: 99 },
  onDark: { backgroundColor: colors.gold },
  onLight: { backgroundColor: colors.primary },
  text: { fontFamily: fonts.strong, fontSize: 14 },
  textDark: { color: colors.primaryDeep },
  textLight: { color: '#fff' },
  fab: {
    position: 'absolute',
    right: 28,
    bottom: 88,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    paddingHorizontal: 18,
    paddingVertical: 13,
    borderRadius: 99,
    backgroundColor: colors.primary,
    shadowColor: colors.primaryDeep,
    shadowOpacity: 0.25,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 4 },
    elevation: 6,
  },
});

/** Desktop: Ask floats bottom right, where it never covers content on a wide layout. */
export function AskFab() {
  const { width } = useWindowDimensions();
  if (width < WIDE) return null;
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={t.mayura.button} onPress={() => router.push('/ask')} style={styles.fab}>
      <AskIcon color="#fff" size={20} />
      <Text style={[styles.text, styles.textLight]}>{t.mayura.button}</Text>
    </Pressable>
  );
}
