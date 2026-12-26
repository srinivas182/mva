import { ApiError, colors, type PredictBand, type PredictResult, radius } from '@mva/shared';
import { useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { Chip, Chips, ErrorText, Label, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const A = t.admission;
const BANDS: PredictBand[] = ['safe', 'likely', 'reach'];

/**
 * Sprint 22C: the college predictor, free. Last year's closing ranks (final round) in three bands,
 * with the closing rank on every line and a note that this is a guide, never a promise.
 */
export default function Predictor() {
  const { api } = useSession();
  const params = useLocalSearchParams<{ counselling: string; rank: string }>();
  const [data, setData] = useState<PredictResult | null>(null);
  const [category, setCategory] = useState<string | undefined>(undefined);
  const [female, setFemale] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(
    (cat?: string, fem?: boolean) =>
      api
        .predictColleges(params.counselling, Number(params.rank), cat, fem ? 'female' : undefined)
        .then(setData, (e) => setError(e instanceof ApiError ? e.message : t.common.offline)),
    [api, params.counselling, params.rank],
  );

  useEffect(() => {
    load();
  }, [load]);

  if (!data && !error) return <Loading />;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {A.predictor}: {String(params.counselling).toUpperCase()}
      </Text>
      {data ? (
        <>
          <Text style={styles.rank}>{A.yourRank(Number(params.rank).toLocaleString('en-IN'))}</Text>
          {data.note ? <Lead muted>{data.note}</Lead> : null}
          {data.demo ? <Text style={styles.demo}>{A.demo}</Text> : null}
          <Label>{A.category}</Label>
          <Chips>
            {data.categories.map((c) => (
              <Chip
                key={c}
                label={c}
                selected={(category ?? data.category) === c}
                onPress={() => {
                  setCategory(c);
                  load(c, female);
                }}
              />
            ))}
          </Chips>
          {data.counselling === 'josaa' ? (
            <Chips>
              <Chip
                label={A.femaleSeats}
                selected={female}
                wide
                onPress={() => {
                  setFemale(!female);
                  load(category, !female);
                }}
              />
            </Chips>
          ) : null}
          {!data.rows.length ? <Lead>{data.year ? A.none : A.noData}</Lead> : null}
          {BANDS.map((b) => {
            const rows = data.rows.filter((r) => r.band === b);
            if (!rows.length) return null;
            return (
              <View key={b} style={styles.group}>
                <Text accessibilityRole="header" style={[styles.bandTitle, styles[`band_${b}`]]}>
                  {A.bandTitle[b]} · {rows.length}
                </Text>
                <Text style={styles.small}>{data.bands[b]}</Text>
                {rows.map((r) => (
                  <View key={`${r.institute}-${r.course}-${r.quota}`} style={styles.row}>
                    <Text style={styles.inst}>{r.institute}</Text>
                    <Text style={styles.small}>
                      {r.course} · {r.quota} · {r.category}
                      {r.gender === 'female' ? ' · female-only' : ''}
                    </Text>
                    <Text style={styles.closing}>{A.closing(r.closing_rank.toLocaleString('en-IN'), r.round)}</Text>
                  </View>
                ))}
              </View>
            );
          })}
        </>
      ) : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  rank: { color: colors.primary, fontFamily: fonts.display, fontSize: 22 },
  demo: { color: '#9A5B00', fontFamily: fonts.strong, fontSize: 13 },
  group: { gap: 6, marginTop: 8 },
  bandTitle: { fontFamily: fonts.display, fontSize: 18 },
  band_safe: { color: colors.primary },
  band_likely: { color: colors.primaryDeep },
  band_reach: { color: '#9A5B00' },
  row: { backgroundColor: '#fff', borderRadius: radius.md, padding: 12, gap: 2 },
  inst: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 15 },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  closing: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 13 },
});
