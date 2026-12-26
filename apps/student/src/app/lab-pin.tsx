import { ApiError, colors, type LabState } from '@mva/shared';
import { useEffect, useState } from 'react';
import { StyleSheet, Text } from 'react-native';
import { Button, Card, ErrorText, Field, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { goodPin } from '@/lib/rules';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const L = t.collegeLab;

/** Sprint 23F: on the student's own phone, a 4-digit PIN for their college's lab computers. */
export default function LabPin() {
  const { api } = useSession();
  const [data, setData] = useState<LabState | null>(null);
  const [editing, setEditing] = useState<number | null>(null);
  const [pin, setPin] = useState('');
  const [again, setAgain] = useState('');
  const [note, setNote] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api.labState().then(setData, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
  }, [api]);

  if (!data && !error) return <Loading />;

  const save = (id: number) => {
    if (!goodPin(pin)) return setError(t.shared.pinEasy);
    if (pin !== again) return setError(t.shared.pinMismatch);
    setError(null);
    api.setLabPin(id, pin).then(
      (d) => {
        setData(d);
        setEditing(null);
        setPin('');
        setAgain('');
        setNote(L.saved);
      },
      (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
    );
  };

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {L.pinTitle}
      </Text>
      <Lead muted>{L.pinLead}</Lead>
      {data && !data.colleges.length ? <Lead>{L.pinNone}</Lead> : null}
      {data?.colleges.map((c) => (
        <Card key={c.id}>
          <Text style={styles.name}>{c.name}</Text>
          {c.pin_set && editing !== c.id ? <Text style={styles.set}>{L.pinSet}</Text> : null}
          {editing === c.id ? (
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
                value={again}
                onChangeText={(v) => setAgain(v.replace(/\D/g, '').slice(0, 4))}
                keyboardType="number-pad"
                secureTextEntry
                maxLength={4}
              />
              <Button title={L.pinSave} onPress={() => save(c.id)} disabled={pin.length !== 4 || again.length !== 4} />
            </>
          ) : (
            <Button
              title={c.pin_set ? L.pinChange : L.pinSave}
              kind="secondary"
              onPress={() => {
                setEditing(c.id);
                setNote(null);
              }}
            />
          )}
        </Card>
      ))}
      {note ? <Lead>{note}</Lead> : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  name: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 18 },
  set: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
});
