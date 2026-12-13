import { router } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ApiError, colors, type DiagnosticStep, type ExamChoice, radius, spacing, typeScale } from '@mva/shared';
import { LogoMark, LogoRing } from '@/components/brand';
import { Button, Card, ErrorText, Field, HeroLead, HeroTitle, Lead, Loading, Screen, Title } from '@/components/ui';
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
      <Screen footer={<Button title={t.map.home} onPress={() => router.replace('/home')} />}>
        <Title>{t.check.introTitle(EXAM[track])}</Title>
        <Card>
          <Lead>{t.check.notReady}</Lead>
        </Card>
      </Screen>
    );
  }

  if (!step) {
    return (
      <Screen
        hero={
          <View style={styles.hero}>
            <LogoRing size={64} glow />
            <View style={styles.heroText}>
              <HeroTitle>{t.check.introTitle(EXAM[track])}</HeroTitle>
              <HeroLead>{t.check.introBody}</HeroLead>
            </View>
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
      </Screen>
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
    <Screen
      hero={
        <View style={styles.hero}>
          <LogoRing size={64} progress={p.asked / p.total} />
          <View style={styles.heroText}>
            <HeroTitle>{step.subject}</HeroTitle>
            <HeroLead>
              {t.check.of(p.asked_in_subject + 1, p.subject_total)} · {cheer}
            </HeroLead>
          </View>
        </View>
      }
      footer={
        <>
          <Button title={t.check.submit} onPress={() => submit(false)} busy={busy} disabled={!answered} />
          <Button title={t.check.skip} kind="secondary" onPress={() => submit(true)} disabled={busy} />
          <Button title={t.check.pause} kind="link" onPress={() => router.replace('/home')} />
        </>
      }
    >
      <Text style={styles.stem}>{q.stem}</Text>
      {q.answer_type === 'multiple' ? <Lead muted>{t.check.chooseAll}</Lead> : null}
      {q.answer_type === 'numerical' ? (
        <Field label={t.check.numberLabel} value={number} onChangeText={setNumber} keyboardType="decimal-pad" />
      ) : (
        <View style={styles.options}>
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
                <Text style={styles.optionText}>{o.text}</Text>
              </Pressable>
            );
          })}
        </View>
      )}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  hero: { flexDirection: 'row', alignItems: 'center', gap: spacing.lg },
  promise: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    minHeight: 36,
  },
  promiseText: {
    flex: 1,
    color: colors.text,
    fontFamily: fonts.body,
    fontSize: typeScale.bodyLarge,
  },
  heroText: { flex: 1, gap: 2 },
  stem: {
    color: colors.text,
    fontSize: typeScale.title + 1,
    lineHeight: 28,
    fontFamily: fonts.heading,
    letterSpacing: -0.3,
  },
  options: { gap: spacing.sm },
  option: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    minHeight: 56,
    padding: spacing.md,
    borderRadius: radius.md,
    borderWidth: 1.5,
    borderColor: colors.border,
    backgroundColor: colors.surface,
  },
  optionOn: { borderColor: colors.primary, backgroundColor: '#E7F2F3' },
  letter: {
    width: 32,
    height: 32,
    borderRadius: 16,
    textAlign: 'center',
    lineHeight: 32,
    fontFamily: fonts.strong,
    color: colors.primary,
    borderWidth: 1.5,
    borderColor: colors.primary,
    overflow: 'hidden',
  },
  letterOn: { backgroundColor: colors.primary, color: colors.surface },
  optionText: {
    flex: 1,
    color: colors.text,
    fontFamily: fonts.body,
    fontSize: typeScale.bodyLarge,
    lineHeight: 23,
  },
});
