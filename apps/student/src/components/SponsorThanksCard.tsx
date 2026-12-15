import { colors, spacing, type SponsorThanks } from '@mva/shared';
import { useEffect, useState } from 'react';
import { StyleSheet, Text } from 'react-native';
import { Card, Chip, Chips, Label } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const T = t.sponsorThanks;

/** Sprint 11E: a sponsored student may send an optional, anonymous thank-you card to the sponsor. */
export function SponsorThanksCard() {
  const { api } = useSession();
  const [data, setData] = useState<SponsorThanks | null>(null);

  useEffect(() => {
    api.sponsor().then(setData, () => undefined);
  }, [api]);

  if (!data?.sponsor) return null;
  const s = data.sponsor;
  return (
    <Card>
      <Label>{T.title(s.college)}</Label>
      <Text style={styles.small}>{T.lead(s.name)}</Text>
      {s.sent ? <Text style={styles.title}>{T.sent}</Text> : null}
      <Chips>
        {Object.entries(data.cards).map(([k, v]) => (
          <Chip key={k} label={v} selected={s.sent === k} onPress={() => api.thankSponsor(k).then(setData, () => undefined)} />
        ))}
      </Chips>
    </Card>
  );
}

const styles = StyleSheet.create({
  title: { fontFamily: fonts.heading, fontSize: 15, color: colors.text, marginVertical: spacing.xs },
  small: { fontFamily: fonts.body, fontSize: 13, color: colors.textMuted },
});
