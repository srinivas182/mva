import { router } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ApiError, colors, type DiagnosticStep, type ExamChoice, radius, spacing, typeScale } from '@mva/shared';
import { LogoMark, LogoRing } from '@/components/brand';
import Svg, { Path } from 'react-native-svg';
import { Button, Card, ErrorText, Field, Lead, Loading, Page, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { nextTrack } from '@/lib/rules';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const EXAM = { neet: 'NEET', jee: 'JEE' } as const;

/** The starting check: intro → questions (adaptive on the server) → starting map. */
export default function Check() {
  const { api } = useSession();
  const [track, setTrack] = useState<'neet' | 'jee' | null>(null);
  const [resuming, setResuming] = useState(false);
  const [id, setId] = useState<number | null>(null);
  const [step, setStep] = useState<DiagnosticStep | null>(null);
  const [choice, setChoice] = useState<string[]>([]);
  const [number, setNumber] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [notReady, setNotReady] = useState(false);
  const [busy, setBusy] = useState(false);
  const shownAt = useRef(0);
  const [finished, setFinished] = useState<string | null>(null); // subject just completed, for a cheer

  useEffect(() => {
    api.onboarding().then(
      (o) => {
        const done = o.checks.filter((c) => c.status === 'completed').map((c) => c.track);
        const tr = nextTrack((o.profile?.exam_choice ?? 'neet') as ExamChoice, done);
        if (!tr) return router.replace('/home');
        setTrack(tr);
        setResuming(o.checks.some((c) => c.track === tr && c.status === 'in_progress'));
      },
      () => setError(t.common.offline),
    );
  }, [api]);

  function show(next: DiagnosticStep | null, diagnosticId: number) {
    if (!next)
      return router.replace({
        pathname: '/map',
        params: { id: String(diagnosticId) },
      });
    setFinished(step && step.subject !== next.subject ? step.subject : null);
    setStep(next);
    setChoice([]);
    setNumber('');
    shownAt.current = Date.now();
  }

  async function start() {
    setBusy(true);
    setError(null);
    try {
      const r = await api.startDiagnostic(track!);
      setId(r.diagnostic.id);
      show(r.next, r.diagnostic.id);
    } catch (e) {
      if (e instanceof ApiError && e.code === 'diagnostic_not_ready') setNotReady(true);
      else setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  async function submit(skipped: boolean) {
    if (!step || !id) return;
    setBusy(true);
    setError(null);
    const q = step.question;
    const answer = skipped ? null : q.answer_type === 'single' ? choice[0] : q.answer_type === 'multiple' ? choice : Number(number);
    try {
      const r = await api.answer(id, q.id, answer, Math.round((Date.now() - shownAt.current) / 1000), skipped);
      show(r.next, id);
    } catch (e) {
      setError(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  if (!track)
    return error ? (
      <Screen>
        <ErrorText>{error}</ErrorText>
      </Screen>
    ) : (
      <Loading />
    );

  if (notReady) {
    return (
      <Page
        band={
          <View style={styles.introBand}>
            <LogoRing size={72} glow />
            <Text accessibilityRole="header" style={styles.bandTitle}>
              {t.check.introTitle(EXAM[track])}
            </Text>
          </View>
        }
        footer={<Button title={t.map.home} onPress={() => router.replace('/home')} />}
      >
        <Card>
          <Lead>{t.check.notReady}</Lead>
        </Card>
      </Page>
    );
  }

  if (!step) {
    return (
      <Page
        band={
          <View style={styles.introBand}>
            <LogoRing size={72} glow />
            <Text accessibilityRole="header" style={styles.bandTitle}>
              {t.check.introTitle(EXAM[track])}
            </Text>
            <Text style={styles.bandLead}>{t.check.introBody}</Text>
          </View>
        }
        footer={<Button title={resuming ? t.check.continue : t.check.start} onPress={start} busy={busy} />}
      >
        <Card>
          {t.check.promises.map((line) => (
            <View key={line} style={styles.promise}>
              <LogoMark width={22} />
              <Text style={styles.promiseText}>{line}</Text>
            </View>
          ))}
        </Card>
        {error ? <ErrorText>{error}</ErrorText> : null}
      </Page>
    );
  }

  const q = step.question;
  const p = step.progress;
  const answered = q.answer_type === 'numerical' ? number.trim() !== '' && !Number.isNaN(Number(number)) : choice.length > 0;
  const toggle = (label: string) =>
    setChoice((cur) => (q.answer_type === 'multiple' ? (cur.includes(label) ? cur.filter((x) => x !== label) : [...cur, label]) : [label]));

  const half = p.asked_in_subject === Math.floor(p.subject_total / 2);
  const last = p.asked_in_subject === p.subject_total - 1;
  const cheer = finished
    ? t.check.subjectDone(finished)
    : half
      ? t.check.cheers[4]
      : last
        ? t.check.cheers[5]
        : t.check.cheers[p.asked % 4];

  return (
    <Page
      band={
        <View style={styles.bandInner}>
          <View style={styles.topRow}>
            <Pressable
              accessibilityRole="button"
              accessibilityLabel={t.check.pause}
              onPress={() => router.replace('/home')}
              style={styles.close}
            >
              <Svg width={18} height={18} viewBox="0 0 24 24" fill="none" stroke="#fff" strokeWidth={2.4} strokeLinecap="round">
                <Path d="M6 6l12 12M18 6L6 18" />
              </Svg>
            </Pressable>
            <Text style={styles.checkLabel}>{t.check.label(EXAM[track])}</Text>
            <View style={styles.closeSpacer} />
          </View>
          <View
            style={styles.segments}
            accessibilityLabel={`${step.subject} ${t.check.of(p.asked_in_subject + 1, p.subject_total)}`}
            accessibilityRole="progressbar"
          >
            {Array.from({ length: p.subjects }, (_, i) =>
              i < p.subject_index ? (
                <View key={i} style={[styles.seg, styles.segDone, { flex: 8 }]} />
              ) : i === p.subject_index ? (
                <View key={i} style={[styles.segGroup, { flex: 8 }]}>
                  <View style={[styles.seg, styles.segDone, { flex: Math.max(0.0001, p.asked_in_subject) }]} />
                  <View style={[styles.seg, styles.segNow, { flex: Math.max(0.0001, p.subject_total - p.asked_in_subject) }]} />
                </View>
              ) : (
                <View key={i} style={[styles.seg, styles.segLater, { flex: 8 }]} />
              ),
            )}
          </View>
          <View style={styles.subjectRow}>
            <Text style={styles.subject}>{step.subject}</Text>
            <Text style={styles.count}>{t.check.of(p.asked_in_subject + 1, p.subject_total)}</Text>
          </View>
        </View>
      }
      footer={
        <View style={styles.footerRow}>
          <Pressable accessibilityRole="button" disabled={busy} onPress={() => submit(true)} style={styles.skip}>
            <Text style={styles.skipText}>{t.check.skipShort}</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            accessibilityState={{ disabled: !answered || busy }}
            disabled={!answered || busy}
            onPress={() => submit(false)}
            style={[styles.next, (!answered || busy) && styles.nextOff]}
          >
            <Text style={styles.nextText}>{t.check.submit}</Text>
            <Svg
              width={18}
              height={18}
              viewBox="0 0 24 24"
              fill="none"
              stroke={colors.gold}
              strokeWidth={2.6}
              strokeLinecap="round"
              strokeLinejoin="round"
            >
              <Path d="M5 12h14M13 6l6 6-6 6" />
            </Svg>
          </Pressable>
        </View>
      }
    >
      <Text style={styles.cheer}>{cheer}</Text>
      <Text accessibilityRole="header" style={styles.stem}>
        {q.stem}
      </Text>
      {q.answer_type === 'multiple' ? <Lead muted>{t.check.chooseAll}</Lead> : null}
      {q.answer_type === 'numerical' ? (
        <Field label={t.check.numberLabel} value={number} onChangeText={setNumber} keyboardType="decimal-pad" />
      ) : (
        <View style={styles.options} accessibilityRole="radiogroup">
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
                <Text style={[styles.optionText, on && styles.optionTextOn]}>{o.text}</Text>
              </Pressable>
            );
          })}
        </View>
      )}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  introBand: { alignItems: 'center', gap: spacing.md, paddingTop: spacing.md },
  bandTitle: { color: '#fff', fontFamily: fonts.display, fontSize: 28, lineHeight: 33, letterSpacing: -0.8, textAlign: 'center' },
  bandLead: { color: '#A9C3C5', fontFamily: fonts.body, fontSize: 15, lineHeight: 23, textAlign: 'center' },
  promise: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, minHeight: 36 },
  promiseText: { flex: 1, color: colors.text, fontFamily: fonts.body, fontSize: typeScale.bodyLarge },
  bandInner: { gap: 16, width: '100%' },
  topRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  close: {
    width: 44,
    height: 44,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: '#23495A',
    alignItems: 'center',
    justifyContent: 'center',
  },
  closeSpacer: { width: 44 },
  checkLabel: { color: '#8FB3B6', fontFamily: fonts.strong, fontSize: 13 },
  segments: { flexDirection: 'row', gap: 6 },
  segGroup: { flexDirection: 'row', gap: 6 },
  seg: { height: 6, borderRadius: 9 },
  segDone: { backgroundColor: colors.gold },
  segNow: { backgroundColor: '#23495A' },
  segLater: { backgroundColor: '#16323D' },
  subjectRow: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between' },
  subject: { color: '#fff', fontFamily: fonts.heading, fontSize: 22 },
  count: { color: colors.gold, fontFamily: fonts.strong, fontSize: 14 },
  cheer: {
    alignSelf: 'flex-start',
    paddingHorizontal: 12,
    paddingVertical: 8,
    borderRadius: 12,
    backgroundColor: '#FFF3D6',
    color: '#6B4A00',
    fontFamily: fonts.strong,
    fontSize: 13,
    overflow: 'hidden',
  },
  stem: { color: colors.text, fontFamily: fonts.heading, fontSize: 21, lineHeight: 29, letterSpacing: -0.3 },
  options: { gap: 10, marginTop: 4 },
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
  optionOn: {
    backgroundColor: colors.primary,
    borderColor: colors.primary,
    shadowColor: colors.primary,
    shadowOpacity: 0.28,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 10 },
    elevation: 4,
  },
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
  optionText: { flex: 1, color: colors.text, fontFamily: fonts.bodyBold, fontSize: 16, lineHeight: 22 },
  optionTextOn: { color: '#fff', fontFamily: fonts.strong },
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
  next: {
    flex: 1.3,
    height: 56,
    borderRadius: radius.pill,
    backgroundColor: colors.primaryDeep,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
  nextOff: { opacity: 0.4 },
  nextText: { color: '#fff', fontFamily: fonts.display, fontSize: 16 },
});
