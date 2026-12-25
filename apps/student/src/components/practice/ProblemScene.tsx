import { colors, radius } from '@mva/shared';
import { useCallback, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ScenePlayer } from '@/components/lesson/ScenePlayer';
import type { PlayerEvent, ScenePlayerHandle } from '@/components/lesson/sceneHtml';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

/**
 * Sprint 18D: "See it" — a short scene of the problem (rays through a lens, the givens on a board,
 * a moving graph) before the student solves it. Model-free, so it plays offline from the pack.
 */
export function ProblemScene({ doc }: { doc: unknown }) {
  const [open, setOpen] = useState(false);
  const [noGl, setNoGl] = useState(false);
  const player = useRef<ScenePlayerHandle>(null);
  const onEvent = useCallback(
    (e: PlayerEvent) => {
      if (e.type === 'boot') player.current?.send({ type: 'load', doc, models: {}, autoplay: true, quality: 'low' });
      else if (e.type === 'nogl') setNoGl(true);
    },
    [doc],
  );
  return (
    <View>
      <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={() => setOpen(!open)} style={styles.toggle}>
        <Text style={styles.toggleText}>{open ? t.practice.scene.hide : t.practice.scene.show}</Text>
      </Pressable>
      {open ? (
        noGl ? (
          <Text style={styles.note}>{t.practice.scene.noGl}</Text>
        ) : (
          <View style={styles.stage}>
            <ScenePlayer ref={player} onEvent={onEvent} />
            <Pressable accessibilityRole="button" onPress={() => player.current?.send({ type: 'seek', t: 0 })} style={styles.replay}>
              <Text style={styles.replayText}>{t.practice.scene.replay}</Text>
            </Pressable>
          </View>
        )
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  toggle: {
    alignSelf: 'flex-start',
    borderWidth: 1,
    borderColor: colors.primaryDeep,
    borderRadius: radius.pill,
    paddingVertical: 8,
    paddingHorizontal: 14,
  },
  toggleText: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14 },
  stage: { height: 240, borderRadius: radius.md, overflow: 'hidden', marginTop: 8, backgroundColor: '#0B2F3A' },
  replay: {
    position: 'absolute',
    right: 10,
    bottom: 10,
    backgroundColor: 'rgba(11,42,54,0.8)',
    borderRadius: radius.pill,
    paddingVertical: 6,
    paddingHorizontal: 12,
  },
  replayText: { color: '#fff', fontFamily: fonts.strong, fontSize: 13 },
  note: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, marginTop: 6 },
});
