import { ApiError, colors, radius, type ReportKind, type ReportReason, type ReportView } from '@mva/shared';
import { useState } from 'react';
import { Modal, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const R = t.report;

const REASONS: Record<ReportKind, ReportReason[]> = {
  question: ['wrong_answer', 'unclear', 'typo', 'other'],
  scene: ['unclear', 'model_wrong', 'typo', 'other'],
  flashcard: ['wrong_answer', 'unclear', 'typo', 'other'],
  examiner: ['unclear', 'typo', 'other'],
  model: ['model_wrong', 'other'],
};

/**
 * "Report a problem" (Sprint 5E): on every question, lesson scene, flashcard and examiner card.
 * Content goes live once it passes the automatic checks, so students and experts using the app
 * are the safety net; enough reports hide an item until HQ fixes it.
 */
export function ReportButton({
  kind,
  id,
  sceneIndex,
  card,
  captureView,
}: {
  kind: ReportKind;
  id: number;
  sceneIndex?: number;
  card?: number;
  /** Sprint 13D: a 3D scene sends what the student was looking at (camera, moment and a small picture). */
  captureView?: () => Promise<{ view: ReportView; image: string | null } | null>;
}) {
  const { api, student } = useSession();
  const [checked, setChecked] = useState(false);
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState<ReportReason | null>(null);
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function send() {
    if (!reason) return;
    setBusy(true);
    setError(null);
    try {
      const seen = captureView && (reason === 'model_wrong' || reason === 'unclear') ? await captureView().catch(() => null) : null;
      await api.report({
        kind,
        id,
        reason,
        note: note.trim() || undefined,
        scene_index: sceneIndex,
        card,
        view: seen?.view,
        snapshot: seen?.image ?? undefined,
      });
      setDone(true);
      setOpen(false);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  if (done) return <Text style={styles.sent}>{R.sent}</Text>;

  async function looksRight() {
    try {
      await api.looksRight({ kind, id, scene_index: sceneIndex, card });
      setChecked(true);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    }
  }

  return (
    <>
      <View style={styles.actions}>
        {student?.expert ? (
          checked ? (
            <Text style={styles.sent}>{R.checked}</Text>
          ) : (
            <Pressable accessibilityRole="button" onPress={looksRight} style={styles.link} hitSlop={8}>
              <Text style={[styles.linkText, styles.looksRight]}>{R.looksRight}</Text>
            </Pressable>
          )
        ) : null}
        <Pressable accessibilityRole="button" onPress={() => setOpen(true)} style={styles.link} hitSlop={8}>
          <Text style={styles.linkText}>{R.open}</Text>
        </Pressable>
      </View>
      {error && !open ? <Text style={styles.error}>{error}</Text> : null}
      <Modal visible={open} transparent animationType="slide" onRequestClose={() => setOpen(false)}>
        <View style={styles.backdrop}>
          <View style={styles.sheet} accessibilityViewIsModal>
            <Text accessibilityRole="header" style={styles.title}>
              {R.title}
            </Text>
            <Text style={styles.lead}>{R.lead}</Text>
            {captureView ? <Text style={styles.lead}>{R.viewNote}</Text> : null}
            <View style={styles.reasons} accessibilityRole="radiogroup">
              {REASONS[kind].map((r) => (
                <Pressable
                  key={r}
                  accessibilityRole="radio"
                  accessibilityState={{ selected: reason === r }}
                  onPress={() => setReason(r)}
                  style={[styles.reason, reason === r && styles.reasonOn]}
                >
                  <Text style={[styles.reasonText, reason === r && styles.reasonTextOn]}>{R.reasons[r]}</Text>
                </Pressable>
              ))}
            </View>
            <TextInput
              accessibilityLabel={R.note}
              placeholder={R.note}
              placeholderTextColor={colors.textMuted}
              value={note}
              onChangeText={setNote}
              multiline
              maxLength={1000}
              style={styles.note}
            />
            {error ? <Text style={styles.error}>{error}</Text> : null}
            <View style={styles.row}>
              <Pressable accessibilityRole="button" onPress={() => setOpen(false)} style={styles.cancel}>
                <Text style={styles.cancelText}>{R.cancel}</Text>
              </Pressable>
              <Pressable
                accessibilityRole="button"
                accessibilityState={{ disabled: !reason || busy }}
                disabled={!reason || busy}
                onPress={send}
                style={[styles.send, (!reason || busy) && styles.off]}
              >
                <Text style={styles.sendText}>{R.send}</Text>
              </Pressable>
            </View>
          </View>
        </View>
      </Modal>
    </>
  );
}

const styles = StyleSheet.create({
  link: { alignSelf: 'flex-start', paddingVertical: 6 },
  actions: { flexDirection: 'row', gap: 18, alignItems: 'center' },
  looksRight: { color: colors.primary },
  linkText: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13, textDecorationLine: 'underline' },
  sent: { color: colors.primary, fontFamily: fonts.bodyBold, fontSize: 13 },
  backdrop: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(7,26,36,0.45)' },
  sheet: {
    gap: 14,
    padding: 22,
    paddingBottom: 32,
    borderTopLeftRadius: 28,
    borderTopRightRadius: 28,
    backgroundColor: colors.surface,
    width: '100%',
    maxWidth: 560,
    alignSelf: 'center',
  },
  title: { color: colors.text, fontFamily: fonts.display, fontSize: 22 },
  lead: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  reasons: { gap: 8 },
  reason: { minHeight: 48, paddingHorizontal: 16, justifyContent: 'center', borderRadius: 16, borderWidth: 1, borderColor: '#C7D8DA' },
  reasonOn: { backgroundColor: colors.primaryDeep, borderColor: colors.primaryDeep },
  reasonText: { color: colors.text, fontFamily: fonts.bodyBold, fontSize: 15 },
  reasonTextOn: { color: '#fff' },
  note: {
    minHeight: 72,
    padding: 12,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: '#C7D8DA',
    color: colors.text,
    fontFamily: fonts.body,
    fontSize: 15,
    textAlignVertical: 'top',
  },
  error: { color: colors.danger, fontFamily: fonts.bodyBold, fontSize: 13 },
  row: { flexDirection: 'row', gap: 10 },
  cancel: {
    flex: 1,
    height: 52,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: '#C7D8DA',
    alignItems: 'center',
    justifyContent: 'center',
  },
  cancelText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 15 },
  send: {
    flex: 1.3,
    height: 52,
    borderRadius: radius.pill,
    backgroundColor: colors.primaryDeep,
    alignItems: 'center',
    justifyContent: 'center',
  },
  sendText: { color: '#fff', fontFamily: fonts.display, fontSize: 15 },
  off: { opacity: 0.4 },
});
