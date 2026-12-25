import { ApiError, colors, type FirstTenPlan, type Rehearsal, type RehearsalsState, radius, spacing } from '@mva/shared';
import { router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Linking, StyleSheet, Text, View } from 'react-native';
import { Button, Card, Chip, Chips, ErrorText, HeroTitle, Lead, Screen, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const R = t.rehearsals;

const dateLabel = (d: string) =>
  new Date(`${d}T00:00:00`).toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' });

/**
 * Sprint 20B: five exam-day rehearsals in the last eight weeks before the exam, the day plan, the
 * student's own first-10-minutes plan and a debrief after each paper.
 */
export default function RehearsalsScreen() {
  const { api } = useSession();
  const [data, setData] = useState<RehearsalsState | null>(null);
  const [plan, setPlan] = useState<FirstTenPlan | null>(null);
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(() => {
    api.rehearsals().then(
      (d) => {
        setData(d);
        setPlan(d.plan);
      },
      (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
    );
  }, [api]);
  useEffect(load, [load]);

  async function savePlan(next: FirstTenPlan) {
    setPlan(next);
    setSaved(false);
    try {
      const r = await api.saveRehearsalPlan(next);
      setPlan(r.plan);
      setSaved(true);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    }
  }

  if (!data || !plan) {
    return (
      <Screen hero={<HeroTitle>{R.title}</HeroTitle>}>
        {error ? <ErrorText>{error}</ErrorText> : <ActivityIndicator color={colors.primary} />}
      </Screen>
    );
  }
  const examTime = data.day_plan?.[5]?.time ?? '';
  return (
    <Screen
      hero={
        <>
          <Text style={styles.kicker}>{R.kicker}</Text>
          <HeroTitle>{R.title}</HeroTitle>
          {data.exam ? <Text style={styles.heroLine}>{R.countdown(data.exam.name, data.exam.days_left)}</Text> : null}
        </>
      }
    >
      <Lead>{R.lead}</Lead>
      {error ? <ErrorText>{error}</ErrorText> : null}
      {!data.exam ? (
        <Card>
          <Lead>{data.message ?? R.none}</Lead>
        </Card>
      ) : (
        <>
          {data.rehearsals.map((r) => (
            <RehearsalCard key={r.id} r={r} mode={data.mode ?? 'screen'} onChange={load} />
          ))}
          <Card>
            <Title>{R.dayPlan}</Title>
            <Text style={styles.muted}>{data.mode === 'paper' ? R.modePaper : R.modeScreen}</Text>
            {data.day_plan?.map((s) => (
              <View key={s.text} style={styles.step}>
                <Text style={styles.time}>{s.time}</Text>
                <Text style={styles.stepText}>{s.text}</Text>
              </View>
            ))}
            <Text style={styles.muted}>{R.atHome(examTime)}</Text>
          </Card>
        </>
      )}
      <Card>
        <Title>{R.planTitle}</Title>
        <Text style={styles.muted}>{R.planLead}</Text>
        <Text style={styles.label}>{R.order}</Text>
        {plan.order.map((s, i) => (
          <View key={s} style={styles.orderRow}>
            <Text style={styles.orderText}>
              {i + 1}. {s}
            </Text>
            {i > 0 ? (
              <Button
                title={R.up}
                kind="link"
                onPress={() => {
                  const order = [...plan.order];
                  [order[i - 1], order[i]] = [order[i], order[i - 1]];
                  savePlan({ ...plan, order });
                }}
              />
            ) : null}
          </View>
        ))}
        <Text style={styles.stepText}>{R.skip(plan.skip_minutes)}</Text>
        <Chips>
          <Chip
            label={R.skipLess}
            selected={false}
            onPress={() => savePlan({ ...plan, skip_minutes: Math.max(1, plan.skip_minutes - 1) })}
          />
          <Chip
            label={R.skipMore}
            selected={false}
            onPress={() => savePlan({ ...plan, skip_minutes: Math.min(4, plan.skip_minutes + 1) })}
          />
          <Chip label={R.easyScan} selected={plan.easy_scan} onPress={() => savePlan({ ...plan, easy_scan: !plan.easy_scan })} />
        </Chips>
        {data.times?.shifts.length ? (
          <>
            <Text style={styles.label}>{R.shift}</Text>
            <Chips>
              {data.times.shifts.map((s) => (
                <Chip
                  key={s}
                  label={R.shifts[s] ?? s}
                  selected={(plan.shift ?? data.times?.shift) === s}
                  onPress={() => savePlan({ ...plan, shift: s as FirstTenPlan['shift'] }).then(load)}
                />
              ))}
            </Chips>
          </>
        ) : null}
        {saved ? <Text style={styles.saved}>{R.saved}</Text> : null}
      </Card>
      <Button title={R.print} kind="secondary" onPress={() => Linking.openURL(data.checklist_pdf)} />
    </Screen>
  );
}

function RehearsalCard({ r, mode, onChange }: { r: Rehearsal; mode: 'paper' | 'screen'; onChange: () => void }) {
  const { api } = useSession();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const live = r.state === 'today' || r.state === 'in_progress';

  async function start() {
    if (r.attempt) {
      router.push(
        r.attempt.mode === 'paper'
          ? { pathname: '/paper', params: { id: String(r.attempt.id) } }
          : { pathname: '/exam', params: { id: String(r.attempt.id) } },
      );
      return;
    }
    if (mode === 'screen') {
      router.push({ pathname: '/calm', params: { next: `/exam?rehearsal=${r.id}` } });
      return;
    }
    setBusy(true);
    try {
      const s = await api.startRehearsal(r.id, 'paper');
      router.push({ pathname: '/calm', params: { next: s.mode === 'paper' ? `/paper?id=${s.paper.id}` : `/exam?id=${s.test.id}` } });
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  async function debrief(followed: 'yes' | 'partly' | 'no') {
    setBusy(true);
    try {
      await api.debriefRehearsal(r.id, followed);
      onChange();
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  const d = r.debrief;
  return (
    <View style={[styles.card, live && styles.live]} accessibilityRole="summary">
      <View style={styles.cardHead}>
        <Text style={[styles.cardTitle, live && styles.onDark]}>{r.title}</Text>
        <Text style={[styles.badge, live && styles.badgeLive]}>{R.states[r.state]}</Text>
      </View>
      <Text style={[styles.muted, live && styles.onDarkMuted]}>{dateLabel(r.date)}</Text>
      {r.state === 'debrief' ? (
        <>
          <Text style={styles.stepText}>{R.followed}</Text>
          <Chips>
            {(['yes', 'partly', 'no'] as const).map((k) => (
              <Chip key={k} label={R.followedOptions[k]} selected={false} onPress={() => debrief(k)} />
            ))}
          </Chips>
        </>
      ) : null}
      {d ? (
        <View style={styles.debrief}>
          <Text style={styles.score}>{R.score(d.score, d.max)}</Text>
          <Text style={styles.cheer}>{d.cheer}</Text>
          {d.sections.map((s) => (
            <Text key={s.subject} style={styles.muted}>
              {s.subject}: {s.marks}/{s.max}
              {s.minutes !== null ? ` · ${s.minutes} min` : ''}
            </Text>
          ))}
          <Text style={styles.muted}>{R.leaked(d.wrong_marks, d.blank)}</Text>
          {d.over_skip !== null && d.over_skip > 0 ? <Text style={styles.muted}>{R.overSkip(d.over_skip, d.skip_minutes)}</Text> : null}
          <Text style={styles.label}>{R.nextFocus}</Text>
          <Text style={styles.stepText}>{d.focus}</Text>
        </View>
      ) : null}
      {r.state !== 'done' && r.state !== 'debrief' ? (
        <Button title={r.attempt ? R.resume : R.start} kind={live ? 'primary' : 'secondary'} onPress={start} busy={busy} />
      ) : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  kicker: { color: colors.gold, fontFamily: fonts.bodyBold, fontSize: 13 },
  heroLine: { color: '#A9C3C5', fontFamily: fonts.body, fontSize: 15, marginTop: 4 },
  muted: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  label: { color: colors.primary, fontFamily: fonts.bodyBold, fontSize: 14, marginTop: spacing.sm },
  step: { flexDirection: 'row', gap: spacing.md, paddingVertical: 4 },
  time: { width: 72, color: colors.primary, fontFamily: fonts.bodyBold, fontSize: 14 },
  stepText: { flex: 1, color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  orderRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  orderText: { color: colors.text, fontFamily: fonts.bodyBold, fontSize: 15 },
  saved: { color: colors.success, fontFamily: fonts.bodyBold, fontSize: 13 },
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    padding: spacing.lg,
    gap: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  live: { backgroundColor: colors.primaryDeep, borderColor: colors.primaryDeep },
  cardHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: spacing.sm },
  cardTitle: { fontFamily: fonts.heading, fontSize: 17, color: colors.text },
  onDark: { color: '#FFFFFF' },
  onDarkMuted: { color: '#A9C3C5' },
  badge: {
    fontFamily: fonts.bodyBold,
    fontSize: 12,
    color: colors.primary,
    backgroundColor: '#E8F3F1',
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: radius.pill,
    overflow: 'hidden',
  },
  badgeLive: { color: colors.primaryDeep, backgroundColor: colors.gold },
  debrief: { gap: 4, backgroundColor: '#F4F8F8', borderRadius: radius.md, padding: spacing.md },
  score: { fontFamily: fonts.heading, fontSize: 22, color: colors.primaryDeep },
  cheer: { fontFamily: fonts.bodyBold, fontSize: 15, color: colors.primary, lineHeight: 22 },
});
