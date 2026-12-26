import { ApiError, type CollegeSessionItem, colors, radius } from '@mva/shared';
import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Linking, StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, Card, ErrorText, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const S = t.collegeSessions;

/** Sprint 23B: sessions by the student's own lecturers, with doubts sent before and their answers kept. */
export default function Sessions() {
  const { api } = useSession();
  const [items, setItems] = useState<CollegeSessionItem[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      api.collegeSessions().then(
        (r) => setItems(r.sessions),
        (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
      );
    }, [api]),
  );

  if (!items && !error) return <Loading />;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {S.title}
      </Text>
      <Lead muted>{S.lead}</Lead>
      {items && !items.length ? <Lead>{S.none}</Lead> : null}
      {items?.map((s) => (
        <One key={s.id} s={s} onChange={setItems} onError={setError} />
      ))}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

function One({
  s,
  onChange,
  onError,
}: {
  s: CollegeSessionItem;
  onChange: (l: CollegeSessionItem[]) => void;
  onError: (e: string) => void;
}) {
  const { api } = useSession();
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const date = new Date(s.starts_at).toLocaleString('en-IN', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: 'numeric',
    minute: '2-digit',
  });

  async function ask() {
    setBusy(true);
    try {
      onChange((await api.askCollegeSession(s.id, text.trim())).sessions);
      setText('');
    } catch (e) {
      onError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Card style={s.past ? styles.past : undefined}>
      <Text style={styles.kind}>{S.kinds[s.kind] ?? s.kind}</Text>
      <Text style={styles.title}>{s.title}</Text>
      <Text style={styles.small}>
        {S.when(date, s.minutes)}
        {s.place ? ` · ${s.place}` : ''}
        {s.past ? ` · ${S.past}` : ''}
      </Text>
      {s.lecturer ? <Text style={styles.small}>{S.by(s.lecturer)}</Text> : null}
      {s.focus.length ? <Text style={styles.focus}>{S.focus(s.focus.join(', '))}</Text> : null}
      {s.link ? <Button title={S.join} onPress={() => Linking.openURL(s.link as string).catch(() => undefined)} /> : null}
      {!s.link && s.has_link && !s.past ? <Text style={styles.small}>{S.linkLater}</Text> : null}
      {s.doubts.length ? (
        <View style={styles.doubts}>
          <Text style={styles.label}>{S.yourDoubts}</Text>
          {s.doubts.map((d) => (
            <View key={d.id} style={styles.doubt}>
              <Text style={styles.body}>{d.text}</Text>
              <Text style={d.answer ? styles.answer : styles.small}>{d.answer ? S.answer(d.answer) : S.waiting}</Text>
            </View>
          ))}
        </View>
      ) : null}
      {!s.past && s.doubts.length < 3 ? (
        <>
          <Text style={styles.label}>{S.ask}</Text>
          <TextInput
            accessibilityLabel={S.ask}
            placeholder={S.askPlaceholder}
            value={text}
            onChangeText={setText}
            multiline
            maxLength={500}
            style={styles.input}
          />
          <Button title={S.send} kind="secondary" onPress={ask} disabled={busy || text.trim().length < 5} />
        </>
      ) : null}
    </Card>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  kind: { color: colors.primary, fontFamily: fonts.strong, fontSize: 13 },
  title: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 18 },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  focus: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 14 },
  label: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14, marginTop: 4 },
  doubts: { gap: 6, borderTopWidth: 1, borderTopColor: '#E3ECEC', paddingTop: 8 },
  doubt: { gap: 2 },
  body: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  answer: { color: colors.primary, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  input: {
    borderWidth: 1.5,
    borderColor: '#D5E3E3',
    borderRadius: radius.md,
    padding: 12,
    minHeight: 70,
    fontFamily: fonts.body,
    fontSize: 15,
    color: colors.primaryDeep,
    textAlignVertical: 'top',
  },
  past: { opacity: 0.75 },
});
