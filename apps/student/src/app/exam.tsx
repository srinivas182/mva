import { ApiError, colors, radius, type TestKind, type TestPaper, type TestQuestion, type TestResponseState } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { BoxBreathing } from '@/components/BoxBreathing';
import { type ComponentRef, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { AppState, Modal, Pressable, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { NumericKeypad } from '@/components/NumericKeypad';
import { MatchListsView, PassageCard } from '@/components/practice/AdvancedParts';
import { ReportButton } from '@/components/ReportButton';
import { Button, Card, ErrorText, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { clock, counts, merge, type PaletteState, stateOf, tourPaper } from '@/lib/examState';
import { clearTestState, loadTestState, saveTestState } from '@/lib/offline';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const X = t.exam;

type Local = { responses: Record<number, TestResponseState>; current: number; submit?: boolean };

/** The current time in ms (read in handlers and timers only). */
const tick = () => Date.now();

function goBack() {
  if (router.canGoBack()) router.back();
  else router.replace('/practise');
}

/**
 * The exam screen (Sprint 6): the NTA computer-based test on the phone and the web. Question
 * palette with five states, sections, Save & Next, Mark for Review & Next, Clear, the timer, and
 * the exam's marking. Answers are kept on the phone and sent as the student goes; when the time
 * is up the paper is submitted (or sent as soon as there is a signal).
 */
export default function Exam() {
  const { api, student, lang } = useSession();
  // Sprint 24C: the paper language, as on NTA's CBT ("View in"); English is final.
  const [paperLang, setPaperLang] = useState<'en' | 'kn'>(lang === 'kn' ? 'kn' : 'en');
  const params = useLocalSearchParams<{
    id?: string;
    kind?: string;
    unit?: string;
    topic?: string;
    exam?: string;
    task?: string;
    classTest?: string;
    tour?: string;
    examDay?: string;
    rehearsal?: string;
    paper?: string;
  }>();
  const tour = params.tour === '1';
  // Sprint 14A: like the NTA hall, a full or mini mock begins with the instructions (before the clock starts).
  const needsBrief =
    !params.id &&
    !params.classTest &&
    (tour || !!params.examDay || !!params.rehearsal || params.kind === 'mock' || params.kind === 'mini_mock');
  const [briefed, setBriefed] = useState(!needsBrief);
  const [agree, setAgree] = useState(false);
  const [calm, setCalm] = useState(false);
  const { width } = useWindowDimensions();
  const wide = width >= 960;
  const [paper, setPaper] = useState<TestPaper | null>(null);
  const [responses, setResponses] = useState<Record<number, TestResponseState>>({});
  const [current, setCurrent] = useState(0);
  const [draft, setDraft] = useState<string | string[]>('');
  const [now, setNow] = useState(tick);
  const [palette, setPalette] = useState(false);
  const [confirm, setConfirm] = useState(false);
  const [offline, setOffline] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [blocked, setBlocked] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const shownAt = useRef(0);

  // Sprint 22E: light proctoring in a talent search. Leaving the test screen is counted (no camera).
  const talentId = paper?.kind === 'talent' && paper.status === 'in_progress' ? paper.id : null;
  useEffect(() => {
    if (!talentId) return;
    const sub = AppState.addEventListener('change', (state) => {
      if (state === 'background' || state === 'inactive') api.talentAway(talentId).catch(() => undefined);
    });
    return () => sub.remove();
  }, [api, talentId]);

  const questions = useMemo<(TestQuestion & { section: number })[]>(
    () => paper?.sections.flatMap((s, si) => s.questions.map((q) => ({ ...q, section: si }))) ?? [],
    [paper],
  );

  // Open (or resume) the paper, then merge the answers kept on this phone.
  useEffect(() => {
    if (!briefed) return;
    const load = tour
      ? Promise.resolve(tourPaper(tick()))
      : params.examDay
        ? api.startExamDay(Number(params.examDay), 'screen').then((r) => {
            if (r.mode !== 'screen') throw new Error('paper');
            return r.test;
          })
        : params.rehearsal
          ? api.startRehearsal(Number(params.rehearsal), 'screen').then((r) => {
              if (r.mode !== 'screen') throw new Error('paper');
              return r.test;
            })
          : params.id
            ? api.test(Number(params.id)).then((r) => r.test)
            : params.classTest
              ? api.startClassTest(Number(params.classTest)).then((r) => r.test)
              : api
                  .startTest({
                    kind: (params.kind as TestKind) ?? 'mini_mock',
                    unit_id: params.unit ? Number(params.unit) : undefined,
                    topic_id: params.topic ? Number(params.topic) : undefined,
                    exam_id: params.exam ? Number(params.exam) : undefined,
                    plan_task_id: params.task ? Number(params.task) : undefined,
                    paper: params.paper ? Number(params.paper) : undefined,
                  })
                  .then((r) => r.test);
    load.then(
      (p) => {
        if (p.status === 'submitted') return router.replace({ pathname: '/result/[id]', params: { id: String(p.id) } });
        const local = loadTestState<Local>(p.id);
        const merged = merge(p.responses, local?.responses ?? null);
        setPaper(p);
        setResponses(merged);
        const at = Math.min(local?.current ?? 0, p.sections.reduce((n, s) => n + s.questions.length, 0) - 1);
        setCurrent(at);
        const first = p.sections.flatMap((s) => s.questions)[at];
        const saved = first ? merged[first.id]?.answer : null;
        setDraft(Array.isArray(saved) ? saved : saved === null || saved === undefined ? '' : String(saved));
        shownAt.current = tick();
      },
      (e) => {
        if (e instanceof ApiError && (e.code === 'not_enough_questions' || e.code === 'weekly_not_ready')) setBlocked(e.message);
        else setError(e instanceof ApiError ? e.message : t.common.offline);
      },
    );
  }, [
    api,
    briefed,
    tour,
    params.id,
    params.kind,
    params.unit,
    params.topic,
    params.exam,
    params.task,
    params.classTest,
    params.examDay,
    params.rehearsal,
    params.paper,
  ]);

  useEffect(() => {
    const timer = setInterval(() => setNow(tick()), 1000);
    return () => clearInterval(timer);
  }, []);

  const secondsLeft = paper ? Math.round((Date.parse(paper.deadline_at) - now) / 1000) : 0;

  const persist = useCallback(
    (next: Record<number, TestResponseState>, at: number, submit = false) => {
      if (!paper) return;
      if (tour) return; // the practice round is not saved
      saveTestState(paper.id, { responses: next, current: at, submit } satisfies Local);
      api.saveTest(paper.id, Object.values(next)).then(
        () => setOffline(false),
        (e) => setOffline(!(e instanceof ApiError)),
      );
    },
    [api, paper, tour],
  );

  /** Moves to a question: time on the last one is counted, the new one is marked visited. */
  function open(index: number, commit?: Partial<TestResponseState>) {
    if (!paper) return;
    const from = questions[current];
    const to = questions[index];
    const spent = Math.round((tick() - shownAt.current) / 1000);
    const base = (id: number): TestResponseState =>
      responses[id] ?? { question_id: id, answer: null, marked: false, visited: false, seconds: 0 };
    const next = { ...responses };
    if (from) next[from.id] = { ...base(from.id), ...commit, visited: true, seconds: base(from.id).seconds + spent };
    if (to) next[to.id] = { ...(next[to.id] ?? base(to.id)), visited: true };
    setResponses(next);
    setCurrent(index);
    const saved = to ? next[to.id]?.answer : null;
    setDraft(Array.isArray(saved) ? saved : saved === null || saved === undefined ? '' : String(saved));
    shownAt.current = tick();
    persist(next, index);
  }

  const q = questions[current];
  // Sprint 21F (walkthrough): the current section's tab scrolls into view (JEE Advanced has 12 sections).
  const tabs = useRef<ComponentRef<typeof ScrollView>>(null);
  const tabX = useRef<number[]>([]);
  const section = q?.section ?? 0;
  useEffect(() => {
    tabs.current?.scrollTo({ x: Math.max(0, (tabX.current[section] ?? 0) - 16), animated: true });
  }, [section]);
  const draftAnswer = (): TestResponseState['answer'] => {
    if (!q) return null;
    if (q.answer_type === 'multiple') return Array.isArray(draft) && draft.length ? draft : null;
    if (q.answer_type === 'single' || q.answer_type === 'match') return typeof draft === 'string' && draft ? draft : null;
    const n = Number(draft);
    return typeof draft === 'string' && draft.trim() !== '' && !Number.isNaN(n) ? n : null;
  };
  const nextIndex = Math.min(current + 1, questions.length - 1);

  async function submit() {
    if (!paper || submitting) return;
    setSubmitting(true);
    setConfirm(false);
    if (tour) {
      router.replace({ pathname: '/tests', params: { tour: 'done' } });
      return;
    }
    const spent = Math.round((tick() - shownAt.current) / 1000);
    const final = { ...responses };
    if (q && final[q.id]) final[q.id] = { ...final[q.id], seconds: final[q.id].seconds + spent };
    saveTestState(paper.id, { responses: final, current, submit: true } satisfies Local);
    try {
      await api.submitTest(paper.id, Object.values(final));
      clearTestState(paper.id);
      router.replace({ pathname: '/result/[id]', params: { id: String(paper.id) } });
    } catch (e) {
      if (e instanceof ApiError) setError(e.message);
      else setOffline(true);
      setSubmitting(false);
    }
  }

  // Time up: submit (and keep retrying while offline).
  const timeUp = paper !== null && secondsLeft <= 0;
  useEffect(() => {
    if (!timeUp || submitting) return;
    const retry = setTimeout(() => submit(), offline ? 15000 : 0);
    return () => clearTimeout(retry);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [timeUp, offline, submitting]);

  if (!briefed)
    return (
      <Page
        footer={
          <Button
            title={tour ? X.brief.startTour : X.brief.ready}
            disabled={!agree}
            onPress={() => {
              setBriefed(true);
            }}
          />
        }
      >
        <Card>
          <Text accessibilityRole="header" style={styles.paletteTitle}>
            {X.brief.title}
          </Text>
          <Lead>{tour ? X.brief.tourLead : X.brief.lead}</Lead>
          {!tour ? (
            calm ? (
              <BoxBreathing onDone={() => undefined} />
            ) : (
              <Button title={t.calm.entry} kind="secondary" onPress={() => setCalm(true)} />
            )
          ) : null}
          {[...X.brief.points, ...(params.paper ? [X.brief.advanced] : [])].map((line) => (
            <Text key={line} style={styles.briefLine}>
              • {line}
            </Text>
          ))}
          <View style={styles.legend}>
            {(['not_visited', 'not_answered', 'answered', 'marked', 'answered_marked'] as PaletteState[]).map((st, i) => (
              <View key={st} style={styles.legendRow}>
                <Cell state={st} label={String(i + 1)} />
                <Text style={styles.legendText}>{X.states[st]}</Text>
              </View>
            ))}
          </View>
          <Pressable
            accessibilityRole="checkbox"
            accessibilityState={{ checked: agree }}
            onPress={() => setAgree((a) => !a)}
            style={styles.agree}
          >
            <View style={[styles.box, agree && styles.boxOn]}>{agree ? <Text style={styles.tick}>✓</Text> : null}</View>
            <Text style={styles.legendText}>{X.brief.agree}</Text>
          </Pressable>
        </Card>
      </Page>
    );

  if (blocked)
    return (
      <Page footer={<Button title={t.result.back} onPress={goBack} />}>
        <Card>
          <Lead>{blocked}</Lead>
        </Card>
      </Page>
    );
  if (!paper || !q)
    return error ? (
      <Page footer={<Button title={t.result.back} onPress={goBack} />}>
        <ErrorText>{error}</ErrorText>
      </Page>
    ) : (
      <Loading />
    );

  const ids = questions.map((x) => x.id);
  const tally = counts(responses, ids);
  const isNumber = q.answer_type === 'numerical' || q.answer_type === 'integer';
  const toggle = (label: string) =>
    setDraft((cur) =>
      q.answer_type === 'multiple'
        ? Array.isArray(cur)
          ? cur.includes(label)
            ? cur.filter((x) => x !== label)
            : [...cur, label]
          : [label]
        : label,
    );
  const chosen = (label: string) => (Array.isArray(draft) ? draft.includes(label) : draft === label);

  const paletteBody = (after?: () => void) => (
    <>
      <View style={styles.legend}>
        {(Object.keys(tally) as PaletteState[]).map((s) => (
          <View key={s} style={styles.legendRow}>
            <Cell state={s} label={String(tally[s])} />
            <Text style={styles.legendText}>{X.states[s]}</Text>
          </View>
        ))}
      </View>
      {paper.sections.map((s, si) => (
        <View key={s.label} style={styles.paletteSection}>
          <Text style={styles.paletteLabel}>{s.label}</Text>
          <View style={styles.cells}>
            {questions
              .map((x, i) => ({ x, i }))
              .filter(({ x }) => x.section === si)
              .map(({ x, i }) => (
                <Pressable
                  key={x.id}
                  accessibilityRole="button"
                  accessibilityLabel={`${X.question(x.position)}: ${X.states[stateOf(responses[x.id])]}`}
                  onPress={() => {
                    after?.();
                    open(i);
                  }}
                >
                  <Cell state={stateOf(responses[x.id])} label={String(x.position)} current={i === current} />
                </Pressable>
              ))}
          </View>
        </View>
      ))}
    </>
  );

  return (
    <SafeAreaView style={styles.safe} edges={['top', 'bottom']}>
      <View style={styles.top}>
        <View style={styles.topRow}>
          <View style={styles.flex}>
            <Text style={styles.title} numberOfLines={1}>
              {paper.title}
            </Text>
            <Text style={styles.subtitle}>
              {X.question(q.position)} · {X.candidate(student?.name ?? '', student ? `MVA${String(student.id).padStart(6, '0')}` : '')} ·{' '}
              {X.paperLanguage}
            </Text>
          </View>
          <Text
            style={[styles.timer, secondsLeft < 300 && styles.timerLow]}
            accessibilityRole="timer"
            accessibilityLabel={t.tests.left(clock(secondsLeft))}
          >
            {clock(secondsLeft)}
          </Text>
          {wide ? null : (
            <Pressable accessibilityRole="button" accessibilityLabel={X.palette} onPress={() => setPalette(true)} style={styles.gridBtn}>
              <GridIcon />
            </Pressable>
          )}
        </View>
        <ScrollView ref={tabs} horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.sections}>
          {paper.sections.map((s, si) => {
            const on = q.section === si;
            const firstOfSection = questions.findIndex((x) => x.section === si);
            return (
              <Pressable
                key={s.label}
                onLayout={(e) => {
                  tabX.current[si] = e.nativeEvent.layout.x;
                }}
                accessibilityRole="tab"
                accessibilityState={{ selected: on }}
                onPress={() => open(firstOfSection)}
                style={[styles.sectionChip, on && styles.sectionOn]}
              >
                <Text style={[styles.sectionText, on && styles.sectionTextOn]}>{s.label}</Text>
              </Pressable>
            );
          })}
        </ScrollView>
      </View>

      <View style={styles.main}>
        <ScrollView style={styles.flex} contentContainerStyle={styles.body} keyboardShouldPersistTaps="handled">
          <View style={styles.column}>
            {tour ? <Text style={styles.offline}>{X.brief.tourBanner}</Text> : null}
            {talentId ? <Text style={styles.offline}>{X.talentBanner}</Text> : null}
            {offline ? <Text style={styles.offline}>{X.offlineSaved}</Text> : null}
            {timeUp ? <Text style={styles.offline}>{X.timeUp}</Text> : null}
            <View style={styles.metaRow}>
              <Text style={styles.type}>
                {isNumber ? X.numerical : q.answer_type === 'multiple' ? X.multiple : q.answer_type === 'match' ? X.match : X.single}
              </Text>
              <Text style={styles.marking}>
                {/* Sprint 21A: each section's own rule (JEE Advanced +3/−1, +4 with partial, +4/0). */}
                {(() => {
                  const rule = paper.sections[q.section]?.marking ?? paper.marking;
                  return rule.partial ? X.markingPartial(rule.right, rule.wrong) : X.marking(rule.right, rule.wrong);
                })()}
              </Text>
            </View>
            {q.demo ? <Text style={styles.demo}>{t.practice.demo}</Text> : null}
            {/* Sprint 21B: IIT prints each section's instructions above its first question. */}
            {paper.sections[q.section]?.instructions && questions.findIndex((x) => x.section === q.section) === current ? (
              <View style={styles.sectionNote}>
                <Text style={styles.sectionNoteTitle}>{paper.sections[q.section].label}</Text>
                <Text style={styles.sectionNoteText}>{paper.sections[q.section].instructions}</Text>
              </View>
            ) : null}
            {paper.sections.some((s) => s.questions.some((x) => x.kn)) ? (
              <View style={styles.viewIn} accessibilityRole="radiogroup" accessibilityLabel={t.exam.viewIn}>
                <Text style={styles.viewInLabel}>{t.exam.viewIn}</Text>
                {(['en', 'kn'] as const).map((l) => (
                  <Pressable
                    key={l}
                    accessibilityRole="radio"
                    accessibilityState={{ checked: paperLang === l }}
                    onPress={() => setPaperLang(l)}
                    style={[styles.viewInBtn, paperLang === l && styles.viewInOn]}
                  >
                    <Text style={[styles.viewInText, paperLang === l && styles.viewInTextOn]}>{t.language.names[l]}</Text>
                  </Pressable>
                ))}
              </View>
            ) : null}
            {paperLang === 'kn' ? <Text style={styles.viewInNote}>{q.kn ? t.exam.englishFinal : t.exam.englishOnly}</Text> : null}
            {q.passage ? (
              <PassageCard
                key={`${q.passage.id}-${paperLang}`}
                body={paperLang === 'kn' && q.kn?.passage ? q.kn.passage : q.passage.body}
              />
            ) : null}
            <Text accessibilityRole="header" style={styles.stem}>
              {paperLang === 'kn' && q.kn ? q.kn.stem : q.stem}
            </Text>
            {q.lists ? <MatchListsView lists={q.lists} /> : null}
            {isNumber ? (
              <NumericKeypad value={typeof draft === 'string' ? draft : ''} onChange={setDraft} />
            ) : (
              <View style={styles.options} accessibilityRole={q.answer_type === 'multiple' ? undefined : 'radiogroup'}>
                {q.options.map((o) => {
                  const on = chosen(o.label);
                  return (
                    <Pressable
                      key={o.label}
                      accessibilityRole={q.answer_type === 'multiple' ? 'checkbox' : 'radio'}
                      accessibilityState={q.answer_type === 'multiple' ? { checked: on } : { selected: on }}
                      onPress={() => toggle(o.label)}
                      style={[styles.option, on && styles.optionOn]}
                    >
                      <Text style={[styles.letter, on && styles.letterOn]}>{o.label}</Text>
                      <Text style={[styles.optionText, on && styles.optionTextOn]}>
                        {paperLang === 'kn' && q.kn?.options[o.label] ? q.kn.options[o.label] : o.text}
                      </Text>
                    </Pressable>
                  );
                })}
              </View>
            )}
            {tour ? null : <ReportButton key={q.id} kind="question" id={q.id} />}
            {error ? <ErrorText>{error}</ErrorText> : null}
          </View>
        </ScrollView>
        {wide ? (
          <ScrollView style={styles.side} contentContainerStyle={styles.sideBody}>
            <Text style={styles.paletteTitle}>{X.palette}</Text>
            {paletteBody()}
            <Button title={X.submit} onPress={() => setConfirm(true)} busy={submitting} />
          </ScrollView>
        ) : null}
      </View>

      {/* Sprint 20A: NTA's seven buttons, in NTA's order. Back and Next move without saving, as in the hall. */}
      <View style={styles.footer}>
        <View style={[styles.column, styles.footerGrid]}>
          <Pressable
            accessibilityRole="button"
            onPress={() => {
              open(nextIndex, { answer: draftAnswer(), marked: false });
              if (current === questions.length - 1) setPalette(true);
            }}
            style={[styles.nta, styles.ntaSave]}
          >
            <Text style={[styles.ntaText, styles.ntaTextOn]}>{X.saveNext}</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            onPress={() => open(nextIndex, { answer: draftAnswer(), marked: true })}
            style={[styles.nta, styles.ntaSaveMark]}
          >
            <Text style={[styles.ntaText, styles.ntaTextOn]}>{X.saveMark}</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            onPress={() => {
              setDraft(q.answer_type === 'multiple' ? [] : '');
              open(current, { answer: null });
            }}
            style={styles.nta}
          >
            <Text style={styles.ntaText}>{X.clear}</Text>
          </Pressable>
          <Pressable accessibilityRole="button" onPress={() => open(nextIndex, { marked: true })} style={[styles.nta, styles.ntaMark]}>
            <Text style={[styles.ntaText, styles.ntaTextOn]}>{X.markNext}</Text>
          </Pressable>
        </View>
        <View style={[styles.column, styles.footerRow, styles.navRow]}>
          <Pressable
            accessibilityRole="button"
            disabled={current === 0}
            onPress={() => open(Math.max(0, current - 1))}
            style={[styles.navBtn, current === 0 && styles.navOff]}
          >
            <Text style={styles.navText}>{X.back}</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            disabled={current === questions.length - 1}
            onPress={() => open(nextIndex)}
            style={[styles.navBtn, current === questions.length - 1 && styles.navOff]}
          >
            <Text style={styles.navText}>{X.next}</Text>
          </Pressable>
          <Pressable accessibilityRole="button" onPress={() => setConfirm(true)} style={[styles.navBtn, styles.submitBtn]}>
            <Text style={[styles.navText, styles.ntaTextOn]}>{X.submit}</Text>
          </Pressable>
        </View>
      </View>

      <Modal visible={palette} animationType="slide" onRequestClose={() => setPalette(false)}>
        <SafeAreaView style={styles.safe} edges={['top', 'bottom']}>
          <View style={styles.paletteHead}>
            <Text style={styles.paletteTitle}>{X.palette}</Text>
            <Pressable accessibilityRole="button" onPress={() => setPalette(false)} style={styles.closeBtn}>
              <Text style={styles.closeText}>{X.close}</Text>
            </Pressable>
          </View>
          <ScrollView contentContainerStyle={styles.body}>
            <View style={styles.column}>
              {paletteBody(() => setPalette(false))}
              <Button title={X.submit} onPress={() => setConfirm(true)} busy={submitting} />
              <Pressable accessibilityRole="button" onPress={goBack} style={styles.leave}>
                <Text style={styles.leaveText}>{X.leave}</Text>
              </Pressable>
            </View>
          </ScrollView>
        </SafeAreaView>
      </Modal>

      <Modal visible={confirm} transparent animationType="fade" onRequestClose={() => setConfirm(false)}>
        <View style={styles.backdrop}>
          <View style={styles.sheet}>
            <Text style={styles.paletteTitle}>{X.confirmTitle}</Text>
            <Text style={styles.sheetLead}>{X.confirmLead}</Text>
            {(Object.keys(tally) as PaletteState[]).map((s) => (
              <View key={s} style={styles.legendRow}>
                <Cell state={s} label={String(tally[s])} />
                <Text style={styles.legendText}>{X.states[s]}</Text>
              </View>
            ))}
            {secondsLeft > 0 ? <Text style={styles.sheetLead}>{X.confirmLeft(clock(secondsLeft))}</Text> : null}
            <View style={styles.footerRow}>
              <Pressable accessibilityRole="button" onPress={() => setConfirm(false)} style={styles.ghost}>
                <Text style={styles.ghostText}>{X.keepGoing}</Text>
              </Pressable>
              <Pressable accessibilityRole="button" onPress={submit} style={styles.primary}>
                <Text style={styles.primaryText}>{X.submitNow}</Text>
              </Pressable>
            </View>
          </View>
        </View>
      </Modal>
    </SafeAreaView>
  );
}

function Cell({ state, label, current }: { state: PaletteState; label: string; current?: boolean }) {
  return (
    <View style={[styles.cell, cellStyles[state], current && styles.cellCurrent]}>
      <Text style={[styles.cellText, state !== 'not_visited' && styles.cellTextOn]}>{label}</Text>
      {state === 'answered_marked' ? <View style={styles.dot} /> : null}
    </View>
  );
}

function GridIcon() {
  return (
    <View style={styles.gridIcon}>
      {Array.from({ length: 4 }, (_, i) => (
        <View key={i} style={styles.gridSquare} />
      ))}
    </View>
  );
}

const cellStyles = StyleSheet.create({
  not_visited: { backgroundColor: '#EEF3F4', borderColor: '#C7D8DA' },
  not_answered: { backgroundColor: '#E8613C', borderColor: '#E8613C' },
  answered: { backgroundColor: colors.success, borderColor: colors.success },
  marked: { backgroundColor: colors.indigo, borderColor: colors.indigo, borderRadius: 22 },
  answered_marked: { backgroundColor: colors.indigo, borderColor: colors.indigo, borderRadius: 22 },
});

const styles = StyleSheet.create({
  viewIn: { flexDirection: 'row', alignItems: 'center', gap: 8, alignSelf: 'flex-end' },
  viewInLabel: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13 },
  viewInBtn: {
    minHeight: 36,
    paddingHorizontal: 12,
    justifyContent: 'center',
    borderRadius: radius.pill,
    borderWidth: 1.5,
    borderColor: '#D5E3E3',
  },
  viewInOn: { backgroundColor: colors.primary, borderColor: colors.primary },
  viewInText: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 13 },
  viewInTextOn: { color: '#fff' },
  viewInNote: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 12, lineHeight: 18 },
  sectionNote: { backgroundColor: '#EEF1FF', borderColor: '#C9D0FA', borderWidth: 1, borderRadius: 12, padding: 12, gap: 4 },
  sectionNoteTitle: { color: colors.indigo, fontFamily: fonts.strong, fontSize: 13 },
  sectionNoteText: { color: colors.text, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  main: { flex: 1, flexDirection: 'row' },
  side: { width: 340, flexGrow: 0, borderLeftWidth: 1, borderLeftColor: colors.border, backgroundColor: '#F7FAFA' },
  sideBody: { padding: 16, gap: 14 },
  briefLine: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  agree: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 6 },
  box: {
    width: 26,
    height: 26,
    borderRadius: 6,
    borderWidth: 2,
    borderColor: colors.primary,
    alignItems: 'center',
    justifyContent: 'center',
  },
  boxOn: { backgroundColor: colors.primary },
  tick: { color: '#fff', fontFamily: fonts.bodyBold, fontSize: 16 },
  column: { width: '100%', maxWidth: 720, alignSelf: 'center', gap: 14 },
  top: { backgroundColor: colors.primaryDeep, paddingHorizontal: 16, paddingTop: 10, paddingBottom: 10, gap: 10 },
  topRow: { flexDirection: 'row', alignItems: 'center', gap: 12, width: '100%', maxWidth: 720, alignSelf: 'center' },
  title: { color: '#fff', fontFamily: fonts.heading, fontSize: 15 },
  subtitle: { color: '#8FB3B6', fontFamily: fonts.strong, fontSize: 12 },
  timer: {
    color: colors.gold,
    fontFamily: fonts.display,
    fontSize: 18,
    paddingHorizontal: 10,
    paddingVertical: 6,
    borderRadius: 12,
    backgroundColor: '#0F2C38',
    overflow: 'hidden',
  },
  timerLow: { color: '#fff', backgroundColor: colors.danger },
  gridBtn: {
    width: 44,
    height: 44,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: '#23495A',
    alignItems: 'center',
    justifyContent: 'center',
  },
  gridIcon: { width: 18, height: 18, flexDirection: 'row', flexWrap: 'wrap', gap: 2 },
  gridSquare: { width: 8, height: 8, borderRadius: 2, backgroundColor: '#fff' },
  sections: { gap: 8, paddingRight: 16 },
  sectionChip: { paddingHorizontal: 12, paddingVertical: 7, borderRadius: 10, borderWidth: 1, borderColor: '#23495A' },
  sectionOn: { backgroundColor: colors.gold, borderColor: colors.gold },
  sectionText: { color: '#A9C3C5', fontFamily: fonts.strong, fontSize: 12 },
  sectionTextOn: { color: colors.primaryDeep },
  body: { padding: 16, paddingBottom: 32 },
  offline: {
    padding: 12,
    borderRadius: 14,
    backgroundColor: '#FFF3D6',
    color: '#6B4A00',
    fontFamily: fonts.bodyBold,
    fontSize: 13,
    overflow: 'hidden',
  },
  metaRow: { flexDirection: 'row', justifyContent: 'space-between', flexWrap: 'wrap', gap: 6 },
  type: { color: colors.primary, fontFamily: fonts.strong, fontSize: 12 },
  marking: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 12 },
  demo: {
    alignSelf: 'flex-start',
    paddingHorizontal: 9,
    paddingVertical: 4,
    borderRadius: 9,
    backgroundColor: '#EDEBFF',
    color: colors.indigo,
    fontFamily: fonts.strong,
    fontSize: 12,
    overflow: 'hidden',
  },
  stem: { color: colors.text, fontFamily: fonts.heading, fontSize: 19, lineHeight: 27 },
  options: { gap: 10 },
  option: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 14,
    minHeight: 58,
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderRadius: 18,
    borderWidth: 1,
    borderColor: '#DDE7E8',
    backgroundColor: colors.surface,
  },
  optionOn: { backgroundColor: colors.primary, borderColor: colors.primary },
  letter: {
    width: 32,
    height: 32,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: '#C7D8DA',
    color: colors.primary,
    fontFamily: fonts.display,
    fontSize: 14,
    textAlign: 'center',
    lineHeight: 30,
    overflow: 'hidden',
  },
  letterOn: { backgroundColor: colors.gold, borderColor: colors.gold, color: colors.primaryDeep },
  optionText: { flex: 1, color: colors.text, fontFamily: fonts.bodyBold, fontSize: 16, lineHeight: 22 },
  optionTextOn: { color: '#fff' },
  footer: { borderTopWidth: 1, borderTopColor: colors.border, backgroundColor: colors.surface, padding: 10 },
  footerRow: { flexDirection: 'row', gap: 8, alignItems: 'stretch' },
  footerGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  nta: {
    flexBasis: '48%',
    flexGrow: 1,
    minHeight: 44,
    paddingHorizontal: 6,
    borderRadius: 6,
    borderWidth: 1,
    borderColor: '#B9C9CC',
    backgroundColor: '#fff',
    alignItems: 'center',
    justifyContent: 'center',
  },
  ntaSave: { backgroundColor: '#1F8A5B', borderColor: '#1F8A5B' },
  ntaSaveMark: { backgroundColor: '#E07B22', borderColor: '#E07B22' },
  ntaMark: { backgroundColor: '#3B4CCA', borderColor: '#3B4CCA' },
  ntaText: { color: colors.text, fontFamily: fonts.strong, fontSize: 12.5, textAlign: 'center' },
  ntaTextOn: { color: '#fff' },
  navRow: { marginTop: 6 },
  navBtn: {
    flex: 1,
    minHeight: 40,
    borderRadius: 6,
    borderWidth: 1,
    borderColor: '#B9C9CC',
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: '#F4F7F8',
  },
  navOff: { opacity: 0.4 },
  navText: { color: colors.text, fontFamily: fonts.strong, fontSize: 13 },
  submitBtn: { backgroundColor: colors.primaryDeep, borderColor: colors.primaryDeep },
  ghost: {
    flex: 1,
    minHeight: 52,
    paddingHorizontal: 8,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: '#C7D8DA',
    alignItems: 'center',
    justifyContent: 'center',
  },
  ghostText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 13, textAlign: 'center' },
  markBtn: { flex: 1.4, borderColor: colors.indigo },
  markText: { color: colors.indigo },
  primary: {
    flex: 1.2,
    minHeight: 52,
    borderRadius: radius.md,
    backgroundColor: colors.primaryDeep,
    alignItems: 'center',
    justifyContent: 'center',
  },
  primaryText: { color: '#fff', fontFamily: fonts.display, fontSize: 14 },
  paletteHead: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    padding: 16,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
  },
  paletteTitle: { color: colors.text, fontFamily: fonts.display, fontSize: 20 },
  closeBtn: { paddingHorizontal: 14, paddingVertical: 8, borderRadius: 12, borderWidth: 1, borderColor: '#C7D8DA' },
  closeText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
  legend: { gap: 8, padding: 14, borderRadius: 16, backgroundColor: colors.surface },
  legendRow: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  legendText: { color: colors.text, fontFamily: fonts.bodyBold, fontSize: 14 },
  paletteSection: { gap: 8 },
  paletteLabel: { color: colors.text, fontFamily: fonts.heading, fontSize: 15 },
  cells: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  cell: { width: 44, height: 44, borderRadius: 10, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  cellCurrent: { borderWidth: 3, borderColor: colors.gold },
  cellText: { color: colors.text, fontFamily: fonts.strong, fontSize: 14 },
  cellTextOn: { color: '#fff' },
  dot: {
    position: 'absolute',
    right: 4,
    bottom: 4,
    width: 10,
    height: 10,
    borderRadius: 5,
    backgroundColor: '#3DDC84',
    borderWidth: 1,
    borderColor: '#fff',
  },
  leave: { alignSelf: 'center', paddingVertical: 10 },
  leaveText: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13, textDecorationLine: 'underline' },
  backdrop: { flex: 1, justifyContent: 'center', padding: 20, backgroundColor: 'rgba(7,26,36,0.5)' },
  sheet: { gap: 12, padding: 22, borderRadius: 24, backgroundColor: colors.surface, width: '100%', maxWidth: 480, alignSelf: 'center' },
  sheetLead: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
});
