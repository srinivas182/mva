import { router } from 'expo-router';
import { useState } from 'react';
import { ApiError } from '@mva/shared';
import { Button, Field, HeroLead, HeroTitle, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { deviceInfo } from '@/lib/device';
import { normalisePhone } from '@/lib/rules';
import { useSession } from '@/lib/session';

export default function SignIn() {
  const { api } = useSession();
  const [phone, setPhone] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const digits = normalisePhone(phone);

  async function send() {
    if (!digits) return setError(t.signIn.phoneInvalid);
    setBusy(true);
    setError(null);
    try {
      const c = await api.requestOtp(digits, await deviceInfo());
      router.push({
        pathname: '/verify',
        params: {
          id: String(c.challenge_id),
          phone: c.phone,
          channel: c.channel,
          other: c.other_channel ?? '',
        },
      });
    } catch (e) {
      setError(e instanceof ApiError ? (e.field('phone') ?? e.message) : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen
      hero={
        <>
          <HeroTitle>{t.signIn.title}</HeroTitle>
          <HeroLead>{t.signIn.hero}</HeroLead>
        </>
      }
      footer={<Button title={t.signIn.send} onPress={send} busy={busy} disabled={!digits} />}
    >
      <Lead>{t.signIn.lead}</Lead>
      <Field
        label={t.signIn.phoneLabel}
        placeholder={t.signIn.phoneHint}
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
        error={error}
      />
      <Lead muted>{t.signIn.privacy}</Lead>
    </Screen>
  );
}
