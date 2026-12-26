import type { DrillCard } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { AiNote } from '@/components/AiNote';
import { Button, Card, ErrorText, Lead, Loading, Page, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { TermText } from '@/components/Terms';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const D = t.drills;

/** Sprint 18D: spot the trap and be the examiner — eight quick cards, instant feedback, nothing scored. */
export default function Drills() {
  const { api } = useSession();
  const { unit } = useLocalSearchParams<{ unit?: string }>();
  const [cards, setCards] = useState<DrillCard[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [idx, setIdx] = useState(0);
  const [picked, setPicked] = useState<number | null>(null);
  const [spotted, setSpotted] = useState(0);
  const fetchDeck = useCallback(
    () =>
      api.drills(unit ? Number(unit) : undefined).then(
        (r) => {
          setIdx(0);
          setPicked(null);
          setSpotted(0);
          setCards(r.cards);
        },
        () => setError(t.common.offline),
      ),
    [api, unit],
  );
  useEffect(() => {
    fetchDeck();
  }, [fetchDeck]);
  const load = () => {
    setCards(null);
    fetchDeck();
  };

  if (!cards) return <Page>{error ? <ErrorText>{error}</ErrorText> : <Loading />}</Page>;
  if (cards.length === 0)
    return (
      <Page>
        <Title>{D.title}</Title>
        <Lead muted>{D.empty}</Lead>
      </Page>
    );
  if (idx >= cards.length)
    return (
      <Page>
        <Title>{D.title}</Title>
        <Lead>{D.finished(spotted, cards.length)}</Lead>
        <Button title={D.again} onPress={load} />
      </Page>
    );

  const card = cards[idx];
  const answered = picked !== null;
  const right = answered && card.choices[picked].correct;
  return (
    <Page>
      <Title>{D.title}</Title>
      <Lead muted>{D.lead}</Lead>
      <Text style={styles.count}>{D.card(idx + 1, cards.length)}</Text>
      <Card>
        <Text style={styles.kind}>{card.kind === 'trap' ? D.trap : D.examiner}</Text>
        <Text style={styles.stem}>
          <TermText text={card.stem} />
        </Text>
        <Text style={styles.prompt} accessibilityRole="header">
          {card.prompt}
        </Text>
        <View style={styles.choices} accessibilityRole="radiogroup">
          {card.choices.map((c, i) => (
            <Pressable
              key={i}
              accessibilityRole="radio"
              accessibilityState={{ checked: picked === i, disabled: answered }}
              disabled={answered}
              onPress={() => {
                setPicked(i);
                if (c.correct) setSpotted(spotted + 1);
              }}
              style={[styles.choice, answered && c.correct && styles.right, answered && picked === i && !c.correct && styles.wrong]}
            >
              <Text style={styles.choiceText}>{c.text}</Text>
            </Pressable>
          ))}
        </View>
        {answered ? (
          <View style={styles.after} accessibilityLiveRegion="polite">
            <Text style={styles.verdict}>{right ? D.right : card.kind === 'trap' ? D.notQuite : D.notQuiteType}</Text>
            <Text style={styles.explain}>{card.explain}</Text>
            {card.concept ? (
              <Text style={styles.concept}>
                <Text style={styles.keyIdea}>{D.keyIdea}: </Text>
                {card.concept}
              </Text>
            ) : null}
            <AiNote />
            <Button
              title={idx + 1 < cards.length ? D.next : D.done}
              onPress={() => {
                setIdx(idx + 1);
                setPicked(null);
              }}
            />
          </View>
        ) : null}
      </Card>
    </Page>
  );
}

const styles = StyleSheet.create({
  count: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13, marginTop: spacing.sm },
  kind: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 13 },
  stem: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22, marginTop: 6 },
  prompt: { color: colors.text, fontFamily: fonts.heading, fontSize: 16, lineHeight: 22, marginTop: spacing.md },
  choices: { gap: 8, marginTop: spacing.sm },
  choice: { borderWidth: 1, borderColor: '#D5E3E3', borderRadius: radius.md, padding: 12 },
  right: { borderColor: '#1F8A5B', backgroundColor: '#E7F5EE' },
  wrong: { borderColor: '#C4603A', backgroundColor: '#FBEDE6' },
  choiceText: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 21 },
  after: { marginTop: spacing.md, gap: 8 },
  verdict: { color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  explain: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  keyIdea: { fontFamily: fonts.strong, color: colors.text },
  concept: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
});
