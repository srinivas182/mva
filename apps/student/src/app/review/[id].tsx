import { ApiError, colors, type TestReviewItem } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { MarkingCoachCard, MatchListsView } from '@/components/practice/AdvancedParts';
import { SolveVideoButton } from '@/components/SolveVideo';
import { ReportButton } from '@/components/ReportButton';
import { Button, ErrorText, HeroTitle, Loading, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const R = t.result;

/** Every question of a submitted test: your answer, the right one, marks, the solution and "why not". */
export default function Review() {
  const { api } = useSession();
  const { id } = useLocalSearchParams<{ id: string }>();
  const [items, setItems] = useState<TestReviewItem[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api.testReview(Number(id)).then(
      (r) => setItems(r.questions),
      (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
    );
  }, [api, id]);

  if (!items) return error ? <ErrorText>{error}</ErrorText> : <Loading />;

  return (
    <Screen hero={<HeroTitle>{R.reviewTitle}</HeroTitle>} footer={<Button title={R.back} onPress={() => router.back()} />}>
      {items.map((q) => {
        const right = Array.isArray(q.answer) ? q.answer.join(', ') : String(q.answer.value);
        const yours = q.yours === null ? R.leftBlank : R.yours(Array.isArray(q.yours) ? q.yours.join(', ') : String(q.yours));
        return (
          <View
            key={q.position}
            style={[styles.item, q.correct === true ? styles.right : q.partial ? styles.part : q.correct === false ? styles.wrong : null]}
          >
            <View style={styles.head}>
              <Text style={styles.pos}>{t.exam.question(q.position)}</Text>
              <Text style={[styles.marks, q.marks < 0 && styles.marksDown]}>{R.marksFor(q.marks)}</Text>
            </View>
            {q.kind ? <Text style={styles.small}>{t.practice.kind(q.kind)}</Text> : null}
            <Text style={styles.stem}>{q.stem}</Text>
            {q.lists ? <MatchListsView lists={q.lists} /> : null}
            <Text style={styles.answer}>{t.practice.answerWas(right)}</Text>
            <Text style={styles.small}>{yours}</Text>
            {q.marking_coach && q.yours !== null ? <MarkingCoachCard coach={q.marking_coach} /> : null}
            {q.options
              .filter((o) => o.why_not && (o.chosen || q.correct !== true))
              .map((o) => (
                <Text key={o.label} style={styles.why}>
                  <Text style={styles.whyLabel}>{t.practice.whyNot(o.label)} </Text>
                  {o.why_not}
                </Text>
              ))}
            {q.solution.map((s, i) => (
              <Text key={i} style={styles.step}>
                {i + 1}. {s}
              </Text>
            ))}
            {q.solution.length ? <SolveVideoButton load={() => api.testQuestionScene(Number(id), q.question_id)} /> : null}
            <ReportButton kind="question" id={q.question_id} />
          </View>
        );
      })}
    </Screen>
  );
}

const styles = StyleSheet.create({
  item: { gap: 6, padding: 16, borderRadius: 18, backgroundColor: colors.surface, borderLeftWidth: 4, borderLeftColor: '#D5E3E4' },
  right: { borderLeftColor: colors.success },
  wrong: { borderLeftColor: '#E8613C' },
  part: { borderLeftColor: colors.gold },
  head: { flexDirection: 'row', justifyContent: 'space-between' },
  pos: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13 },
  marks: { color: colors.success, fontFamily: fonts.heading, fontSize: 15 },
  marksDown: { color: '#C2410C' },
  stem: { color: colors.text, fontFamily: fonts.heading, fontSize: 16, lineHeight: 23 },
  answer: { color: colors.success, fontFamily: fonts.strong, fontSize: 14 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  why: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  whyLabel: { color: colors.text, fontFamily: fonts.strong },
  step: { color: colors.text, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
});
