import { ApiError, type ClassTest, colors, type ExamDay, radius, spacing, type TestHub } from '@mva/shared';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ExamDayCard } from '@/components/ExamDayCard';
import { Button, Card, ErrorText, HeroLead, HeroTitle, Label, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { clock } from '@/lib/examState';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const T = t.tests;

/** Tests and mocks: what can be taken for each exam, the test in progress, and past results. */
export default function Tests() {
  const { api } = useSession();
  const [hub, setHub] = useState<TestHub | null>(null);
  const [error, setError] = useState<string | null>(null);
  const tourDone = useLocalSearchParams<{ tour?: string }>().tour === 'done';
  const [classTests, setClassTests] = useState<ClassTest[]>([]);
  const [examDays, setExamDays] = useState<ExamDay[]>([]);

  useFocusEffect(
    useCallback(() => {
      api.tests().then(setHub, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
      api.examDays().then(
        (r) => setExamDays(r.exam_days),
        () => undefined,
      );
      api.classTests().then(
        (r) => setClassTests(r.tests.filter((c) => c.state !== 'closed' || c.done)),
        () => undefined,
      );
    }, [api]),
  );

  return (
    <Screen
      hero={
        <>
          <HeroTitle>{T.title}</HeroTitle>
          <HeroLead>{T.lead}</HeroLead>
        </>
      }
      footer={
        <Button
          title={t.practice.back}
          kind="secondary"
          onPress={() => (router.canGoBack() ? router.back() : router.replace('/practise'))}
        />
      }
    >
      {error ? <ErrorText>{error}</ErrorText> : null}
      {tourDone ? (
        <Card>
          <Lead>{T.tourDone}</Lead>
        </Card>
      ) : null}
      {examDays.map((d) => (
        <ExamDayCard key={d.id} day={d} />
      ))}
      {classTests.length ? <Label>{T.classTests}</Label> : null}
      {classTests.map((c) => {
        const go = c.done
          ? () => router.push({ pathname: '/result/[id]', params: { id: String(c.attempt_id) } })
          : c.state === 'open'
            ? () => router.push({ pathname: '/exam', params: c.attempt_id ? { id: String(c.attempt_id) } : { classTest: String(c.id) } })
            : undefined;
        return (
          <Pressable
            key={`c${c.id}`}
            accessibilityRole="button"
            disabled={!go}
            onPress={go}
            style={[styles.kind, c.state === 'open' && !c.done ? styles.resume : null]}
          >
            <View style={styles.flex}>
              <Text style={styles.title}>{c.title}</Text>
              <Text style={styles.small}>{T.classWindow(c.batch, c.opens_at, c.closes_at, c.state)}</Text>
            </View>
            <Text style={styles.go}>{c.done ? T.seeResult : c.state === 'open' ? T.startNow : T.soon}</Text>
          </Pressable>
        );
      })}
      <Pressable accessibilityRole="button" onPress={() => router.push('/lab')} style={styles.kind}>
        <View style={styles.flex}>
          <Text style={styles.title}>{T.lab}</Text>
          <Text style={styles.small}>{T.labLead}</Text>
        </View>
        <Text style={styles.go}>{T.startNow}</Text>
      </Pressable>
      <Pressable accessibilityRole="button" onPress={() => router.push('/paper')} style={styles.kind}>
        <View style={styles.flex}>
          <Text style={styles.title}>{T.paper}</Text>
          <Text style={styles.small}>{T.paperLead}</Text>
        </View>
        <Text style={styles.go}>{T.startNow}</Text>
      </Pressable>
      <Pressable accessibilityRole="button" onPress={() => router.push({ pathname: '/exam', params: { tour: '1' } })} style={styles.kind}>
        <View style={styles.flex}>
          <Text style={styles.title}>{T.tour}</Text>
          <Text style={styles.small}>{T.tourLead}</Text>
        </View>
        <Text style={styles.go}>{T.startNow}</Text>
      </Pressable>
      {hub?.in_progress.map((p) => (
        <Pressable
          key={p.id}
          accessibilityRole="button"
          onPress={() => router.push({ pathname: '/exam', params: { id: String(p.id) } })}
          style={[styles.kind, styles.resume]}
        >
          <View style={styles.flex}>
            <Text style={styles.title}>{p.title}</Text>
            {/* Sprint 25F: past its time the paper is sent on opening, so say that instead of "0:00 left". */}
            <Text style={styles.small}>{p.seconds_left > 0 ? T.left(clock(p.seconds_left)) : T.timeUp}</Text>
          </View>
          <Text style={styles.go}>{p.seconds_left > 0 ? T.resume : T.finish}</Text>
        </Pressable>
      ))}
      {hub?.exams.map((e) => (
        <View key={e.id} style={styles.group}>
          {hub.exams.length > 1 ? <Label>{e.name}</Label> : null}
          {e.kinds.map((k) => (
            <Pressable
              key={`${k.kind}-${k.paper ?? 0}`}
              accessibilityRole="button"
              accessibilityState={{ disabled: !k.ready }}
              disabled={!k.ready}
              onPress={() =>
                router.push({
                  pathname: '/exam',
                  params: { kind: k.kind, exam: String(e.id), ...(k.paper ? { paper: String(k.paper) } : {}) },
                })
              }
              style={[styles.kind, !k.ready && styles.off]}
            >
              <View style={styles.flex}>
                <Text style={styles.title}>{k.paper ? T.paperKind(T.kinds[k.kind], k.paper) : T.kinds[k.kind]}</Text>
                <Text style={styles.small}>
                  {k.ready && k.questions && k.minutes
                    ? `${T.kindLead[k.kind]} · ${T.meta(k.questions, k.minutes)}`
                    : k.reason === 'weekly_not_ready'
                      ? T.weeklyLater
                      : T.preparing}
                </Text>
              </View>
              {k.ready ? <Text style={styles.go}>{T.start}</Text> : null}
            </Pressable>
          ))}
        </View>
      ))}
      <View style={styles.group}>
        <Label>{T.history}</Label>
        <Lead muted>{hub && hub.history.length === 0 ? T.none : T.historyLead}</Lead>
        {hub?.history.map((h) => (
          <Pressable
            key={h.id}
            accessibilityRole="button"
            onPress={() => router.push({ pathname: '/result/[id]', params: { id: String(h.id) } })}
            style={styles.row}
          >
            <View style={styles.flex}>
              <Text style={styles.title}>{h.title}</Text>
              <Text style={styles.small}>
                {h.date}
                {h.change !== null ? ` · ${T.change(h.change)}` : ''}
              </Text>
            </View>
            <Text style={styles.score}>{t.result.marks(h.score, h.max)}</Text>
          </Pressable>
        ))}
      </View>
      {hub && hub.exams.length === 0 ? (
        <Card>
          <Lead>{T.notReady}</Lead>
        </Card>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1, gap: 2 },
  group: { gap: spacing.sm },
  kind: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: spacing.lg,
    borderRadius: radius.lg,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.surface,
  },
  resume: { borderColor: colors.gold },
  off: { opacity: 0.55 },
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 15 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  go: {
    color: '#fff',
    backgroundColor: colors.primaryDeep,
    fontFamily: fonts.strong,
    fontSize: 13,
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderRadius: 99,
    overflow: 'hidden',
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: spacing.lg,
    borderRadius: radius.lg,
    backgroundColor: colors.surface,
  },
  score: { color: colors.primary, fontFamily: fonts.display, fontSize: 16 },
});
