import type { ApiClient, ExplainResult } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, Card, ErrorText, Field } from '@/components/ui';
import { t } from '@/i18n/en';
import { fillTarget, stepChoices, valueIsRight } from '@/lib/solveSteps';
import { fonts } from '@/lib/theme';

const G = t.practice.guided;

/**
 * Sprint 21C: each step is done, not just read: type its value or pick it from three.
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
  const [won, setWon] = useState(0);
  const done = shown >= steps.length;
  const reveal = (right: boolean) => {
    if (right) setWon((w) => w + 1);
    setShown((n) => n + 1);
  };
  return (
    <Card>
      <Text style={styles.title}>{G.title}</Text>
      <Text style={styles.lead}>{G.leadDo}</Text>
      {steps.slice(0, shown).map((s, i) => (
        <View key={i} style={styles.row} accessibilityLiveRegion={i === shown - 1 ? 'polite' : 'none'}>
          <Text style={[styles.num, i === shown - 1 && styles.numNew]}>{i + 1}</Text>
          <Text style={styles.step}>{s}</Text>
        </View>
      ))}
      {!done ? (
        <View style={styles.next}>
          {/* Sprint 21C: the student does the next step: types its value, or picks it from three. */}
          <NextStep key={shown} steps={steps} k={shown} onDone={reveal} />
          <Pressable accessibilityRole="button" onPress={() => setShown(steps.length)} style={styles.all}>
            <Text style={styles.link}>{G.showAll}</Text>
          </Pressable>
        </View>
      ) : (
        <>
          {won > 0 ? <Text style={styles.cheer}>{G.youDid(won, steps.length - 1)}</Text> : null}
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

/** One step to do: fill its value, choose it, or (when neither fits) think and open it. */
function NextStep({ steps, k, onDone }: { steps: string[]; k: number; onDone: (right: boolean) => void }) {
  const target = fillTarget(steps[k]);
  const choices = target ? null : stepChoices(steps, k, G.jump);
  const [value, setValue] = useState('');
  const [tries, setTries] = useState(0);
  const [picked, setPicked] = useState<number | null>(null);
  const [note, setNote] = useState<string | null>(null);

  if (target) {
    const check = () => {
      if (valueIsRight(value, target.value)) return onDone(true);
      const n = tries + 1;
      setTries(n);
      if (n >= 2) onDone(false);
      else setNote(G.notYet);
    };
    return (
      <View style={styles.doBox}>
        <Text style={styles.think}>{G.fill(k + 1)}</Text>
        <Text style={styles.fillLine}>
          {target.before}
          <Text style={styles.blank}> ? </Text>
          {target.after}
        </Text>
        <Field label={G.yourValue} value={value} onChangeText={setValue} keyboardType="numbers-and-punctuation" />
        {note ? <Text style={styles.nudge}>{note}</Text> : null}
        <Button title={G.checkValue} onPress={check} />
      </View>
    );
  }
  if (choices) {
    return (
      <View style={styles.doBox}>
        <Text style={styles.think}>{G.choose(k + 1)}</Text>
        {choices.map((c, i) => {
          const wrongPick = picked === i && !c.right;
          return (
            <Pressable
              key={i}
              accessibilityRole="button"
              onPress={() => {
                if (c.right) return onDone(picked === null);
                setPicked(i);
                setNote(c.why === 'jump' ? G.whyJump : G.whyLater);
              }}
              style={[styles.choice, wrongPick && styles.choiceWrong]}
            >
              <Text style={styles.step}>{c.text}</Text>
            </Pressable>
          );
        })}
        {note ? <Text style={styles.nudge}>{note}</Text> : null}
      </View>
    );
  }
  return (
    <>
      <Text style={styles.think}>{G.think(k + 1)}</Text>
      <Button title={G.nextStep} onPress={() => onDone(false)} />
    </>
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
  doBox: { gap: 8, padding: spacing.md, borderRadius: radius.md, backgroundColor: '#F1F7F7', borderWidth: 1, borderColor: colors.border },
  fillLine: { color: colors.text, fontFamily: fonts.strong, fontSize: 16, lineHeight: 24 },
  blank: { color: colors.primary, backgroundColor: '#DDF0F0', fontFamily: fonts.strong },
  choice: { padding: 12, borderRadius: radius.sm, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface },
  choiceWrong: { borderColor: '#E8A08A', backgroundColor: '#FDF1EC' },
  nudge: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  input: { minHeight: 84, textAlignVertical: 'top' },
  check: { borderRadius: radius.md, padding: spacing.md, gap: 6 },
  good: { backgroundColor: '#E7F5EE' },
  almost: { backgroundColor: '#FFF6E0' },
  soft: { backgroundColor: '#EEF1F8' },
  verdict: { color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  cheer: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14, lineHeight: 20 },
});
