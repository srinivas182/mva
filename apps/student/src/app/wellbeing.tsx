import { ApiError, colors, radius, spacing, type WellbeingSummary } from '@mva/shared';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Linking, Pressable, StyleSheet, Switch, Text, TextInput, View } from 'react-native';
import { Helplines } from '@/components/Helplines';
import { Button, Card, Chip, Chips, ErrorText, HeroLead, HeroTitle, Label, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const T = t.wellbeing;

/** Sprint 12A: the student's private wellbeing page: check-in, lighter day, tools, Saathi, counsellors and help now. */
export default function Wellbeing() {
  const { api, mode } = useSession();
  const [w, setW] = useState<WellbeingSummary | null>(null);
  const [mood, setMood] = useState<number | null>(null);
  const [energy, setEnergy] = useState(2);
  const [sleep, setSleep] = useState<number | null>(null);
  const [note, setNote] = useState('');
  const [reply, setReply] = useState<string | null>(null);
  const [offerLight, setOfferLight] = useState(false);
  const [crisis, setCrisis] = useState(false);
  const [asked, setAsked] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [labHelp, setLabHelp] = useState<WellbeingSummary['helplines'] | null>(null);

  useFocusEffect(
    useCallback(() => {
      api.wellbeing().then(
        (r) => {
          setW(r);
          if (r.today) {
            setMood(r.today.mood);
            setEnergy(r.today.energy);
            setSleep(r.today.sleep);
          }
        },
        (e) => {
          // Sprint 23F: on a college lab computer only help-now numbers come back.
          if (e instanceof ApiError && e.code === 'lab_private') setLabHelp((e.body.helplines as WellbeingSummary['helplines']) ?? []);
          else setError(e instanceof ApiError ? e.message : t.common.offline);
        },
      );
    }, [api]),
  );

  async function checkin() {
    if (!mood) return;
    setBusy(true);
    try {
      const r = await api.checkin({ mood, energy, sleep, note: note.trim() || undefined });
      setW((x) => (x ? { ...x, ...r } : r));
      setReply(r.reply);
      setOfferLight(r.offer_light);
      setCrisis(r.crisis);
      setNote('');
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  async function lighten() {
    await api.lighten().then(
      () => {
        setOfferLight(false);
        setW((x) => (x ? { ...x, light_today: true } : x));
      },
      () => undefined,
    );
  }

  async function callMe() {
    try {
      const r = await api.callback(crisis);
      setAsked(T.callAsked(r.callback?.in_hours ?? true));
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    }
  }

  if (mode === 'lab' || labHelp) {
    return (
      <Screen
        hero={<HeroTitle>{T.title}</HeroTitle>}
        footer={
          <Button title={t.groups.back} kind="secondary" onPress={() => (router.canGoBack() ? router.back() : router.replace('/home'))} />
        }
      >
        <Card>
          <Lead>{t.collegeLab.private}</Lead>
        </Card>
        {labHelp?.length ? <Helplines items={labHelp} /> : null}
      </Screen>
    );
  }

  return (
    <Screen
      hero={
        <>
          <HeroTitle>{T.title}</HeroTitle>
          <HeroLead>{T.lead}</HeroLead>
        </>
      }
      footer={
        <Button title={t.groups.back} kind="secondary" onPress={() => (router.canGoBack() ? router.back() : router.replace('/home'))} />
      }
    >
      {error ? <ErrorText>{error}</ErrorText> : null}
      {crisis && w ? <Helplines items={w.helplines} urgent /> : null}

      <Card>
        <Label>{w?.today ? T.saved : T.open}</Label>
        <View style={styles.faces}>
          {T.faces.map((f, i) => (
            <Pressable
              key={f}
              accessibilityRole="button"
              accessibilityLabel={T.moods[i]}
              accessibilityState={{ selected: mood === i + 1 }}
              onPress={() => setMood(i + 1)}
              style={[styles.face, mood === i + 1 && styles.faceOn]}
            >
              <Text style={styles.faceText}>{f}</Text>
              <Text style={styles.small}>{T.moods[i]}</Text>
            </Pressable>
          ))}
        </View>
        <Text style={styles.small}>{T.energy}</Text>
        <Chips>
          {T.energies.map((e, i) => (
            <Chip key={e} label={e} selected={energy === i + 1} onPress={() => setEnergy(i + 1)} />
          ))}
        </Chips>
        <Text style={styles.small}>{T.sleep}</Text>
        <Chips>
          {T.sleeps.map((h) => (
            <Chip key={h} label={T.hours(h)} selected={sleep === h} onPress={() => setSleep(sleep === h ? null : h)} />
          ))}
        </Chips>
        <TextInput
          style={styles.input}
          value={note}
          onChangeText={setNote}
          maxLength={500}
          multiline
          placeholder={T.note}
          placeholderTextColor={colors.textMuted}
          accessibilityLabel={T.note}
        />
        <Button title={T.save} busy={busy} disabled={!mood} onPress={checkin} />
        {reply ? <Lead>{reply}</Lead> : null}
        {offerLight ? <Button title={T.lighter} kind="secondary" onPress={lighten} /> : null}
        {w?.light_today ? <Lead muted>{T.lighterDone}</Lead> : null}
      </Card>

      {w ? (
        <Card>
          <Label>{T.fortnight}</Label>
          <View style={styles.strip}>
            {w.days.map((d) => (
              <View
                key={d.date}
                style={[styles.dot, { backgroundColor: d.mood ? MOOD_COLOURS[d.mood - 1] : colors.border }]}
                accessibilityLabel={`${d.date}: ${d.mood ? T.moods[d.mood - 1] : '-'}`}
              />
            ))}
          </View>
          {w.pattern ? <Lead muted>{w.pattern}</Lead> : null}
        </Card>
      ) : null}

      <Label>{T.tools}</Label>
      <View style={styles.tools}>
        {(w?.tools ?? ['breathing', 'grounding', 'worry_box', 'wind_down', 'exam_calm']).map((k) => (
          <Pressable
            key={k}
            accessibilityRole="button"
            style={styles.tool}
            onPress={() => router.push({ pathname: '/tool/[id]', params: { id: k } })}
          >
            <Text style={styles.toolText}>{T.toolNames[k]}</Text>
          </Pressable>
        ))}
      </View>

      {w?.saathi !== false ? (
        <Card>
          <Label>{T.saathi}</Label>
          <Lead muted>{T.saathiLead}</Lead>
          <Button title={T.saathi} kind="secondary" onPress={() => router.push('/saathi')} />
        </Card>
      ) : null}

      <Card>
        <Label>{T.counsellor}</Label>
        <Lead muted>{T.counsellorLead}</Lead>
        <Button title={T.counsellor} kind="secondary" onPress={() => router.push('/counselling')} />
        <Button title={T.callMe} kind="link" onPress={callMe} />
        {asked ? <Lead>{asked}</Lead> : null}
      </Card>

      {w && !crisis ? <Helplines items={w.helplines} /> : null}

      {w?.today ? (
        <View style={styles.share}>
          <Text style={[styles.small, styles.flex]}>{T.share}</Text>
          <Switch
            value={w.shared}
            onValueChange={(on) =>
              api.shareCheckins(on).then(
                (r) => setW((x) => (x ? { ...x, shared: r.shared } : x)),
                () => undefined,
              )
            }
            accessibilityLabel={T.share}
          />
        </View>
      ) : null}
      {w?.policy_url ? <Button title={T.policy} kind="link" onPress={() => Linking.openURL(w.policy_url as string)} /> : null}
    </Screen>
  );
}

const MOOD_COLOURS = ['#C9A0DC', '#9FB7D9', '#D7E0E3', '#9FC9CB', '#F2B233'];

const styles = StyleSheet.create({
  faces: { flexDirection: 'row', justifyContent: 'space-between', gap: 4 },
  face: { alignItems: 'center', padding: 6, borderRadius: radius.md, borderWidth: 1, borderColor: 'transparent', flex: 1, minHeight: 64 },
  faceOn: { borderColor: colors.primary, backgroundColor: '#E7F2F3' },
  faceText: { fontSize: 28 },
  small: { fontFamily: fonts.body, fontSize: 12, color: colors.textMuted, textAlign: 'center' },
  input: {
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.sm,
    padding: spacing.sm,
    minHeight: 60,
    color: colors.text,
    fontFamily: fonts.body,
    textAlignVertical: 'top',
  },
  strip: { flexDirection: 'row', gap: 4, flexWrap: 'wrap' },
  dot: { width: 18, height: 18, borderRadius: 9 },
  tools: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, marginBottom: spacing.sm },
  tool: {
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    borderRadius: radius.pill,
    backgroundColor: '#E7F2F3',
    minHeight: 44,
    justifyContent: 'center',
  },
  toolText: { fontFamily: fonts.strong, fontSize: 14, color: colors.primaryDeep },
  share: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  flex: { flex: 1, textAlign: 'left' },
});
