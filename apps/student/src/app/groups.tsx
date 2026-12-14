import { ApiError, colors, type GroupList, radius, spacing } from '@mva/shared';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, Card, ErrorText, Field, HeroLead, HeroTitle, Label, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const T = t.groups;

/** Sprint 10D: the student's study groups, joining by code, starting a friends group, and open groups. */
export default function Groups() {
  const { api } = useSession();
  const [list, setList] = useState<GroupList | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [made, setMade] = useState<string | null>(null);
  const [joining, setJoining] = useState<number | null>(null);
  const [nickname, setNickname] = useState('');
  const [busy, setBusy] = useState<string | null>(null);

  const load = useCallback(() => {
    api.groups().then(setList, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
  }, [api]);
  useFocusEffect(load);

  async function run(key: string, fn: () => Promise<{ id: number; code?: string }>) {
    setBusy(key);
    setError(null);
    try {
      const r = await fn();
      if (r.code) {
        setMade(r.code);
        setName('');
        load();
      } else {
        router.push({ pathname: '/group/[id]', params: { id: String(r.id) } });
      }
    } catch (e) {
      setError(e instanceof ApiError ? (e.field('code') ?? e.field('name') ?? e.field('nickname') ?? e.message) : t.common.offline);
    } finally {
      setBusy(null);
    }
  }

  return (
    <Screen
      hero={
        <>
          <HeroTitle>{T.title}</HeroTitle>
          <HeroLead>{T.lead}</HeroLead>
        </>
      }
      footer={<Button title={T.back} kind="secondary" onPress={() => (router.canGoBack() ? router.back() : router.replace('/me'))} />}
    >
      {error ? <ErrorText>{error}</ErrorText> : null}
      <Label>{T.mine}</Label>
      {list && !list.mine.length ? <Lead muted>{T.none}</Lead> : null}
      {list?.mine.map((g) => (
        <Pressable
          key={g.id}
          accessibilityRole="button"
          style={styles.row}
          onPress={() => router.push({ pathname: '/group/[id]', params: { id: String(g.id) } })}
        >
          <View style={styles.flex}>
            <Text style={styles.kind}>{T.kind[g.kind]}</Text>
            <Text style={styles.title}>{g.name}</Text>
            <Text style={styles.small}>{T.members(g.members, g.studying)}</Text>
            {g.cheering ? <Text style={styles.kind}>{T.cheering(g.cheering)}</Text> : null}
          </View>
          <Text style={styles.go}>›</Text>
        </Pressable>
      ))}
      <Card>
        <Field label={T.codeLabel} value={code} onChangeText={setCode} autoCapitalize="characters" placeholder="GRP-XXXX-XX" />
        <Button
          title={T.joinNow}
          busy={busy === 'code'}
          disabled={code.trim().length < 8}
          onPress={() => run('code', () => api.joinGroup({ code }))}
        />
      </Card>
      <Card>
        <Field label={T.nameLabel} value={name} onChangeText={setName} maxLength={40} />
        <Button
          title={T.createNow}
          kind="secondary"
          busy={busy === 'new'}
          disabled={name.trim().length < 3}
          onPress={() => run('new', () => api.createGroup(name))}
        />
        {made ? <Lead>{T.created(made)}</Lead> : null}
      </Card>
      {list?.open.length ? (
        <>
          <Label>{T.open}</Label>
          <Lead muted>{T.openLead}</Lead>
          {list.open.map((g) => (
            <View key={g.id} style={styles.row}>
              <View style={styles.flex}>
                <Text style={styles.title}>{g.name}</Text>
                <Text style={styles.small}>
                  {g.members} / {g.max}
                </Text>
                {joining === g.id ? (
                  <>
                    <Field label={T.nickname} value={nickname} onChangeText={setNickname} maxLength={20} />
                    <Button
                      title={T.joinNow}
                      busy={busy === `o${g.id}`}
                      disabled={nickname.trim().length < 3}
                      onPress={() => run(`o${g.id}`, () => api.joinGroup({ group_id: g.id, nickname }))}
                    />
                  </>
                ) : null}
              </View>
              {joining !== g.id ? (
                g.full ? (
                  <Text style={styles.small}>{T.full}</Text>
                ) : (
                  <Button title={T.joinNow} kind="link" onPress={() => (setJoining(g.id), setNickname(''))} />
                )
              ) : null}
            </View>
          ))}
        </>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    padding: spacing.md,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    marginBottom: spacing.sm,
  },
  flex: { flex: 1, gap: 2 },
  kind: { fontFamily: fonts.body, fontSize: 12, color: colors.primary },
  title: { fontFamily: fonts.heading, fontSize: 16, color: colors.text },
  small: { fontFamily: fonts.body, fontSize: 13, color: colors.textMuted },
  go: { fontFamily: fonts.heading, fontSize: 22, color: colors.primary },
});
