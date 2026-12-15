import { colors, type Helpline, radius, spacing } from '@mva/shared';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

/** Sprint 12: Tele-MANAS 14416 and 112, always one tap away. */
export function Helplines({ items, urgent = false }: { items: Helpline[]; urgent?: boolean }) {
  return (
    <View style={[styles.box, urgent && styles.urgent]}>
      <Text style={styles.title}>{t.wellbeing.helpNow}</Text>
      {items.map((h) => (
        <Pressable
          key={h.number}
          accessibilityRole="button"
          accessibilityLabel={t.wellbeing.call(`${h.name} ${h.number}`)}
          onPress={() => Linking.openURL(`tel:${h.number}`)}
          style={styles.row}
        >
          <Text style={styles.number}>{h.number}</Text>
          <View style={styles.flex}>
            <Text style={styles.name}>{h.name}</Text>
            <Text style={styles.about}>{h.about}</Text>
          </View>
          <Text style={styles.call}>{t.wellbeing.call('')}</Text>
        </Pressable>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  box: {
    gap: spacing.sm,
    padding: spacing.md,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
  },
  urgent: { borderColor: '#E4A0A0', backgroundColor: '#FFF6F6' },
  title: { fontFamily: fonts.heading, fontSize: 16, color: colors.text },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, minHeight: 48 },
  number: { fontFamily: fonts.display, fontSize: 22, color: colors.primary, minWidth: 64 },
  flex: { flex: 1 },
  name: { fontFamily: fonts.strong, fontSize: 14, color: colors.text },
  about: { fontFamily: fonts.body, fontSize: 12, color: colors.textMuted },
  call: { fontFamily: fonts.strong, fontSize: 14, color: colors.primary },
});
