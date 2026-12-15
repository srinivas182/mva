import { ApiError, colors, type PilotState, radius } from '@mva/shared';
import { useEffect, useState } from 'react';
import { Pressable, Share, StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, ErrorText, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const P = t.pilot;

/** Sprint 15C: three questions for the student, and a link the student can send a parent. */
export default function PilotFeedback() {
  const { api } = useSession();
  const [state, setState] = useState<PilotState | null>(null);
  const [scores, setScores] = useState<Record<string, number>>({});
  const [comment, setComment] = useState('');
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api.pilot().then(setState, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
  }, [api]);

  if (!state && !error) return <Loading />;
  const questions = state?.feedback?.questions ?? {};
  const keys = Object.keys(questions);
  const ready = keys.length > 0 && keys.every((k) => scores[k]);

  async function send() {
    setBusy(true);
    setError(null);
    try {
      setState(await api.pilotFeedback(scores, comment.trim() || undefined));
      setSent(true);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Page footer={!sent && keys.length ? <Button title={P.send} onPress={send} busy={busy} disabled={!ready} /> : undefined}>
      <Text accessibilityRole="header" style={styles.heading}>
        {P.feedbackTitle}
      </Text>
      {sent || !keys.length ? (
        <Lead>{P.thanks}</Lead>
      ) : (
        <>
          <Lead>{P.feedbackLead}</Lead>
          {keys.map((k) => (
            <View key={k} style={styles.q}>
              <Text style={styles.qText}>{questions[k]}</Text>
              <View style={styles.scale} accessibilityRole="radiogroup">
                {[1, 2, 3, 4, 5].map((n) => (
                  <Pressable
                    key={n}
                    accessibilityRole="radio"
                    accessibilityState={{ checked: scores[k] === n }}
                    onPress={() => setScores({ ...scores, [k]: n })}
                    style={[styles.pick, scores[k] === n && styles.pickOn]}
                  >
                    <Text style={[styles.pickText, scores[k] === n && styles.pickTextOn]}>{n}</Text>
                  </Pressable>
                ))}
              </View>
            </View>
          ))}
          <TextInput
            accessibilityLabel={P.comment}
            placeholder={P.comment}
            value={comment}
            onChangeText={setComment}
            maxLength={500}
            multiline
            style={styles.comment}
          />
        </>
      )}
      {state?.parent_link ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => Share.share({ message: P.shareText(state.parent_link ?? '') })}
          style={styles.parent}
        >
          <Text style={styles.parentText}>{P.askParent}</Text>
        </Pressable>
      ) : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  q: { gap: 8, marginTop: 10 },
  qText: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 15, lineHeight: 22 },
  scale: { flexDirection: 'row', gap: 8 },
  pick: {
    flex: 1,
    minHeight: 48,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: '#C9D6DA',
    alignItems: 'center',
    justifyContent: 'center',
  },
  pickOn: { backgroundColor: colors.primaryDeep, borderColor: colors.primaryDeep },
  pickText: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16 },
  pickTextOn: { color: '#fff' },
  comment: {
    marginTop: 12,
    minHeight: 90,
    borderWidth: 1,
    borderColor: '#C9D6DA',
    borderRadius: radius.md,
    padding: 12,
    fontFamily: fonts.body,
    fontSize: 15,
    textAlignVertical: 'top',
  },
  parent: {
    marginTop: 16,
    minHeight: 48,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.primary,
    alignItems: 'center',
    justifyContent: 'center',
  },
  parentText: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 15 },
});
