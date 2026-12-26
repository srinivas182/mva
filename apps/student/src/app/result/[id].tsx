import { ApiError, colors, type TestAnalysis } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { LogoRing } from '@/components/brand';
import { Button, Card, ErrorText, Lead, Loading, Page } from '@/components/ui';
import { AiNote } from '@/components/AiNote';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const R = t.result;

/**
 * The result, the moment a test is submitted: marks and the change since last time (never a rank),
 * marks lost to wrong answers, each subject, the chapters to fix next (now in the plan), where
 * time went, easy marks left behind, and Gargi's words.
 */
export default function Result() {
  const { api } = useSession();
  const { id } = useLocalSearchParams<{ id: string }>();
  const [data, setData] = useState<{ title: string; analysis: TestAnalysis } | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api.test(Number(id)).then(
      (r) => (r.analysis ? setData({ title: r.test.title, analysis: r.analysis }) : router.replace({ pathname: '/exam', params: { id } })),
      (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
    );
  }, [api, id]);

  const back = () => router.replace('/tests');
  if (!data)
    return error ? (
      <Page footer={<Button title={R.back} onPress={back} />}>
        <ErrorText>{error}</ErrorText>
      </Page>
    ) : (
      <Loading />
    );

  const a = data.analysis;
  const tt = a.totals;
  const cheer = a.change === null ? R.cheerFirst : a.change >= 0 ? R.cheerUp : R.cheerDown;
  const maxBar = Math.max(1, ...a.trend.map((x) => x.max));

  return (
    <Page
      band={
        <View style={styles.band}>
          <Text style={styles.kicker} numberOfLines={1}>
            {data.title}
          </Text>
          <View style={styles.scoreRow}>
            <LogoRing size={64} glow progress={Math.max(0, tt.score) / Math.max(1, tt.max_score)} />
            <View style={styles.flex}>
              <Text accessibilityRole="header" style={styles.score}>
                {R.marks(tt.score, tt.max_score)}
              </Text>
              {a.change !== null ? (
                <Text style={[styles.change, a.change < 0 && styles.changeDown]}>{t.tests.change(a.change)}</Text>
              ) : null}
            </View>
          </View>
          <View style={styles.tiles}>
            {[
              [R.right, tt.right, '#3DDC84'],
              // Sprint 21F (walkthrough): partial marks count as their own tile, so the tiles add up.
              ...(tt.partial ? [[R.partialTile, tt.partial, '#F2B233']] : []),
              [R.wrong, tt.wrong, '#FF8A65'],
              [R.blank, tt.blank, '#A9C3C5'],
            ].map(([label, n, c]) => (
              <View key={String(label)} style={styles.tile}>
                <Text style={[styles.tileValue, { color: String(c) }]}>{n}</Text>
                <Text style={styles.tileLabel}>{label}</Text>
              </View>
            ))}
          </View>
        </View>
      }
      footer={
        <View style={styles.footerRow}>
          <Pressable accessibilityRole="button" onPress={back} style={styles.ghost}>
            <Text style={styles.ghostText}>{R.back}</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            onPress={() => router.push({ pathname: '/review/[id]', params: { id } })}
            style={styles.primary}
          >
            <Text style={styles.primaryText}>{R.review}</Text>
          </Pressable>
        </View>
      }
    >
      <Text style={styles.cheer}>{cheer}</Text>
      {a.to_fix.length && a.totals.max_score > 0 && a.totals.score / a.totals.max_score < 0.4 ? (
        // Learner walkthrough (Sprint 17): after a hard test, Gargi hands the student one clear next step.
        <Card>
          <Text style={styles.mentorTitle}>{R.mentorTitle}</Text>
          <Lead>{R.mentor(a.to_fix[0].title ?? '')}</Lead>
          <Button
            title={R.fixUp}
            onPress={() => router.push({ pathname: '/practice', params: { unit: String(a.to_fix[0].unit_id), kind: 'revise' } })}
          />
        </Card>
      ) : null}
      {a.exam_day ? <Lead>{R.examDayCheer}</Lead> : null}
      {a.late ? <Lead muted>{R.late}</Lead> : null}
      {a.slips && a.slips.two_marks + a.slips.faint > 0 ? <Lead muted>{R.slips(a.slips.two_marks, a.slips.faint)}</Lead> : null}

      {a.readiness ? (
        <Card>
          <Text style={styles.h}>{R.readiness}</Text>
          <Lead muted>{R.readinessLead}</Lead>
          {a.readiness.well ? <Text style={styles.small}>{a.readiness.well}</Text> : null}
          {a.readiness.accuracy_early !== null && a.readiness.accuracy_late !== null ? (
            <Text style={styles.small}>{R.early(a.readiness.accuracy_early, a.readiness.accuracy_late)}</Text>
          ) : null}
          {a.readiness.time.some((x) => x.minutes > 0)
            ? a.readiness.time.map((x) => (
                <Text key={x.subject} style={styles.small}>
                  {R.timeLine(x.subject, x.minutes, x.share)}
                </Text>
              ))
            : null}
          {a.readiness.marked_blank ? <Text style={styles.small}>{R.markedBlank(a.readiness.marked_blank)}</Text> : null}
          {a.readiness.fixes.length ? (
            <>
              <Text style={styles.h}>{R.fixes}</Text>
              {a.readiness.fixes.map((f) => (
                <Text key={f} style={styles.small}>
                  • {f}
                </Text>
              ))}
            </>
          ) : null}
        </Card>
      ) : null}

      {a.marks_lost_to_wrong > 0 ? (
        <Card>
          <Text style={styles.h}>{R.lost(a.marks_lost_to_wrong)}</Text>
          <Lead muted>{a.guessing ? R.guessing : R.lostLead}</Lead>
        </Card>
      ) : null}

      {a.next_paper ? (
        <Card>
          <Text style={styles.h}>{R.nextPaper}</Text>
          <Lead muted>{a.next_paper.line}</Lead>
          <Button
            title={R.startPaper2}
            onPress={() =>
              router.push({
                pathname: '/exam',
                params: { kind: a.next_paper!.kind, exam: String(a.next_paper!.exam_id), paper: String(a.next_paper!.paper) },
              })
            }
          />
        </Card>
      ) : null}

      {/* Sprint 21A/B: marks by answer format, and the one-or-more risk report (JEE Advanced). */}
      {a.formats && a.formats.length > 1 ? (
        <Card>
          <Text style={styles.h}>{R.formats}</Text>
          {a.formats.map((f) => (
            <View key={f.format} style={styles.fixRow}>
              <Text style={styles.fixTitle}>{R.formatName(f.format)}</Text>
              <Text style={styles.small}>
                {R.marks(f.marks, f.max)} · {R.right} {f.right}
                {f.partial ? ` · ${R.partial} ${f.partial}` : ''} · {R.wrong} {f.wrong} · {R.blank} {f.blank}
              </Text>
            </View>
          ))}
        </Card>
      ) : null}
      {a.risk ? (
        <Card>
          <Text style={styles.h}>{R.risk}</Text>
          <Text style={styles.small}>{R.riskLine(a.risk.full, a.risk.questions, a.risk.marks_lost, a.risk.marks_left)}</Text>
          <Lead muted>{a.risk.tip}</Lead>
        </Card>
      ) : null}

      <Card>
        <Text style={styles.h}>{R.subjects}</Text>
        {a.subjects.map((s) => (
          <View key={s.subject} style={styles.subject}>
            <View style={styles.subjectHead}>
              <Text style={styles.subjectName}>{s.subject}</Text>
              <Text style={styles.subjectMarks}>{R.marks(s.marks, s.max)}</Text>
            </View>
            <View style={styles.stack}>
              <View style={[styles.seg, { flex: Math.max(0.001, s.right), backgroundColor: colors.success }]} />
              <View style={[styles.seg, { flex: Math.max(0.001, s.wrong), backgroundColor: '#E8613C' }]} />
              <View style={[styles.seg, { flex: Math.max(0.001, s.blank), backgroundColor: '#D5E3E4' }]} />
            </View>
            <Text style={styles.small}>
              {R.right} {s.right} · {R.wrong} {s.wrong} · {R.blank} {s.blank}
            </Text>
          </View>
        ))}
      </Card>

      {a.to_fix.length > 0 ? (
        <Card>
          <Text style={styles.h}>{R.toFix}</Text>
          {a.planned && a.planned.length > 0 ? <Lead muted>{R.toFixLead}</Lead> : null}
          {a.to_fix.map((c) => (
            <View key={c.unit_id} style={styles.fixRow}>
              <Text style={styles.fixTitle}>{c.title}</Text>
              <Text style={styles.small}>
                {R.wrong} {c.wrong} · {R.blank} {c.blank}
              </Text>
            </View>
          ))}
        </Card>
      ) : null}

      {a.time_sinks.length > 0 || a.easy_missed.length > 0 ? (
        <Card>
          <Text style={styles.h}>{R.timeSinks}</Text>
          {a.time_sinks.length > 0 ? <Lead muted>{R.timeSinksLead(a.time_sinks.map((x) => x.position).join(', '))}</Lead> : null}
          {a.easy_missed.length > 0 ? (
            <Lead muted>
              {R.easyMissed(
                a.easy_missed
                  .slice(0, 10)
                  .map((x) => x.position)
                  .join(', '),
              )}
            </Lead>
          ) : null}
        </Card>
      ) : null}

      {a.trend.length > 1 ? (
        <Card>
          <Text style={styles.h}>{R.trend}</Text>
          <View style={styles.trend} accessibilityLabel={a.trend.map((x) => `${x.score}/${x.max}`).join(', ')}>
            {a.trend.map((x) => (
              <View key={x.id} style={styles.trendCol}>
                <Text style={styles.trendValue}>{x.score}</Text>
                <View style={[styles.trendBar, { height: Math.max(4, (Math.max(0, x.score) / maxBar) * 90) }]} />
              </View>
            ))}
          </View>
        </Card>
      ) : null}
      <AiNote />
    </Page>
  );
}

const styles = StyleSheet.create({
  mentorTitle: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  flex: { flex: 1 },
  band: { gap: 16, width: '100%' },
  kicker: { color: '#8FB3B6', fontFamily: fonts.strong, fontSize: 13 },
  scoreRow: { flexDirection: 'row', alignItems: 'center', gap: 16 },
  score: { color: '#fff', fontFamily: fonts.display, fontSize: 36, letterSpacing: -1 },
  change: { color: '#3DDC84', fontFamily: fonts.strong, fontSize: 14 },
  changeDown: { color: '#FFC9A8' },
  tiles: { flexDirection: 'row', gap: 8 },
  tile: { flex: 1, padding: 12, borderRadius: 16, backgroundColor: '#0F2C38', gap: 2 },
  tileValue: { fontFamily: fonts.display, fontSize: 22 },
  tileLabel: { color: '#A9C3C5', fontFamily: fonts.strong, fontSize: 12 },
  cheer: {
    padding: 14,
    borderRadius: 16,
    backgroundColor: '#FFF3D6',
    color: '#6B4A00',
    fontFamily: fonts.bodyBold,
    fontSize: 15,
    lineHeight: 22,
    overflow: 'hidden',
  },
  h: { color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  subject: { gap: 6, paddingVertical: 6 },
  subjectHead: { flexDirection: 'row', justifyContent: 'space-between' },
  subjectName: { color: colors.text, fontFamily: fonts.strong, fontSize: 15 },
  subjectMarks: { color: colors.primary, fontFamily: fonts.heading, fontSize: 15 },
  stack: { flexDirection: 'row', height: 10, borderRadius: 6, overflow: 'hidden', backgroundColor: '#EEF3F4' },
  seg: { height: 10 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  fixRow: { gap: 2, paddingVertical: 8, borderTopWidth: 1, borderTopColor: colors.border },
  fixTitle: { color: colors.text, fontFamily: fonts.strong, fontSize: 15 },
  trend: { flexDirection: 'row', alignItems: 'flex-end', gap: 10, height: 120, paddingTop: 8 },
  trendCol: { flex: 1, alignItems: 'center', gap: 4, justifyContent: 'flex-end' },
  trendValue: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 12 },
  trendBar: { width: '70%', borderRadius: 6, backgroundColor: colors.lagoon },
  footerRow: { flexDirection: 'row', gap: 10, width: '100%' },
  ghost: { flex: 1, height: 56, borderRadius: 999, borderWidth: 1, borderColor: '#C7D8DA', alignItems: 'center', justifyContent: 'center' },
  ghostText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
  primary: {
    flex: 1.3,
    height: 56,
    borderRadius: 999,
    backgroundColor: colors.primaryDeep,
    alignItems: 'center',
    justifyContent: 'center',
  },
  primaryText: { color: '#fff', fontFamily: fonts.display, fontSize: 15 },
});
