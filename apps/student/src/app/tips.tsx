import { ApiError, colors, radius, spacing, type Tip } from '@mva/shared';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, Card, ErrorText, HeroLead, HeroTitle, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const T = t.tipsFeed;

/** Gargi's morning and night tips, newest first. Opening the screen marks them read. */
export default function Tips() {
  const { api } = useSession();
  const [tips, setTips] = useState<Tip[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      api.tips().then(
        (r) => {
          setTips(r.tips);
          r.tips.filter((x) => !x.read).forEach((x) => api.readTip(x.id).catch(() => undefined));
        },
        (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
      );
    }, [api]),
  );

  const back = () => (router.canGoBack() ? router.back() : router.replace('/home'));

  return (
    <Screen
      hero={
        <>
          <HeroTitle>{T.title}</HeroTitle>
          <HeroLead>{T.lead}</HeroLead>
        </>
      }
      footer={<Button title={t.practice.back.replace('Practise', 'Today')} kind="secondary" onPress={back} />}
    >
      {error ? <ErrorText>{error}</ErrorText> : null}
      {tips && tips.length === 0 ? (
        <Card>
          <Lead muted>{T.empty}</Lead>
        </Card>
      ) : null}
      {tips?.map((tip) => (
        <View key={tip.id} style={[styles.tip, tip.slot === 'night' ? styles.night : styles.morning]}>
          <Text style={[styles.label, tip.slot === 'night' && styles.labelNight]}>
            {tip.slot === 'morning' ? T.morning : T.night} · {T.day(tip.day)}
          </Text>
          <Text style={[styles.title, tip.slot === 'night' && styles.titleNight]}>{tip.title}</Text>
          {tip.lines.map((line) => (
            <Text key={line} style={[styles.line, tip.slot === 'night' && styles.lineNight]}>
              {line}
            </Text>
          ))}
          {tip.data?.recap_lesson_id ? (
            <Pressable
              accessibilityRole="button"
              onPress={() => router.push({ pathname: '/lesson/[id]', params: { id: String(tip.data!.recap_lesson_id) } })}
              style={styles.open}
            >
              <Text style={styles.openText}>{T.watchRecap}</Text>
            </Pressable>
          ) : null}
          {tip.data?.traps_lesson_id ? (
            <Pressable
              accessibilityRole="button"
              onPress={() => router.push({ pathname: '/lesson/[id]', params: { id: String(tip.data!.traps_lesson_id) } })}
              style={styles.open}
            >
              <Text style={styles.openText}>{T.watchTraps}</Text>
            </Pressable>
          ) : null}
          {tip.data?.task_id ? (
            <Pressable accessibilityRole="button" onPress={() => router.push('/home')} style={styles.open}>
              <Text style={styles.openText}>{T.open}</Text>
            </Pressable>
          ) : null}
        </View>
      ))}
    </Screen>
  );
}

const styles = StyleSheet.create({
  tip: { gap: 6, padding: spacing.lg, borderRadius: radius.lg },
  morning: { backgroundColor: colors.surface },
  night: { backgroundColor: colors.primaryDeep },
  label: { color: colors.primary, fontFamily: fonts.strong, fontSize: 12 },
  labelNight: { color: colors.gold },
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  titleNight: { color: '#fff' },
  line: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  lineNight: { color: '#D8E6E7' },
  open: {
    alignSelf: 'flex-start',
    marginTop: 4,
    paddingHorizontal: 14,
    paddingVertical: 8,
    borderRadius: 99,
    backgroundColor: colors.gold,
  },
  openText: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 13 },
});
