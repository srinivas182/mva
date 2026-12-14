import { colors, type MentorInbox, spacing } from '@mva/shared';
import { useEffect, useState } from 'react';
import { StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, Card, Label } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

/**
 * Sprint 10C: the student's mentor. Cheers and notes in the mentor's words; a weekly goal the
 * student accepts or changes to a number that suits them, with progress counted automatically.
 */
export function MentorCard() {
  const { api } = useSession();
  const T = t.mentor;
  const [inbox, setInbox] = useState<MentorInbox | null>(null);
  const [changing, setChanging] = useState<number | null>(null);
  const [target, setTarget] = useState('');

  useEffect(() => {
    api.mentor().then(setInbox, () => undefined);
  }, [api]);

  async function answer(id: number, a: 'accept' | 'change') {
    try {
      setInbox(await api.answerGoal(id, a, a === 'change' ? Number(target) : undefined));
      setChanging(null);
    } catch {
      // the card stays as it was; the student can try again
    }
  }

  if (inbox && !inbox.mentor && (inbox.can_request || inbox.requested)) {
    return (
      <Card>
        <Label>{T.askTitle}</Label>
        <Text style={styles.small}>{T.askLead}</Text>
        <Text style={styles.small}>{T.sees(inbox.sees.join('; '))}</Text>
        <Text style={styles.small}>{inbox.never}</Text>
        {inbox.requested ? (
          <Text style={styles.title}>{T.asked}</Text>
        ) : (
          <Button title={T.ask} kind="secondary" onPress={() => api.requestMentor().then(setInbox, () => undefined)} />
        )}
      </Card>
    );
  }
  if (!inbox?.mentor) return null;
  const goal = inbox.messages.find((m) => m.kind === 'goal' && m.goal?.done !== null);
  const others = inbox.messages.filter((m) => m.kind !== 'goal').slice(0, 3);
  return (
    <Card>
      <Label>{T.title(inbox.mentor.name)}</Label>
      <Text style={styles.small}>{T.from(inbox.mentor.from)}</Text>
      {goal?.goal ? (
        <View style={styles.item}>
          {goal.goal.status === 'proposed' ? (
            <>
              <Text style={styles.title}>{T.goalAsk(goal.goal.target, goal.goal.label)}</Text>
              {changing === goal.id ? (
                <View style={styles.row}>
                  <TextInput
                    style={styles.input}
                    keyboardType="number-pad"
                    value={target}
                    onChangeText={setTarget}
                    accessibilityLabel={T.change}
                    maxLength={2}
                  />
                  <Button title={T.save} onPress={() => answer(goal.id, 'change')} />
                </View>
              ) : (
                <View style={styles.row}>
                  <Button title={T.accept} onPress={() => answer(goal.id, 'accept')} />
                  <Button title={T.change} kind="link" onPress={() => (setTarget(String(goal.goal?.target ?? '')), setChanging(goal.id))} />
                </View>
              )}
            </>
          ) : (
            <Text style={styles.title}>
              {(goal.goal.done ?? 0) >= goal.goal.target ? T.goalDone : T.goalOn(goal.goal.done ?? 0, goal.goal.target, goal.goal.label)}
            </Text>
          )}
        </View>
      ) : null}
      {others.map((m) => (
        <View key={m.id} style={styles.item}>
          <Text style={styles.title}>{m.text}</Text>
          <Text style={styles.small}>{m.at}</Text>
        </View>
      ))}
    </Card>
  );
}

const styles = StyleSheet.create({
  item: { gap: spacing.xs, paddingTop: spacing.sm },
  row: { flexDirection: 'row', gap: spacing.sm, alignItems: 'center', flexWrap: 'wrap' },
  title: { fontFamily: fonts.heading, fontSize: 16, color: colors.text },
  small: { fontFamily: fonts.body, fontSize: 13, color: colors.textMuted },
  input: {
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 8,
    paddingHorizontal: spacing.sm,
    height: 40,
    width: 64,
    color: colors.text,
    fontFamily: fonts.body,
  },
});
