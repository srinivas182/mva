import type { Lesson, ReportView } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { reportSlow } from '@/lib/reporting';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Modal, Pressable, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { RayDiagram2D } from '@/components/lesson/RayDiagram2D';
import { ScenePlayer } from '@/components/lesson/ScenePlayer';
import type { PlayerEvent, ScenePlayerHandle } from '@/components/lesson/sceneHtml';
import { Protect } from '@/components/lesson/Protect';
import { AskTeacher } from '@/components/lesson/AskTeacher';
import { AiNote } from '@/components/AiNote';
import { TermText } from '@/components/Terms';
import { VideoPlayer } from '@/components/lesson/VideoPlayer';
import { videoPage } from '@/lib/videoUrl';
import { ReportButton } from '@/components/ReportButton';
import { TryIt } from '@/components/lesson/TryIt';
import { Watermark } from '@/components/lesson/Watermark';
import { LogoRing } from '@/components/brand';
import { Button, Card, ErrorText, HeroLead, HeroTitle, Label, Lead, Loading, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';
import { deviceTier } from '@/lib/device';
import type { Tier } from '@/lib/deviceTier';
import { loadDownloaded, queue, removeDownload, setSettings } from '@/lib/offline';
import { lensIn } from '@/lib/tryit';

/**
 * The lesson player (Sprint 4B): scene by scene, with the 3D scene (or the 2D view on phones
 * without 3D), captions, a "think about it" question, and "now you try" for lens scenes.
 * Screenshots and recording are blocked on phones; a moving watermark shows the masked number.
 */
export default function LessonScreen() {
  const { width } = useWindowDimensions();
  const stageHeight = width >= 1200 ? 460 : width >= 900 ? 400 : 250;
  const { id } = useLocalSearchParams<{ id: string }>();
  const { api, lang } = useSession();
  // Sprint 24B: the lesson's own language, switchable mid-scene (captions change from this scene on).
  const [voiceLang, setVoiceLang] = useState<'en' | 'kn'>(lang === 'kn' ? 'kn' : 'en');
  const [watching, setWatching] = useState(false); // Sprint 24E: the lesson as a video
  const [lesson, setLesson] = useState<Lesson | null>(null);
  const [offlineModels, setOfflineModels] = useState<Record<string, string> | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [idx, setIdx] = useState(0);
  const [playing, setPlaying] = useState(true);
  // Sprint 20: a phone-first player bar (progress, play/pause, pace, captions) and Ask at the top.
  const [time, setTime] = useState<{ t: number; d: number }>({ t: 0, d: 0 });
  const [captions, setCaptions] = useState(true);
  const [asking, setAsking] = useState(false);
  const trackWidth = useRef(0);
  const [slower, setSlower] = useState(false); // Sprint 18B: a slower pace for students who want more time
  const [mode, setMode] = useState<'3d' | '2d'>('3d');
  const [noGl, setNoGl] = useState(false);
  const [moved, setMoved] = useState<{ idx: number; d: number } | null>(null);
  const [level, setLevel] = useState(1);
  const [finished, setFinished] = useState(false);
  const [quality, setQuality] = useState<Tier | null>(null);
  const player = useRef<ScenePlayerHandle>(null);
  const booted = useRef(false);
  const stats = useRef({ right: 0, wrong: 0, since: 0 });

  useEffect(() => {
    deviceTier().then(setQuality, () => setQuality('normal')); // Sprint 8D: light mode on low-end phones
  }, []);

  useEffect(() => {
    stats.current.since = Date.now();
    const started = Date.now();
    // A downloaded copy opens instantly and uses no data; otherwise stream it.
    loadDownloaded(Number(id)).then((saved) => {
      if (saved) {
        setOfflineModels(saved.models);
        setLesson(saved.lesson);
        reportSlow('lesson-offline', Date.now() - started);
        return;
      }
      api.lesson(Number(id)).then(
        (r) => {
          setLesson(r.lesson);
          reportSlow('lesson', Date.now() - started); // Sprint 15A: slow lesson opens are reported
        },
        () => setError(t.common.somethingWrong),
      );
    });
  }, [api, id]);

  const scene = lesson?.scenes[idx] ?? null;
  const hasKannada = !!lesson?.scenes.some((x) => x.narration_kn);
  const narration = voiceLang === 'kn' && scene?.narration_kn ? scene.narration_kn : (scene?.narration ?? '');
  const lens = lensIn(scene?.doc ?? null);
  const show3d = !!scene?.doc && mode === '3d' && !noGl;

  const loadScene = useCallback(() => {
    if (!lesson || !scene?.doc || !booted.current || !quality) return;
    const models = offlineModels ?? Object.fromEntries(lesson.models.map((m) => [String(m.id), m.url]));
    player.current?.send({ type: 'load', doc: scene.doc, models, autoplay: true, quality });
    player.current?.send({ type: 'rate', value: slower ? 0.8 : 1 });
    setPlaying(true);
  }, [lesson, scene, offlineModels, quality, slower]);

  useEffect(() => {
    loadScene();
  }, [loadScene]);
  const distance = moved?.idx === idx ? moved.d : null;

  // Sprint 13D: a "3D looks wrong" report carries what the student sees (asked from the player).
  const viewWaiter = useRef<((v: { view: ReportView; image: string | null } | null) => void) | null>(null);
  const captureView = useCallback(
    () =>
      new Promise<{ view: ReportView; image: string | null } | null>((resolve) => {
        viewWaiter.current = resolve;
        player.current?.send({ type: 'view' });
        setTimeout(() => {
          if (viewWaiter.current === resolve) {
            viewWaiter.current = null;
            resolve(null); // the player did not answer: send the report without the view
          }
        }, 1500);
      }),
    [],
  );

  const onEvent = useCallback(
    (e: PlayerEvent) => {
      if (e.type === 'view') {
        const done = viewWaiter.current;
        viewWaiter.current = null;
        done?.(e.camera && e.target ? { view: { camera: e.camera, target: e.target, t: e.t }, image: e.image } : null);
        return;
      }
      if (e.type === 'boot') {
        booted.current = true;
        loadScene();
      } else if (e.type === 'time') setTime({ t: e.t, d: e.duration });
      else if (e.type === 'ready') setTime({ t: 0, d: e.duration });
      else if (e.type === 'end') setPlaying(false);
      else if (e.type === 'nogl') setNoGl(true);
      else if (e.type === 'quality') setSettings({ steppedDown: true }).catch(() => undefined); // next lessons start light
    },
    [loadScene],
  );

  const save = useCallback(
    (sceneIndex: number, completed = false) => {
      if (!lesson) return;
      const seconds = Math.round((Date.now() - stats.current.since) / 1000);
      stats.current.since = Date.now();
      const body = {
        scene_index: sceneIndex,
        seconds,
        try_level: level,
        try_right: stats.current.right,
        try_wrong: stats.current.wrong,
        completed,
        offline: !!offlineModels,
        client_id: `p-${lesson.id}-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 8)}`, // Sprint 15A: a replay counts once
      };
      api.lessonProgress(lesson.id, body).then(
        () => {
          if (completed) removeDownload(lesson.id); // watched: free the space
        },
        () => queue({ kind: 'progress', lesson: lesson.id, body }), // no signal: sent when back online
      );
      stats.current.right = 0;
      stats.current.wrong = 0;
    },
    [api, lesson, level, offlineModels],
  );

  if (error) {
    return (
      <Screen>
        <ErrorText>{error}</ErrorText>
        <Button title={t.lesson.back} kind="secondary" onPress={() => router.back()} />
      </Screen>
    );
  }
  if (!lesson || !scene) return <Loading />;

  if (finished) {
    return (
      <Screen
        hero={
          <View style={styles.center}>
            <LogoRing size={110} glow />
            <HeroTitle>{t.lesson.doneTitle}</HeroTitle>
          </View>
        }
        footer={<Button title={t.lesson.backToday} onPress={() => router.replace('/home')} />}
      >
        <Lead>{t.lesson.doneBody(lesson.teacher.name)}</Lead>
      </Screen>
    );
  }

  const last = idx === lesson.scenes.length - 1;
  const move = (d: number) => {
    setMoved({ idx, d });
    if (lens) player.current?.send({ type: 'rays', id: lens.id, objectDistance: d });
  };

  return (
    <Screen
      action={
        <Pressable accessibilityRole="button" onPress={() => setAsking(true)} hitSlop={8} style={styles.askTop}>
          <Text style={styles.askTopText}>{t.lesson.askTop(lesson.teacher.name)}</Text>
        </Pressable>
      }
      hero={
        <>
          <Text style={styles.teacher}>{lesson.teacher.label}</Text>
          <HeroTitle>{lesson.title}</HeroTitle>
          <HeroLead>{t.lesson.scene(idx + 1, lesson.scenes.length)}</HeroLead>
        </>
      }
      footer={
        <View style={styles.controls}>
          <View style={styles.flex}>
            <Button title={t.lesson.back} kind="secondary" disabled={idx === 0} onPress={() => setIdx(idx - 1)} />
          </View>
          <View style={styles.flex}>
            <Button
              title={last ? t.lesson.finish : t.lesson.next}
              onPress={() => {
                if (last) {
                  save(idx, true);
                  setFinished(true);
                } else {
                  save(idx + 1);
                  setIdx(idx + 1);
                }
              }}
            />
          </View>
        </View>
      }
    >
      <Protect />
      {lesson.sample ? <Text style={styles.demo}>{t.lesson.demo}</Text> : null}
      {lesson.set && lesson.set.length > 1 ? (
        // Sprint 18B: the topic's video set: short chunks, in order.
        <ScrollView
          horizontal
          showsHorizontalScrollIndicator={false}
          contentContainerStyle={styles.chips}
          accessibilityLabel={t.lesson.videoSet}
        >
          {lesson.set.map((c) => (
            <Pressable
              key={c.id}
              accessibilityRole="button"
              accessibilityState={{ selected: c.id === lesson.id }}
              onPress={() => c.id !== lesson.id && router.replace({ pathname: '/lesson/[id]', params: { id: String(c.id) } })}
              style={[
                styles.chip,
                c.id === lesson.id && styles.chipOn,
                c.id === lesson.id && { backgroundColor: chunkColour(c.chunk), borderColor: chunkColour(c.chunk) },
              ]}
            >
              <Text style={[styles.chipText, c.id === lesson.id && styles.chipTextOn]} numberOfLines={1}>
                {chipLabel(lesson.set ?? [], c)}
              </Text>
            </Pressable>
          ))}
        </ScrollView>
      ) : null}

      <View style={[styles.stage, { height: stageHeight }]}>
        {show3d ? (
          <ScenePlayer ref={player} onEvent={onEvent} />
        ) : lens ? (
          <View style={styles.flat}>
            <RayDiagram2D
              optic={lens.optic}
              f={lens.f}
              d={distance ?? Number(scene.doc?.objects.find((o) => o.id === lens.id)?.objectDistance ?? 2 * lens.f)}
            />
          </View>
        ) : (
          <View style={[styles.flat, styles.captionStage]}>
            <Text style={styles.captionBig}>
              <TermText text={narration} />
            </Text>
          </View>
        )}
        <Watermark text={lesson.watermark} />

        {scene.doc ? (
          <View style={styles.toggle}>
            {(['3d', '2d'] as const).map((m) => (
              <Pressable
                key={m}
                accessibilityRole="button"
                onPress={() => setMode(m)}
                style={[styles.toggleBtn, mode === m && styles.toggleOn]}
              >
                <Text style={[styles.toggleText, mode === m && styles.toggleTextOn]}>{m === '3d' ? t.lesson.view3d : t.lesson.view2d}</Text>
              </Pressable>
            ))}
          </View>
        ) : null}
      </View>

      {/* Captions sit under the scene, never over it (walkthrough, 25 Dec 2026). */}
      {show3d && captions ? (
        <View style={styles.caption}>
          <Text style={[styles.captionText, narration !== scene.narration && styles.captionKn]}>
            <TermText text={narration} />
          </Text>
        </View>
      ) : null}
      {lesson && videoPage(lesson.video) ? (
        <Pressable accessibilityRole="button" onPress={() => setWatching(true)} style={styles.watch}>
          <Text style={styles.watchText}>{lesson.video?.language === 'kn' ? t.lesson.watchVideoKn : t.lesson.watchVideo}</Text>
        </Pressable>
      ) : null}
      {watching && lesson && videoPage(lesson.video) ? (
        <Modal visible animationType="slide" onRequestClose={() => setWatching(false)}>
          <View style={styles.videoWrap}>
            <VideoPlayer url={videoPage(lesson.video) as string} />
            <Pressable accessibilityRole="button" onPress={() => setWatching(false)} style={styles.videoClose}>
              <Text style={styles.videoCloseText}>{t.lesson.closeVideo}</Text>
            </Pressable>
          </View>
        </Modal>
      ) : null}
      {hasKannada ? (
        <View style={styles.langRow} accessibilityRole="radiogroup" accessibilityLabel={t.language.lessonSwitch}>
          {(['kn', 'en'] as const).map((l) => (
            <Pressable
              key={l}
              accessibilityRole="radio"
              accessibilityState={{ checked: voiceLang === l }}
              onPress={() => setVoiceLang(l)}
              style={[styles.langBtn, voiceLang === l && styles.langOn]}
            >
              <Text style={[styles.langText, voiceLang === l && styles.langTextOn]}>{t.language.names[l]}</Text>
            </Pressable>
          ))}
        </View>
      ) : null}
      {show3d ? (
        <View style={styles.playerBar}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={playing ? t.lesson.pause : t.lesson.replay}
            onPress={() => {
              player.current?.send({ type: playing ? 'pause' : 'play' });
              setPlaying(!playing);
            }}
            style={styles.playBtn}
          >
            <Text style={styles.playIcon}>{playing ? '❚❚' : '▶'}</Text>
          </Pressable>
          <Pressable
            accessibilityRole="adjustable"
            accessibilityLabel={t.lesson.progressA11y(Math.round(time.t), Math.round(time.d))}
            onLayout={(ev) => (trackWidth.current = ev.nativeEvent.layout.width)}
            onPress={(ev) => {
              if (time.d && trackWidth.current)
                player.current?.send({ type: 'seek', t: (ev.nativeEvent.locationX / trackWidth.current) * time.d });
            }}
            hitSlop={{ top: 14, bottom: 14 }}
            style={styles.track}
          >
            <View style={[styles.trackFill, { width: `${time.d ? Math.min(100, (time.t / time.d) * 100) : 0}%` }]} />
          </Pressable>
          <Text style={styles.timeText}>
            {clock(time.t)} / {clock(time.d)}
          </Text>
          <Pressable
            accessibilityRole="button"
            accessibilityState={{ selected: slower }}
            onPress={() => {
              player.current?.send({ type: 'rate', value: slower ? 1 : 0.8 });
              setSlower(!slower);
            }}
            style={[styles.chipBtn, slower && styles.chipBtnOn]}
          >
            <Text style={[styles.chipBtnText, slower && styles.chipBtnTextOn]}>0.8×</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={t.lesson.captions}
            accessibilityState={{ selected: captions }}
            onPress={() => setCaptions(!captions)}
            style={[styles.chipBtn, captions && styles.chipBtnOn]}
          >
            <Text style={[styles.chipBtnText, captions && styles.chipBtnTextOn]}>CC</Text>
          </Pressable>
        </View>
      ) : null}
      {show3d && scene.doc?.objects.some((o) => o.kind === 'model' || o.kind === 'rays') ? (
        <Text style={styles.small}>{t.lesson.turn}</Text>
      ) : null}
      {noGl && scene.doc ? <Lead muted>{t.lesson.noGl}</Lead> : null}
      {lesson.models.some((m) => m.label) && show3d ? <Text style={styles.small}>{t.lesson.aiModel}</Text> : null}

      {show3d && captions ? null : (
        <Card>
          <Lead>{narration}</Lead>
        </Card>
      )}
      {idx === lesson.scenes.length - 1 && lesson.models.some((m) => m.credit) ? (
        <Text style={styles.small}>
          {lesson.models
            .map((m) => m.credit)
            .filter(Boolean)
            .join('\n')}
        </Text>
      ) : null}
      <ReportButton key={`report-${idx}`} kind="scene" id={lesson.id} sceneIndex={idx} captureView={show3d ? captureView : undefined} />
      <AiNote />

      {scene.checkpoint ? (
        <Card>
          <Label>{t.lesson.think}</Label>
          <Lead>{scene.checkpoint}</Lead>
        </Card>
      ) : null}

      <Modal visible={asking} animationType="slide" transparent onRequestClose={() => setAsking(false)}>
        <View style={styles.sheetWrap}>
          <View style={styles.sheet}>
            <Pressable accessibilityRole="button" onPress={() => setAsking(false)} style={styles.sheetClose}>
              <Text style={styles.link}>{t.lesson.closeAsk}</Text>
            </Pressable>
            <AskTeacher
              api={api}
              lessonId={lesson.id}
              sceneIndex={idx}
              teacher={lesson.teacher.name}
              startOpen
              onShow={(show) => {
                setAsking(false);
                if (lens && show.object === lens.id) move(show.object_distance_cm);
              }}
            />
          </View>
        </View>
      </Modal>

      <AskTeacher
        api={api}
        lessonId={lesson.id}
        sceneIndex={idx}
        teacher={lesson.teacher.name}
        onShow={(show) => {
          if (lens && show.object === lens.id) move(show.object_distance_cm);
        }}
      />

      {lens ? (
        <TryIt
          key={`${idx}-${level}`}
          optic={lens.optic}
          f={lens.f}
          level={level}
          onMove={move}
          onAnswer={(correct, next) => {
            if (correct) stats.current.right += 1;
            else stats.current.wrong += 1;
            setLevel(next);
          }}
        />
      ) : null}
    </Screen>
  );
}

/** Sprint 18E (walkthrough): short chip labels; several solve-with-me chunks are numbered. */
/** Sprint 20: each chunk has its own accent, so students always know which part they are in. */
const CHUNK_COLOURS: Record<string, string> = {
  concept: colors.primary,
  examiner: colors.indigo,
  solve: '#0D3B3A',
  tricks: '#8A5A00',
  traps: '#B4372A',
  recap: colors.primaryDeep,
};
const chunkColour = (chunk?: string | null) => CHUNK_COLOURS[chunk ?? ''] ?? colors.primaryDeep;

function chipLabel(set: NonNullable<Lesson['set']>, c: NonNullable<Lesson['set']>[number]): string {
  if (c.chunk !== 'solve') return c.label;
  const solves = set.filter((x) => x.chunk === 'solve');
  return solves.length > 1 ? `${c.label} ${solves.indexOf(c) + 1}` : c.label;
}

function clock(sec: number): string {
  const s = Math.max(0, Math.round(sec));
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

const styles = StyleSheet.create({
  askTop: { backgroundColor: colors.gold, borderRadius: 99, paddingHorizontal: 14, paddingVertical: 9 },
  askTopText: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14 },
  playerBar: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 8 },
  playBtn: { width: 44, height: 44, borderRadius: 22, backgroundColor: colors.primaryDeep, alignItems: 'center', justifyContent: 'center' },
  playIcon: { color: '#fff', fontSize: 15, fontFamily: fonts.strong },
  track: { flex: 1, height: 8, borderRadius: 4, backgroundColor: '#D5E3E3', overflow: 'hidden' },
  trackFill: { height: 8, backgroundColor: colors.primary },
  timeText: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 12, minWidth: 66, textAlign: 'center' },
  chipBtn: { borderWidth: 1, borderColor: '#B9C9CC', borderRadius: 8, paddingHorizontal: 8, paddingVertical: 6 },
  chipBtnOn: { backgroundColor: colors.primary, borderColor: colors.primary },
  chipBtnText: { color: colors.text, fontFamily: fonts.strong, fontSize: 12 },
  chipBtnTextOn: { color: '#fff' },
  caption: { backgroundColor: colors.primaryDeep, borderRadius: 10, padding: 10, marginTop: 6 },
  captionText: { color: '#fff', fontFamily: fonts.body, fontSize: 13, lineHeight: 18, textAlign: 'center' },
  // Kannada script reads small at the same size: larger with more line space (walkthrough, 27 Dec 2026).
  captionKn: { fontSize: 15, lineHeight: 26 },
  sheetWrap: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(7,26,36,0.45)' },
  sheet: { backgroundColor: colors.surface, borderTopLeftRadius: 18, borderTopRightRadius: 18, padding: 16, maxHeight: '85%' },
  sheetClose: { alignSelf: 'flex-end', paddingVertical: 4 },
  chips: { gap: 8, paddingVertical: 4 },
  chip: { paddingVertical: 8, paddingHorizontal: 14, borderRadius: radius.pill, borderWidth: 1, borderColor: '#D5E3E3', maxWidth: 240 },
  chipOn: { backgroundColor: colors.primaryDeep, borderColor: colors.primaryDeep },
  chipText: { color: colors.text, fontFamily: fonts.strong, fontSize: 13 },
  chipTextOn: { color: '#fff' },
  flex: { flex: 1 },
  center: { alignItems: 'center', gap: spacing.md },
  teacher: { color: colors.gold, fontFamily: fonts.strong, fontSize: 14 },
  demo: {
    color: '#8A5A00',
    backgroundColor: '#FFF4D9',
    borderRadius: radius.md,
    padding: spacing.md,
    fontFamily: fonts.bodyBold,
    fontSize: 13,
  },
  stage: { height: 250, borderRadius: radius.lg, overflow: 'hidden', backgroundColor: '#0B2F3A' },
  flat: { flex: 1, justifyContent: 'center', padding: spacing.md },
  captionStage: { backgroundColor: colors.primaryDeep, padding: spacing.xl },
  captionBig: { color: '#fff', fontFamily: fonts.heading, fontSize: 20, lineHeight: 28 },
  watch: { alignSelf: 'flex-start', minHeight: 44, justifyContent: 'center', marginTop: 6 },
  watchText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14, textDecorationLine: 'underline' },
  videoWrap: { flex: 1, backgroundColor: '#000' },
  videoClose: { minHeight: 52, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.primaryDeep },
  videoCloseText: { color: '#fff', fontFamily: fonts.strong, fontSize: 16 },
  langRow: { flexDirection: 'row', gap: 8, alignSelf: 'flex-end', marginTop: 6 },
  langBtn: {
    minHeight: 36,
    paddingHorizontal: 14,
    justifyContent: 'center',
    borderRadius: radius.pill,
    borderWidth: 1.5,
    borderColor: '#D5E3E3',
  },
  langOn: { backgroundColor: colors.primary, borderColor: colors.primary },
  langText: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14 },
  langTextOn: { color: '#fff' },
  toggle: {
    position: 'absolute',
    top: spacing.sm,
    right: spacing.sm,
    flexDirection: 'row',
    backgroundColor: 'rgba(255,255,255,0.9)',
    borderRadius: 99,
    padding: 3,
  },
  toggleBtn: { paddingHorizontal: 12, paddingVertical: 6, borderRadius: 99 },
  toggleOn: { backgroundColor: colors.primaryDeep },
  toggleText: { fontFamily: fonts.strong, fontSize: 12, color: colors.primaryDeep },
  toggleTextOn: { color: '#fff' },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  link: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
  controls: { flexDirection: 'row', gap: spacing.md, width: '100%' },
});
