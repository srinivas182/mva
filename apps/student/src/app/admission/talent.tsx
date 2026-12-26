import { ApiError, colors, radius, type TalentSearchItem } from '@mva/shared';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { Button, Card, ErrorText, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const A = t.admission;
const when = (d: string) => new Date(d).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

/**
 * Sprint 22E: the free MVA talent search. One paper for everyone on the exam screen; light
 * proctoring (leaving the screen is counted, no camera). The student sees only their own score;
 * winners see their scholarship seat.
 */
export default function Talent() {
  const { api } = useSession();
  const [list, setList] = useState<TalentSearchItem[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useFocusEffect(
    useCallback(() => {
      api.talentSearches().then(
        (r) => setList(r.searches),
        (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
      );
    }, [api]),
  );

  async function start(s: TalentSearchItem) {
    setBusy(true);
    setError(null);
    try {
      const r = await api.startTalent(s.id);
      router.push({ pathname: '/calm', params: { next: `/exam?id=${r.test.id}` } });
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  if (!list && !error) return <Loading />;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {A.talent}
      </Text>
      <Lead muted>{A.talentLead}</Lead>
      {list && !list.length ? <Lead>{A.talentNone}</Lead> : null}
      {list?.map((s) => (
        <Card key={s.id} style={s.state === 'awarded' ? styles.won : undefined}>
          <View style={styles.head}>
            <Text style={[styles.title, s.state === 'awarded' && styles.white]}>{s.title}</Text>
            <Text style={[styles.badge, s.state === 'open' && styles.badgeOpen]}>{A.talentState[s.state]}</Text>
          </View>
          <Text style={[styles.small, s.state === 'awarded' && styles.white]}>
            {s.exam} · {A.talentWhen(when(s.opens_at), when(s.closes_at))}
          </Text>
          {s.minutes ? (
            <Text style={[styles.small, s.state === 'awarded' && styles.white]}>{A.talentFacts(s.minutes, s.seats)}</Text>
          ) : null}
          {s.state === 'awarded' ? <Text style={styles.wonText}>{A.talentWon(s.award_days, s.sponsor)}</Text> : null}
          {s.result ? (
            <Text style={[styles.score, s.state === 'awarded' && styles.white]}>
              {A.talentScore(s.result.score, s.result.max, s.result.percent)}
            </Text>
          ) : null}
          {s.state === 'done' ? <Text style={styles.small}>{A.talentAfter}</Text> : null}
          {s.state === 'open' || s.state === 'in_progress' ? (
            <>
              <Text style={styles.rules}>{s.rules}</Text>
              {s.state === 'open' ? <Text style={styles.small}>{A.talentOnce}</Text> : null}
              <Button title={s.state === 'open' ? A.talentStart : A.talentResume} onPress={() => start(s)} disabled={busy} />
            </>
          ) : null}
        </Card>
      ))}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  head: { flexDirection: 'row', alignItems: 'flex-start', gap: 8 },
  title: { flex: 1, color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 17, lineHeight: 23 },
  badge: {
    color: colors.primaryDeep,
    fontFamily: fonts.strong,
    fontSize: 12,
    backgroundColor: '#E6F3F2',
    borderRadius: radius.pill,
    paddingHorizontal: 10,
    paddingVertical: 4,
    overflow: 'hidden',
  },
  badgeOpen: { backgroundColor: colors.gold },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  rules: {
    color: colors.primaryDeep,
    fontFamily: fonts.body,
    fontSize: 14,
    lineHeight: 20,
    backgroundColor: '#F2F7F7',
    borderRadius: radius.sm,
    padding: 10,
  },
  score: { color: colors.primary, fontFamily: fonts.strong, fontSize: 16 },
  won: { backgroundColor: colors.primary },
  white: { color: '#fff' },
  wonText: { color: colors.gold, fontFamily: fonts.display, fontSize: 17, lineHeight: 24 },
});
