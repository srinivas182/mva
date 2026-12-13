import { router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { ApiError } from '@mva/shared';
import { Button, Card, Chip, Chips, ErrorText, Field, Label, Lead, Screen, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { normalisePhone, routeFor } from '@/lib/rules';
import { useSession } from '@/lib/session';

type Relation = 'mother' | 'father' | 'guardian';

/** Under 18: send the consent link to a parent, then wait (checks every 10 seconds). */
export default function Parent() {
  const { api, setStudent } = useSession();
  const [phone, setPhone] = useState('');
  const [relation, setRelation] = useState<Relation | null>(null);
  const [sentTo, setSentTo] = useState<string | null>(null);
  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const digits = normalisePhone(phone);

  const poll = useCallback(async () => {
    try {
      const s = await api.consentStatus();
      setStudent(s.student);
      if (s.student.next !== 'parent_consent') {
        router.replace(routeFor(s.student.next));
        return;
      }
      if (s.parent) {
        setStatus(s.parent.status);
        if (s.parent.status === 'pending' && s.parent.sent_to) setSentTo(s.parent.sent_to);
      }
    } catch {
      /* try again on the next tick */
    }
  }, [api, setStudent]);

  useEffect(() => {
    const first = setTimeout(poll, 0);
    const timer = setInterval(poll, 10_000);
    return () => {
      clearTimeout(first);
      clearInterval(timer);
    };
  }, [poll]);

  async function send() {
    if (!digits || !relation) return;
    setBusy(true);
    setError(null);
    try {
      const r = await api.requestParentConsent(digits, relation);
      setSentTo(r.sent_to);
      setStatus('pending');
    } catch (e) {
      setError(e instanceof ApiError ? (e.field('parent_phone') ?? e.message) : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  const waiting = sentTo && status === 'pending';
  return (
    <Screen
      footer={
        waiting ? (
          <>
            <Button title={t.parent.resend} kind="secondary" onPress={send} busy={busy} disabled={!digits || !relation} />
            <Button title={t.parent.another} kind="link" onPress={() => setSentTo(null)} />
          </>
        ) : (
          <Button title={t.parent.send} onPress={send} busy={busy} disabled={!digits || !relation} />
        )
      }
    >
      <Title>{t.parent.title}</Title>
      {waiting ? (
        <Card>
          <Lead>{t.parent.sent(sentTo)}</Lead>
          <Lead muted>{t.parent.waiting}</Lead>
        </Card>
      ) : (
        <>
          <Lead>{t.parent.lead}</Lead>
          {status === 'declined' ? <ErrorText>{t.parent.declined}</ErrorText> : null}
          <Field label={t.parent.phoneLabel} value={phone} onChangeText={setPhone} keyboardType="phone-pad" maxLength={16} />
          <Label>{t.parent.relation}</Label>
          <Chips>
            {(Object.keys(t.parent.relations) as Relation[]).map((r) => (
              <Chip key={r} label={t.parent.relations[r]} selected={relation === r} onPress={() => setRelation(r)} />
            ))}
          </Chips>
        </>
      )}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Screen>
  );
}
