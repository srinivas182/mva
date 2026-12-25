import { StyleSheet, Text } from 'react-native';
import { colors } from '@mva/shared';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

/** Sprint 17D (agreed 25 Dec 2026): the small AI note under lessons, questions and flashcards. */
export function AiNote() {
  return <Text style={styles.note}>{t.aiNote}</Text>;
}

const styles = StyleSheet.create({
  note: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 11, lineHeight: 16, marginTop: 4 },
});
