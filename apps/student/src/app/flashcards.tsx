import { ApiError, colors, type Flashcard } from '@mva/shared';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { AccessibilityInfo, Animated, Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { LogoRing } from '@/components/brand';
import { AiNote } from '@/components/AiNote';
import { ReportButton } from '@/components/ReportButton';
import { ShareToGroup } from '@/components/ShareToGroup';
import { Button, Card, ErrorText, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const F = t.flashcards;

function goBack() {
  if (router.canGoBack()) router.back();
  else router.replace('/practise');
}

/** Today's flashcards: tap to turn, then "Knew it" (comes back later) or "Not yet" (tomorrow). No score. */
export default function Flashcards() {
  const { api } = useSession();
  const [cards, setCards] = useState<Flashcard[] | null>(null);
  const [totals, setTotals] = useState({ total: 0, mastered: 0 });
  const [i, setI] = useState(0);
  const [turned, setTurned] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [turn] = useState(() => new Animated.Value(0));

  useEffect(() => {
    api.flashcards().then(
      (r) => {
        setCards(r.cards);
        setTotals({ total: r.total, mastered: r.mastered });
      },
      (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
    );
  }, [api]);

  function flip() {
    const to = turned ? 0 : 1;
    setTurned(!turned);
    AccessibilityInfo.isReduceMotionEnabled().then((reduce) =>
      reduce ? turn.setValue(to) : Animated.timing(turn, { toValue: to, duration: 260, useNativeDriver: true }).start(),
    );
  }

  async function answer(knew: boolean) {
    if (!cards) return;
    const card = cards[i];
    setBusy(true);
    try {
      const r = await api.reviewCard(card.item_id, card.card, knew);
      setTotals((cur) => ({ ...cur, mastered: cur.mastered + (r.box >= 4 && card.box < 4 ? 1 : 0) }));
      setI(i + 1);
      setTurned(false);
      turn.setValue(0);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  if (!cards)
    return error ? (
      <Page footer={<Button title={t.practice.back} onPress={goBack} />}>
        <ErrorText>{error}</ErrorText>
      </Page>
    ) : (
      <Loading />
    );

  const band = (
    <View style={styles.band}>
      <View style={styles.topRow}>
        <Pressable accessibilityRole="button" accessibilityLabel={t.practice.back} onPress={goBack} style={styles.back}>
          <Svg
            width={18}
            height={18}
            viewBox="0 0 24 24"
            fill="none"
            stroke="#fff"
            strokeWidth={2.4}
            strokeLinecap="round"
            strokeLinejoin="round"
          >
            <Path d="M15 6l-6 6 6 6" />
          </Svg>
        </Pressable>
        {i < cards.length ? <Text style={styles.count}>{F.of(i + 1, cards.length)}</Text> : null}
      </View>
      <Text accessibilityRole="header" style={styles.title}>
        {F.title}
      </Text>
      <Text style={styles.lead}>{F.lead}</Text>
    </View>
  );

  if (cards.length === 0)
    return (
      <Page band={band} footer={<Button title={t.practice.back} onPress={goBack} />}>
        <Card>
          <Lead>{F.empty}</Lead>
        </Card>
      </Page>
    );

  if (i >= cards.length)
    return (
      <Page
        band={
          <View style={styles.doneBand}>
            <LogoRing size={72} glow progress={totals.total ? totals.mastered / totals.total : 0} />
            <Text accessibilityRole="header" style={styles.title}>
              {F.doneTitle}
            </Text>
            <Text style={[styles.lead, styles.center]}>{F.done(totals.mastered, totals.total)}</Text>
          </View>
        }
        footer={<Button title={t.practice.back} onPress={goBack} />}
      />
    );

  const card = cards[i];
  const front = turn.interpolate({ inputRange: [0, 0.5, 1], outputRange: [1, 0, 0] });
  const back = turn.interpolate({ inputRange: [0, 0.5, 1], outputRange: [0, 0, 1] });
  const scale = turn.interpolate({ inputRange: [0, 0.5, 1], outputRange: [1, 0.94, 1] });

  return (
    <Page
      band={band}
      footer={
        turned ? (
          <View style={styles.row}>
            <Pressable accessibilityRole="button" disabled={busy} onPress={() => answer(false)} style={styles.notYet}>
              <Text style={styles.notYetText}>{F.notYet}</Text>
            </Pressable>
            <Pressable accessibilityRole="button" disabled={busy} onPress={() => answer(true)} style={styles.knew}>
              <Text style={styles.knewText}>{F.knew}</Text>
            </Pressable>
          </View>
        ) : (
          <Button title={F.tap} onPress={flip} />
        )
      }
    >
      <Pressable accessibilityRole="button" accessibilityHint={F.tap} onPress={flip}>
        <Animated.View style={[styles.card, { transform: [{ scale }] }]}>
          <View style={styles.cardTop}>
            {card.chapter ? <Text style={styles.chapter}>{card.chapter}</Text> : <View />}
            {card.demo ? <Text style={styles.demo}>{F.demo}</Text> : null}
          </View>
          <View style={styles.faces}>
            <Animated.Text style={[styles.front, { opacity: front }]} accessibilityElementsHidden={turned}>
              {card.front}
            </Animated.Text>
            <Animated.Text
              style={[styles.answer, styles.overlay, { opacity: back }]}
              accessibilityElementsHidden={!turned}
              importantForAccessibility={turned ? 'yes' : 'no-hide-descendants'}
            >
              {card.back}
            </Animated.Text>
          </View>
          <View style={styles.boxes} accessibilityElementsHidden>
            {Array.from({ length: 5 }, (_, b) => (
              <View key={b} style={[styles.box, b < card.box && styles.boxOn]} />
            ))}
          </View>
        </Animated.View>
      </Pressable>
      {turned ? <ReportButton key={`${card.item_id}-${card.card}`} kind="flashcard" id={card.item_id} card={card.card} /> : null}
      <AiNote />
      {turned ? <ShareToGroup key={`s${card.item_id}-${card.card}`} itemId={card.item_id} card={card.card} /> : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  band: { gap: 10, width: '100%' },
  doneBand: { alignItems: 'center', gap: 12, paddingTop: 12 },
  topRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  back: { width: 44, height: 44, borderRadius: 14, borderWidth: 1, borderColor: '#23495A', alignItems: 'center', justifyContent: 'center' },
  count: { color: colors.gold, fontFamily: fonts.strong, fontSize: 14 },
  title: { color: '#fff', fontFamily: fonts.display, fontSize: 28, letterSpacing: -0.8 },
  lead: { color: '#A9C3C5', fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  center: { textAlign: 'center' },
  card: {
    minHeight: 300,
    padding: 22,
    borderRadius: 28,
    backgroundColor: colors.surface,
    justifyContent: 'space-between',
    gap: 16,
    shadowColor: colors.primaryDeep,
    shadowOpacity: 0.12,
    shadowRadius: 24,
    shadowOffset: { width: 0, height: 14 },
    elevation: 4,
  },
  cardTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  chapter: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 12, flex: 1 },
  demo: {
    paddingHorizontal: 9,
    paddingVertical: 4,
    borderRadius: 9,
    backgroundColor: '#EDEBFF',
    color: colors.indigo,
    fontFamily: fonts.strong,
    fontSize: 12,
    overflow: 'hidden',
  },
  faces: { minHeight: 160, justifyContent: 'center' },
  front: { color: colors.text, fontFamily: fonts.display, fontSize: 24, lineHeight: 32, letterSpacing: -0.4, textAlign: 'center' },
  answer: { color: colors.primary, fontFamily: fonts.heading, fontSize: 19, lineHeight: 28, textAlign: 'center' },
  overlay: { position: 'absolute', left: 0, right: 0 },
  boxes: { flexDirection: 'row', gap: 6, justifyContent: 'center' },
  box: { width: 22, height: 5, borderRadius: 3, backgroundColor: '#E1EBEC' },
  boxOn: { backgroundColor: colors.lagoon },
  row: { flexDirection: 'row', gap: 10, width: '100%' },
  notYet: {
    flex: 1,
    height: 56,
    borderRadius: 999,
    borderWidth: 1,
    borderColor: '#C7D8DA',
    alignItems: 'center',
    justifyContent: 'center',
  },
  notYetText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 15 },
  knew: { flex: 1.3, height: 56, borderRadius: 999, backgroundColor: colors.primaryDeep, alignItems: 'center', justifyContent: 'center' },
  knewText: { color: colors.gold, fontFamily: fonts.display, fontSize: 16 },
});
