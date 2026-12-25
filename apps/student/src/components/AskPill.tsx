import { colors } from '@mva/shared';
import { router } from 'expo-router';
import { Pressable, StyleSheet, Text } from 'react-native';
import { AskIcon } from '@/components/icons';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

/**
 * Sprint 20 (Srini, 25 Dec 2026): Ask Mayura sits at the top of every tab, in the header, so it never
 * covers what the student is reading. The AI teacher coaches (what did you try? what do you think?)
 * before showing a full solution.
 */
export function AskPill({ dark = true }: { dark?: boolean }) {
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
});
