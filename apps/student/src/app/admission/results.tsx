import { ApiError, colors, radius, type ResultsState } from '@mva/shared';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { Button, Card, ErrorText, Field, Label, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const A = t.admission;
const fmt = (n: number) => n.toLocaleString('en-IN');

/**
 * Sprint 22C: after results. For each exam: the rank (the real one once entered, otherwise an
 * estimate from the latest full mock, marked as such), where it can lead in each counselling as
 * safe / likely / reach counts, what to do this week, and every path from here.
 */
export default function Results() {
  const { api } = useSession();
  const [data, setData] = useState<ResultsState | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [entering, setEntering] = useState<string | null>(null);
  const [marks, setMarks] = useState('');
  const [rank, setRank] = useState('');
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api.admissionResults().then(setData, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
  }, [api]);

  async function save(exam: string) {
    setBusy(true);
    setError(null);
    try {
      setData(await api.saveAdmissionResult(exam, marks ? Number(marks) : null, rank ? Number(rank) : null));
      setEntering(null);
      setMarks('');
      setRank('');
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  if (!data && !error) return <Loading />;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {A.results}
      </Text>
      {data ? <Lead>{data.calm}</Lead> : null}
      {data?.exams.map((e) => (
        <Card key={e.exam}>
          <Label>{e.name}</Label>
          {e.result?.rank ? (
            <>
              <Text style={styles.rank}>{A.yourRank(fmt(e.result.rank))}</Text>
              <Text style={styles.small}>
                {e.result.estimate && e.result.from && e.result.marks !== null
                  ? A.estimateFrom(e.result.from, e.result.marks, e.max)
                  : A.yourResult(e.result.marks, e.max)}
              </Text>
            </>
          ) : e.result && e.result.marks !== null ? (
            <>
              <Text style={styles.small}>{A.yourResult(e.result.marks, e.max)}</Text>
              <Lead muted>{A.addRank}</Lead>
            </>
          ) : (
            <Lead muted>{A.noResult}</Lead>
          )}
          {e.predict.map((p) => (
            <View key={p.counselling} style={styles.predict}>
              <View style={styles.flex}>
                <Text style={styles.itemTitle}>{p.counselling.toUpperCase()}</Text>
                <Text style={styles.small}>{p.year ? A.counts(p.counts.safe, p.counts.likely, p.counts.reach) : A.noData}</Text>
              </View>
              {p.year && e.result?.rank ? (
                <Button
                  title={A.see}
                  kind="secondary"
                  onPress={() =>
                    router.push({
                      pathname: '/admission/predictor',
                      params: { counselling: p.counselling, rank: String(e.result?.rank ?? '') },
                    })
                  }
                />
              ) : null}
            </View>
          ))}
          {entering === e.exam ? (
            <View style={styles.form}>
              <Field label={A.marks} keyboardType="number-pad" value={marks} onChangeText={setMarks} />
              <Field label={A.rank} keyboardType="number-pad" value={rank} onChangeText={setRank} />
              <Button title={A.save} onPress={() => save(e.exam)} disabled={busy || (!marks && !rank)} />
            </View>
          ) : (
            <Button title={A.enter} kind="secondary" onPress={() => setEntering(e.exam)} />
          )}
        </Card>
      ))}
      {data?.this_week.length ? (
        <Card>
          <Label>{A.thisWeek}</Label>
          {data.this_week.map((c) => (
            <Text key={c.id} style={styles.body}>
              • {c.title} ({c.guide_short}), {new Date(c.starts_on).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' })}
            </Text>
          ))}
        </Card>
      ) : null}
      {data
        ? Object.entries(data.paths).map(([track, list]) => (
            <Card key={track} style={styles.paths}>
              <Text style={styles.pathsTitle}>{A.paths(track === 'jee' ? 'JEE' : 'NEET')}</Text>
              {list.map((line) => (
                <Text key={line} style={styles.pathLine}>
                  • {line}
                </Text>
              ))}
            </Card>
          ))
        : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  rank: { color: colors.primary, fontFamily: fonts.display, fontSize: 28 },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  body: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  predict: { flexDirection: 'row', alignItems: 'center', gap: 10, borderTopWidth: 1, borderTopColor: '#E3ECEC', paddingTop: 10 },
  flex: { flex: 1 },
  itemTitle: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 15 },
  form: { gap: 8 },
  paths: { backgroundColor: colors.primaryDeep, borderRadius: radius.lg },
  pathsTitle: { color: colors.gold, fontFamily: fonts.display, fontSize: 17 },
  pathLine: { color: '#fff', fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
});
