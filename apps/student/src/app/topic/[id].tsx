import type { PackReadItem, TopicPackView } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { type ReactNode, useCallback, useEffect, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { AiNote } from '@/components/AiNote';
import { LevelLadder } from '@/components/LevelLadder';
import { Markdown } from '@/components/Markdown';
import { MindMap } from '@/components/MindMap';
import { Button, ErrorText, Lead, Loading, Page, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const P = t.packs;

/**
 * Sprint 19A: the topic pack — videos, notes (and the branded PDF), key formulas, flashcards, common
 * mistakes, the examiner card, tips, practice L1–L5 and the topic test, each marked done or not.
 */
export default function TopicPackScreen() {
  const { api } = useSession();
  const { id } = useLocalSearchParams<{ id: string }>();
  const [pack, setPack] = useState<TopicPackView | null>(null);
  const [open, setOpen] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const load = useCallback(() => api.topicPack(Number(id)).then(setPack, () => setError(t.common.offline)), [api, id]);
  useEffect(() => {
    load();
  }, [load]);
  if (!pack) return <Page>{error ? <ErrorText>{error}</ErrorText> : <Loading />}</Page>;

  const done = (item: PackReadItem) => api.packDone(pack.topic.id, item).then(load, () => null);
  const section = (key: PackReadItem, title: string, isDone: boolean, body: ReactNode) => (
    <Section key={key} title={title} done={isDone} open={open === key} onToggle={() => setOpen(open === key ? null : key)}>
      {body}
      {!isDone ? <Button title={P.markRead} kind="secondary" onPress={() => done(key)} /> : null}
    </Section>
  );

  return (
    <Page>
      <Text style={styles.crumb}>{pack.topic.chapter}</Text>
      <Title>{pack.topic.title}</Title>
      <Lead muted>{P.progress(pack.progress.done, pack.progress.total)}</Lead>
      {pack.sample ? <Text style={styles.demo}>{P.demo}</Text> : null}
      <DoNext pack={pack} />
      <LevelLadder ladder={pack.ladder} />

      {pack.videos.length ? (
        <Section
          title={P.videos}
          done={pack.videos.every((v) => v.progress.completed)}
          open={open === 'videos'}
          onToggle={() => setOpen(open === 'videos' ? null : 'videos')}
        >
          {pack.videos.map((v) => (
            <Pressable
              key={v.id}
              accessibilityRole="button"
              onPress={() => router.push({ pathname: '/lesson/[id]', params: { id: String(v.id) } })}
              style={styles.line}
            >
              <Text style={styles.tick}>{v.progress.completed ? '✓' : '○'}</Text>
              <Text style={styles.lineText}>{v.chunk_label ?? v.title}</Text>
              <Text style={styles.muted}>{t.packs.minutes(v.minutes)}</Text>
            </Pressable>
          ))}
        </Section>
      ) : null}

      {pack.mind_map ? (
        <Section
          title={P.mindMap}
          done={false}
          open={open === 'map'}
          onToggle={() => setOpen(open === 'map' ? null : 'map')}
          action={open === 'map' ? '−' : '+'}
        >
          <Text style={styles.muted}>{P.mindMapLead}</Text>
          <MindMap map={pack.mind_map} unitId={pack.topic.unit_id} lessons={pack.videos} />
        </Section>
      ) : null}

      {pack.notes
        ? section(
            'notes',
            P.notes,
            pack.notes.done,
            <>
              <Markdown source={pack.notes.markdown} />
              <Button title={P.pdf} kind="link" onPress={() => Linking.openURL(pack.notes!.pdf_url)} />
              {pack.study_urls ? (
                <View style={styles.study}>
                  <Text style={styles.strong}>{P.study}</Text>
                  <Text style={styles.muted}>{P.studyLead}</Text>
                  <View style={styles.row}>
                    <Button title={P.studyEn} kind="secondary" onPress={() => Linking.openURL(pack.study_urls!.en)} />
                    <Button title={P.studyKn} kind="secondary" onPress={() => Linking.openURL(pack.study_urls!.kn)} />
                  </View>
                </View>
              ) : null}
            </>,
          )
        : null}
      {pack.formulas
        ? section(
            'formulas',
            P.formulas,
            pack.formulas.done,
            pack.formulas.items.map((f, i) => (
              <Text key={i} style={styles.formula}>
                {f}
              </Text>
            )),
          )
        : null}
      {pack.flashcards ? (
        <Section
          title={P.flashcards}
          done={false}
          open={false}
          onToggle={() => router.push('/flashcards')}
          action={P.cards(pack.flashcards.count)}
        />
      ) : null}
      {pack.traps
        ? section(
            'traps',
            P.traps,
            pack.traps.done,
            pack.traps.items.map((tr, i) => (
              <View key={i} style={styles.trap}>
                <Text style={styles.strong}>{tr.trap}</Text>
                {tr.why_students_fall ? <Text style={styles.body}>{P.why(tr.why_students_fall)}</Text> : null}
                {tr.how_to_avoid ? <Text style={styles.body}>{P.avoid(tr.how_to_avoid)}</Text> : null}
              </View>
            )),
          )
        : null}
      {pack.examiner
        ? section(
            'examiner',
            P.examiner,
            pack.examiner.done,
            <>
              <List label={P.asked} items={pack.examiner.card.what_gets_asked} />
              <List label={P.examTraps} items={pack.examiner.card.common_traps} />
              <List label={P.timeSavers} items={pack.examiner.card.time_savers} />
            </>,
          )
        : null}
      {pack.tips ? section('tips', P.tips, pack.tips.done, <List items={pack.tips.items} />) : null}

      <View style={styles.card}>
        <Text style={styles.cardTitle}>{P.practice7}</Text>
        <Text style={styles.body}>{P.yourLevel(pack.practice.level)}</Text>
        <View style={styles.levels}>
          {pack.practice.levels.map((l) => (
            <View key={l.level} style={[styles.level, l.level <= pack.practice.level && styles.levelOn]}>
              <Text style={[styles.levelText, l.level <= pack.practice.level && styles.levelTextOn]}>L{l.level}</Text>
              <Text style={[styles.levelSmall, l.level <= pack.practice.level && styles.levelTextOn]}>{l.questions}</Text>
              {l.beyond ? <Text style={[styles.levelSmall, l.level <= pack.practice.level && styles.levelTextOn]}>★</Text> : null}
            </View>
          ))}
        </View>
        <Button
          title={P.practiseNow}
          onPress={() => router.push({ pathname: '/practice', params: { kind: 'practice', unit: String(pack.topic.unit_id) } })}
        />
      </View>

      <View style={styles.card}>
        <Text style={styles.cardTitle}>{P.test}</Text>
        <Text style={styles.body}>
          {pack.test.last?.status === 'submitted'
            ? P.testDone(pack.test.last.score ?? 0, pack.test.last.max ?? 0)
            : pack.test.ready
              ? P.testLead
              : P.testSoon}
        </Text>
        {pack.test.ready ? (
          <Button
            title={pack.test.last?.status === 'in_progress' ? P.testResume : P.testStart}
            kind="secondary"
            onPress={() => router.push({ pathname: '/exam', params: { kind: 'topic', topic: String(pack.topic.id) } })}
          />
        ) : null}
      </View>
      <AiNote />
    </Page>
  );
}

function Section({
  title,
  done,
  open,
  onToggle,
  action,
  children,
}: {
  title: string;
  done: boolean;
  open: boolean;
  onToggle: () => void;
  action?: string;
  children?: ReactNode;
}) {
  return (
    <View style={styles.card}>
      <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={onToggle} style={styles.head}>
        <Text style={[styles.tick, done && styles.tickDone]}>{done ? '✓' : '○'}</Text>
        <Text style={styles.cardTitle}>{title}</Text>
        <Text style={styles.chev}>{action ?? (open ? '−' : '+')}</Text>
      </Pressable>
      {open ? <View style={styles.inner}>{children}</View> : null}
    </View>
  );
}

function List({ label, items }: { label?: string; items: string[] }) {
  if (!items.length) return null;
  return (
    <View style={styles.inner}>
      {label ? <Text style={styles.strong}>{label}</Text> : null}
      {items.map((x, i) => (
        <Text key={i} style={styles.body}>
          • {x}
        </Text>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  next: { backgroundColor: colors.primaryDeep, borderRadius: radius.lg, padding: spacing.lg, gap: spacing.sm },
  nextKicker: { color: colors.gold, fontFamily: fonts.bodyBold, fontSize: 13 },
  crumb: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13 },
  demo: {
    backgroundColor: '#FFF2D6',
    color: '#6B4A00',
    fontFamily: fonts.body,
    fontSize: 13,
    padding: 8,
    borderRadius: radius.md,
    marginTop: spacing.sm,
  },
  card: {
    backgroundColor: '#fff',
    borderRadius: radius.lg,
    padding: spacing.md,
    borderWidth: 1,
    borderColor: '#E1EAEA',
    marginTop: spacing.sm,
    gap: 8,
  },
  head: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  cardTitle: { flex: 1, color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  chev: { color: colors.primary, fontFamily: fonts.strong, fontSize: 15 },
  tick: { width: 22, color: colors.textMuted, fontFamily: fonts.strong, fontSize: 16, textAlign: 'center' },
  tickDone: { color: colors.primary },
  inner: { gap: 8 },
  line: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 6 },
  lineText: { flex: 1, color: colors.text, fontFamily: fonts.body, fontSize: 15 },
  muted: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  formula: { color: colors.text, fontFamily: fonts.strong, fontSize: 15, backgroundColor: '#EEF3F4', borderRadius: radius.md, padding: 10 },
  trap: { borderLeftWidth: 3, borderLeftColor: '#E8A31A', paddingLeft: 10, gap: 4 },
  strong: { color: colors.text, fontFamily: fonts.strong, fontSize: 15 },
  body: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  levels: { flexDirection: 'row', gap: 6 },
  level: { flex: 1, alignItems: 'center', paddingVertical: 8, borderRadius: radius.md, backgroundColor: '#EEF3F4' },
  levelOn: { backgroundColor: colors.primary },
  levelText: { color: colors.text, fontFamily: fonts.strong, fontSize: 14 },
  levelSmall: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 11 },
  levelTextOn: { color: '#fff' },
  study: { gap: 6, borderTopWidth: 1, borderTopColor: '#E1EAEA', paddingTop: 10 },
  row: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
});

/** Sprint 20E: one clear next step at the top of the topic pack, so the student never has to choose. */
function DoNext({ pack }: { pack: TopicPackView }) {
  const P = t.packs;
  const video = pack.videos.find((v) => !v.progress.completed);
  const step = video
    ? { label: P.next.watch(video.title), go: () => router.push({ pathname: '/lesson/[id]', params: { id: String(video.id) } }) }
    : pack.ladder.next !== null
      ? {
          label: P.next.practise(pack.ladder.next),
          go: () => router.push({ pathname: '/practice', params: { kind: 'practice', unit: String(pack.topic.unit_id) } }),
        }
      : pack.test.ready && pack.test.last?.status !== 'submitted'
        ? { label: P.next.test, go: () => router.push({ pathname: '/exam', params: { kind: 'topic', topic: String(pack.topic.id) } }) }
        : { label: P.next.revise, go: () => router.push('/flashcards') };
  return (
    <View style={styles.next}>
      <Text style={styles.nextKicker}>{P.next.kicker}</Text>
      <Button title={step.label} onPress={step.go} />
    </View>
  );
}
