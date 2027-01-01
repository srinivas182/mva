import type { ChapterPackView, PackProgress, PastQuestionRow } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { ConceptMap } from '@/components/ConceptMap';
import { SolveVideoButton } from '@/components/SolveVideo';
import { Button, ErrorText, Lead, Loading, Page, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const C = t.packs;
const K = t.chapterPack;

/** Sprint 19A: a chapter's topics, each opening its topic pack with progress. Sprint 19B adds the chapter pack here. */
export default function Chapter() {
  const { api } = useSession();
  const { id } = useLocalSearchParams<{ id: string }>();
  const [data, setData] = useState<{
    chapter: string;
    topics: { id: number; title: string; score?: number; progress: PackProgress }[];
  } | null>(null);
  const [pack, setPack] = useState<ChapterPackView | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    api.unitTopics(Number(id)).then(setData, () => setError(t.common.offline));
    api.chapterPack(Number(id)).then(setPack, () => null);
  }, [api, id]);
  if (!data) return <Page>{error ? <ErrorText>{error}</ErrorText> : <Loading />}</Page>;
  return (
    <Page>
      <Title>{data.chapter}</Title>
      <Lead muted>{C.chapterLead}</Lead>
      {pack ? <ChapterPackCards pack={pack} /> : null}
      <PastQuestions unitId={Number(id)} />
      <Text style={styles.section}>{K.topics}</Text>
      <View style={styles.list}>
        {data.topics.map((tp) => (
          <Pressable
            key={tp.id}
            accessibilityRole="button"
            onPress={() => router.push({ pathname: '/topic/[id]', params: { id: String(tp.id) } })}
            style={styles.row}
          >
            <View style={styles.flex}>
              <View style={styles.titleRow}>
                <Text style={[styles.title, styles.flexText]}>{tp.title}</Text>
                {tp.score !== undefined ? <Text style={styles.score10}>{t.ladder.score(tp.score)}</Text> : null}
              </View>
              <Text style={styles.small}>{C.progress(tp.progress.done, tp.progress.total)}</Text>
              <View style={styles.bar}>
                <View style={[styles.fill, { width: `${Math.round((tp.progress.done / Math.max(1, tp.progress.total)) * 100)}%` }]} />
              </View>
            </View>
          </Pressable>
        ))}
      </View>
    </Page>
  );
}

/** Sprint 19B: the chapter pack — cheat sheet, concept map, past papers, recap, chapter test. */
function ChapterPackCards({ pack }: { pack: ChapterPackView }) {
  const [sheet, setSheet] = useState(false);
  const pp = pack.past_papers;
  const maxYear = Math.max(1, ...pp.years.map((y) => y.questions));
  return (
    <>
      <View style={styles.card}>
        <Text style={styles.cardTitle}>{K.map}</Text>
        <Text style={styles.small}>{K.mapLead}</Text>
        <ConceptMap map={pack.map} />
      </View>

      {pack.cheat_sheet.ready ? (
        <View style={styles.card}>
          <Pressable
            accessibilityRole="button"
            accessibilityState={{ expanded: sheet }}
            onPress={() => setSheet(!sheet)}
            style={styles.head}
          >
            <Text style={styles.cardTitle}>{K.sheet}</Text>
            <Text style={styles.chev}>{sheet ? '−' : '+'}</Text>
          </Pressable>
          {sheet
            ? pack.cheat_sheet.sections.map((s, i) => (
                <View key={i} style={styles.sheet}>
                  <Text style={styles.strong}>{s.topic}</Text>
                  {(s.formulas ?? []).map((f, j) => (
                    <Text key={j} style={styles.formula}>
                      {f}
                    </Text>
                  ))}
                  {s.asked ? <Text style={styles.body}>{K.asked(s.asked)}</Text> : null}
                  {s.trap ? <Text style={styles.body}>{K.trap(s.trap)}</Text> : null}
                  {s.tip ? <Text style={styles.body}>{K.tip(s.tip)}</Text> : null}
                  {s.saver ? <Text style={styles.body}>{K.saver(s.saver)}</Text> : null}
                  {s.past ? <Text style={styles.small}>{K.pastTimes(s.past)}</Text> : null}
                </View>
              ))
            : null}
          <Button title={K.sheetPdf} kind="link" onPress={() => Linking.openURL(pack.cheat_sheet.pdf_url)} />
        </View>
      ) : null}

      {pack.booklet_urls ? (
        <View style={styles.card}>
          <Text style={styles.cardTitle}>{K.booklet}</Text>
          <Text style={styles.small}>{K.bookletLead}</Text>
          <View style={styles.bookletRow}>
            <Button title={t.packs.studyEn} kind="secondary" onPress={() => Linking.openURL(pack.booklet_urls!.en)} />
            <Button title={t.packs.studyKn} kind="secondary" onPress={() => Linking.openURL(pack.booklet_urls!.kn)} />
          </View>
        </View>
      ) : null}

      <View style={styles.card}>
        <Text style={styles.cardTitle}>{K.past}</Text>
        {pp.total === 0 ? (
          <Text style={styles.small}>{K.pastNone}</Text>
        ) : (
          <>
            <Text style={styles.small}>{K.pastLead(pp.total, pp.years.length)}</Text>
            <View style={styles.years}>
              {pp.years.map((y) => (
                <View key={y.year} style={styles.yearCol} accessibilityLabel={K.yearA11y(y.year, y.questions)}>
                  <Text style={styles.tiny}>{y.questions}</Text>
                  <View style={[styles.yearBar, { height: 8 + (48 * y.questions) / maxYear }]} />
                  <Text style={styles.tiny}>{String(y.year).slice(2)}</Text>
                </View>
              ))}
            </View>
            <Text style={styles.strong}>{K.mostAsked}</Text>
            {pp.types.map((ty) => (
              <View key={ty.name} style={styles.typeRow}>
                <Text style={styles.typeName}>{ty.name}</Text>
                <Text style={styles.tiny}>{K.times(ty.asked)}</Text>
                <Text
                  style={[
                    styles.badge,
                    ty.you === 'strong' ? styles.badgeGood : ty.you === 'practising' ? styles.badgeMid : styles.badgeNew,
                  ]}
                >
                  {K.you[ty.you]}
                </Text>
              </View>
            ))}
          </>
        )}
      </View>

      {pack.recaps.length ? (
        <View style={styles.card}>
          <Text style={styles.cardTitle}>{K.recap}</Text>
          <Text style={styles.small}>{K.recapLead(pack.recaps.length)}</Text>
          {pack.recaps.map((r) => (
            <Pressable
              key={r.id}
              accessibilityRole="button"
              onPress={() => router.push({ pathname: '/lesson/[id]', params: { id: String(r.id) } })}
              style={styles.typeRow}
            >
              <Text style={styles.typeName}>{r.topic ?? r.title}</Text>
              <Text style={styles.chev}>{r.progress.completed ? '✓' : '▶'}</Text>
            </Pressable>
          ))}
        </View>
      ) : null}

      <View style={styles.card}>
        <Text style={styles.cardTitle}>{t.ncert.title}</Text>
        <Text style={styles.small}>{pack.ncert.ready ? t.ncert.lead(pack.ncert.lines_asked) : t.ncert.soon}</Text>
        {pack.ncert.ready ? (
          <Button
            title={t.ncert.start}
            kind="secondary"
            onPress={() => router.push({ pathname: '/practice', params: { kind: 'ncert', unit: String(pack.chapter.id) } })}
          />
        ) : null}
      </View>

      {pack.glossary > 0 ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => router.push({ pathname: '/glossary', params: { unit: String(pack.chapter.id) } })}
          style={styles.card}
        >
          <Text style={styles.cardTitle}>{t.glossary.title}</Text>
          <Text style={styles.small}>{t.glossary.open(pack.glossary)}</Text>
        </Pressable>
      ) : null}

      <Pressable
        accessibilityRole="button"
        onPress={() => router.push({ pathname: '/revision/[unit]', params: { unit: String(pack.chapter.id) } })}
        style={styles.card}
      >
        <Text style={styles.cardTitle}>{t.revision.open}</Text>
        <Text style={styles.small}>{t.revision.openSub}</Text>
      </Pressable>

      <View style={styles.card}>
        <Text style={styles.cardTitle}>{K.test}</Text>
        <Text style={styles.small}>
          {pack.test.last?.status === 'submitted' ? K.testDone(pack.test.last.score ?? 0, pack.test.last.max ?? 0) : K.testLead}
        </Text>
        <Button
          title={K.testStart}
          onPress={() => router.push({ pathname: '/exam', params: { kind: 'chapter', unit: String(pack.chapter.id) } })}
        />
      </View>
    </>
  );
}

const styles = StyleSheet.create({
  pastRow: { borderTopWidth: 1, borderTopColor: colors.border, paddingTop: spacing.sm, marginTop: spacing.sm, gap: 2 },
  pastStem: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  titleRow: { flexDirection: 'row', alignItems: 'baseline', gap: 8 },
  flexText: { flex: 1 },
  score10: { color: colors.primary, fontFamily: fonts.heading, fontSize: 15 },
  section: { color: colors.text, fontFamily: fonts.heading, fontSize: 17, marginTop: spacing.lg },
  card: {
    backgroundColor: '#fff',
    borderRadius: radius.lg,
    padding: spacing.md,
    borderWidth: 1,
    borderColor: '#E1EAEA',
    marginTop: spacing.sm,
    gap: 8,
  },
  head: { flexDirection: 'row', alignItems: 'center' },
  cardTitle: { flex: 1, color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  chev: { color: colors.primary, fontFamily: fonts.strong, fontSize: 16 },
  sheet: { gap: 4, borderTopWidth: 1, borderTopColor: '#EEF3F4', paddingTop: 8 },
  strong: { color: colors.text, fontFamily: fonts.strong, fontSize: 15 },
  body: { color: colors.text, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  formula: {
    color: colors.text,
    fontFamily: fonts.strong,
    fontSize: 14,
    backgroundColor: '#EEF3F4',
    borderRadius: radius.md,
    paddingVertical: 4,
    paddingHorizontal: 8,
  },
  years: { flexDirection: 'row', alignItems: 'flex-end', gap: 6, height: 84, marginVertical: 4 },
  yearCol: { alignItems: 'center', gap: 2, flex: 1 },
  yearBar: { width: '70%', backgroundColor: colors.lagoon, borderRadius: 4 },
  tiny: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 11 },
  typeRow: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 4 },
  typeName: { flex: 1, color: colors.text, fontFamily: fonts.body, fontSize: 14 },
  badge: {
    fontFamily: fonts.strong,
    fontSize: 11,
    paddingVertical: 3,
    paddingHorizontal: 8,
    borderRadius: radius.pill,
    overflow: 'hidden',
  },
  badgeNew: { backgroundColor: '#FFF2D6', color: '#6B4A00' },
  badgeMid: { backgroundColor: '#E6F4F3', color: colors.primary },
  badgeGood: { backgroundColor: colors.primary, color: '#fff' },
  list: { gap: spacing.sm, marginTop: spacing.md },
  row: { backgroundColor: '#fff', borderRadius: radius.lg, padding: spacing.md, borderWidth: 1, borderColor: '#E1EAEA' },
  flex: { gap: 4 },
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  bookletRow: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  bar: { height: 6, borderRadius: radius.pill, backgroundColor: '#E1EAEA', marginTop: 4, overflow: 'hidden' },
  fill: { height: 6, backgroundColor: colors.primary },
});

/** Sprint 20C: the chapter's real past questions; try each, see NTA's key, then watch it solved. */
function PastQuestions({ unitId }: { unitId: number }) {
  const { api } = useSession();
  const [rows, setRows] = useState<PastQuestionRow[] | null>(null);
  const [shown, setShown] = useState<Record<number, boolean>>({});
  useEffect(() => {
    api.pastQuestions(unitId).then(
      (r) => setRows(r.questions),
      () => setRows([]),
    );
  }, [api, unitId]);
  if (!rows) return null;
  const S = t.solveVideo;
  return (
    <View style={styles.card}>
      <Text style={styles.cardTitle}>{S.pastTitle}</Text>
      <Text style={styles.small}>{rows.length ? S.pastLead : S.pastNone}</Text>
      {rows.slice(0, 20).map((q) => (
        <View key={q.id} style={styles.pastRow}>
          <Text style={styles.tiny}>{S.pastMeta(q.exam, q.year, q.number)}</Text>
          <Text style={styles.pastStem}>{q.stem}</Text>
          {q.options.map((o, k) => (
            <Text key={k} style={styles.small}>
              ({String.fromCharCode(65 + k)}) {o}
            </Text>
          ))}
          {shown[q.id] ? (
            <Text style={styles.strong}>{S.answer(q.answer ?? '—')}</Text>
          ) : (
            <Button title={S.showAnswer} kind="link" onPress={() => setShown({ ...shown, [q.id]: true })} />
          )}
          {q.video ? <SolveVideoButton load={() => api.pastQuestionScene(q.id)} /> : <Text style={styles.tiny}>{S.noVideo}</Text>}
        </View>
      ))}
    </View>
  );
}
