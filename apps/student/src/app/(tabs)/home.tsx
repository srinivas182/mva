import type {
  CertificatesState,
  CollegeSessionItem,
  QotdItem,
  ChapterRow,
  ExamChecklist,
  ExamDay,
  PilotState,
  PlanDay,
  PlanTask,
  Tip,
} from '@mva/shared';
import { colors } from '@mva/shared';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Circle, Path, Rect } from 'react-native-svg';
import { AskPill } from '@/components/AskPill';
import { LogoMark } from '@/components/brand';
import { CountdownCard } from '@/components/CountdownCard';
import { PilotCard } from '@/components/PilotCard';
import { reportSlow } from '@/lib/reporting';
import { ExamDayCard } from '@/components/ExamDayCard';
import { ErrorText, Page } from '@/components/ui';
import { SkillsCard } from '@/components/SkillsCard';
import { HabitCard } from '@/components/HabitCard';
import { StaySafeCard } from '@/components/StaySafeCard';
import { t } from '@/i18n/en';
import { cachePlan, cachedPlan, downloadAhead, flush, listDownloads } from '@/lib/offline';
import { friendlyTime } from '@/lib/rules';
import { registerForTips } from '@/lib/notifications';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const Check = () => (
  <Svg
    width={20}
    height={20}
    viewBox="0 0 24 24"
    fill="none"
    stroke="#166534"
    strokeWidth={2.6}
    strokeLinecap="round"
    strokeLinejoin="round"
  >
    <Path d="M5 12l5 5L19 7" />
  </Svg>
);
const Play = ({ color }: { color: string }) => (
  <Svg width={18} height={18} viewBox="0 0 24 24" fill={color}>
    <Path d="M7 5v14l12-7z" />
  </Svg>
);
const Pencil = ({ color }: { color: string }) => (
  <Svg width={20} height={20} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth={2.2} strokeLinecap="round" strokeLinejoin="round">
    <Path d="M4 20l4-1 11-11-3-3L5 16z" />
    <Path d="M14 6l3 3" />
  </Svg>
);
const Cards = ({ color }: { color: string }) => (
  <Svg width={20} height={20} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth={2.2} strokeLinecap="round" strokeLinejoin="round">
    <Rect x={4} y={5} width={16} height={14} rx={3} />
    <Path d="M8 10h8M8 14h5" />
  </Svg>
);
const Sun = () => (
  <Svg
    width={20}
    height={20}
    viewBox="0 0 24 24"
    fill="none"
    stroke={colors.primaryDeep}
    strokeWidth={2.2}
    strokeLinecap="round"
    strokeLinejoin="round"
  >
    <Circle cx={12} cy={12} r={4} />
    <Path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" />
  </Svg>
);

/** Today, as in the approved mock-up. Lessons open from here; practice and revision open the Practise tab. */
export default function Home() {
  const { api, student, mode, lang } = useSession();
  const [day, setDay] = useState<PlanDay | null>(null);
  const [strong, setStrong] = useState<{ n: number; of: number } | null>(null);
  const [tipTime, setTipTime] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [offline, setOffline] = useState(false);
  const [saved, setSaved] = useState<number[]>([]);
  const [tip, setTip] = useState<Tip | null>(null);
  const [examDays, setExamDays] = useState<ExamDay[]>([]);
  const [countdown, setCountdown] = useState<ExamChecklist | null>(null);
  const [pilot, setPilot] = useState<PilotState | null>(null);
  const [certs, setCerts] = useState<CertificatesState | null>(null);
  const [qotd, setQotd] = useState<QotdItem | null>(null);
  const [nextSession, setNextSession] = useState<CollegeSessionItem | null>(null);

  useFocusEffect(
    useCallback(() => {
      let active = true;
      (async () => {
        const started = Date.now();
        await flush(api); // progress made offline goes first
        try {
          const today = await api.planToday();
          cachePlan(today);
          if (active) {
            setDay(today);
            setOffline(false);
            reportSlow('home', Date.now() - started); // Sprint 15A: slow first paint on Today is reported
          }
          api.planChapters().then(
            (r) => {
              const all: ChapterRow[] = r.subjects.flatMap((s) => s.chapters);
              if (active) setStrong({ n: all.filter((c) => c.mastery === 'strong' || c.mastery === 'mastered').length, of: all.length });
            },
            () => undefined,
          );
          api.onboarding().then(
            (o) => {
              if (!active || !o.profile) return;
              setTipTime(friendlyTime(o.profile.tip_morning));
              if (o.profile.notifications_ok) registerForTips(api);
            },
            () => undefined,
          );
          api.latestTip().then(
            (r) => active && setTip(r.tip),
            () => undefined,
          );
          // Sprint 14C: Mayura Exam Day shows on Today from three days before.
          api.examDays().then(
            (r) =>
              active &&
              setExamDays(r.exam_days.filter((d) => Date.parse(d.starts_at) - Date.now() < 3 * 86400000 && d.state !== 'cancelled')),
            () => undefined,
          );
          // Sprint 14D: countdown to the real exam once HQ has approved the date.
          api.examChecklist().then(
            (r) => active && setCountdown(r),
            () => undefined,
          );
          // Sprint 23B: the next college session in the coming two days.
          api.collegeSessions().then(
            (r) => active && setNextSession(r.sessions.find((x) => !x.past && Date.parse(x.starts_at) - Date.now() < 2 * 86400000) ?? null),
            () => undefined,
          );
          // Sprint 23A: the lecturer's question of the day.
          api.qotd().then(
            (r) => active && setQotd(r.questions.find((q) => !q.answered || q.revealed) ?? null),
            () => undefined,
          );
          // Sprint 22A: certificates ready early, from sign-up.
          api.certificates().then(
            (r) => active && setCerts(r),
            () => undefined,
          );
          // Sprint 15C: a pilot's checks and feedback.
          api.pilot().then(
            (r) => active && setPilot(r),
            () => undefined,
          );
          await downloadAhead(api); // on Wi-Fi (or allowed mobile data) the next days' lessons are saved now
        } catch (e) {
          const cached = cachedPlan();
          if (!active) return;
          if (cached && (e as { status?: number }).status === undefined) {
            setDay(cached);
            setOffline(true);
          } else setError(t.common.somethingWrong);
        }
        if (active) setSaved(listDownloads().map((m) => m.id));
      })();
      return () => {
        active = false;
      };
    }, [api]),
  );

  const current = day?.tasks.find((x) => x.status === 'planned' && (x.kind !== 'lesson' || !!x.lesson_id)) ?? null;
  const done = day?.tasks.filter((x) => x.status === 'done').length ?? 0;
  const weekMinutes = day?.week.reduce((n, d) => n + d.done, 0) ?? 0;
  const dateLine = new Date().toLocaleDateString(lang === 'kn' ? 'kn-IN' : 'en-IN', { weekday: 'long', day: 'numeric', month: 'long' });

  const open = (task: PlanTask) => {
    if (task.kind === 'lesson') {
      if (task.lesson_id && (!offline || saved.includes(task.lesson_id)))
        router.push({ pathname: '/lesson/[id]', params: { id: String(task.lesson_id) } });
    } else if (task.kind === 'test') router.push({ pathname: '/exam', params: { kind: 'weekly', task: String(task.id) } });
    // Sprint 19E: the repeater track's papers.
    else if (task.kind === 'mock') router.push({ pathname: '/exam', params: { kind: 'mini_mock', task: String(task.id) } });
    else if (task.kind === 'part_test' && task.unit_id)
      router.push({ pathname: '/exam', params: { kind: 'part', task: String(task.id), unit: String(task.unit_id) } });
    else if (task.kind === 'checklist') router.push({ pathname: '/checklist', params: { task: String(task.id) } });
    else if (task.kind === 'recap' && task.unit_id)
      router.push({ pathname: '/practice', params: { kind: 'revise', task: String(task.id), unit: String(task.unit_id) } });
    else if (task.unit_id)
      router.push({ pathname: '/practice', params: { kind: task.kind, task: String(task.id), unit: String(task.unit_id) } });
    else router.push('/practise');
  };

  const subline = (task: PlanTask) =>
    task.kind === 'lesson'
      ? task.lesson_id
        ? t.home.sub.lesson(task.minutes) + (saved.includes(task.lesson_id) ? ` · ${t.home.saved}` : '')
        : t.home.noLessonYet
      : task.kind === 'practice'
        ? (task.reason ?? t.home.sub.practice(task.minutes))
        : task.kind === 'test' || task.kind === 'mock' || task.kind === 'part_test'
          ? (task.reason ?? t.home.sub.test(task.minutes))
          : task.kind === 'checklist'
            ? t.home.sub.checklist
            : t.home.sub.revise(task.subject, task.minutes);

  return (
    <Page tabbed>
      <View style={styles.top}>
        <View style={styles.flex}>
          <Text style={styles.date}>{dateLine}</Text>
          <Text accessibilityRole="header" style={styles.hello}>
            {t.home.hello(student?.name ?? null)}
          </Text>
        </View>
        <View style={styles.topRight}>
          <AskPill dark={false} />
          <LogoMark width={40} />
        </View>
      </View>

      {error ? <ErrorText>{error}</ErrorText> : null}
      {offline ? <Text style={styles.offline}>{t.home.offline}</Text> : null}

      {tip ? (
        <Pressable accessibilityRole="button" onPress={() => router.push('/tips')} style={styles.tip}>
          <View style={styles.tipIcon}>
            <Sun />
          </View>
          <View style={styles.flex}>
            <Text style={styles.tipLabel}>{tip.slot === 'morning' ? t.home.morningTip(tipTime ?? '6:30 am') : t.tipsFeed.night}</Text>
            {tip.lines.slice(0, 2).map((line) => (
              <Text key={line} style={styles.tipText}>
                {line}
              </Text>
            ))}
            <Text style={styles.tipMore}>{t.tipsFeed.more}</Text>
          </View>
        </Pressable>
      ) : day?.note || day?.focus ? (
        <View style={styles.tip}>
          <View style={styles.tipIcon}>
            <Sun />
          </View>
          <View style={styles.flex}>
            <Text style={styles.tipLabel}>{day?.note ? t.home.fromGargi : t.home.morningTip(tipTime ?? '6:30 am')}</Text>
            <Text style={styles.tipText}>{day?.note ?? day?.focus}</Text>
          </View>
        </View>
      ) : null}

      {pilot?.pilot ? <PilotCard state={pilot} /> : null}
      {countdown?.exam && countdown.date ? <CountdownCard data={countdown} /> : null}
      {examDays.map((d) => (
        <ExamDayCard key={d.id} day={d} />
      ))}
      {day?.encouragement ? (
        <View style={styles.tip}>
          <View style={styles.tipIcon}>
            <Sun />
          </View>
          <View style={styles.flex}>
            <Text style={styles.tipLabel}>{t.wellbeing.fromGargi}</Text>
            <Text style={styles.tipText}>{day.encouragement.text}</Text>
            {day.encouragement.offer_light ? (
              <Text
                style={styles.tipMore}
                accessibilityRole="button"
                onPress={() =>
                  api.lighten().then(
                    (d) => setDay((x) => (x ? { ...d, encouragement: null, light: true } : d)),
                    () => undefined,
                  )
                }
              >
                {t.wellbeing.lighter}
              </Text>
            ) : null}
            <Text
              style={styles.tipMore}
              accessibilityRole="button"
              onPress={() => {
                const id = day.encouragement?.id;
                setDay((x) => (x ? { ...x, encouragement: null } : x));
                if (id) api.encouragementSeen(id).catch(() => undefined);
              }}
            >
              {t.common.continue}
            </Text>
          </View>
        </View>
      ) : null}
      {day && !day.checked_in && mode !== 'lab' ? (
        <Pressable accessibilityRole="button" onPress={() => router.push('/wellbeing')} style={styles.tip}>
          <View style={styles.flex}>
            <Text style={styles.tipLabel}>{t.wellbeing.open}</Text>
            <Text style={styles.tipText}>{t.wellbeing.faces.join('  ')}</Text>
          </View>
        </Pressable>
      ) : null}
      {day?.light ? <Text style={styles.meta}>{t.wellbeing.lighterDone}</Text> : null}
      {day ? (
        <>
          <View style={styles.planHead}>
            <Text style={styles.h2}>{t.home.today}</Text>
            <Text style={styles.meta}>{t.home.summary(day.minutes.planned, done, day.tasks.length)}</Text>
          </View>
          {day.tasks.length === 0 ? <Text style={styles.meta}>{t.home.empty}</Text> : null}
          <View style={styles.tasks}>
            {day.tasks.map((task) => {
              const isDone = task.status === 'done';
              const isNow = current?.id === task.id;
              const iconBg = isDone ? '#E6F4EC' : isNow ? colors.gold : task.kind === 'revise' ? '#EEF0FD' : '#E7F2F3';
              const iconColor = isNow ? colors.primaryDeep : task.kind === 'revise' ? '#3B48B8' : colors.primary;
              return (
                <Pressable
                  key={task.id}
                  accessibilityRole="button"
                  disabled={isDone}
                  onPress={() => open(task)}
                  style={[styles.task, isNow ? styles.taskNow : styles.taskIdle]}
                >
                  <View style={[styles.icon, { backgroundColor: iconBg }]}>
                    {isDone ? (
                      <Check />
                    ) : task.kind === 'lesson' ? (
                      <Play color={iconColor} />
                    ) : task.kind === 'practice' ? (
                      <Pencil color={iconColor} />
                    ) : (
                      <Cards color={iconColor} />
                    )}
                  </View>
                  <View style={styles.flex}>
                    <Text style={[styles.taskTitle, isNow && styles.white, isDone && styles.struck]}>
                      {t.home.kinds[task.kind]}: {task.title}
                    </Text>
                    <Text style={[styles.taskSub, isNow && styles.taskSubNow]}>
                      {subline(task)}
                      {task.moved_from ? ` · ${t.home.moved}` : ''}
                    </Text>
                  </View>
                </Pressable>
              );
            })}
          </View>
          {/* Sprint 25F: today's plan comes first; sessions, the question of the day and certificates follow it. */}
          {nextSession ? (
            <Pressable accessibilityRole="button" onPress={() => router.push('/sessions')} style={[styles.tip, styles.certs]}>
              <View style={styles.flex}>
                <Text style={styles.tipLabel}>{t.collegeSessions.homeTitle}</Text>
                <Text style={styles.tipText}>
                  {nextSession.title} ·{' '}
                  {new Date(nextSession.starts_at).toLocaleString('en-IN', { weekday: 'short', hour: 'numeric', minute: '2-digit' })}
                </Text>
              </View>
            </Pressable>
          ) : null}
          {qotd ? (
            <Pressable accessibilityRole="button" onPress={() => router.push('/qotd')} style={[styles.tip, styles.qotd]}>
              <View style={styles.flex}>
                <Text style={styles.tipLabel}>{t.qotd.homeTitle}</Text>
                <Text style={styles.tipText}>{qotd.revealed ? t.qotd.homeReveal : t.qotd.homeOpen}</Text>
              </View>
            </Pressable>
          ) : null}
          {certs && (!certs.answered || (certs.phase !== 'early' && certs.ready < certs.total)) ? (
            <Pressable accessibilityRole="button" onPress={() => router.push('/certificates')} style={[styles.tip, styles.certs]}>
              <View style={styles.flex}>
                <Text style={styles.tipLabel}>
                  {certs.answered ? t.certificates.homeProgress(certs.ready, certs.total) : t.certificates.homeTitle}
                </Text>
                <Text style={styles.tipText}>{certs.answered ? (certs.next ?? certs.phase_line) : t.certificates.homeLead}</Text>
              </View>
            </Pressable>
          ) : null}
          <HabitCard />
          <StaySafeCard />
          <SkillsCard />
          <View style={styles.tiles}>
            <View style={styles.tile}>
              <Text style={styles.tileLabel}>{t.home.thisWeek}</Text>
              <Text style={styles.tileValue}>{t.home.hoursMinutes(weekMinutes)}</Text>
            </View>
            <View style={styles.tile}>
              <Text style={styles.tileLabel}>{t.home.chaptersStrong}</Text>
              <Text style={styles.tileValue}>
                {strong?.n ?? 0} <Text style={styles.tileOf}>{t.home.of(strong?.of ?? 0)}</Text>
              </Text>
            </View>
          </View>
        </>
      ) : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  topRight: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  flex: { flex: 1, minWidth: 0 },
  top: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingTop: 8 },
  date: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13 },
  hello: { marginTop: 2, color: colors.text, fontFamily: fonts.display, fontSize: 28, letterSpacing: -0.8 },
  offline: {
    color: colors.textMuted,
    fontFamily: fonts.bodyBold,
    fontSize: 13,
    backgroundColor: '#EEF3F4',
    borderRadius: 14,
    padding: 12,
    overflow: 'hidden',
  },
  certs: { backgroundColor: colors.primary },
  qotd: { backgroundColor: colors.indigo },
  tip: { borderRadius: 26, backgroundColor: colors.primaryDeep, padding: 20, flexDirection: 'row', gap: 14, alignItems: 'flex-start' },
  tipIcon: { width: 40, height: 40, borderRadius: 14, backgroundColor: colors.gold, alignItems: 'center', justifyContent: 'center' },
  tipLabel: { marginBottom: 4, color: colors.gold, fontFamily: fonts.display, fontSize: 12 },
  tipText: { color: '#fff', fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  tipMore: { marginTop: 6, color: colors.gold, fontFamily: fonts.strong, fontSize: 13 },
  planHead: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between', marginTop: 6 },
  h2: { color: colors.text, fontFamily: fonts.heading, fontSize: 18 },
  meta: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13 },
  tasks: { gap: 10 },
  task: { flexDirection: 'row', alignItems: 'center', gap: 14, padding: 14, borderRadius: 22 },
  taskIdle: { backgroundColor: colors.surface, borderWidth: 1, borderColor: '#DDE7E8' },
  taskNow: {
    backgroundColor: colors.primary,
    shadowColor: colors.primary,
    shadowOpacity: 0.28,
    shadowRadius: 14,
    shadowOffset: { width: 0, height: 12 },
    elevation: 4,
  },
  icon: { width: 44, height: 44, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  taskTitle: { color: colors.text, fontFamily: fonts.strong, fontSize: 15 },
  white: { color: '#fff', fontFamily: fonts.display },
  struck: { color: colors.textMuted, textDecorationLine: 'line-through' },
  taskSub: { marginTop: 2, color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  taskSubNow: { color: '#CFE6E6' },
  tiles: { flexDirection: 'row', gap: 10 },
  tile: {
    flex: 1,
    borderRadius: 22,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: '#DDE7E8',
    paddingVertical: 14,
    paddingHorizontal: 16,
  },
  tileLabel: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 12 },
  tileValue: { marginTop: 4, color: colors.text, fontFamily: fonts.display, fontSize: 24 },
  tileOf: { color: colors.textMuted, fontSize: 15 },
});
