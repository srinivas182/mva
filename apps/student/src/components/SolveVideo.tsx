import { ApiError, colors, radius, type SolveVideo as Video, spacing } from '@mva/shared';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Modal, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { AiNote } from '@/components/AiNote';
import { ScenePlayer } from '@/components/lesson/ScenePlayer';
import type { PlayerEvent, ScenePlayerHandle } from '@/components/lesson/sceneHtml';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

const V = t.solveVideo;

/**
 * Sprint 20C: a short solve-with-me board video (the question, the working line by line, the trap)
 * for a real past question or a question of a submitted test. Opens in a sheet over the screen.
 */
export function SolveVideoButton({ load, label }: { load: () => Promise<Video>; label?: string }) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <Pressable accessibilityRole="button" onPress={() => setOpen(true)} style={styles.button}>
        <Text style={styles.buttonText}>▶ {label ?? V.watch}</Text>
      </Pressable>
      {open ? <SolveVideoSheet load={load} onClose={() => setOpen(false)} /> : null}
    </>
  );
}

function SolveVideoSheet({ load, onClose }: { load: () => Promise<Video>; onClose: () => void }) {
  const [video, setVideo] = useState<Video | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [i, setI] = useState(0);
  const [noGl, setNoGl] = useState(false);
  const player = useRef<ScenePlayerHandle>(null);
  const booted = useRef(false);

  // Loaded once when the sheet opens (the parent may pass a new function on every render).
  const loader = useRef(load);
  useEffect(() => {
    loader.current().then(setVideo, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
  }, []);

  const doc = video?.scenes[i]?.doc;
  useEffect(() => {
    if (booted.current && doc) player.current?.send({ type: 'load', doc, models: {}, autoplay: true, quality: 'low' });
  }, [doc]);
  const onEvent = useCallback(
    (e: PlayerEvent) => {
      if (e.type === 'boot') {
        booted.current = true;
        if (doc) player.current?.send({ type: 'load', doc, models: {}, autoplay: true, quality: 'low' });
      } else if (e.type === 'nogl') setNoGl(true);
    },
    [doc],
  );

  const scene = video?.scenes[i];
  return (
    <Modal visible animationType="slide" onRequestClose={onClose} transparent>
      <View style={styles.backdrop}>
        <View style={styles.sheet}>
          <View style={styles.head}>
            <Text style={styles.title} numberOfLines={1}>
              {video ? V.title(video.teacher, video.title) : V.loading}
            </Text>
            <Pressable accessibilityRole="button" onPress={onClose} hitSlop={12}>
              <Text style={styles.close}>{V.close}</Text>
            </Pressable>
          </View>
          {error ? <Text style={styles.error}>{error}</Text> : null}
          {!video && !error ? <ActivityIndicator color={colors.primary} /> : null}
          {video ? (
            <ScrollView contentContainerStyle={styles.body}>
              <View style={styles.chips}>
                {video.scenes.map((s, k) => (
                  <Pressable
                    key={s.title}
                    accessibilityRole="button"
                    accessibilityState={{ selected: k === i }}
                    onPress={() => setI(k)}
                    style={[styles.chip, k === i && styles.chipOn]}
                  >
                    <Text style={[styles.chipText, k === i && styles.chipTextOn]}>{s.title}</Text>
                  </Pressable>
                ))}
              </View>
              {noGl ? (
                <Text style={styles.error}>{t.practice.scene.noGl}</Text>
              ) : (
                <View style={styles.stage}>
                  <ScenePlayer ref={player} onEvent={onEvent} />
                </View>
              )}
              {scene ? (
                <View style={styles.caption}>
                  <Text style={styles.captionText}>{scene.narration}</Text>
                </View>
              ) : null}
              <View style={styles.nav}>
                <Pressable accessibilityRole="button" onPress={() => player.current?.send({ type: 'seek', t: 0 })} style={styles.secondary}>
                  <Text style={styles.secondaryText}>{V.replay}</Text>
                </Pressable>
                {i < video.scenes.length - 1 ? (
                  <Pressable accessibilityRole="button" onPress={() => setI(i + 1)} style={styles.primary}>
                    <Text style={styles.primaryText}>{V.next}</Text>
                  </Pressable>
                ) : (
                  <Pressable accessibilityRole="button" onPress={onClose} style={styles.primary}>
                    <Text style={styles.primaryText}>{V.done}</Text>
                  </Pressable>
                )}
              </View>
              {video.ai_note ? <AiNote /> : null}
            </ScrollView>
          ) : null}
        </View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  button: {
    alignSelf: 'flex-start',
    backgroundColor: colors.primaryDeep,
    borderRadius: radius.pill,
    paddingVertical: 9,
    paddingHorizontal: 16,
    marginTop: 6,
  },
  buttonText: { color: '#FFFFFF', fontFamily: fonts.bodyBold, fontSize: 14 },
  backdrop: { flex: 1, backgroundColor: 'rgba(7,26,36,0.6)', justifyContent: 'flex-end', alignItems: 'center' },
  sheet: {
    width: '100%',
    maxWidth: 760,
    maxHeight: '92%',
    backgroundColor: colors.surface,
    borderTopLeftRadius: 24,
    borderTopRightRadius: 24,
    padding: spacing.lg,
    gap: spacing.sm,
  },
  head: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: spacing.md },
  title: { flex: 1, fontFamily: fonts.heading, fontSize: 17, color: colors.primaryDeep },
  close: { fontFamily: fonts.bodyBold, fontSize: 15, color: colors.primary },
  body: { gap: spacing.sm, paddingBottom: spacing.md },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: { borderWidth: 1, borderColor: colors.border, borderRadius: radius.pill, paddingVertical: 7, paddingHorizontal: 13 },
  chipOn: { backgroundColor: '#0D3B3A', borderColor: '#0D3B3A' },
  chipText: { fontFamily: fonts.bodyBold, fontSize: 13, color: colors.primaryDeep },
  chipTextOn: { color: '#FFFFFF' },
  stage: { height: 280, borderRadius: radius.lg, overflow: 'hidden', backgroundColor: '#0B2F3A' },
  caption: { backgroundColor: colors.primaryDeep, borderRadius: 10, padding: 10 },
  captionText: { color: '#FFFFFF', fontFamily: fonts.body, fontSize: 14, lineHeight: 20, textAlign: 'center' },
  nav: { flexDirection: 'row', gap: spacing.sm },
  primary: { flex: 1, backgroundColor: colors.gold, borderRadius: radius.pill, paddingVertical: 13, alignItems: 'center' },
  primaryText: { fontFamily: fonts.bodyBold, fontSize: 16, color: colors.primaryDeep },
  secondary: { flex: 1, borderWidth: 1, borderColor: colors.border, borderRadius: radius.pill, paddingVertical: 13, alignItems: 'center' },
  secondaryText: { fontFamily: fonts.bodyBold, fontSize: 16, color: colors.primaryDeep },
  error: { color: colors.danger, fontFamily: fonts.body, fontSize: 14 },
});
