import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { StyleSheet, Text, TextInput, View } from 'react-native';
import { ApiError, colors, radius, type SecurityConfig } from '@mva/shared';
import { LogoMark } from '@/components/brand';
import { LanguageSwitch } from '@/components/LanguageSwitch';
import { TurnstileBox } from '@/components/TurnstileBox';
import { WelcomeCarousel } from '@/components/WelcomeCarousel';
import { Button, ErrorText, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { deviceInfo } from '@/lib/device';
import { normalisePhone } from '@/lib/rules';
import { signInProof } from '@/lib/signInProof';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

/** Welcome and sign-in, as in the approved mock-up: all ink, the big logo, +91 field, one gold button. */
export default function SignIn() {
  const { api } = useSession();
  const shared = useLocalSearchParams<{ shared?: string }>().shared === '1'; // Sprint 23F: adding a student to a shared tablet
  const [phone, setPhone] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const digits = normalisePhone(phone);
  // Sprint 26A: the human check (web) and the genuine-app check (Android) before a code is sent.
  const [security, setSecurity] = useState<SecurityConfig | null>(null);
  const [botToken, setBotToken] = useState('');
  const [check, setCheck] = useState(0);
  useEffect(() => {
    api
      .securityConfig()
      .then(setSecurity)
      .catch(() => setSecurity(null));
  }, [api]);

  async function send() {
    if (!digits) return setError(t.signIn.phoneInvalid);
    setBusy(true);
    setError(null);
    try {
      const device = await deviceInfo();
      const proof = { ...(await signInProof(security, digits, device.uid)), ...(botToken ? { botToken } : {}) };
      const c = await api.requestOtp(digits, device, undefined, proof);
      router.push({
        pathname: '/verify',
        params: {
          id: String(c.challenge_id),
          phone: c.phone,
          channel: c.channel,
          other: c.other_channel ?? '',
          ...(shared ? { shared: '1' } : {}),
        },
      });
    } catch (e) {
      setError(e instanceof ApiError ? (e.field('phone') ?? e.message) : t.common.offline);
    } finally {
      setBusy(false);
      setBotToken(''); // a check token works once
      setCheck((n) => n + 1);
    }
  }

  return (
    <Page
      dark
      footer={
        <View style={styles.form}>
          <Text style={styles.label} nativeID="phoneLabel">
            {t.signIn.phoneLabel}
          </Text>
          <View style={[styles.field, error ? styles.fieldError : null]}>
            <Text style={styles.prefix}>+91</Text>
            <View style={styles.divider} />
            <TextInput
              accessibilityLabel={t.signIn.phoneLabel}
              aria-labelledby="phoneLabel"
              style={styles.input}
              placeholder="98765 43210"
              placeholderTextColor="#4F7480"
              value={phone}
              onChangeText={(v) => {
                setPhone(v);
                setError(null);
              }}
              keyboardType="phone-pad"
              autoComplete="tel"
              textContentType="telephoneNumber"
              maxLength={16}
              onSubmitEditing={send}
            />
          </View>
          {error ? <ErrorText>{error}</ErrorText> : null}
          <TurnstileBox key={check} siteKey={security?.turnstile_site_key ?? null} onToken={setBotToken} />
          <Button title={t.signIn.send} onPress={send} busy={busy} disabled={!digits} />
          <Text style={styles.privacy}>{t.signIn.privacyShort}</Text>
          {shared ? null : (
            <View style={styles.links}>
              <Text accessibilityRole="link" style={styles.link} onPress={() => router.push('/shared')}>
                {t.shared.tabletLink}
              </Text>
              <Text accessibilityRole="link" style={styles.link} onPress={() => router.push('/college-lab')}>
                {t.shared.lab}
              </Text>
            </View>
          )}
        </View>
      }
    >
      <View style={styles.lang}>
        <LanguageSwitch dark />
      </View>
      <View pointerEvents="none" style={styles.ring1} />
      <View pointerEvents="none" style={styles.ring2} />
      <View style={styles.emblem} accessibilityRole="header" accessibilityLabel="Mayura Virtual Academy">
        <LogoMark width={170} />
        <Text style={styles.name}>Mayura Virtual Academy</Text>
      </View>
      <WelcomeCarousel />
    </Page>
  );
}

const styles = StyleSheet.create({
  ring1: { position: 'absolute', right: -140, top: 10, width: 420, height: 420, borderRadius: 210, borderWidth: 1, borderColor: '#16323D' },
  ring2: { position: 'absolute', right: -80, top: 70, width: 300, height: 300, borderRadius: 150, borderWidth: 1, borderColor: '#1E4250' },
  lang: { position: 'absolute', top: 16, right: 0, zIndex: 2 },
  emblem: { marginTop: 72, gap: 14 },
  name: { color: '#fff', fontFamily: fonts.heading, fontSize: 20, letterSpacing: -0.3 },
  form: { gap: 14, width: '100%' },
  label: { color: '#8FB3B6', fontFamily: fonts.strong, fontSize: 13 },
  field: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    height: 60,
    borderRadius: 20,
    backgroundColor: '#0C2632',
    borderWidth: 1,
    borderColor: '#23495A',
    paddingHorizontal: 18,
  },
  fieldError: { borderColor: colors.danger },
  prefix: { color: '#8FB3B6', fontFamily: fonts.strong, fontSize: 17 },
  divider: { width: 1, height: 24, backgroundColor: '#23495A' },
  input: { flex: 1, minWidth: 0, color: '#fff', fontFamily: fonts.strong, fontSize: 19, letterSpacing: 1, borderRadius: radius.sm },
  links: { flexDirection: 'row', justifyContent: 'center', gap: 24 },
  link: { color: colors.gold, fontFamily: fonts.strong, fontSize: 14, paddingVertical: 6 },
  privacy: { textAlign: 'center', color: '#7F9EA1', fontFamily: fonts.body, fontSize: 13, lineHeight: 20 },
});
