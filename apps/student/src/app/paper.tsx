import { ApiError, colors, radius, type PaperStatus, type TestHub, type TestKind } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, Card, ErrorText, Label, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { appendPhoto, pickQuestionPhoto } from '@/lib/photo';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const P = t.paper;
type Answers = Record<number, string | string[] | number | null>;

/**
 * Sprint 14B: a test on paper, as in the NEET hall. Print the question paper and the MVA answer
 * sheet, write the test, photograph the sheet. Anything doubtful is asked, never guessed.
 */
export default function Paper() {
  const { api } = useSession();
  const params = useLocalSearchParams<{ id?: string }>();
  const [hub, setHub] = useState<TestHub | null>(null);
  const [paper, setPaper] = useState<PaperStatus | null>(null);
  const [answers, setAnswers] = useState<Answers>({});
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const show = useCallback((p: PaperStatus) => {
    setPaper(p);
    if (p.read) setAnswers(Object.fromEntries(p.read.map((r) => [r.position, r.read])));
  }, []);

  useEffect(() => {
    if (params.id)
      api.paperTest(Number(params.id)).then(
        (r) => show(r.paper),
        () => setError(t.common.offline),
      );
    else api.tests().then(setHub, () => setError(t.common.offline));
  }, [api, params.id, show]);

  const fail = (e: unknown) => setError(e instanceof ApiError ? e.message : t.common.offline);

  async function start(kind: TestKind, examId: number) {
    setBusy(true);
    setError(null);
    try {
      const r = await api.startPaper({ kind, exam_id: examId });
      router.setParams({ id: String(r.paper.id) });
      show(r.paper);
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  }

  async function scan(from: 'camera' | 'library') {
    if (!paper) return;
    setError(null);
    const photo = await pickQuestionPhoto(from, { maxSide: 2400, crop: false });
    if (!photo) return;
    setBusy(true);
    try {
      const form = new FormData();
      await appendPhoto(form, photo, 'answer-sheet.jpg');
      show((await api.scanPaper(paper.id, form)).paper);
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  }

  async function confirm() {
    if (!paper) return;
    setBusy(true);
    try {
      const r = await api.confirmPaper(paper.id, answers);
      router.replace({ pathname: '/result/[id]', params: { id: String(r.test_id) } });
    } catch (e) {
      fail(e);
      setBusy(false);
    }
  }

  if (!paper && !hub)
    return error ? (
      <Page>
        <ErrorText>{error}</ErrorText>
      </Page>
    ) : (
      <Loading />
    );

  if (!paper)
    return (
      <Page>
        <Text accessibilityRole="header" style={styles.heading}>
          {P.title}
        </Text>
        <Lead>{P.lead}</Lead>
        {hub?.exams.map((e) => (
          <Card key={e.id}>
            <Label>{e.name}</Label>
            {(['mini_mock', 'mock'] as TestKind[]).map((k) => {
              const ready = e.kinds.find((x) => x.kind === k)?.ready ?? false;
              return (
                <Pressable
                  key={k}
                  accessibilityRole="button"
                  disabled={!ready || busy}
                  onPress={() => start(k, e.id)}
                  style={[styles.row, !ready && styles.off]}
                >
                  <Text style={styles.rowText}>{t.tests.kinds[k]}</Text>
                  <Text style={styles.go}>{ready ? P.choose : t.tests.preparing}</Text>
                </Pressable>
              );
            })}
          </Card>
        ))}
        {error ? <ErrorText>{error}</ErrorText> : null}
      </Page>
    );

  const doubts = paper.read?.filter((r) => r.doubt) ?? [];
  return (
    <Page
      footer={
        paper.read ? (
          <Button title={P.confirm} onPress={confirm} busy={busy} />
        ) : (
          <Button title={P.camera} onPress={() => scan('camera')} busy={busy} />
        )
      }
    >
      <Text accessibilityRole="header" style={styles.heading}>
        {paper.title}
      </Text>
      {!paper.read ? (
        <>
          <Card>
            <Label>{P.step1}</Label>
            <Lead>{P.step1Lead(paper.questions, paper.minutes)}</Lead>
            <Button title={P.questionPaper} kind="secondary" onPress={() => Linking.openURL(paper.paper_url)} />
            <Button title={P.answerSheet} kind="secondary" onPress={() => Linking.openURL(paper.sheet_url)} />
          </Card>
          <Card>
            <Label>{P.step2}</Label>
            <Lead>{P.step2Lead(paper.minutes)}</Lead>
          </Card>
          <Card>
            <Label>{P.step3}</Label>
            <Lead>{P.step3Lead}</Lead>
            <Button title={P.library} kind="secondary" onPress={() => scan('library')} />
          </Card>
        </>
      ) : (
        <Card>
          <Label>{P.checkTitle}</Label>
          <Lead>{doubts.length ? P.checkLead(paper.read.length - doubts.length, doubts.length) : P.allClear(paper.read.length)}</Lead>
          {doubts.map((r) => (
            <View key={r.position} style={styles.doubt}>
              <Text style={styles.rowText}>
                {P.q(r.position)} · {P.doubts[r.doubt ?? 'faint']}
                {r.marked.length ? ` (${r.marked.join(', ')})` : ''}
              </Text>
              {r.doubt === 'type_number' ? (
                <TextInput
                  accessibilityLabel={P.q(r.position)}
                  keyboardType="numbers-and-punctuation"
                  value={answers[r.position] === null || answers[r.position] === undefined ? '' : String(answers[r.position])}
                  onChangeText={(v) => setAnswers({ ...answers, [r.position]: v === '' ? null : v })}
                  style={styles.input}
                />
              ) : (
                <View style={styles.choices}>
                  {['A', 'B', 'C', 'D', null].map((l) => (
                    <Pressable
                      key={l ?? 'blank'}
                      accessibilityRole="radio"
                      accessibilityState={{ selected: answers[r.position] === l }}
                      onPress={() => setAnswers({ ...answers, [r.position]: l })}
                      style={[styles.choice, answers[r.position] === l && styles.choiceOn]}
                    >
                      <Text style={[styles.choiceText, answers[r.position] === l && styles.choiceTextOn]}>{l ?? P.blank}</Text>
                    </Pressable>
                  ))}
                </View>
              )}
            </View>
          ))}
          <Lead muted>{P.twoMarksNote}</Lead>
          <Button title={P.retake} kind="secondary" onPress={() => scan('camera')} />
        </Card>
      )}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.text, fontFamily: fonts.display, fontSize: 24 },
  row: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingVertical: 12,
    borderTopWidth: 1,
    borderTopColor: colors.border,
  },
  off: { opacity: 0.5 },
  rowText: { color: colors.text, fontFamily: fonts.bodyBold, fontSize: 15 },
  go: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
  doubt: { gap: 8, paddingVertical: 10, borderTopWidth: 1, borderTopColor: colors.border },
  choices: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  choice: {
    minWidth: 48,
    paddingHorizontal: 12,
    paddingVertical: 9,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: '#C7D8DA',
    alignItems: 'center',
  },
  choiceOn: { backgroundColor: colors.primary, borderColor: colors.primary },
  choiceText: { color: colors.text, fontFamily: fonts.strong, fontSize: 14 },
  choiceTextOn: { color: '#fff' },
  input: {
    minHeight: 48,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: '#C7D8DA',
    paddingHorizontal: 12,
    fontFamily: fonts.bodyBold,
    fontSize: 18,
    color: colors.text,
  },
});
