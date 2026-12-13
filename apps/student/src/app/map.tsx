import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { type ChapterState, colors, radius, spacing, type StartingMap, typeScale } from '@mva/shared';
import { LogoRing } from '@/components/brand';
import { Button, Card, ErrorText, HeroLead, HeroTitle, Label, Lead, Loading, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { routeFor } from '@/lib/rules';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const TONE: Record<ChapterState, { bg: string; fg: string }> = {
  strong: { bg: '#E6F4EC', fg: '#166534' },
  building: { bg: '#FFF5DC', fg: '#7A5200' },
  new: { bg: '#E7F2F3', fg: colors.primary },
  not_checked: { bg: colors.background, fg: colors.textMuted },
};

/** The starting map: what the student knows, what is close, what is new. No score, no rank. */
export default function Map() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { api, setStudent, student } = useSession();
  const [map, setMap] = useState<StartingMap | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api.startingMap(Number(id)).then(
      (r) => {
        setMap(r.map);
        setStudent(r.student);
      },
      () => setError(t.common.offline),
    );
  }, [api, id, setStudent]);

  if (!map)
    return error ? (
      <Screen>
        <ErrorText>{error}</ErrorText>
      </Screen>
    ) : (
      <Loading />
    );
  const more = student?.next === 'diagnostic';
  const count = (state: ChapterState) => map.subjects.reduce((n, s) => n + (s.counts[state] ?? 0), 0);

  return (
    <Screen
      hero={
        <View style={styles.hero}>
          <LogoRing size={96} glow />
          <HeroTitle>{t.map.title}</HeroTitle>
          <HeroLead>{t.map.summary(count('strong'), count('building'))}</HeroLead>
        </View>
      }
      footer={<Button title={more ? t.check.start : t.map.home} onPress={() => router.replace(routeFor(student?.next ?? 'home'))} />}
    >
      <Lead>{map.message}</Lead>
      <Card>
        <Label>{t.map.firstWeek}</Label>
        {map.first_week.map((w) => (
          <View key={w.unit_id} style={styles.week}>
            <Text style={styles.weekTitle}>
              {w.subject} · {w.title}
            </Text>
            <Lead muted>{w.why}</Lead>
          </View>
        ))}
      </Card>
      {map.subjects.map((s) => (
        <Card key={s.subject}>
          <Label>{s.subject}</Label>
          {s.units.map((u) => (
            <View key={u.unit_id} style={styles.row}>
              <Text style={styles.unit}>{u.title}</Text>
              <Text
                style={[
                  styles.badge,
                  {
                    backgroundColor: TONE[u.state].bg,
                    color: TONE[u.state].fg,
                  },
                ]}
              >
                {t.map.states[u.state]}
              </Text>
            </View>
          ))}
        </Card>
      ))}
    </Screen>
  );
}

const styles = StyleSheet.create({
  hero: { alignItems: 'center', gap: spacing.sm, paddingVertical: spacing.sm },
  week: { gap: 2, paddingVertical: spacing.xs },
  weekTitle: {
    color: colors.text,
    fontSize: typeScale.bodyLarge,
    fontFamily: fonts.bodyBold,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: spacing.md,
    minHeight: 40,
  },
  unit: {
    flex: 1,
    color: colors.text,
    fontFamily: fonts.body,
    fontSize: typeScale.body,
  },
  badge: {
    fontSize: typeScale.caption,
    fontFamily: fonts.strong,
    paddingHorizontal: spacing.sm,
    paddingVertical: 4,
    borderRadius: radius.pill,
    overflow: 'hidden',
  },
});
