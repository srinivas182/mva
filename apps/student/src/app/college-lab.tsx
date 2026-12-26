import { ApiError, colors } from '@mva/shared';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { StyleSheet, Text } from 'react-native';
import { Button, Card, ErrorText, Field, Lead, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { deviceInfo } from '@/lib/device';
import { normalisePhone, routeFor } from '@/lib/rules';
import { useSession } from '@/lib/session';
import { storage } from '@/lib/storage';
import { fonts } from '@/lib/theme';

const L = t.collegeLab;
const CODE = 'mva.lab-code';

/**
 * Sprint 23F: signing in on a college lab computer with the lab code (kept on the computer), the
 * student's mobile number and the lab PIN they set in their own app. Lab sign-ins last 3 hours at
 * most and end after 10 quiet minutes.
 */
export default function CollegeLab() {
  const { api, signedIn } = useSession();
  const [code, setCode] = useState('');
  const [college, setCollege] = useState<string | null>(null);
  const [phone, setPhone] = useState('');
  const [pin, setPin] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const check = async (c: string) => {
    setError(null);
    try {
      const r = await api.labCheck(c.trim());
      setCollege(r.college);
      await storage.set(CODE, c.trim().toUpperCase());
    } catch (e) {
      setCollege(null);
      setError(e instanceof ApiError ? (e.field('lab_code') ?? e.message) : t.common.offline);
    }
  };

  useEffect(() => {
    storage.get(CODE).then((c) => {
      if (c) {
        setCode(c);
        check(c);
      }
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  async function signIn() {
    const digits = normalisePhone(phone);
    if (!digits) return setError(t.signIn.phoneInvalid);
    setBusy(true);
    setError(null);
    try {
      const r = await api.labSignIn(code.trim(), digits, pin, await deviceInfo());
      await signedIn(r.token, r.student, 'lab');
      router.replace(routeFor(r.student.next));
    } catch (e) {
      setPin('');
      setError(e instanceof ApiError ? (e.field('phone') ?? e.message) : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {L.title}
      </Text>
      <Lead muted>{L.lead}</Lead>
      <Card>
        <Field
          label={L.code}
          placeholder={L.codePlaceholder}
          value={code}
          autoCapitalize="characters"
          onChangeText={(v) => {
            setCode(v);
            setCollege(null);
          }}
          maxLength={16}
        />
        {college ? (
          <Text style={styles.college}>{L.college(college)}</Text>
        ) : (
          <Button title={L.check} kind="secondary" onPress={() => check(code)} disabled={code.trim().length < 8} />
        )}
      </Card>
      {college ? (
        <Card>
          <Field label={L.phone} placeholder="98765 43210" value={phone} onChangeText={setPhone} keyboardType="phone-pad" maxLength={16} />
          <Field
            label={L.pin}
            value={pin}
            onChangeText={(v) => setPin(v.replace(/\D/g, '').slice(0, 4))}
            keyboardType="number-pad"
            secureTextEntry
            maxLength={4}
            onSubmitEditing={signIn}
          />
          <Button title={L.signIn} onPress={signIn} busy={busy} disabled={!normalisePhone(phone) || pin.length !== 4} />
        </Card>
      ) : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
      <Lead muted>{L.privacy}</Lead>
      <Button title={L.back} kind="link" onPress={() => router.replace('/sign-in')} />
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 26 },
  college: { color: colors.primary, fontFamily: fonts.strong, fontSize: 15 },
});
