import type { ApiClient, ExplainResult } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { AiNote } from '@/components/AiNote';
import { Button, Card, ErrorText, Field } from '@/components/ui';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

const G = t.practice.guided;

/**
 * Sprint 18C: solve with me after a wrong answer. The worked solution opens one step at a time, and
 * before each new step the student is asked to think what comes next. When every step is out, the
 * student can explain it back in their own words; the AI teacher checks it kindly (never a mark).
 */
export function GuidedSolve({
  steps,
  concept,
  api,
  attemptId,
  online,
}: {
  steps: string[];
  concept: string | null;
  api: ApiClient;
  attemptId: number | null;
  online: boolean;
}) {
  const [shown, setShown] = useState(1);
  const done = shown >= steps.length;
  return (
    <Card>
      <Text style={styles.title}>{G.title}</Text>
      <Text style={styles.lead}>{G.lead}</Text>
      {steps.slice(0, shown).map((s, i) => (
        <View key={i} style={styles.row} accessibilityLiveRegion={i === shown - 1 ? 'polite' : 'none'}>
          <Text style={[styles.num, i === shown - 1 && styles.numNew]}>{i + 1}</Text>
          <Text style={styles.step}>{s}</Text>
        </View>
      ))}
      {!done ? (
        <View style={styles.next}>
          <Text style={styles.think}>{G.think(shown + 1)}</Text>
          <View style={styles.buttons}>
            <View style={styles.flex}>
              <Button title={G.nextStep} onPress={() => setShown(shown + 1)} />
            </View>
            <Pressable accessibilityRole="button" onPress={() => setShown(steps.length)} style={styles.all}>
              <Text style={styles.link}>{G.showAll}</Text>
            </Pressable>
          </View>
        </View>
      ) : (
        <>
          {concept ? (
            <Text style={styles.concept}>
              <Text style={styles.conceptLabel}>{t.practice.concept}: </Text>
              {concept}
            </Text>
          ) : null}
          {online && attemptId ? <ExplainBack api={api} attemptId={attemptId} /> : null}
        </>
      )}
    </Card>
  );
}

function ExplainBack({ api, attemptId }: { api: ApiClient; attemptId: number }) {
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [check, setCheck] = useState<ExplainResult | null>(null);
  const send = async () => {
    if (text.trim().length < 12) {
      setError(G.tooShort);
      return;
    }
    setBusy(true);
    setError(null);
    try {
      setCheck(await api.explainBack(attemptId, text.trim()));
    } catch {
      setError(G.failed);
    } finally {
      setBusy(false);
    }
  };
  return (
    <View style={styles.explain}>
      <Text style={styles.title}>{G.explainTitle}</Text>
      <Text style={styles.lead}>{G.explainLead}</Text>
      {check ? (
        <View style={[styles.check, check.verdict === 'got_it' ? styles.good : check.verdict === 'almost' ? styles.almost : styles.soft]}>
          <Text style={styles.verdict}>{G.verdict[check.verdict]}</Text>
          <Text style={styles.step}>{check.got}</Text>
          {check.missing ? (
            <Text style={styles.step}>
              <Text style={styles.conceptLabel}>{G.missing}: </Text>
              {check.missing}
            </Text>
          ) : null}
          <Text style={styles.step}>{check.nudge}</Text>
          <Text style={styles.cheer}>{check.cheer}</Text>
          {check.verdict !== 'got_it' && check.verdict !== 'unchecked' ? (
            <Pressable
              accessibilityRole="button"
              onPress={() => {
                setCheck(null);
              }}
            >
              <Text style={styles.link}>{G.tryAgain}</Text>
            </Pressable>
          ) : null}
          <AiNote />
        </View>
      ) : (
        <>
          <Field label={G.yourWords} value={text} onChangeText={setText} multiline maxLength={1200} style={styles.input} />
          {error ? <ErrorText>{error}</ErrorText> : null}
          <Button title={busy ? G.checking : G.check} disabled={busy} onPress={send} />
        </>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  lead: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 20, marginTop: 2, marginBottom: spacing.sm },
  row: { flexDirection: 'row', gap: 10, alignItems: 'flex-start', marginTop: 8 },
  num: {
    width: 26,
    height: 26,
    borderRadius: 13,
    textAlign: 'center',
    lineHeight: 26,
    overflow: 'hidden',
    backgroundColor: '#E6F1F1',
    color: colors.primaryDeep,
    fontFamily: fonts.strong,
  },
  numNew: { backgroundColor: colors.primaryDeep, color: '#fff' },
  step: { flex: 1, color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  next: { marginTop: spacing.md, gap: 8 },
  think: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14 },
  buttons: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  flex: { flex: 1 },
  all: { paddingVertical: 10 },
  link: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14, textDecorationLine: 'underline', marginTop: 6 },
  concept: { color: colors.text, fontFamily: fonts.body, fontSize: 14, lineHeight: 20, marginTop: spacing.md },
  conceptLabel: { fontFamily: fonts.strong },
  explain: { marginTop: spacing.lg, gap: 6 },
  input: { minHeight: 84, textAlignVertical: 'top' },
  check: { borderRadius: radius.md, padding: spacing.md, gap: 6 },
  good: { backgroundColor: '#E7F5EE' },
  almost: { backgroundColor: '#FFF6E0' },
  soft: { backgroundColor: '#EEF1F8' },
  verdict: { color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  cheer: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14, lineHeight: 20 },
});
