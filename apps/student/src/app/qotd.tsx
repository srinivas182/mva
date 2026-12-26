import { ApiError, colors, type QotdItem, radius } from '@mva/shared';
import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { AiNote } from '@/components/AiNote';
import { ReportButton } from '@/components/ReportButton';
import { TermText } from '@/components/Terms';
import { Button, Card, ErrorText, Lead, Loading, Page } from '@/components/ui';
import { friendlyTime } from '@/lib/rules';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const Q = t.qotd;

/**
 * Sprint 23A: the lecturer's question of the day. Answer once; the right answer, "why not" for
 * each option and how the batch did come at the time the lecturer set. Counts in the skill score.
 */
export default function Qotd() {
  const { api } = useSession();
  const [items, setItems] = useState<QotdItem[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      api.qotd().then(
        (r) => setItems(r.questions),
        (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
      );
    }, [api]),
  );

  if (!items && !error) return <Loading />;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {Q.title}
      </Text>
      {items && !items.length ? <Lead muted>{Q.none}</Lead> : null}
      {items?.map((item) => (
        <One
          key={item.id}
          item={item}
          onSaved={(next) => setItems((list) => list?.map((x) => (x.id === next.id ? next : x)) ?? null)}
          onError={setError}
        />
      ))}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

function One({ item, onSaved, onError }: { item: QotdItem; onSaved: (q: QotdItem) => void; onError: (e: string) => void }) {
  const { api } = useSession();
  const q = item.question;
  const numeric = q.answer_type === 'numerical' || q.answer_type === 'integer';
  const multiple = q.answer_type === 'multiple';
  const [pick, setPick] = useState<string[]>([]);
  const [num, setNum] = useState('');
  const [busy, setBusy] = useState(false);
  const locked = item.answered || item.revealed;
  const mine = Array.isArray(item.your_answer) ? item.your_answer.map(String) : item.your_answer !== null ? [String(item.your_answer)] : [];

  async function send() {
    setBusy(true);
    try {
      const answer = numeric ? Number(num) : multiple ? pick : pick[0];
      onSaved((await api.answerQotd(item.id, answer)).question);
    } catch (e) {
      onError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Card>
      {item.batch ? <Text style={styles.from}>{Q.from(item.batch)}</Text> : null}
      <Text style={styles.stem}>
        <TermText text={q.stem} />
      </Text>
      {numeric ? (
        locked ? (
          <Text style={styles.body}>{mine.join(', ')}</Text>
        ) : (
          <TextInput
            accessibilityLabel={Q.numberHint}
            placeholder={Q.numberHint}
            keyboardType="numeric"
            value={num}
            onChangeText={setNum}
            style={styles.input}
          />
        )
      ) : (
        q.options.map((o) => {
          const r = item.reveal?.options.find((x) => x.label === o.label);
          const chosen = locked ? mine.includes(o.label) : pick.includes(o.label);
          return (
            <Pressable
              key={o.label}
              accessibilityRole={multiple ? 'checkbox' : 'radio'}
              accessibilityState={{ checked: chosen, disabled: locked }}
              disabled={locked}
              onPress={() => setPick(multiple ? (chosen ? pick.filter((x) => x !== o.label) : [...pick, o.label]) : [o.label])}
              style={[styles.option, chosen && styles.optionOn, r?.correct && styles.optionRight]}
            >
              <Text style={styles.label}>{o.label}</Text>
              <View style={styles.flex}>
                <Text style={styles.body}>{o.text}</Text>
                {r && !r.correct && r.why ? <Text style={styles.why}>{r.why}</Text> : null}
              </View>
            </Pressable>
          );
        })
      )}
      {!locked ? <Button title={Q.submit} onPress={send} disabled={busy || (numeric ? num.trim() === '' : !pick.length)} /> : null}
      {!locked ? <Text style={styles.small}>{Q.onceOnly(friendlyTime(item.reveal_at))}</Text> : null}
      {item.answered && !item.revealed ? <Lead>{Q.sent(friendlyTime(item.reveal_at))}</Lead> : null}
      {item.revealed && item.reveal ? (
        <View style={styles.reveal}>
          <Text style={styles.verdict}>{!item.answered ? Q.noAnswer : item.correct ? Q.right : Q.wrong}</Text>
          <Text style={styles.answer}>{Q.answerIs(item.reveal.key)}</Text>
          {item.reveal.solution ? <Text style={styles.body}>{item.reveal.solution}</Text> : null}
          {item.reveal.split.answered ? (
            <Text style={styles.small}>{Q.split(item.reveal.split.right, item.reveal.split.answered)}</Text>
          ) : null}
        </View>
      ) : null}
      {locked ? <ReportButton key={item.question.id} kind="question" id={item.question.id} /> : null}
      <AiNote />
    </Card>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  from: { color: colors.primary, fontFamily: fonts.strong, fontSize: 13 },
  stem: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 18, lineHeight: 26 },
  option: {
    flexDirection: 'row',
    gap: 12,
    alignItems: 'flex-start',
    borderWidth: 1.5,
    borderColor: '#D5E3E3',
    borderRadius: radius.md,
    padding: 12,
    minHeight: 48,
  },
  optionOn: { borderColor: colors.primary, backgroundColor: '#E9F5F4' },
  optionRight: { borderColor: colors.primary, backgroundColor: '#DDF2EC' },
  label: { color: colors.primary, fontFamily: fonts.strong, fontSize: 15, width: 18 },
  flex: { flex: 1, gap: 4 },
  body: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  why: { color: '#7A4A00', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  input: {
    borderWidth: 1.5,
    borderColor: '#D5E3E3',
    borderRadius: radius.md,
    padding: 12,
    fontFamily: fonts.body,
    fontSize: 16,
    color: colors.primaryDeep,
  },
  reveal: { gap: 6, borderTopWidth: 1, borderTopColor: '#E3ECEC', paddingTop: 10 },
  verdict: { color: colors.primary, fontFamily: fonts.display, fontSize: 17 },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13 },
  answer: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16 },
});
