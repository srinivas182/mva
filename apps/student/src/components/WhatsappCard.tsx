import { colors, type WhatsappChoices } from '@mva/shared';
import { useEffect, useState } from 'react';
import { StyleSheet, Switch, Text, View } from 'react-native';
import { Card, Chip, Chips, Label, Lead } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const Q = t.qotd;
const HOURS = [7, 16, 18, 20];

/** Sprint 23A: questions on WhatsApp (question of the day; 5 a day once HQ switches it on). */
export function WhatsappCard() {
  const { api } = useSession();
  const [c, setC] = useState<WhatsappChoices | null>(null);

  useEffect(() => {
    api.whatsappChoices().then(setC, () => undefined);
  }, [api]);

  if (!c) return null;
  const save = (next: Partial<WhatsappChoices>) => {
    setC({ ...c, ...next });
    api.saveWhatsappChoices(next).then(setC, () => setC(c));
  };

  return (
    <Card>
      <Label>{Q.whatsappTitle}</Label>
      <Lead muted>{Q.whatsappLead}</Lead>
      <View style={styles.row}>
        <Text style={styles.text}>{Q.whatsappQotd}</Text>
        <Switch
          accessibilityLabel={Q.whatsappQotd}
          trackColor={{ true: colors.primary, false: colors.border }}
          value={c.whatsapp_ok}
          onValueChange={(v) => save({ whatsapp_ok: v })}
        />
      </View>
      {c.practice_available ? (
        <>
          <View style={styles.row}>
            <Text style={styles.text}>{Q.whatsappDaily(c.daily)}</Text>
            <Switch
              accessibilityLabel={Q.whatsappDaily(c.daily)}
              trackColor={{ true: colors.primary, false: colors.border }}
              value={c.whatsapp_practice}
              onValueChange={(v) => save({ whatsapp_practice: v })}
            />
          </View>
          {c.whatsapp_practice ? (
            <>
              <Text style={styles.small}>{Q.whatsappHour}</Text>
              <Chips>
                {HOURS.map((h) => (
                  <Chip
                    key={h}
                    label={h < 12 ? `${h} am` : `${h - 12} pm`}
                    selected={c.whatsapp_hour === h}
                    onPress={() => save({ whatsapp_hour: h })}
                  />
                ))}
              </Chips>
            </>
          ) : null}
        </>
      ) : (
        <Text style={styles.small}>{Q.whatsappSoon}</Text>
      )}
      <Text style={styles.small}>{Q.whatsappStop}</Text>
    </Card>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 12, minHeight: 48 },
  text: { flex: 1, color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 15 },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
});
