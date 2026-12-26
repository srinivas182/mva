import { ApiError, colors, type ChoiceCollege, type ChoiceResult, type ChoiceRound, radius } from '@mva/shared';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, Card, ErrorText, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const A = t.admission;

/**
 * Sprint 22B: practise choice filling. Ten practice colleges with fee, distance and the student's
 * wish; the student orders them, removes any they would not join, and sees the seat the order
 * gives, with Gargi's explanation. Order by what you want, never by what you think you'll get.
 */
export default function ChoicePractice() {
  const { api } = useSession();
  const [round, setRound] = useState<ChoiceRound | null>(null);
  const [order, setOrder] = useState<ChoiceCollege[]>([]);
  const [removed, setRemoved] = useState<ChoiceCollege[]>([]);
  const [result, setResult] = useState<ChoiceResult | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api.choicePractice().then(
      (r) => {
        setRound(r);
        setOrder(r.colleges);
      },
      (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
    );
  }, [api]);

  function again() {
    setResult(null);
    setRemoved([]);
    if (round) setOrder(round.colleges);
  }

  function move(i: number, by: number) {
    const j = i + by;
    if (j < 0 || j >= order.length) return;
    const next = [...order];
    [next[i], next[j]] = [next[j], next[i]];
    setOrder(next);
  }

  async function submit() {
    setBusy(true);
    setError(null);
    try {
      setResult(await api.allotPractice(order.map((c) => c.id)));
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  if (!round && !error) return <Loading />;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {round?.title ?? A.practice}
      </Text>
      {round ? <Lead>{round.lead}</Lead> : null}
      {result ? (
        <Card style={result.result === 'best' ? styles.good : styles.calm}>
          <Text style={styles.resultText} accessibilityLiveRegion="polite">
            {result.message}
          </Text>
          {result.out_of_reach ? <Text style={styles.resultSmall}>{result.out_of_reach}</Text> : null}
        </Card>
      ) : null}
      <Text accessibilityRole="header" style={styles.group}>
        {A.yourOrder}
      </Text>
      {order.map((c, i) => (
        <View key={c.id} style={[styles.row, result?.got?.id === c.id && styles.rowGot, result?.better?.id === c.id && styles.rowBetter]}>
          <Text style={styles.pos}>{i + 1}</Text>
          <View style={styles.flex}>
            <Text style={styles.name}>{c.name}</Text>
            <Text style={styles.small}>
              {c.type} · {c.fee} · {c.km}
            </Text>
            <Text style={styles.wish}>{c.wish}</Text>
            {result ? <Text style={styles.small}>{result.closing[c.id]}</Text> : null}
          </View>
          {!result ? (
            <View style={styles.actions}>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel={`${A.up}: ${c.name}`}
                onPress={() => move(i, -1)}
                style={styles.btn}
              >
                <Text style={styles.btnText}>↑</Text>
              </Pressable>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel={`${A.down}: ${c.name}`}
                onPress={() => move(i, 1)}
                style={styles.btn}
              >
                <Text style={styles.btnText}>↓</Text>
              </Pressable>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel={`${A.remove}: ${c.name}`}
                onPress={() => {
                  setOrder(order.filter((x) => x.id !== c.id));
                  setRemoved([...removed, c]);
                }}
                style={styles.btn}
              >
                <Text style={styles.btnText}>×</Text>
              </Pressable>
            </View>
          ) : null}
        </View>
      ))}
      {removed.length && !result ? (
        <>
          <Text style={styles.group}>{A.removed}</Text>
          {removed.map((c) => (
            <Pressable
              key={c.id}
              accessibilityRole="button"
              onPress={() => {
                setRemoved(removed.filter((x) => x.id !== c.id));
                setOrder([...order, c]);
              }}
              style={styles.removedRow}
            >
              <Text style={styles.small}>
                {c.name} · {c.fee}
              </Text>
              <Text style={styles.link}>{A.putBack}</Text>
            </Pressable>
          ))}
        </>
      ) : null}
      {result ? <Button title={A.again} onPress={again} /> : <Button title={A.submit} onPress={submit} disabled={busy || !order.length} />}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  group: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16, marginTop: 6 },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: '#fff',
    borderRadius: radius.md,
    padding: 12,
    borderWidth: 2,
    borderColor: 'transparent',
  },
  rowGot: { borderColor: colors.primary },
  rowBetter: { borderColor: colors.gold },
  pos: { width: 26, color: colors.primary, fontFamily: fonts.display, fontSize: 18, textAlign: 'center' },
  flex: { flex: 1, gap: 2 },
  name: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 15 },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 18 },
  wish: { color: colors.primary, fontFamily: fonts.strong, fontSize: 13 },
  actions: { flexDirection: 'row', gap: 6 },
  btn: { width: 40, height: 40, borderRadius: radius.sm, backgroundColor: '#E6F3F2', alignItems: 'center', justifyContent: 'center' },
  btnText: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 18 },
  good: { backgroundColor: colors.primary },
  calm: { backgroundColor: colors.primaryDeep },
  resultText: { color: '#fff', fontFamily: fonts.strong, fontSize: 16, lineHeight: 23 },
  resultSmall: { color: '#DDEFEF', fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  removedRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', minHeight: 44 },
  link: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14, textDecorationLine: 'underline' },
});
