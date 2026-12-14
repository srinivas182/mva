import { type CollegeClass, colors, spacing } from '@mva/shared';
import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { Button, Card, Label, Lead } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

/**
 * Sprint 10A: the student's classes at their college. An invitation shows exactly what lecturers
 * and the mentor will see before the student joins (a parent says yes too for under-18s); leaving
 * is always one confirmation away.
 */
export function CollegeCard() {
  const { api } = useSession();
  const T = t.college;
  const [classes, setClasses] = useState<CollegeClass[]>([]);
  const [busy, setBusy] = useState<number | null>(null);
  const [confirmLeave, setConfirmLeave] = useState<number | null>(null);

  useEffect(() => {
    api.classes().then(
      (r) => setClasses(r.classes),
      () => undefined,
    );
  }, [api]);

  async function act(id: number, action: 'agree' | 'decline' | 'leave') {
    setBusy(id);
    try {
      setClasses((await api.classAction(id, action)).classes);
      setConfirmLeave(null);
    } catch {
      // keep the card as it was; the student can try again
    } finally {
      setBusy(null);
    }
  }

  if (!classes.length) return null;
  return (
    <Card>
      <Label>{T.title}</Label>
      {classes.map((c) => (
        <View key={c.id} style={styles.item}>
          <Text style={styles.title}>{c.status === 'active' ? T.in(c.batch, c.college) : T.invite(c.batch, c.college)}</Text>
          {c.lecturers.length ? (
            <Text style={styles.small}>
              {T.teachers}: {c.lecturers.map((l) => (l.subject ? `${l.name} (${l.subject})` : l.name)).join(', ')}
            </Text>
          ) : null}
          <Text style={styles.small}>
            {c.status === 'active' ? T.seen : T.sees}: {c.sees.join('; ')}.
          </Text>
          <Text style={styles.small}>{c.never}</Text>
          {c.status === 'invited' ? (
            <View style={styles.row}>
              <Button title={c.needs_parent ? T.joinParent : T.join} busy={busy === c.id} onPress={() => act(c.id, 'agree')} />
              <Button title={T.no} kind="link" onPress={() => act(c.id, 'decline')} />
            </View>
          ) : c.status === 'waiting_parent' ? (
            <Lead muted>{T.waiting}</Lead>
          ) : c.status === 'parent_declined' ? (
            <Lead muted>{T.parentNo}</Lead>
          ) : confirmLeave === c.id ? (
            <View style={styles.row}>
              <Text style={styles.small}>{T.leaveConfirm}</Text>
              <Button title={T.leave} kind="secondary" busy={busy === c.id} onPress={() => act(c.id, 'leave')} />
            </View>
          ) : (
            <Button title={T.leave} kind="link" onPress={() => setConfirmLeave(c.id)} />
          )}
        </View>
      ))}
    </Card>
  );
}

const styles = StyleSheet.create({
  item: { gap: spacing.xs, paddingVertical: spacing.sm },
  title: { fontFamily: fonts.heading, fontSize: 16, color: colors.text },
  small: { fontFamily: fonts.body, fontSize: 13, color: colors.textMuted },
  row: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: spacing.sm },
});
