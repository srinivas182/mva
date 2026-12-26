import { ApiError, colors, type GuideDetail, type GuideKey, type GuideScenario, radius } from '@mva/shared';
import { useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Linking, StyleSheet, Text, View } from 'react-native';
import { Button, Card, Chip, Chips, ErrorText, Label, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const A = t.admission;

function date(d: string, withYear = true) {
  return new Date(d).toLocaleDateString(
    'en-IN',
    withYear ? { day: 'numeric', month: 'short', year: 'numeric' } : { day: 'numeric', month: 'short' },
  );
}

/**
 * Sprint 22B: one counselling, step by step. Each step says what happens, what to do, the
 * documents, and this year's date (or last year's, labelled) with the official notice. Then the
 * choices after a seat (Freeze, Float, Slide; KEA's choices) and a few "what would you choose?" cases.
 */
export default function Guide() {
  const { api } = useSession();
  const { guide } = useLocalSearchParams<{ guide: GuideKey }>();
  const [data, setData] = useState<GuideDetail | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (guide) api.admissionGuide(guide).then(setData, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
  }, [api, guide]);

  if (!data && !error) return <Loading />;

  return (
    <Page>
      {data ? (
        <>
          <Text accessibilityRole="header" style={styles.heading}>
            {data.name}
          </Text>
          <Lead muted>{data.who}</Lead>
          <Button title={A.official} kind="secondary" onPress={() => Linking.openURL(data.link).catch(() => undefined)} />
          {data.steps.map((s, i) => (
            <View key={s.key} style={styles.step}>
              <View style={styles.rail}>
                <View style={styles.num}>
                  <Text style={styles.numText}>{i + 1}</Text>
                </View>
                {i < data.steps.length - 1 ? <View style={styles.line} /> : null}
              </View>
              <View style={styles.stepBody}>
                <Text style={styles.stepTitle}>{s.title}</Text>
                <Text style={styles.body}>{s.what}</Text>
                {s.docs ? (
                  <Text style={styles.small}>
                    <Text style={styles.strong}>{A.docs}: </Text>
                    {s.docs}
                  </Text>
                ) : null}
                {s.date ? (
                  <View style={[styles.date, !s.date.this_year && styles.dateOld]}>
                    <Text style={styles.dateText}>
                      {s.date.label ? `${s.date.label}: ` : ''}
                      {A.dates(date(s.date.starts_on, !s.date.label), s.date.ends_on ? date(s.date.ends_on, !s.date.label) : null)}
                    </Text>
                    {s.date.note ? <Text style={styles.small}>{s.date.note}</Text> : null}
                    {s.date.caution ? <Text style={styles.small}>{s.date.caution}</Text> : null}
                  </View>
                ) : null}
              </View>
            </View>
          ))}
          {data.steps.every((s) => !s.date?.this_year) ? <Lead muted>{data.not_announced}</Lead> : null}
          {data.decisions.length ? (
            <>
              <Text accessibilityRole="header" style={styles.group}>
                {A.decisions}
              </Text>
              {data.decisions.map((d) => (
                <Card key={d.key}>
                  <Label>{d.title}</Label>
                  <Text style={styles.body}>{d.means}</Text>
                  <Text style={styles.small}>
                    <Text style={styles.strong}>{A.when}: </Text>
                    {d.when}
                  </Text>
                </Card>
              ))}
            </>
          ) : null}
          {data.scenarios.length ? (
            <>
              <Text accessibilityRole="header" style={styles.group}>
                {A.tryIt}
              </Text>
              {data.scenarios.map((s) => (
                <Scenario key={s.id} s={s} />
              ))}
            </>
          ) : null}
          <Text style={styles.small}>{data.check}</Text>
        </>
      ) : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

function Scenario({ s }: { s: GuideScenario }) {
  const [pick, setPick] = useState<string | null>(null);
  return (
    <Card>
      <Text style={styles.body}>{s.q}</Text>
      <Chips>
        {s.options.map((o) => (
          <Chip key={o.key} label={o.title} selected={pick === o.key} onPress={() => setPick(o.key)} />
        ))}
      </Chips>
      {pick ? (
        <Text style={[styles.body, pick === s.answer ? styles.right : styles.wrong]} accessibilityLiveRegion="polite">
          <Text style={styles.strong}>{pick === s.answer ? A.right : A.notQuite} </Text>
          {s.why}
        </Text>
      ) : null}
    </Card>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  group: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 17, marginTop: 12 },
  step: { flexDirection: 'row', gap: 12 },
  rail: { alignItems: 'center', width: 32 },
  num: {
    width: 32,
    height: 32,
    borderRadius: radius.pill,
    backgroundColor: colors.primary,
    alignItems: 'center',
    justifyContent: 'center',
  },
  numText: { color: '#fff', fontFamily: fonts.strong, fontSize: 15 },
  line: { flex: 1, width: 2, backgroundColor: '#CFE3E3', marginVertical: 4 },
  stepBody: { flex: 1, gap: 6, paddingBottom: 18 },
  stepTitle: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16, lineHeight: 22, marginTop: 4 },
  body: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  strong: { fontFamily: fonts.strong },
  date: { backgroundColor: '#E6F3F2', borderRadius: radius.sm, padding: 10, gap: 2 },
  dateOld: { backgroundColor: '#F2F4F5' },
  dateText: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14 },
  right: { color: colors.primary },
  wrong: { color: colors.primaryDeep },
});
