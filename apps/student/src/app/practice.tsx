import {
  type ApiClient,
  ApiError,
  colors,
  type Confidence,
  type MistakeCause,
  type PracticeKind,
  type PracticeResult,
  type PracticeState,
  type PracticeStep,
  type PracticeSummary,
  radius,
  spacing,
} from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { type ReactNode, useEffect, useRef, useState } from 'react';
import { Image, Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { LogoRing } from '@/components/brand';
import { Ladder } from '@/components/practice/Ladder';
import { GuidedSolve } from '@/components/practice/GuidedSolve';
import { ProblemScene } from '@/components/practice/ProblemScene';
import { sureOnly } from '@/lib/advancedMarks';
import { opticsOf } from '@/lib/opticsLab';
import { DragBench } from '@/components/practice/DragBench';
import { MarkingCoachCard, MatchListsView, PassageCard } from '@/components/practice/AdvancedParts';
import { AiNote } from '@/components/AiNote';
import { ReportButton } from '@/components/ReportButton';
import { TermText } from '@/components/Terms';
import { ShareToGroup } from '@/components/ShareToGroup';
import { Button, Card, ErrorText, Field, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { flush, loadPracticePack, queue } from '@/lib/offline';
import { OfflineRun } from '@/lib/offlinePractice';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const P = t.practice;

function goBack() {
  if (router.canGoBack()) router.back();
  else router.replace('/practise');
}

/**
 * A practice sitting: the question ladder (tougher with every confident right answer), two-step
 * hints, "how sure are you?", then the worked solution with "why not B?" for every wrong option,
 * Gargi's words, and the mistake notebook. Ends with a kind summary: no score, no rank.
 */
export default function Practice() {
  const { api, lang } = useSession();
  const params = useLocalSearchParams<{ kind?: string; unit?: string; task?: string }>();
  const [state, setState] = useState<PracticeState | null>(null);
  const [step, setStep] = useState<PracticeStep | null>(null);
  const [result, setResult] = useState<PracticeResult | null>(null);
  const [after, setAfter] = useState<{ next: PracticeStep | null; summary: PracticeSummary | null } | null>(null);
  const [summary, setSummary] = useState<PracticeSummary | null>(null);
  const [choice, setChoice] = useState<string[]>([]);
  // Sprint 21C: one-or-more answers: the ticks the student is not sure of.
  const [unsure, setUnsure] = useState<string[]>([]);
  const [number, setNumber] = useState('');
  const [confidence, setConfidence] = useState<Confidence | null>(null);
  const [hints, setHints] = useState<string[]>([]);
  const [cause, setCause] = useState<MistakeCause | null>(null);
  const [blocked, setBlocked] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const shownAt = useRef(0);
  const offlineRun = useRef<OfflineRun | null>(null);
  const [offline, setOffline] = useState(false);

  useEffect(() => {
    api
      .startPractice({
        kind: (params.kind as PracticeKind) ?? 'practice',
        unit_id: params.unit ? Number(params.unit) : undefined,
        plan_task_id: params.task ? Number(params.task) : undefined,
      })
      .then(
        (s) => {
          setState(s);
          setSummary(s.summary);
          show(s.next);
        },
        async (e) => {
          if (
            e instanceof ApiError &&
            (e.code === 'practice_not_ready' || e.code === 'nothing_due' || e.code === 'ncert_not_ready' || e.code === 'nothing_to_recap')
          )
            return setBlocked(e.message);
          // No signal: practise from the pack on the phone, if there is one.
          const pack =
            !(e instanceof ApiError) && params.unit && params.kind !== 'mistakes' && params.kind !== 'recap_week' && params.kind !== 'ncert'
              ? await loadPracticePack(Number(params.unit))
              : null;
          if (!pack) return setError(e instanceof ApiError ? e.message : t.common.offline);
          const run = new OfflineRun(
            pack,
            params.kind === 'revise' ? 'revise' : 'practice',
            { cheer: (k, l) => P.offlineCheers[k](l), done: P.offlineDone },
            () => `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`,
          );
          offlineRun.current = run;
          setOffline(true);
          setState({
            session: { id: -1, kind: 'practice', unit_id: pack.unit_id, chapter: pack.chapter, status: 'active', level: run.level },
            next: run.step(),
            summary: null,
          });
          show(run.step());
        },
      );
  }, [api, params.kind, params.unit, params.task]);

  /** Offline answers wait in the outbox and are sent as soon as there is a signal. */
  function keepOffline(finished: boolean) {
    const run = offlineRun.current;
    if (!run || run.answers.length === 0) return;
    queue({ kind: 'practice', sitting: run.toSitting(params.task ? Number(params.task) : null, finished) });
    offlineRun.current = null;
    flush(api).catch(() => undefined);
  }

  function show(next: PracticeStep | null) {
    setStep(next);
    setResult(null);
    setAfter(null);
    setChoice([]);
    setUnsure([]);
    setNumber('');
    setConfidence(null);
    setHints([]);
    setCause(null);
    shownAt.current = Date.now();
  }

  async function hint() {
    if (!state || !step) return;
    if (offlineRun.current) {
      const h = offlineRun.current.hint();
      if (h) setHints((cur) => [...cur.slice(0, h.index - 1), h.hint]);
      return;
    }
    setBusy(true);
    try {
      const h = await api.practiceHint(state.session.id, step.question.id);
      setHints((cur) => [...cur.slice(0, h.index - 1), h.hint]);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  async function check(skipped: boolean) {
    if (!state || !step) return;
    const q = step.question;
    const answer = skipped
      ? null
      : q.answer_type === 'single' || q.answer_type === 'match'
        ? choice[0]
        : q.answer_type === 'multiple'
          ? choice
          : Number(number);
    const seconds = Math.round((Date.now() - shownAt.current) / 1000);
    if (offlineRun.current) {
      const r = offlineRun.current.answer(answer, confidence, skipped, seconds);
      setResult(r.result);
      setAfter({ next: r.next, summary: r.summary });
      if (r.summary) keepOffline(true);
      return;
    }
    setBusy(true);
    setError(null);
    try {
      const r = await api.practiceAnswer(state.session.id, {
        question_id: q.id,
        answer,
        confidence,
        skipped,
        seconds: Math.round((Date.now() - shownAt.current) / 1000),
      });
      setResult(r.result);
      setAfter({ next: r.next, summary: r.summary });
    } catch (e) {
      setError(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  async function tag(c: MistakeCause) {
    if (!result) return;
    setCause(c);
    if (offline) return offlineRun.current?.tagLast(c);
    api.mistakeCause(result.attempt_id, c).catch(() => setCause(null));
  }

  async function stop() {
    if (!state) return goBack();
    if (offline) {
      const run = offlineRun.current;
      const s = run && run.answers.length > 0 ? run.summary() : null;
      keepOffline(false);
      return s ? setSummary(s) : goBack();
    }
    setBusy(true);
    try {
      const r = await api.stopPractice(state.session.id);
      if (r.summary) setSummary(r.summary);
      else goBack();
    } catch {
      goBack();
    } finally {
      setBusy(false);
    }
  }

  function next() {
    if (after?.next) show(after.next);
    else setSummary(after?.summary ?? null);
  }

  if (blocked)
    return (
      <Page
        band={<Band title={state?.session.chapter ?? P.label(null, state?.session.kind ?? params.kind)} onClose={goBack} />}
        footer={<Button title={P.back} onPress={goBack} />}
      >
        <Card>
          <Lead>{blocked}</Lead>
        </Card>
      </Page>
    );

  if (summary) return <Summary summary={summary} />;

  if (!state || !step)
    return error ? (
      <Page footer={<Button title={P.back} onPress={goBack} />}>
        <ErrorText>{error}</ErrorText>
      </Page>
    ) : (
      <Loading />
    );

  const q = step.question;
  const p = step.progress;
  const level = result ? result.level.to : p.level;
  const isNumber = q.answer_type === 'numerical' || q.answer_type === 'integer';
  const answered = isNumber ? number.trim() !== '' && !Number.isNaN(Number(number)) : choice.length > 0;
  const toggle = (label: string) =>
    setChoice((cur) => (q.answer_type === 'multiple' ? (cur.includes(label) ? cur.filter((x) => x !== label) : [...cur, label]) : [label]));

  return (
    <Page
      band={
        <Band
          title={P.label(state.session.chapter, state.session.kind)}
          onClose={stop}
          busy={busy}
          right={state.session.kind === 'mistakes' || state.session.kind === 'ncert' ? null : <Ladder level={level} max={p.max_level} />}
          count={P.of(Math.min(p.asked + 1, p.total), p.total)}
          progress={(p.asked + (result ? 1 : 0)) / p.total}
        />
      }
      footer={
        result ? (
          <Button title={after?.next ? P.next : P.finish} onPress={next} />
        ) : (
          <View style={styles.footerRow}>
            <Pressable accessibilityRole="button" disabled={busy} onPress={() => check(true)} style={styles.skip}>
              <Text style={styles.skipText}>{P.skip}</Text>
            </Pressable>
            <Pressable
              accessibilityRole="button"
              accessibilityState={{ disabled: !answered || busy }}
              disabled={!answered || busy}
              onPress={() => check(false)}
              style={[styles.checkBtn, (!answered || busy) && styles.off]}
            >
              <Text style={styles.checkText}>{P.check}</Text>
            </Pressable>
          </View>
        )
      }
    >
      {offline ? <Text style={styles.offline}>{P.offline}</Text> : null}
      <View style={styles.tags}>
        {q.demo ? <Tag text={P.demo} tone="demo" /> : null}
        {q.from_notebook ? <Tag text={P.fromNotebook} tone="notebook" /> : null}
        {q.step === 'easier' ? <Tag text={P.stepEasier} tone="notebook" /> : null}
        {q.step === 'back' ? <Tag text={P.stepBack} tone="notebook" /> : null}
        {q.step === 'stretch' ? <Tag text={P.stretch(q.level)} /> : null}
        {/* Sprint 21F (walkthrough): say so when the question is not at the ladder's level (a short pool). */}
        {q.step !== 'stretch' && step && q.level !== step.progress.level ? <Tag text={P.questionLevel(q.level)} /> : null}
        {q.kind ? <Tag text={P.kind(q.kind)} /> : null}
      </View>

      {result ? <Verdict result={result} /> : null}

      {q.passage ? <PassageCard body={q.passage} /> : null}
      <Text accessibilityRole="header" style={styles.stem}>
        <TermText text={q.stem} />
      </Text>
      {/* Sprint 24C: in Kannada mode the Kannada version sits under the English (English is final). */}
      {lang === 'kn' && q.kn ? (
        <View style={styles.knBox}>
          <Text style={styles.knLabel}>{P.knVersion}</Text>
          <Text style={styles.knStem}>{q.kn.stem}</Text>
        </View>
      ) : null}
      {q.lists ? <MatchListsView lists={q.lists} /> : null}
      {q.figure_url ? (
        offline ? (
          <Lead muted>{P.figureOffline}</Lead>
        ) : (
          <Image source={{ uri: q.figure_url }} style={styles.figure} resizeMode="contain" accessibilityLabel={P.figure} />
        )
      ) : null}

      {q.scene ? <ProblemScene doc={q.scene} /> : null}

      {result ? (
        <>
          <Feedback result={result} isNumber={isNumber} given={number} api={api} online={!offline} unsure={unsure} />
          {/* Sprint 21C: after the answer, drag the object and watch the image move. */}
          {(() => {
            const o = opticsOf(q.scene);
            return o ? <DragBench optic={o.optic} f={o.f} u0={o.u} /> : null;
          })()}
        </>
      ) : (
        <>
          {q.answer_type === 'multiple' ? <Lead muted>{P.chooseAll}</Lead> : null}
          {q.answer_type === 'match' ? <Lead muted>{t.advanced.chooseMatch}</Lead> : null}
          {isNumber ? (
            <Field label={P.numberLabel} value={number} onChangeText={setNumber} keyboardType="numbers-and-punctuation" />
          ) : (
            <View style={styles.options} accessibilityRole={q.answer_type === 'multiple' ? undefined : 'radiogroup'}>
              {q.options.map((o) => {
                const on = choice.includes(o.label);
                return (
                  <Pressable
                    key={o.label}
                    accessibilityRole={q.answer_type === 'multiple' ? 'checkbox' : 'radio'}
                    accessibilityState={q.answer_type === 'multiple' ? { checked: on } : { selected: on }}
                    onPress={() => toggle(o.label)}
                    style={[styles.option, on && styles.optionOn]}
                  >
                    <Text style={[styles.letter, on && styles.letterOn]}>{o.label}</Text>
                    <View style={styles.flexOpt}>
                      <Text style={[styles.optionText, on && styles.optionTextOn]}>{o.text}</Text>
                      {lang === 'kn' && q.kn?.options[o.label] ? (
                        <Text style={[styles.knOption, on && styles.optionTextOn]}>{q.kn.options[o.label]}</Text>
                      ) : null}
                    </View>
                  </Pressable>
                );
              })}
            </View>
          )}
          {q.answer_type === 'multiple' && choice.length > 0 ? (
            <View style={styles.tickRow}>
              <Text style={styles.tickLabel}>{P.unsureAsk}</Text>
              <View style={styles.tickChips}>
                {[...choice].sort().map((l) => {
                  const off = unsure.includes(l);
                  return (
                    <Pressable
                      key={l}
                      accessibilityRole="checkbox"
                      accessibilityState={{ checked: off }}
                      onPress={() => setUnsure((cur) => (off ? cur.filter((x) => x !== l) : [...cur, l]))}
                      style={[styles.tickChip, off && styles.tickChipOn]}
                    >
                      <Text style={[styles.tickChipText, off && styles.tickChipTextOn]}>{off ? P.unsureTag(l) : P.sureTag(l)}</Text>
                    </Pressable>
                  );
                })}
              </View>
            </View>
          ) : null}

          {hints.map((h, i) => (
            <View key={i} style={styles.hint}>
              <Text style={styles.hintTitle}>{P.hintTitle(i + 1)}</Text>
              <Text style={styles.hintText}>{h}</Text>
            </View>
          ))}
          {q.hints > 0 ? (
            <Pressable
              accessibilityRole="button"
              disabled={busy || hints.length >= q.hints}
              onPress={hint}
              style={[styles.hintBtn, hints.length >= q.hints && styles.off]}
            >
              <Text style={styles.hintBtnText}>{P.hint(hints.length, q.hints)}</Text>
            </Pressable>
          ) : null}

          <View style={styles.sure}>
            <View style={styles.sureHead}>
              <Text style={styles.sureTitle}>{P.sure}</Text>
              <Text style={styles.sureOptional}>{P.sureOptional}</Text>
            </View>
            <View style={styles.sureRow} accessibilityRole="radiogroup">
              {(['sure', 'think', 'guess'] as Confidence[]).map((c) => (
                <Pressable
                  key={c}
                  accessibilityRole="radio"
                  accessibilityState={{ selected: confidence === c }}
                  onPress={() => setConfidence((cur) => (cur === c ? null : c))}
                  style={[styles.sureChip, confidence === c && styles.sureChipOn]}
                >
                  <Text style={[styles.sureChipText, confidence === c && styles.sureChipTextOn]}>{P.confidence[c]}</Text>
                </Pressable>
              ))}
            </View>
          </View>
        </>
      )}

      {result?.notebook && 'added' in result.notebook ? (
        <Card>
          {result.notebook.ask_cause ? (
            <>
              <Text style={styles.sectionTitle}>{P.whyWrong}</Text>
              <Lead muted>{P.whyWrongLead}</Lead>
              <View style={styles.causes}>
                {P.causes.map(([key, label]) => (
                  <Pressable
                    key={key}
                    accessibilityRole="radio"
                    accessibilityState={{ selected: cause === key }}
                    onPress={() => tag(key)}
                    style={[styles.cause, cause === key && styles.causeOn]}
                  >
                    <Text style={[styles.causeText, cause === key && styles.causeTextOn]}>{label}</Text>
                  </Pressable>
                ))}
              </View>
              {cause ? (
                <Text style={styles.saved}>{offline ? P.offlineNotebook : P.causeSaved(P.date(result.notebook.returns_on))}</Text>
              ) : null}
            </>
          ) : (
            <Text style={styles.saved}>{offline ? P.offlineNotebook : P.returnsOn(P.date(result.notebook.returns_on))}</Text>
          )}
        </Card>
      ) : null}
      {result && !offline ? <ReportButton key={q.id} kind="question" id={q.id} /> : null}
      <AiNote />
      {result && !offline ? <ShareToGroup key={`s${q.id}`} questionId={q.id} /> : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

function Band({
  title,
  onClose,
  busy,
  right,
  count,
  progress,
}: {
  title: string;
  onClose: () => void;
  busy?: boolean;
  right?: ReactNode;
  count?: string;
  progress?: number;
}) {
  return (
    <View style={styles.band}>
      <View style={styles.topRow}>
        <Pressable accessibilityRole="button" accessibilityLabel={P.stop} disabled={busy} onPress={onClose} style={styles.close}>
          <Svg width={18} height={18} viewBox="0 0 24 24" fill="none" stroke="#fff" strokeWidth={2.4} strokeLinecap="round">
            <Path d="M6 6l12 12M18 6L6 18" />
          </Svg>
        </Pressable>
        <Text style={styles.chapter} numberOfLines={1}>
          {title}
        </Text>
      </View>
      {count ? (
        <View style={styles.bandRow}>
          <View style={styles.flex}>
            <Text style={styles.count}>{count}</Text>
            <View style={styles.track}>
              <View style={[styles.fill, { width: `${Math.round((progress ?? 0) * 100)}%` }]} />
            </View>
          </View>
          {right}
        </View>
      ) : null}
    </View>
  );
}

function Tag({ text, tone }: { text: string; tone?: 'demo' | 'notebook' }) {
  return <Text style={[styles.tag, tone === 'demo' && styles.tagDemo, tone === 'notebook' && styles.tagNotebook]}>{text}</Text>;
}

function Verdict({ result }: { result: PracticeResult }) {
  const tone = result.correct ? styles.verdictRight : result.skipped ? styles.verdictSkip : styles.verdictWrong;
  return (
    <View style={[styles.verdict, tone]} accessibilityLiveRegion="polite">
      <Text style={[styles.verdictTitle, result.correct && styles.verdictTitleRight]}>
        {result.correct ? P.right : result.skipped ? P.skipped : P.wrong}
      </Text>
      <Text style={styles.verdictCheer}>{result.cheer}</Text>
    </View>
  );
}

function Feedback({
  result,
  isNumber,
  given,
  api,
  online,
  unsure = [],
}: {
  result: PracticeResult;
  isNumber: boolean;
  given: string;
  api: ApiClient;
  online: boolean;
  unsure?: string[];
}) {
  // Sprint 21C: what leaving out the unsure ticks would have scored (IIT's rule).
  const better =
    result.marking_coach && Array.isArray(result.answer)
      ? sureOnly(
          result.answer,
          result.options.filter((o) => o.chosen).map((o) => o.label),
          unsure,
        )
      : null;
  const key = result.answer;
  // Sprint 18C: after a wrong answer the solution opens step by step, then "explain it back".
  const guided = !result.correct && !result.skipped && result.solution.length > 1;
  return (
    <View style={styles.feedback}>
      {result.marking_coach && !result.skipped ? <MarkingCoachCard coach={result.marking_coach} /> : null}
      {better ? <Text style={styles.sureTip}>{P.sureBetter(better.left.join(', '), better.marks)}</Text> : null}
      {isNumber && !Array.isArray(key) ? (
        <Card>
          <Text style={styles.answerLine}>{P.answerWas(String(key.value))}</Text>
          {!result.skipped && given ? <Text style={styles.yours}>{P.yours(given)}</Text> : null}
        </Card>
      ) : (
        <View style={styles.options}>
          {result.options.map((o) => (
            <View
              key={o.label}
              style={[styles.option, styles.optionCol, o.correct ? styles.optionRight : o.chosen ? styles.optionWrong : null]}
            >
              <View style={styles.optionHead}>
                <Text style={[styles.letter, o.correct && styles.letterRight, o.chosen && !o.correct && styles.letterWrong]}>
                  {o.label}
                </Text>
                <Text style={styles.optionText}>{o.text}</Text>
                {o.correct ? (
                  <Text style={styles.tick} accessibilityLabel={P.correctMark}>
                    ✓
                  </Text>
                ) : o.chosen ? (
                  <Text style={styles.cross} accessibilityLabel={P.wrongMark}>
                    ✗
                  </Text>
                ) : null}
              </View>
              {o.chosen && !o.correct ? <Text style={styles.yourChoice}>{P.yourChoice}</Text> : null}
              {o.why_not ? (
                <Text style={styles.whyNot}>
                  <Text style={styles.whyNotLabel}>{P.whyNot(o.label)} </Text>
                  {o.why_not}
                </Text>
              ) : null}
            </View>
          ))}
        </View>
      )}
      {result.ncert ? (
        <Card>
          <Text style={styles.sectionTitle}>{P.ncert}</Text>
          <Text style={styles.solutionText}>{result.ncert.label}</Text>
        </Card>
      ) : null}
      {guided ? (
        <GuidedSolve steps={result.solution} concept={result.concept} api={api} attemptId={result.attempt_id ?? null} online={online} />
      ) : null}
      {!guided && result.solution.length > 0 ? (
        <Card>
          <Text style={styles.sectionTitle}>{P.solution}</Text>
          {result.solution.map((s, i) => (
            <View key={i} style={styles.solutionRow}>
              <Text style={styles.solutionNum}>{i + 1}</Text>
              <Text style={styles.solutionText}>{s}</Text>
            </View>
          ))}
          {result.concept ? (
            <Text style={styles.concept}>
              <Text style={styles.conceptLabel}>{P.concept}: </Text>
              {result.concept}
            </Text>
          ) : null}
          {result.credit ? <Text style={styles.concept}>{P.credit(result.credit)}</Text> : null}
        </Card>
      ) : null}
    </View>
  );
}

function Summary({ summary }: { summary: PracticeSummary }) {
  const tiles = [
    { label: P.climbedLabel, value: P.climbed(summary.level_start, summary.level_best) },
    { label: P.typesLabel, value: String(summary.types_met) },
    { label: P.toFixLabel, value: String(summary.to_fix) },
    { label: P.fixedLabel, value: String(summary.fixed) },
  ];
  return (
    <Page
      band={
        <View style={styles.summaryBand}>
          <LogoRing size={72} glow progress={summary.level_best / 5} />
          <Text accessibilityRole="header" style={styles.summaryTitle}>
            {P.summaryTitle}
          </Text>
          <Text style={styles.summaryLead}>{summary.message}</Text>
        </View>
      }
      footer={<Button title={P.back} onPress={goBack} />}
    >
      <View style={styles.tiles}>
        {tiles.map((x) => (
          <View key={x.label} style={styles.tile}>
            <Text style={styles.tileValue}>{x.value}</Text>
            <Text style={styles.tileLabel}>{x.label}</Text>
          </View>
        ))}
      </View>
      <Lead muted>{P.right_n(summary.right, summary.answered)}</Lead>
      {summary.cheer ? <Lead>{summary.cheer}</Lead> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  knBox: { gap: 4, padding: 12, borderRadius: radius.md, backgroundColor: '#EEF6F5' },
  knLabel: { color: colors.primary, fontFamily: fonts.strong, fontSize: 12 },
  knStem: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 16, lineHeight: 27 },
  flexOpt: { flex: 1, gap: 2 },
  knOption: { color: '#3F5560', fontFamily: fonts.body, fontSize: 14, lineHeight: 23 },
  tickRow: { gap: 6 },
  tickLabel: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  tickChips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  tickChip: {
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.primary,
    paddingVertical: 6,
    paddingHorizontal: 12,
    backgroundColor: '#E6F4F4',
  },
  tickChipOn: { borderColor: colors.gold, backgroundColor: '#FFF6DD' },
  tickChipText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 13 },
  tickChipTextOn: { color: '#8A5A00' },
  sureTip: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14, lineHeight: 20 },
  flex: { flex: 1, gap: 8 },
  band: { gap: 16, width: '100%' },
  topRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  close: {
    width: 44,
    height: 44,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: '#23495A',
    alignItems: 'center',
    justifyContent: 'center',
  },
  chapter: { flex: 1, color: '#8FB3B6', fontFamily: fonts.strong, fontSize: 14 },
  bandRow: { flexDirection: 'row', alignItems: 'flex-end', gap: 18 },
  count: { color: '#fff', fontFamily: fonts.heading, fontSize: 18 },
  track: { height: 6, borderRadius: 9, backgroundColor: '#16323D', overflow: 'hidden' },
  fill: { height: 6, borderRadius: 9, backgroundColor: colors.gold },
  tags: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  offline: {
    padding: 12,
    borderRadius: 14,
    backgroundColor: '#E6F0F1',
    color: colors.primary,
    fontFamily: fonts.bodyBold,
    fontSize: 13,
    lineHeight: 19,
    overflow: 'hidden',
  },
  tag: {
    paddingHorizontal: 10,
    paddingVertical: 5,
    borderRadius: 10,
    backgroundColor: '#E6F0F1',
    color: colors.primary,
    fontFamily: fonts.strong,
    fontSize: 12,
    overflow: 'hidden',
  },
  tagDemo: { backgroundColor: '#EDEBFF', color: colors.indigo },
  tagNotebook: { backgroundColor: '#FFF3D6', color: '#6B4A00' },
  stem: { color: colors.text, fontFamily: fonts.heading, fontSize: 20, lineHeight: 28, letterSpacing: -0.3 },
  options: { gap: 10 },
  option: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 14,
    minHeight: 60,
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderRadius: 20,
    borderWidth: 1,
    borderColor: '#DDE7E8',
    backgroundColor: colors.surface,
  },
  optionCol: { flexDirection: 'column', alignItems: 'stretch', gap: 8 },
  optionHead: { flexDirection: 'row', alignItems: 'center', gap: 14 },
  optionOn: { backgroundColor: colors.primary, borderColor: colors.primary, elevation: 4 },
  optionRight: { borderColor: colors.success, borderWidth: 2, backgroundColor: '#F1FBF4' },
  optionWrong: { borderColor: '#E9A2B4', borderWidth: 2, backgroundColor: '#FFF6F8' },
  letter: {
    width: 34,
    height: 34,
    borderRadius: 12,
    backgroundColor: '#EEF4F4',
    color: colors.primary,
    fontFamily: fonts.display,
    fontSize: 15,
    textAlign: 'center',
    lineHeight: 34,
    overflow: 'hidden',
  },
  letterOn: { backgroundColor: colors.gold, color: colors.primaryDeep },
  letterRight: { backgroundColor: colors.success, color: '#fff' },
  letterWrong: { backgroundColor: colors.danger, color: '#fff' },
  optionText: { flex: 1, color: colors.text, fontFamily: fonts.bodyBold, fontSize: 16, lineHeight: 22 },
  optionTextOn: { color: '#fff', fontFamily: fonts.strong },
  tick: { color: colors.success, fontFamily: fonts.display, fontSize: 18 },
  // Sprint 24F: right and wrong are shown by mark as well as colour (colour-blind safe).
  cross: { color: colors.danger, fontFamily: fonts.display, fontSize: 18 },
  yourChoice: { color: colors.danger, fontFamily: fonts.strong, fontSize: 12, marginLeft: 48 },
  whyNot: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 20, marginLeft: 48 },
  whyNotLabel: { color: colors.text, fontFamily: fonts.strong },
  hint: { gap: 4, padding: 14, borderRadius: 16, backgroundColor: '#FFF9EA', borderLeftWidth: 4, borderLeftColor: colors.gold },
  hintTitle: { color: '#6B4A00', fontFamily: fonts.strong, fontSize: 13 },
  hintText: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  hintBtn: {
    alignSelf: 'flex-start',
    paddingHorizontal: 14,
    paddingVertical: 10,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.gold,
  },
  hintBtnText: { color: '#6B4A00', fontFamily: fonts.strong, fontSize: 14 },
  sure: { gap: 10, padding: 14, borderRadius: 18, backgroundColor: colors.surface },
  sureHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline' },
  sureTitle: { color: colors.text, fontFamily: fonts.heading, fontSize: 15 },
  sureOptional: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 12 },
  sureRow: { flexDirection: 'row', gap: 8 },
  sureChip: {
    flex: 1,
    minHeight: 44,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: '#C7D8DA',
    alignItems: 'center',
    justifyContent: 'center',
  },
  sureChipOn: { backgroundColor: colors.primaryDeep, borderColor: colors.primaryDeep },
  sureChipText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
  sureChipTextOn: { color: colors.gold },
  verdict: { gap: 4, padding: 16, borderRadius: 18 },
  verdictRight: { backgroundColor: '#E7F7EC' },
  verdictWrong: { backgroundColor: '#FFF3D6' },
  verdictSkip: { backgroundColor: '#E6F0F1' },
  verdictTitle: { color: colors.text, fontFamily: fonts.display, fontSize: 20 },
  verdictTitleRight: { color: '#0F7A3A' },
  verdictCheer: { color: colors.text, fontFamily: fonts.bodyBold, fontSize: 15, lineHeight: 22 },
  feedback: { gap: 12 },
  answerLine: { color: colors.success, fontFamily: fonts.heading, fontSize: 18 },
  yours: { color: colors.textMuted, fontFamily: fonts.bodyBold, fontSize: 15 },
  sectionTitle: { color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  solutionRow: { flexDirection: 'row', gap: 10, alignItems: 'flex-start' },
  solutionNum: {
    width: 24,
    height: 24,
    borderRadius: 8,
    backgroundColor: '#E6F0F1',
    color: colors.primary,
    fontFamily: fonts.strong,
    fontSize: 13,
    textAlign: 'center',
    lineHeight: 24,
    overflow: 'hidden',
  },
  solutionText: { flex: 1, color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  concept: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14 },
  figure: { width: '100%', height: 220, borderRadius: 14, backgroundColor: '#fff' },
  conceptLabel: { color: colors.primary, fontFamily: fonts.strong },
  causes: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  cause: { paddingHorizontal: 12, minHeight: 40, justifyContent: 'center', borderRadius: 12, borderWidth: 1, borderColor: '#C7D8DA' },
  causeOn: { backgroundColor: colors.primary, borderColor: colors.primary },
  causeText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 13 },
  causeTextOn: { color: '#fff' },
  saved: { color: colors.primary, fontFamily: fonts.bodyBold, fontSize: 14 },
  footerRow: { flexDirection: 'row', gap: 10, alignItems: 'center', width: '100%' },
  skip: {
    flex: 1,
    height: 56,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: '#C7D8DA',
    alignItems: 'center',
    justifyContent: 'center',
  },
  skipText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
  checkBtn: {
    flex: 1.3,
    height: 56,
    borderRadius: radius.pill,
    backgroundColor: colors.primaryDeep,
    alignItems: 'center',
    justifyContent: 'center',
  },
  checkText: { color: '#fff', fontFamily: fonts.display, fontSize: 16 },
  off: { opacity: 0.4 },
  summaryBand: { alignItems: 'center', gap: spacing.md, paddingTop: spacing.md },
  summaryTitle: { color: '#fff', fontFamily: fonts.display, fontSize: 28, letterSpacing: -0.8 },
  summaryLead: { color: '#A9C3C5', fontFamily: fonts.body, fontSize: 15, lineHeight: 23, textAlign: 'center' },
  tiles: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  tile: { flexBasis: '47%', flexGrow: 1, gap: 4, padding: 16, borderRadius: 20, backgroundColor: colors.surface },
  tileValue: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  tileLabel: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13 },
});
