import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { ApiError, type Channel } from '@mva/shared';
import { Button, Card, ErrorText, Field, Lead, Screen, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { deviceInfo } from '@/lib/device';
import { goodPin, routeFor, secondsLeft } from '@/lib/rules';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

type Switch = { device: string | null; left: number };

export default function Verify() {
  const params = useLocalSearchParams<{
    id: string;
    phone: string;
    channel: Channel;
    other: string;
    shared?: string;
  }>();
  const shared = params.shared === '1'; // Sprint 23F: joining a shared tablet sets a PIN too
  const { api, signedIn } = useSession();
  const [challenge, setChallenge] = useState({
    id: Number(params.id),
    channel: params.channel,
    other: (params.other || null) as Channel | null,
  });
  const [code, setCode] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [resendAt, setResendAt] = useState(() => Date.now() + 30_000);
  const [now, setNow] = useState(() => Date.now());
  const [askSwitch, setAskSwitch] = useState<Switch | null>(null);
  const [pin, setPin] = useState('');
  const [pinAgain, setPinAgain] = useState('');

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, []);
  const wait = secondsLeft(resendAt, now);

  async function check(switchDevice = false) {
    if (shared && !goodPin(pin)) return setError(t.shared.pinEasy);
    if (shared && pin !== pinAgain) return setError(t.shared.pinMismatch);
    setBusy(true);
    setError(null);
    try {
      const result = await api.verifyOtp(challenge.id, code, await deviceInfo(), switchDevice, shared ? pin : undefined);
      await signedIn(result.token, result.student, result.mode ?? 'own');
      router.replace(routeFor(result.student.next));
    } catch (e) {
      if (e instanceof ApiError && e.code === 'device_switch_needed') {
        setAskSwitch({
          device: (e.body.current_device as string) ?? null,
          left: Number(e.body.switches_left ?? 0),
        });
      } else if (e instanceof ApiError && e.code === 'device_locked') {
        setError(t.verify.locked);
      } else {
        setError(e instanceof ApiError ? (e.field('code') ?? e.message) : t.common.offline);
      }
    } finally {
      setBusy(false);
    }
  }

  async function resend(channel?: Channel) {
    setError(null);
    try {
      const c = await api.resendOtp(challenge.id, await deviceInfo(), channel);
      setChallenge({
        id: c.challenge_id,
        channel: c.channel,
        other: c.other_channel,
      });
      setResendAt(Date.now() + c.resend_in * 1000);
      setCode('');
    } catch (e) {
      setError(e instanceof ApiError ? (e.field('code') ?? e.message) : t.common.offline);
    }
  }

  if (askSwitch) {
    return (
      <Screen
        footer={
          <>
            <Button title={t.verify.switchYes} onPress={() => check(true)} busy={busy} />
            <Button title={t.verify.switchNo} kind="link" onPress={() => router.replace('/sign-in')} />
          </>
        }
      >
        <Title>{t.verify.switchTitle}</Title>
        <Card>
          <Lead>{t.verify.switchBody(askSwitch.device, askSwitch.left)}</Lead>
        </Card>
        {error ? <ErrorText>{error}</ErrorText> : null}
      </Screen>
    );
  }

  return (
    <Screen
      footer={
        <Button
          title={t.verify.check}
          onPress={() => check()}
          busy={busy}
          disabled={!/^\d{6}$/.test(code) || (shared && (pin.length !== 4 || pinAgain.length !== 4))}
        />
      }
    >
      <Title>{t.verify.title}</Title>
      <Lead>{t.verify.sentOn(params.phone, challenge.channel)}</Lead>
      <Field
        label={t.verify.codeLabel}
        value={code}
        onChangeText={(v) => setCode(v.replace(/\D/g, '').slice(0, 6))}
        keyboardType="number-pad"
        autoComplete="one-time-code"
        textContentType="oneTimeCode"
        maxLength={6}
        autoFocus
        error={error}
        style={{ letterSpacing: 8, fontSize: 24, fontFamily: fonts.strong }}
      />
      {shared ? (
        <>
          <Field
            label={t.shared.pinNew}
            value={pin}
            onChangeText={(v) => setPin(v.replace(/\D/g, '').slice(0, 4))}
            keyboardType="number-pad"
            secureTextEntry
            maxLength={4}
          />
          <Field
            label={t.shared.pinAgain}
            value={pinAgain}
            onChangeText={(v) => setPinAgain(v.replace(/\D/g, '').slice(0, 4))}
            keyboardType="number-pad"
            secureTextEntry
            maxLength={4}
          />
          <Lead muted>{t.shared.pinNote}</Lead>
        </>
      ) : null}
      <Button title={wait > 0 ? t.verify.resendIn(wait) : t.verify.resend} kind="secondary" disabled={wait > 0} onPress={() => resend()} />
      {challenge.other && wait === 0 ? (
        <Button
          title={challenge.other === 'sms' ? t.verify.bySms : t.verify.byWhatsapp}
          kind="link"
          onPress={() => resend(challenge.other!)}
        />
      ) : null}
      <Button title={t.verify.changeNumber} kind="link" onPress={() => router.replace('/sign-in')} />
    </Screen>
  );
}
