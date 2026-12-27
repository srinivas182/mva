import { ApiError, colors, radius, spacing, type Doubt } from '@mva/shared';
import { router } from 'expo-router';
import { type ReactNode, useEffect, useState } from 'react';
import { Image, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { CameraIcon, GalleryIcon, MicIcon } from '@/components/icons';
import { Button, Card, ErrorText, HeroLead, HeroTitle, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { appendPhoto, pickQuestionPhoto, type QuestionPhoto } from '@/lib/photo';
import { authToken, useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';
import { useVoice } from '@/lib/voice';

const T = t.mayura;
type Teacher = { subject: string; teacher: string; key: string };

/**
 * Ask Mayura (Sprint 7B): one place to ask anything, from any screen. Typed, spoken or a photo of a
 * question; the right AI teacher answers, always labelled as AI. "Didn't help" and unsure answers go
 * to a subject expert, whose answer appears here.
 */
export default function AskMayura() {
  const { api } = useSession();
  const [teachers, setTeachers] = useState<Teacher[]>([]);
  const [doubts, setDoubts] = useState<Doubt[] | null>(null);
  const [question, setQuestion] = useState('');
  const [spoken, setSpoken] = useState(false);
  const [photo, setPhoto] = useState<QuestionPhoto | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [note, setNote] = useState<string | null>(null); // Sprint 26D: a guardrail reply is a calm note, not an error
  const voice = useVoice((text) => {
    setQuestion(text);
    setSpoken(true);
  });

  useEffect(() => {
    api.mayuraTeachers().then(
      (r) => setTeachers(r.teachers),
      () => undefined,
    );
    api.mayuraDoubts().then(
      (r) => setDoubts(r.doubts),
      () => setDoubts([]),
    );
  }, [api]);

  const voiceMessage =
    voice.error === 'unavailable'
      ? T.voiceUnavailable
      : voice.error === 'not-allowed'
        ? T.voiceNotAllowed
        : voice.error
          ? T.voiceError
          : null;
  const canSend = !busy && (question.trim().length >= 3 || photo !== null);

  async function addPhoto(from: 'camera' | 'library') {
    setError(null);
    try {
      const p = await pickQuestionPhoto(from);
      if (p) setPhoto(p);
    } catch {
      setError(t.common.somethingWrong);
    }
  }

  async function send() {
    if (!canSend) return;
    if (voice.listening) voice.stop();
    setBusy(true);
    setError(null);
    try {
      const form = new FormData();
      if (question.trim()) form.append('question', question.trim());
      form.append('via', spoken ? 'voice' : 'text');
      if (photo) await appendPhoto(form, photo);
      const { doubt } = await api.askMayura(form);
      setDoubts((d) => [doubt, ...(d ?? [])]);
      setQuestion('');
      setPhoto(null);
      setSpoken(false);
    } catch (e) {
      if (e instanceof ApiError && e.code === 'ai_guardrail') setNote(e.message);
      else setError(e instanceof ApiError ? e.message : T.offline);
    } finally {
      setBusy(false);
    }
  }

  async function feedback(d: Doubt, helpful: boolean) {
    try {
      const { doubt } = await api.doubtFeedback(d.id, helpful);
      setDoubts((all) => (all ?? []).map((x) => (x.id === d.id ? doubt : x)));
    } catch {
      /* try again later */
    }
  }

  const back = () => (router.canGoBack() ? router.back() : router.replace('/home'));

  return (
    <Screen
      hero={
        <>
          <HeroTitle>{T.title}</HeroTitle>
          <HeroLead>{T.lead}</HeroLead>
          {teachers.length > 0 ? (
            <View style={styles.teachers} accessibilityLabel={T.teachers}>
              {teachers.map((x) => (
                <View key={x.subject} style={styles.teacher}>
                  <View style={[styles.dot, { backgroundColor: DOT[x.key] ?? colors.gold }]}>
                    <Text style={styles.dotText}>{x.teacher.slice(0, 1)}</Text>
                  </View>
                  <View>
                    <Text style={styles.teacherName}>{x.teacher}</Text>
                    <Text style={styles.teacherSubject}>{x.subject}</Text>
                  </View>
                </View>
              ))}
            </View>
          ) : null}
        </>
      }
      footer={<Button title={T.back} kind="secondary" onPress={back} />}
    >
      <Card>
        <TextInput
          accessibilityLabel={T.title}
          style={styles.input}
          placeholder={T.placeholder}
          placeholderTextColor={colors.textMuted}
          value={question}
          onChangeText={(v) => {
            setQuestion(v);
            if (!v) setSpoken(false);
          }}
          multiline
          maxLength={1000}
        />
        {photo ? (
          <View style={styles.photoRow}>
            <Image source={{ uri: photo.uri }} style={styles.thumb} accessibilityLabel={T.yourPhoto} />
            <View style={styles.flex}>
              <Lead muted>{T.photoAdded}</Lead>
              <Pressable accessibilityRole="button" onPress={() => setPhoto(null)}>
                <Text style={styles.link}>{T.removePhoto}</Text>
              </Pressable>
            </View>
          </View>
        ) : null}
        <View style={styles.tools}>
          <Tool
            label={voice.listening ? T.listening : T.speak}
            active={voice.listening}
            onPress={() => (voice.listening ? voice.stop() : voice.start())}
            icon={<MicIcon color={voice.listening ? '#fff' : colors.primary} size={20} />}
          />
          {Platform.OS !== 'web' ? (
            <Tool label={T.camera} onPress={() => addPhoto('camera')} icon={<CameraIcon color={colors.primary} size={20} />} />
          ) : null}
          <Tool label={T.gallery} onPress={() => addPhoto('library')} icon={<GalleryIcon color={colors.primary} size={20} />} />
        </View>
        {voiceMessage ? <Lead muted>{voiceMessage}</Lead> : null}
        {error ? <ErrorText>{error}</ErrorText> : null}
        {note ? <Lead muted>{note}</Lead> : null}
        <Button title={busy ? T.thinking : T.send} onPress={send} busy={busy} disabled={!canSend} />
      </Card>

      {doubts && doubts.length === 0 ? <Lead muted>{T.empty}</Lead> : null}
      {doubts && doubts.length > 0 ? <Text style={styles.earlier}>{T.earlier}</Text> : null}
      {(doubts ?? []).map((d) => (
        <View key={d.id} style={styles.thread}>
          {d.question !== '(photo)' ? <Text style={styles.q}>{d.question}</Text> : null}
          {d.photo ? <PhotoBubble uri={api.doubtPhotoUrl(d.id)} /> : null}
          <View style={[styles.answer, d.kind === 'upset' && styles.care]}>
            <Text style={styles.aiLabel}>{d.kind === 'upset' ? T.caring(d.teacher) : `${t.lesson.aiLabel(d.teacher)} · ${d.subject}`}</Text>
            {d.photo_text ? (
              <Text style={styles.readAs}>
                {T.readAs}: {d.photo_text}
              </Text>
            ) : null}
            <Text style={styles.answerText}>{d.answer}</Text>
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
    </Screen>
  );
}

const DOT: Record<string, string> = { physics: colors.lagoon, chemistry: colors.gold, biology: '#7BC47F', maths: colors.indigo };

function Tool({ label, icon, onPress, active }: { label: string; icon: ReactNode; onPress: () => void; active?: boolean }) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={label} onPress={onPress} style={[styles.tool, active && styles.toolActive]}>
      {icon}
      <Text style={[styles.toolText, active && styles.toolTextActive]}>{label}</Text>
    </Pressable>
  );
}

/** The student's own photo; it needs their sign-in, so it is fetched with the token. */
function PhotoBubble({ uri }: { uri: string }) {
  const [src, setSrc] = useState<string | null>(Platform.OS === 'web' ? null : uri);
  useEffect(() => {
    if (Platform.OS !== 'web') return;
    let url: string | null = null;
    fetch(uri, { headers: { Authorization: `Bearer ${authToken() ?? ''}` } })
      .then((r) => (r.ok ? r.blob() : Promise.reject(new Error(String(r.status)))))
      .then((b) => {
        url = URL.createObjectURL(b);
        setSrc(url);
      })
      .catch(() => undefined);
    return () => {
      if (url) URL.revokeObjectURL(url);
    };
  }, [uri]);
  if (!src) return <View style={styles.sent} />;
  return (
    <Image
      source={{ uri: src, headers: Platform.OS === 'web' ? undefined : { Authorization: `Bearer ${authToken() ?? ''}` } }}
      style={styles.sent}
      resizeMode="cover"
      accessibilityLabel={T.yourPhoto}
    />
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1, gap: 4 },
  teachers: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.md, marginTop: spacing.sm },
  teacher: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  dot: { width: 34, height: 34, borderRadius: 17, alignItems: 'center', justifyContent: 'center' },
  dotText: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 15 },
  teacherName: { color: '#fff', fontFamily: fonts.heading, fontSize: 14 },
  teacherSubject: { color: '#A9C3C5', fontFamily: fonts.body, fontSize: 12 },
  input: {
    minHeight: 96,
    borderWidth: 1.5,
    borderColor: colors.border,
    borderRadius: radius.md,
    padding: spacing.md,
    fontFamily: fonts.bodyBold,
    fontSize: 16,
    color: colors.text,
    textAlignVertical: 'top',
  },
  tools: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  tool: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: 14,
    paddingVertical: 10,
    borderRadius: 99,
    borderWidth: 1.5,
    borderColor: colors.border,
    backgroundColor: colors.surface,
  },
  toolActive: { backgroundColor: colors.primary, borderColor: colors.primary },
  toolText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
  toolTextActive: { color: '#fff' },
  photoRow: { flexDirection: 'row', gap: spacing.md, alignItems: 'center' },
  thumb: { width: 72, height: 72, borderRadius: radius.md, backgroundColor: colors.background },
  link: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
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
  sent: { alignSelf: 'flex-end', width: 180, height: 135, borderRadius: 16, backgroundColor: colors.background },
  answer: { backgroundColor: colors.surface, borderRadius: 16, padding: 12, gap: 6, borderWidth: 1, borderColor: colors.border },
  care: { backgroundColor: '#FFF4D9', borderColor: '#F5D890' },
  expertBox: { backgroundColor: '#E8F7EE', borderColor: '#BFE5CC' },
  aiLabel: { color: colors.primary, fontFamily: fonts.strong, fontSize: 12 },
  expertLabel: { color: '#1E7A43' },
  readAs: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13, fontStyle: 'italic' },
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
