import { colors, radius, spacing } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, HeroTitle, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const T = t.sessionChat;
type Msg = { id: number; from: 'student' | 'counsellor'; text: string; at: string };

/** Sprint 12D: a chat session with a counsellor (open 5 minutes before until 15 minutes after). */
export default function SessionChat() {
  const { api } = useSession();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const [open, setOpen] = useState(false);
  const [messages, setMessages] = useState<Msg[]>([]);
  const [text, setText] = useState('');

  const load = useCallback(() => {
    api.sessionChat(id).then(
      (r) => {
        setOpen(r.open);
        setMessages(r.messages);
      },
      () => undefined,
    );
  }, [api, id]);
  useEffect(() => {
    load();
    const timer = setInterval(load, 5000);
    return () => clearInterval(timer);
  }, [load]);

  async function send() {
    const said = text.trim();
    if (!said) return;
    setText('');
    const r = await api.sessionSay(id, said).catch(() => null);
    if (r) setMessages(r.messages);
  }

  return (
    <Screen
      hero={<HeroTitle>{T.title}</HeroTitle>}
      footer={
        open ? (
          <View style={styles.compose}>
            <TextInput
              style={styles.input}
              value={text}
              onChangeText={setText}
              maxLength={1000}
              placeholder={T.placeholder}
              placeholderTextColor={colors.textMuted}
              accessibilityLabel={T.placeholder}
            />
            <Button title={T.send} disabled={!text.trim()} onPress={send} />
          </View>
        ) : (
          <Button
            title={t.groups.back}
            kind="secondary"
            onPress={() => (router.canGoBack() ? router.back() : router.replace('/counselling'))}
          />
        )
      }
    >
      {!open ? <Lead muted>{T.closed}</Lead> : null}
      <ScrollView contentContainerStyle={styles.list}>
        {messages.map((m) => (
          <View key={m.id} style={[styles.bubble, m.from === 'student' ? styles.mine : styles.theirs]}>
            <Text style={styles.text}>{m.text}</Text>
            <Text style={styles.at}>{m.at}</Text>
          </View>
        ))}
      </ScrollView>
    </Screen>
  );
}

const styles = StyleSheet.create({
  list: { gap: spacing.sm },
  bubble: { padding: spacing.md, borderRadius: radius.md, maxWidth: '88%' },
  mine: { alignSelf: 'flex-end', backgroundColor: '#E7F2F3' },
  theirs: { alignSelf: 'flex-start', borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface },
  text: { fontFamily: fonts.body, fontSize: 15, color: colors.text },
  at: { fontFamily: fonts.body, fontSize: 11, color: colors.textMuted, marginTop: 2 },
  compose: { flexDirection: 'row', gap: spacing.sm, alignItems: 'center' },
  input: {
    flex: 1,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.sm,
    paddingHorizontal: spacing.sm,
    minHeight: 48,
    color: colors.text,
    fontFamily: fonts.body,
  },
});
