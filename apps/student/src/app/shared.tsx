import { ApiError, colors, radius, type SharedMember } from '@mva/shared';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, Card, ErrorText, Field, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { deviceInfo } from '@/lib/device';
import { routeFor } from '@/lib/rules';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const S = t.shared;

/**
 * Sprint 23F: the "Who is studying?" screen of a shared tablet. Short names only; each student
 * opens their own account with a 4-digit PIN. Five wrong PINs pause that name for 15 minutes.
 */
export default function Shared() {
  const { api, signedIn } = useSession();
  const [members, setMembers] = useState<SharedMember[] | null>(null);
  const [picked, setPicked] = useState<SharedMember | null>(null);
  const [pin, setPin] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const load = () =>
    deviceInfo()
      .then((d) => api.sharedMembers(d))
      .then(
        (r) => setMembers(r.members),
        () => {
          setMembers([]);
          setError(t.common.offline);
        },
      );
  useEffect(() => {
    load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  async function open() {
    if (!picked) return;
    setBusy(true);
    setError(null);
    try {
      const r = await api.sharedSwitch(await deviceInfo(), picked.id, pin);
      await signedIn(r.token, r.student, 'family');
      router.replace(routeFor(r.student.next));
    } catch (e) {
      setPin('');
      setError(e instanceof ApiError ? e.message : t.common.offline);
      if (e instanceof ApiError && (e.code === 'shared_removed' || e.code === 'shared_missing')) {
        setPicked(null);
        load();
      }
    } finally {
      setBusy(false);
    }
  }

  if (!members) return <Loading />;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {S.title}
      </Text>
      <Lead muted>{members.length ? S.lead : S.none}</Lead>
      {picked ? (
        <Card>
          <Text style={styles.name}>{picked.name}</Text>
          <Field
            label={S.pin}
            value={pin}
            onChangeText={(v) => setPin(v.replace(/\D/g, '').slice(0, 4))}
            keyboardType="number-pad"
            secureTextEntry
            maxLength={4}
            autoFocus
            onSubmitEditing={open}
            style={styles.pin}
          />
          {error ? <ErrorText>{error}</ErrorText> : null}
          <Button title={S.open} onPress={open} busy={busy} disabled={pin.length !== 4} />
          <Button
            title={S.back}
            kind="link"
            onPress={() => {
              setPicked(null);
              setPin('');
              setError(null);
            }}
          />
        </Card>
      ) : (
        <View style={styles.grid}>
          {members.map((m) => (
            <Pressable
              key={m.id}
              accessibilityRole="button"
              accessibilityLabel={m.name}
              onPress={() => {
                setPicked(m);
                setError(null);
              }}
              style={styles.tile}
            >
              <View style={styles.avatar}>
                <Text style={styles.initial}>{m.name.slice(0, 1).toUpperCase()}</Text>
              </View>
              <Text style={styles.tileName}>{m.name}</Text>
              {m.locked ? <Text style={styles.small}>{S.paused}</Text> : null}
            </Pressable>
          ))}
        </View>
      )}
      {!picked && error ? <ErrorText>{error}</ErrorText> : null}
      {!picked ? (
        <>
          <Button title={S.add} kind="secondary" onPress={() => router.push({ pathname: '/sign-in', params: { shared: '1' } })} />
          <Button title={S.ownPhone} kind="link" onPress={() => router.replace('/sign-in')} />
        </>
      ) : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 26 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  tile: {
    width: 140,
    alignItems: 'center',
    gap: 8,
    paddingVertical: 18,
    borderRadius: radius.lg,
    backgroundColor: '#fff',
    borderWidth: 1.5,
    borderColor: '#D5E3E3',
  },
  avatar: { width: 56, height: 56, borderRadius: 28, backgroundColor: colors.primary, alignItems: 'center', justifyContent: 'center' },
  initial: { color: '#fff', fontFamily: fonts.display, fontSize: 24 },
  tileName: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16 },
  name: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 20 },
  pin: { letterSpacing: 12, fontSize: 26, fontFamily: fonts.strong },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 12 },
});
