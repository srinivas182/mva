import type { ApiClient, Doubt } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, Card, ErrorText, Label, Lead } from '@/components/ui';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

/**
 * "Ask Kanad" inside a lesson (Sprint 4C). The answer is always labelled as AI; when the student
 * gives numbers for a lens, the scene replays with them. Unsure or unhelpful answers go to a
 * subject expert, whose answer appears here later.
 */
export function AskTeacher({
  api,
  lessonId,
  sceneIndex,
  teacher,
  onShow,
  startOpen = false,
}: {
  api: ApiClient;
  lessonId: number;
  sceneIndex: number;
  teacher: string;
  onShow: (show: NonNullable<Doubt['show']>) => void;
  /** Sprint 20: opened from the Ask button at the top of the lesson. */
  startOpen?: boolean;
}) {
  const [open, setOpen] = useState(startOpen);
  const [question, setQuestion] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [note, setNote] = useState<string | null>(null);
  const [doubts, setDoubts] = useState<Doubt[]>([]);

  useEffect(() => {
    api.doubts(lessonId).then(
      (r) => setDoubts(r.doubts),
      () => undefined,
    );
  }, [api, lessonId]);

  async function send() {
    if (question.trim().length < 3) return;
    setBusy(true);
    setError(null);
    setNote(null);
    try {
      const { doubt } = await api.ask(lessonId, sceneIndex, question.trim());
      setDoubts((d) => [doubt, ...d]);
      setQuestion('');
      if (doubt.show) onShow(doubt.show);
    } catch (e) {
      const status = (e as { status?: number }).status;
      // Sprint 26D: a guardrail reply (code "ai_guardrail") reads as a note, not an error.
      if ((e as { code?: string }).code === 'ai_guardrail') setNote((e as Error).message);
      else setError(status === undefined ? t.lesson.askOffline : ((e as Error).message ?? t.common.somethingWrong));
    } finally {
      setBusy(false);
    }
  }

  async function feedback(d: Doubt, helpful: boolean) {
    try {
      const { doubt } = await api.doubtFeedback(d.id, helpful);
      setDoubts((all) => all.map((x) => (x.id === d.id ? doubt : x)));
    } catch {
      /* try again later */
    }
  }

  if (!open) {
    return (
      <Pressable accessibilityRole="button" onPress={() => setOpen(true)} style={styles.askBar}>
        <View style={styles.avatar}>
          <Text style={styles.avatarText}>{teacher.slice(0, 1)}</Text>
        </View>
        <View style={styles.flex}>
          <Text style={styles.askTitle}>{t.lesson.ask(teacher)}</Text>
          <Text style={styles.askSub}>{t.lesson.askLead(teacher)}</Text>
        </View>
      </Pressable>
    );
  }

  return (
    <Card>
      <Label>{t.lesson.ask(teacher)}</Label>
      <TextInput
        accessibilityLabel={t.lesson.ask(teacher)}
        style={styles.input}
        placeholder={t.lesson.askPlaceholder}
        placeholderTextColor={colors.textMuted}
        value={question}
        onChangeText={setQuestion}
        multiline
        maxLength={1000}
      />
      {error ? <ErrorText>{error}</ErrorText> : null}
      {note ? <Lead muted>{note}</Lead> : null}
      <Button title={busy ? t.lesson.asking(teacher) : t.lesson.send} onPress={send} busy={busy} disabled={question.trim().length < 3} />
      {doubts.length > 0 ? <Text style={styles.earlier}>{t.lesson.earlier}</Text> : null}
      {doubts.map((d) => (
        <View key={d.id} style={styles.thread}>
          <Text style={styles.q}>{d.question}</Text>
          <View style={[styles.answer, d.kind === 'upset' && styles.care]}>
            <Text style={styles.aiLabel}>{t.lesson.aiLabel(d.teacher)}</Text>
            <Text style={styles.answerText}>{d.answer}</Text>
            {d.show ? <Text style={styles.small}>{t.lesson.replayed}</Text> : null}
          </View>
          {d.expert_answer ? (
            <View style={[styles.answer, styles.expertBox]}>
              <Text style={[styles.aiLabel, styles.expertLabel]}>
                {d.answered_by?.role === 'lecturer' ? t.lesson.lecturer(d.answered_by.name) : t.lesson.expert}
              </Text>
              <Text style={styles.answerText}>{d.expert_answer}</Text>
            </View>
          ) : d.checking ? (
            <Text style={styles.small}>{d.with === 'lecturer' ? t.lesson.checkingLecturer : t.lesson.checking}</Text>
          ) : null}
          {d.kind === 'study' && d.helpful === null && !d.expert_answer ? (
            <View style={styles.row}>
              <Pressable accessibilityRole="button" onPress={() => feedback(d, true)} style={styles.chip}>
                <Text style={styles.chipText}>{t.lesson.helped}</Text>
              </Pressable>
              <Pressable accessibilityRole="button" onPress={() => feedback(d, false)} style={styles.chip}>
                <Text style={styles.chipText}>{t.lesson.notHelped}</Text>
              </Pressable>
            </View>
          ) : d.helpful !== null && !d.checking && !d.expert_answer ? (
            <Lead muted>{t.lesson.thanks}</Lead>
          ) : null}
        </View>
      ))}
    </Card>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1, gap: 2 },
  askBar: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    backgroundColor: colors.primaryDeep,
    borderRadius: radius.lg,
    padding: spacing.lg,
  },
  avatar: { width: 44, height: 44, borderRadius: 22, backgroundColor: colors.gold, alignItems: 'center', justifyContent: 'center' },
  avatarText: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 18 },
  askTitle: { color: '#fff', fontFamily: fonts.heading, fontSize: 16 },
  askSub: { color: '#A9C3C5', fontFamily: fonts.body, fontSize: 13, lineHeight: 18 },
  input: {
    minHeight: 84,
    borderWidth: 1.5,
    borderColor: colors.border,
    borderRadius: radius.md,
    padding: spacing.md,
    fontFamily: fonts.bodyBold,
    fontSize: 16,
    color: colors.text,
    textAlignVertical: 'top',
  },
  earlier: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13, marginTop: spacing.sm },
  thread: { gap: spacing.sm, paddingTop: spacing.sm },
  q: {
    alignSelf: 'flex-end',
    maxWidth: '88%',
    backgroundColor: colors.primary,
    color: '#fff',
    borderRadius: 16,
    padding: 12,
    fontFamily: fonts.bodyBold,
    fontSize: 15,
    overflow: 'hidden',
  },
  answer: { backgroundColor: colors.background, borderRadius: 16, padding: 12, gap: 4 },
  care: { backgroundColor: '#FFF4D9' },
  expertBox: { backgroundColor: '#E8F7EE' },
  aiLabel: { color: colors.primary, fontFamily: fonts.strong, fontSize: 12 },
  expertLabel: { color: '#1E7A43' },
  answerText: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  row: { flexDirection: 'row', gap: spacing.sm },
  chip: {
    paddingHorizontal: 14,
    paddingVertical: 8,
    borderRadius: 99,
    borderWidth: 1.5,
    borderColor: colors.border,
    backgroundColor: colors.surface,
  },
  chipText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 13 },
});
