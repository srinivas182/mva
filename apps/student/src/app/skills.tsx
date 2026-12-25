import { router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { colors, radius, type SkillExam, type SkillFocus, type SkillsOverview } from '@mva/shared';
import { LogoRing } from '@/components/brand';
import { PromiseCard } from '@/components/PromiseCard';
import { Button, Card, ErrorText, Field, Lead, Loading, Page, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const S = t.skills;

function focusText(f: SkillFocus | null): string | null {
  if (!f) return null;
  if (f.kind === 'misses') return S.focusMisses(f.pattern, f.wrong, f.of);
  if (f.kind === 'unmet') return S.focusUnmet(f.pattern);
  return S.focusClimb(f.level);
}

/** Sprint 17B: the student's own skill score per chapter, readiness, likely score range and dream-college goal. No ranks. */
/** Sprint 19E: a repeater may share last year's score; only they see it, beside this year's range. */
function LastScoreCard({ last, onSave }: { last: { score: number; year: number | null } | null; onSave: (n: number | null) => void }) {
  const [value, setValue] = useState(last ? String(last.score) : '');
  const n = Number(value);
  const valid = value === '' || (Number.isInteger(n) && n >= 0 && n <= 720);
  return (
    <Card>
      <Text style={styles.lastTitle}>{S.lastTitle}</Text>
      <Text style={styles.lastLead}>{last ? S.lastShown(last.score) : S.lastLead}</Text>
      <Field label={S.lastLabel} value={value} onChangeText={setValue} keyboardType="number-pad" error={valid ? null : S.lastInvalid} />
      <Button title={S.lastSave} kind="secondary" disabled={!valid} onPress={() => onSave(value === '' ? null : n)} />
    </Card>
  );
}

export default function Skills() {
  const { api } = useSession();
  const [data, setData] = useState<SkillsOverview | null>(null);
  const [error, setError] = useState<string | null>(null);
  const load = useCallback(() => api.skills().then(setData, () => setError(t.common.offline)), [api]);
  useEffect(() => {
    load();
  }, [load]);

  if (!data) return <Page>{error ? <ErrorText>{error}</ErrorText> : <Loading />}</Page>;

  return (
    <Page>
      <Title>{S.title}</Title>
      <Lead muted>{S.lead}</Lead>
      {data.exams.map((e) => (
        <ExamBlock key={e.exam.code} exam={e} data={data} onGoal={(id) => api.setGoal(id).then(load)} />
      ))}
      {data.repeater ? (
        <LastScoreCard
          last={data.last ?? null}
          onSave={(n) => api.setLastScore(n, new Date().getFullYear() - (new Date().getMonth() < 6 ? 1 : 0)).then(load)}
        />
      ) : null}
      <PromiseCard api={api} />
    </Page>
  );
}

function ExamBlock({ exam, data, onGoal }: { exam: SkillExam; data: SkillsOverview; onGoal: (id: number | null) => void }) {
  const [picking, setPicking] = useState(false);
  const targets = data.targets.filter((x) => x.exam_id === exam.exam.id);
  const practised = exam.chapters.some((c) => c.answers > 0);
  const chapters = [...exam.chapters].sort((a, b) => b.answers - a.answers || a.score - b.score);

  return (
    <View style={styles.block}>
      <Card style={styles.hero}>
        <LogoRing size={64} glow progress={exam.readiness / 100} />
        <View style={styles.flex}>
          <Text style={styles.kicker}>
            {exam.exam.name} · {S.readiness}
          </Text>
          <Text style={styles.big}>
            {exam.readiness} <Text style={styles.small}>{S.outOf}</Text>
          </Text>
          {exam.answered < 60 ? <Text style={styles.small}>{S.early}</Text> : null}
          {exam.readiness_change > 0 ? <Text style={styles.up}>{S.up(exam.readiness_change)}</Text> : null}
          {exam.readiness_change < 0 ? <Text style={styles.small}>{S.down(-exam.readiness_change)}</Text> : null}
          {exam.predicted.ready ? (
            <>
              <Text style={styles.body}>{S.range(exam.predicted.low, exam.predicted.high, exam.predicted.max)}</Text>
              <Text style={styles.small}>{exam.predicted.basis === 'mocks' ? S.fromMocks(exam.predicted.mocks) : S.rough}</Text>
            </>
          ) : (
            <Text style={styles.small}>{S.rangeLater}</Text>
          )}
        </View>
      </Card>

      {targets.length || exam.goal ? (
        <Card>
          <Text style={styles.heading}>{S.goalTitle}</Text>
          {exam.goal ? (
            <>
              <Text style={styles.body}>
                {exam.goal.reached
                  ? S.goalReached(exam.goal.target.name)
                  : S.goalGap(
                      exam.goal.gap_low,
                      exam.goal.gap_high,
                      exam.goal.target.name,
                      exam.goal.target.closing_score,
                      exam.goal.target.year,
                    )}
              </Text>
              {exam.goal.best_chapters.map((c) => (
                <Text key={c.chapter} style={styles.small}>
                  {S.worth(c.chapter, c.worth)} {focusText(c.focus) ?? ''}
                </Text>
              ))}
            </>
          ) : (
            <Text style={styles.small}>{S.goalNone}</Text>
          )}
          {targets.length ? (
            <Pressable accessibilityRole="button" onPress={() => setPicking(!picking)} style={styles.link}>
              <Text style={styles.linkText}>{S.goalPick}</Text>
            </Pressable>
          ) : null}
          {picking
            ? targets.map((x) => (
                <Pressable
                  key={x.id}
                  accessibilityRole="radio"
                  accessibilityState={{ selected: data.target_id === x.id }}
                  onPress={() => {
                    setPicking(false);
                    onGoal(x.id);
                  }}
                  style={[styles.option, data.target_id === x.id && styles.optionOn]}
                >
                  <Text style={styles.body}>
                    {x.name} · {x.category} · {x.closing_score} ({x.year})
                  </Text>
                </Pressable>
              ))
            : null}
        </Card>
      ) : null}

      {!practised ? <Lead muted>{S.empty}</Lead> : null}
      {chapters.map((c) => (
        <Card key={c.unit_id}>
          <View style={styles.row}>
            <View style={styles.flex}>
              <Text style={styles.heading}>{c.chapter}</Text>
              <Text style={styles.small}>
                {c.subject}
                {c.patterns ? ` · ${S.types(c.patterns_met, c.patterns)}` : ''}
                {c.answers === 0 ? ` · ${S.notStarted}` : ''}
              </Text>
            </View>
            <Text style={styles.score}>
              {(c.score10 ?? c.score / 10).toFixed(1)}
              <Text style={styles.small}> {S.outOf10}</Text>
            </Text>
          </View>
          <View style={styles.bar} accessibilityLabel={`${(c.score10 ?? c.score / 10).toFixed(1)} out of 10`}>
            <View style={[styles.fill, { width: `${Math.max(2, c.score)}%` }]} />
          </View>
          {c.change >= 5 ? <Text style={styles.up}>{S.up10((c.change / 10).toFixed(1))}</Text> : null}
          {focusText(c.focus) ? <Text style={styles.body}>{focusText(c.focus)}</Text> : null}
          {c.stale ? <Text style={styles.small}>{S.stale}</Text> : null}
          <Pressable
            accessibilityRole="button"
            onPress={() =>
              router.push({
                pathname: '/practice',
                params: c.stale ? { unit: String(c.unit_id), kind: 'revise' } : { unit: String(c.unit_id) },
              })
            }
            style={styles.link}
          >
            <Text style={styles.linkText}>{c.stale ? S.refresh : S.practise}</Text>
          </Pressable>
        </Card>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  lastTitle: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  lastLead: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  block: { gap: 12, width: '100%' },
  hero: { flexDirection: 'row', gap: 16, alignItems: 'center' },
  flex: { flex: 1, gap: 4 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  kicker: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13 },
  big: { color: colors.text, fontFamily: fonts.heading, fontSize: 40 },
  heading: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  body: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  up: { color: colors.primary, fontFamily: fonts.bodyBold, fontSize: 13 },
  score: { color: colors.primary, fontFamily: fonts.heading, fontSize: 28 },
  bar: { height: 8, borderRadius: 4, backgroundColor: '#E3EEEE', overflow: 'hidden' },
  fill: { height: 8, borderRadius: 4, backgroundColor: colors.lagoon },
  link: { alignSelf: 'flex-start', paddingVertical: 8 },
  linkText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14, textDecorationLine: 'underline' },
  option: { padding: 12, borderRadius: radius.md, borderWidth: 1, borderColor: '#D5E3E3', marginTop: 6 },
  optionOn: { borderColor: colors.primary, backgroundColor: '#E8F5F4' },
});
