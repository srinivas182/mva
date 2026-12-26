import { ApiError, type BatchWeek, colors, radius } from '@mva/shared';
import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { StyleSheet, Switch, Text, View } from 'react-native';
import { Card, ErrorText, Label, Lead, Loading, Page, Progress } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const B = t.batchWeek;

/**
 * Sprint 23C: motivation without fear. The college's batch challenge (every batch can reach the
 * goal), opt-in effort shout-outs for the top few only, and the student's own badges.
 */
export default function BatchWeekScreen() {
  const { api } = useSession();
  const [data, setData] = useState<BatchWeek | null>(null);
  const [error, setError] = useState<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      api.batchWeek().then(setData, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
    }, [api]),
  );

  if (!data && !error) return <Loading />;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {data?.batch ? `${B.title} · ${data.batch.name}` : B.title}
      </Text>
      {data && !data.batch ? <Lead muted>{B.noBatch}</Lead> : null}
      {data?.challenge ? (
        <Card>
          <Label>{B.challenge(data.challenge.goal)}</Label>
          {data.challenge.batches.map((b) => (
            <View key={b.id} style={styles.batchRow}>
              <Text style={[styles.batchName, b.id === data.challenge?.yours && styles.yours]}>{b.name}</Text>
              <View style={styles.flex}>
                <Progress value={b.percent / 100} />
              </View>
              <Text style={styles.small}>{B.perStudent(b.per_student)}</Text>
            </View>
          ))}
          {data.challenge.ahead ? <Text style={styles.cheer}>{B.ahead(data.challenge.ahead)}</Text> : null}
          <Text style={styles.small}>{B.you(data.mine.solved)}</Text>
        </Card>
      ) : null}
      {data?.shoutouts ? (
        <Card style={styles.shout}>
          <Text style={styles.shoutTitle}>{B.shoutouts}</Text>
          <Text style={styles.shoutLead}>{B.shoutoutsLead}</Text>
          {data.shoutouts.effort.length ? (
            data.shoutouts.effort.map((e) => (
              <View key={e.name} style={styles.shoutRow}>
                <Text style={styles.star}>★</Text>
                <Text style={styles.shoutName}>{e.name}</Text>
                <Text style={styles.shoutCount}>{B.solved(e.solved)}</Text>
              </View>
            ))
          ) : (
            <Text style={styles.shoutLead}>{B.noShoutouts}</Text>
          )}
          {data.shoutouts.fastest ? (
            <Text style={styles.shoutLead}>{B.fastest(data.shoutouts.fastest.name, data.shoutouts.fastest.seconds)}</Text>
          ) : null}
        </Card>
      ) : null}
      {data?.batch ? (
        <Card>
          <View style={styles.optRow}>
            <Text style={styles.optText}>{B.optIn}</Text>
            <Switch
              accessibilityLabel={B.optIn}
              trackColor={{ true: colors.primary, false: colors.border }}
              value={data.shoutout_ok}
              onValueChange={(on) => {
                setData({ ...data, shoutout_ok: on });
                api.setShoutouts(on).then(setData, () => setData(data));
              }}
            />
          </View>
          <Text style={styles.small}>{B.optInNote}</Text>
        </Card>
      ) : null}
      {data ? (
        <>
          <Text accessibilityRole="header" style={styles.group}>
            {B.badges}
          </Text>
          <View style={styles.badges}>
            {data.badges.map((b) => (
              <View
                key={b.key}
                style={[styles.badge, !b.earned_at && styles.badgeLocked]}
                accessible
                accessibilityLabel={`${b.name}. ${b.why}`}
              >
                <Text style={[styles.medal, !b.earned_at && styles.medalLocked]}>{b.earned_at ? '🏅' : '○'}</Text>
                <Text style={styles.badgeName}>{b.name}</Text>
                <Text style={styles.badgeWhy}>{b.why}</Text>
                <Text style={styles.small}>
                  {b.earned_at ? B.earned(new Date(b.earned_at).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' })) : B.locked}
                </Text>
              </View>
            ))}
          </View>
        </>
      ) : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  group: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16, marginTop: 8 },
  batchRow: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  batchName: { width: 110, color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 14 },
  yours: { fontFamily: fonts.strong },
  flex: { flex: 1 },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  cheer: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
  shout: { backgroundColor: colors.primaryDeep },
  shoutTitle: { color: colors.gold, fontFamily: fonts.display, fontSize: 18 },
  shoutLead: { color: '#DDEFEF', fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  shoutRow: { flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 36 },
  star: { color: colors.gold, fontSize: 18 },
  shoutName: { flex: 1, color: '#fff', fontFamily: fonts.strong, fontSize: 16 },
  shoutCount: { color: '#DDEFEF', fontFamily: fonts.body, fontSize: 14 },
  optRow: { flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 48 },
  optText: { flex: 1, color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 15 },
  badges: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  badge: { width: '47%', backgroundColor: '#fff', borderRadius: radius.md, padding: 12, gap: 4 },
  badgeLocked: { backgroundColor: '#F2F5F5' },
  medal: { fontSize: 26 },
  medalLocked: { color: '#B9C4CA' },
  badgeName: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 15 },
  badgeWhy: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 13, lineHeight: 18 },
});
