import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { ScrollView, StyleSheet, Text, View } from 'react-native';
import { type ChapterState, colors, type StartingMap } from '@mva/shared';
import { LogoRing } from '@/components/brand';
import { Button, ErrorText, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { routeFor } from '@/lib/rules';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

/** Dot and label colours from the approved map mock-up. */
const DOT: Record<ChapterState, { dot: string; fg: string }> = {
  strong: { dot: colors.gold, fg: '#8A6100' },
  building: { dot: colors.lagoon, fg: '#0B7A7C' },
  new: { dot: colors.indigo, fg: '#3B48B8' },
  not_checked: { dot: '#B7C7CA', fg: colors.textMuted },
};

/** The starting map, as in the approved mock-up: what the student knows first, then the first week. No score, no rank. */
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
      <Page>
        <ErrorText>{error}</ErrorText>
      </Page>
    ) : (
      <Loading />
    );
  const more = student?.next === 'diagnostic';
  const count = (state: ChapterState) => map.subjects.reduce((n, s) => n + (s.counts[state] ?? 0), 0);
  const units = map.subjects.flatMap((s) => s.units.map((u) => ({ ...u, subject: s.subject })));
  const stateOf = (unitId: number) => units.find((u) => u.unit_id === unitId)?.state ?? 'not_checked';
  const short = (title: string) => title.replace(/^.*·\s*/, '');

  return (
    <Page
      band={
        <View style={styles.band}>
          <LogoRing size={96} glow progress={1} />
          <Text accessibilityRole="header" style={styles.title}>
            {t.map.greet(student?.name ?? null)}
          </Text>
          <Text style={styles.lead}>{map.message.replace(/^Great start!\s*/, '')}</Text>
          <View style={styles.chips}>
            <Text style={[styles.chip, styles.chipStrong]}>{t.map.chips.strong(count('strong'))}</Text>
            <Text style={[styles.chip, styles.chipBuilding]}>{t.map.chips.building(count('building'))}</Text>
            <Text style={[styles.chip, styles.chipNew]}>{t.map.chips.new(count('new'))}</Text>
          </View>
        </View>
      }
      footer={<Button title={more ? t.check.start : t.map.startWeek} onPress={() => router.replace(routeFor(student?.next ?? 'home'))} />}
    >
      <Text style={styles.h2}>{t.map.firstWeek}</Text>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.cards} style={styles.cardScroll}>
        {map.first_week.map((w) => {
          const st = stateOf(w.unit_id);
          return (
            <View key={w.unit_id} style={styles.card}>
              <Text style={[styles.cardLabel, { color: DOT[st].fg }]}>
                {w.subject} · {t.map.states[st]}
              </Text>
              <Text style={styles.cardTitle}>{short(w.title)}</Text>
              <Text style={styles.cardWhy}>{w.why}</Text>
            </View>
          );
        })}
      </ScrollView>

      <Text style={styles.h2}>{t.map.allChapters}</Text>
      <View style={styles.list}>
        {units.map((u, i) => (
          <View key={u.unit_id} style={[styles.row, i < units.length - 1 && styles.rowLine]}>
            <Text style={styles.rowTitle} numberOfLines={2}>
              {short(u.title)}
            </Text>
            <View style={styles.state}>
              <View style={[styles.dot, { backgroundColor: DOT[u.state].dot }]} />
              <Text style={[styles.stateText, { color: DOT[u.state].fg }]}>{t.map.states[u.state]}</Text>
            </View>
          </View>
        ))}
      </View>
    </Page>
  );
}

const styles = StyleSheet.create({
  band: { alignItems: 'center', gap: 14, paddingTop: 8 },
  title: { color: '#fff', fontFamily: fonts.display, fontSize: 30, letterSpacing: -0.8, textAlign: 'center' },
  lead: { color: '#A9C3C5', fontFamily: fonts.body, fontSize: 15, lineHeight: 23, textAlign: 'center', maxWidth: 320 },
  chips: { flexDirection: 'row', gap: 8, marginTop: 4, flexWrap: 'wrap', justifyContent: 'center' },
  chip: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 999, fontFamily: fonts.strong, fontSize: 13, overflow: 'hidden' },
  chipStrong: { backgroundColor: 'rgba(242,178,51,0.14)', color: colors.gold },
  chipBuilding: { backgroundColor: 'rgba(22,163,165,0.16)', color: '#5FD0CF' },
  chipNew: { backgroundColor: 'rgba(76,91,217,0.2)', color: '#A9B2FF' },
  h2: { color: colors.text, fontFamily: fonts.heading, fontSize: 18 },
  cardScroll: { marginHorizontal: -22, flexGrow: 0 },
  cards: { gap: 12, paddingHorizontal: 22 },
  card: { width: 250, borderRadius: 24, backgroundColor: colors.surface, borderWidth: 1, borderColor: '#DDE7E8', padding: 16, gap: 6 },
  cardLabel: { fontFamily: fonts.display, fontSize: 12 },
  cardTitle: { color: colors.text, fontFamily: fonts.heading, fontSize: 17, lineHeight: 22 },
  cardWhy: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 21 },
  list: {
    borderRadius: 24,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: '#DDE7E8',
    paddingHorizontal: 18,
    paddingVertical: 6,
  },
  row: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 12, minHeight: 44, paddingVertical: 8 },
  rowLine: { borderBottomWidth: 1, borderBottomColor: '#EEF4F4' },
  rowTitle: { flex: 1, color: colors.text, fontFamily: fonts.bodyBold, fontSize: 15 },
  state: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  dot: { width: 8, height: 8, borderRadius: 4 },
  stateText: { fontFamily: fonts.strong, fontSize: 13 },
});
