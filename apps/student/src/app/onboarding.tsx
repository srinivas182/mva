import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { ApiError, type ExamChoice, type OnboardingProfile } from '@mva/shared';
import { Button, Chip, Chips, ErrorText, Label, Lead, Loading, Progress, Screen, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { friendlyTime, routeFor } from '@/lib/rules';
import { useSession } from '@/lib/session';

const MORNING = ['05:30', '06:00', '06:30', '07:00', '07:30'];
const NIGHT = ['20:00', '20:30', '21:00', '21:30', '22:00'];

/** Four short steps: exam, class and year, study time, tips. */
export default function Onboarding() {
  const { api, setStudent } = useSession();
  const [years, setYears] = useState<number[]>([]);
  const [minutes, setMinutes] = useState<number[]>([]);
  const [p, setP] = useState<Partial<OnboardingProfile>>({
    tip_morning: '06:30',
    tip_night: '21:00',
    quiet_start: '22:30',
    quiet_end: '06:00',
  });
  const [step, setStep] = useState(1);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api.onboarding().then(
      (o) => {
        setYears(o.options.exam_year);
        setMinutes(o.options.daily_minutes);
        setP((cur) => ({
          ...cur,
          ...o.options.defaults,
          ...(o.profile ?? {}),
        }));
      },
      () => setError(t.common.offline),
    );
  }, [api]);

  if (!years.length)
    return error ? (
      <Screen>
        <ErrorText>{error}</ErrorText>
      </Screen>
    ) : (
      <Loading />
    );
  const set = (patch: Partial<OnboardingProfile>) => setP((cur) => ({ ...cur, ...patch }));
  const canNext = [!!p.exam_choice, !!p.class_level && !!p.exam_year, !!p.daily_minutes, p.notifications_ok !== undefined][step - 1];

  async function next() {
    if (step < t.onboarding.steps) return setStep(step + 1);
    setBusy(true);
    setError(null);
    try {
      const r = await api.saveOnboarding(p as OnboardingProfile);
      setStudent(r.student);
      router.replace(routeFor(r.student.next));
    } catch (e) {
      setError(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen
      footer={
        <>
          <Button
            title={step < t.onboarding.steps ? t.common.continue : t.onboarding.finish}
            onPress={next}
            busy={busy}
            disabled={!canNext}
          />
          {step > 1 ? <Button title={t.common.back} kind="link" onPress={() => setStep(step - 1)} /> : null}
        </>
      }
    >
      <Progress value={step / t.onboarding.steps} label={t.onboarding.stepOf(step, t.onboarding.steps)} />
      {step === 1 && (
        <>
          <Title>{t.onboarding.examTitle}</Title>
          <Chips>
            {(Object.keys(t.onboarding.exam) as ExamChoice[]).map((k) => (
              <Chip key={k} wide label={t.onboarding.exam[k]} selected={p.exam_choice === k} onPress={() => set({ exam_choice: k })} />
            ))}
          </Chips>
        </>
      )}
      {step === 2 && (
        <>
          <Title>{t.onboarding.classTitle}</Title>
          <Chips>
            {(Object.keys(t.onboarding.classes) as OnboardingProfile['class_level'][]).map((k) => (
              <Chip key={k} wide label={t.onboarding.classes[k]} selected={p.class_level === k} onPress={() => set({ class_level: k })} />
            ))}
          </Chips>
          <Label>{t.onboarding.yearTitle}</Label>
          <Chips>
            {years.map((y) => (
              <Chip key={y} label={String(y)} selected={p.exam_year === y} onPress={() => set({ exam_year: y })} />
            ))}
          </Chips>
        </>
      )}
      {step === 3 && (
        <>
          <Title>{t.onboarding.timeTitle}</Title>
          <Chips>
            {minutes.map((m) => (
              <Chip key={m} label={t.onboarding.minutes(m)} selected={p.daily_minutes === m} onPress={() => set({ daily_minutes: m })} />
            ))}
          </Chips>
        </>
      )}
      {step === 4 && (
        <>
          <Title>{t.onboarding.tipsTitle}</Title>
          <Lead muted>{t.onboarding.tipsLead}</Lead>
          <Label>{t.onboarding.morning}</Label>
          <Chips>
            {MORNING.map((h) => (
              <Chip key={h} label={friendlyTime(h)} selected={p.tip_morning === h} onPress={() => set({ tip_morning: h })} />
            ))}
          </Chips>
          <Label>{t.onboarding.night}</Label>
          <Chips>
            {NIGHT.map((h) => (
              <Chip key={h} label={friendlyTime(h)} selected={p.tip_night === h} onPress={() => set({ tip_night: h })} />
            ))}
          </Chips>
          <Lead muted>{t.onboarding.quiet(friendlyTime(p.quiet_start ?? '22:30'), friendlyTime(p.quiet_end ?? '06:00'))}</Lead>
          <Label>{t.onboarding.notifyTitle}</Label>
          <Lead muted>{t.onboarding.notifyBody}</Lead>
          <Chips>
            <Chip
              wide
              label={t.onboarding.notifyYes}
              selected={p.notifications_ok === true}
              onPress={() => set({ notifications_ok: true })}
            />
            <Chip
              wide
              label={t.onboarding.notifyNo}
              selected={p.notifications_ok === false}
              onPress={() => set({ notifications_ok: false })}
            />
          </Chips>
        </>
      )}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Screen>
  );
}
