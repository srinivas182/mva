import { ApiError, colors, type Helpline, radius, type SaathiMessage, spacing } from '@mva/shared';
import { router } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { ScrollView, type ScrollViewInstance, StyleSheet, Text, TextInput, View } from 'react-native';
import { Helplines } from '@/components/Helplines';
import { Button, ErrorText, HeroLead, HeroTitle, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const T = t.saathi;

/** Sprint 12B: Saathi, an AI companion for feelings. A crisis shows help at once and alerts the counsellor on duty. */
export default function Saathi() {
  const { api } = useSession();
  const [messages, setMessages] = useState<SaathiMessage[]>([]);
  const [helplines, setHelplines] = useState<Helpline[]>([]);
  const [text, setText] = useState('');
  const [crisis, setCrisis] = useState(false);
  const [offer, setOffer] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const scroll = useRef<ScrollViewInstance>(null);

  useEffect(() => {
    api.saathiHistory().then(
      (r) => {
        setMessages(r.messages);
        setHelplines(r.helplines);
      },
      (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
    );
  }, [api]);

  async function send() {
    const said = text.trim();
    if (!said) return;
    setBusy(true);
    setError(null);
    setMessages((m) => [...m, { id: -Date.now(), role: 'student', text: said, tool: null, risk: 'none' }]);
    setText('');
    try {
      const r = await api.saathiSay(said);
      setMessages((m) => [...m, r.reply]);
      setHelplines(r.helplines);
      setCrisis((c) => c || r.crisis);
      setOffer(r.offer_counsellor);
    } catch (e) {
      setError(e instanceof ApiError ? (e.field('text') ?? e.message) : t.common.offline);
    } finally {
      setBusy(false);
      setTimeout(() => scroll.current?.scrollToEnd({ animated: true }), 50);
    }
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
        <View style={styles.compose}>
          <TextInput
            style={styles.input}
            value={text}
            onChangeText={setText}
            maxLength={1000}
            multiline
            placeholder={T.placeholder}
            placeholderTextColor={colors.textMuted}
            accessibilityLabel={T.placeholder}
          />
          <Button title={T.send} busy={busy} disabled={!text.trim()} onPress={send} />
        </View>
      }
    >
      {crisis ? (
        <>
          <Text style={styles.crisis}>{T.crisis}</Text>
          <Helplines items={helplines} urgent />
          <Button
            title={t.wellbeing.callMe}
            onPress={() =>
              api.callback(true).then(
                () => router.push('/wellbeing'),
                () => undefined,
              )
            }
          />
        </>
      ) : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
      <ScrollView ref={scroll} contentContainerStyle={styles.list}>
        {messages.length === 0 ? (
          <View style={[styles.bubble, styles.theirs]}>
            <Text style={styles.text}>{T.hello}</Text>
          </View>
        ) : null}
        {messages.map((m) => (
          <View key={m.id} style={[styles.bubble, m.role === 'student' ? styles.mine : styles.theirs]}>
            <Text style={styles.who}>{m.role === 'student' ? T.you : T.title}</Text>
            <Text style={styles.text}>{m.text}</Text>
            {m.tool ? (
              <Button
                title={T.tryTool(t.wellbeing.toolNames[m.tool])}
                kind="link"
                onPress={() => router.push({ pathname: '/tool/[id]', params: { id: m.tool as string } })}
              />
            ) : null}
          </View>
        ))}
      </ScrollView>
      {offer && !crisis ? <Button title={t.wellbeing.counsellor} kind="secondary" onPress={() => router.push('/counselling')} /> : null}
      {messages.length ? (
        <Button
          title={T.clear}
          kind="link"
          onPress={() =>
            api.saathiClear().then(
              () => setMessages([]),
              () => undefined,
            )
          }
        />
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  list: { gap: spacing.sm, paddingVertical: spacing.sm },
  bubble: { padding: spacing.md, borderRadius: radius.md, maxWidth: '88%', gap: 4 },
  mine: { alignSelf: 'flex-end', backgroundColor: '#E7F2F3' },
  theirs: { alignSelf: 'flex-start', backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border },
  who: { fontFamily: fonts.strong, fontSize: 11, color: colors.textMuted },
  text: { fontFamily: fonts.body, fontSize: 15, color: colors.text, lineHeight: 22 },
  crisis: { fontFamily: fonts.heading, fontSize: 18, color: colors.text },
  compose: { flexDirection: 'row', gap: spacing.sm, alignItems: 'flex-end' },
  input: {
    flex: 1,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.sm,
    padding: spacing.sm,
    minHeight: 48,
    maxHeight: 120,
    color: colors.text,
    fontFamily: fonts.body,
  },
});
