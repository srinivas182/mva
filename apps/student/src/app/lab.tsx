import { ApiError, type ClassTest, colors, radius } from '@mva/shared';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { StyleSheet, Text, TextInput } from 'react-native';
import { Button, Card, ErrorText, Lead, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const L = t.lab;

/**
 * Sprint 14A: the college computer lab. The student types the lecturer's code, waits, and the
 * exam screen opens for everyone when the lecturer presses Start.
 */
export default function Lab() {
  const { api } = useSession();
  const [code, setCode] = useState('');
  const [test, setTest] = useState<ClassTest | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // While waiting, ask every 4 seconds whether the lecturer has started it.
  useEffect(() => {
    if (!test || test.state !== 'waiting') return;
    const id = setInterval(() => {
      api.classTest(test.id).then(
        (r) => setTest(r.test),
        () => undefined,
      );
    }, 4000);
    return () => clearInterval(id);
  }, [api, test]);

  useEffect(() => {
    if (test?.state === 'open') {
      router.replace({ pathname: '/exam', params: test.attempt_id ? { id: String(test.attempt_id) } : { classTest: String(test.id) } });
    }
  }, [test]);

  async function join() {
    setBusy(true);
    setError(null);
    try {
      setTest((await api.joinLab(code)).test);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Page footer={test ? undefined : <Button title={L.join} onPress={join} busy={busy} disabled={code.trim().length < 6} />}>
      <Text accessibilityRole="header" style={styles.heading}>
        {L.title}
      </Text>
      {test ? (
        <Card>
          <Text style={styles.title}>{test.title}</Text>
          <Lead>{test.state === 'waiting' ? L.waiting : test.state === 'open' ? L.starting : L.closed}</Lead>
          {test.joined ? <Lead muted>{L.joined(test.joined)}</Lead> : null}
          {test.minutes ? <Lead muted>{L.minutes(test.minutes)}</Lead> : null}
        </Card>
      ) : (
        <Card>
          <Lead>{L.lead}</Lead>
          <TextInput
            accessibilityLabel={L.code}
            autoCapitalize="characters"
            autoCorrect={false}
            maxLength={8}
            value={code}
            onChangeText={(v) => setCode(v.toUpperCase())}
            onSubmitEditing={join}
            style={styles.code}
          />
          {error ? <ErrorText>{error}</ErrorText> : null}
        </Card>
      )}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.text, fontFamily: fonts.display, fontSize: 26 },
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 18 },
  code: {
    minHeight: 64,
    borderRadius: radius.md,
    borderWidth: 2,
    borderColor: colors.primary,
    backgroundColor: '#fff',
    color: colors.text,
    fontFamily: fonts.display,
    fontSize: 30,
    letterSpacing: 8,
    textAlign: 'center',
  },
});
