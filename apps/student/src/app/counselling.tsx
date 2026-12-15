import { ApiError, colors, type Counselling as C, radius, spacing } from '@mva/shared';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, Card, Chip, Chips, ErrorText, HeroLead, HeroTitle, Label, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const T = t.counselling;

/** Sprint 12D: book a free session with a counsellor (phone, video or chat). */
export default function Counselling() {
  const { api } = useSession();
  const [c, setC] = useState<C | null>(null);
  const [pick, setPick] = useState<C['slots'][number] | null>(null);
  const [mode, setMode] = useState('phone');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const fail = (e: unknown) => setError(e instanceof ApiError ? (e.field('starts_at') ?? e.message) : t.common.offline);

  useFocusEffect(
    useCallback(() => {
      api.counselling().then(setC, fail);
    }, [api]),
  );

  async function book() {
    if (!pick) return;
    setBusy(true);
    setError(null);
    try {
      setC(await api.book(pick.starts_at, pick.counsellor_id, mode));
      setPick(null);
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  }

  const byDay = (c?.slots ?? []).reduce<Record<string, C['slots']>>((acc, s) => {
    const d = new Date(s.starts_at).toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'short' });
    (acc[d] ??= []).push(s);
    return acc;
  }, {});
  const time = (iso: string) => new Date(iso).toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' });

  return (
    <Screen
      hero={
        <>
          <HeroTitle>{T.title}</HeroTitle>
          {c ? <HeroLead>{T.lead(c.allowance.left, c.allowance.per_month)}</HeroLead> : null}
        </>
      }
      footer={
        <Button
          title={t.groups.back}
          kind="secondary"
          onPress={() => (router.canGoBack() ? router.back() : router.replace('/wellbeing'))}
        />
      }
    >
      {error ? <ErrorText>{error}</ErrorText> : null}
      {c?.upcoming.length ? <Label>{T.upcoming}</Label> : null}
      {c?.upcoming.map((s) => (
        <Card key={s.id}>
          <Text style={styles.title}>
            {s.when} · {c.modes[s.mode]}
          </Text>
          <Text style={styles.small}>{s.counsellor}</Text>
          {s.mode === 'video' && s.video_url ? <Button title={T.join} onPress={() => Linking.openURL(s.video_url as string)} /> : null}
          {s.mode === 'chat' ? (
            <Button title={T.chat} onPress={() => router.push({ pathname: '/session-chat/[id]', params: { id: String(s.id) } })} />
          ) : null}
          {s.mode === 'phone' ? <Lead muted>{T.phone}</Lead> : null}
          <Button title={T.cancel} kind="link" onPress={() => api.cancelSession(s.id).then(setC, fail)} />
        </Card>
      ))}

      {c && c.allowance.left === 0 ? <Lead>{T.noneLeft}</Lead> : null}
      {c && c.allowance.left > 0 ? (
        <>
          <Label>{T.pick}</Label>
          {Object.keys(byDay).length === 0 ? <Lead muted>{T.none}</Lead> : null}
          {Object.entries(byDay).map(([day, slots]) => (
            <View key={day} style={styles.day}>
              <Text style={styles.dayTitle}>{day}</Text>
              <View style={styles.slots}>
                {slots.map((s) => {
                  const on = pick?.starts_at === s.starts_at && pick.counsellor_id === s.counsellor_id;
                  return (
                    <Pressable
                      key={`${s.counsellor_id}-${s.starts_at}`}
                      accessibilityRole="button"
                      accessibilityState={{ selected: on }}
                      accessibilityLabel={`${time(s.starts_at)}, ${s.name}`}
                      onPress={() => setPick(s)}
                      style={[styles.slot, on && styles.slotOn]}
                    >
                      <Text style={[styles.slotText, on && styles.slotTextOn]}>{time(s.starts_at)}</Text>
                    </Pressable>
                  );
                })}
              </View>
            </View>
          ))}
          {pick ? (
            <Card>
              <Text style={styles.title}>{pick.name}</Text>
              <Text style={styles.small}>{T.langs(pick.languages)}</Text>
              <Text style={styles.small}>{T.how}</Text>
              <Chips>
                {Object.entries(c.modes).map(([k, v]) => (
                  <Chip key={k} label={v} selected={mode === k} onPress={() => setMode(k)} />
                ))}
              </Chips>
              <Button title={T.book} busy={busy} onPress={book} />
            </Card>
          ) : null}
        </>
      ) : null}
      <Button title={t.wellbeing.callMe} kind="link" onPress={() => api.callback(false).then(() => router.replace('/wellbeing'), fail)} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  title: { fontFamily: fonts.heading, fontSize: 16, color: colors.text },
  small: { fontFamily: fonts.body, fontSize: 13, color: colors.textMuted },
  day: { gap: spacing.xs, marginBottom: spacing.sm },
  dayTitle: { fontFamily: fonts.strong, fontSize: 14, color: colors.text },
  slots: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs },
  slot: {
    paddingHorizontal: spacing.md,
    minHeight: 44,
    justifyContent: 'center',
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
  },
  slotOn: { backgroundColor: colors.primary, borderColor: colors.primary },
  slotText: { fontFamily: fonts.strong, fontSize: 14, color: colors.text },
  slotTextOn: { color: '#fff' },
});
