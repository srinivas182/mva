import { ApiError, colors, type Notebook as NotebookData } from '@mva/shared';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { Button, Card, ErrorText, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const N = t.notebook;
/** Sprint 8D: each group shows its first few; the rest on request, so long notebooks stay quick. */
const SHOWN = 5;

function goBack() {
  if (router.canGoBack()) router.back();
  else router.replace('/practise');
}

/**
 * The self-fixing mistake notebook: grouped by why each mistake happened, with "you were sure"
 * misconceptions first, the day each comes back, and a mistake round for everything due today.
 */
export default function Notebook() {
  const { api } = useSession();
  const [book, setBook] = useState<NotebookData | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [all, setAll] = useState<Record<string, boolean>>({});

  useFocusEffect(
    useCallback(() => {
      api.notebook().then(setBook, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
    }, [api]),
  );

  if (!book)
    return error ? (
      <Page footer={<Button title={t.practice.back} onPress={goBack} />}>
        <ErrorText>{error}</ErrorText>
      </Page>
    ) : (
      <Loading />
    );

  const c = book.counts;
  const stats = [
    { value: c.due, label: N.due(c.due).replace(/^\d+ /, '') },
    { value: c.open, label: N.open(c.open).replace(/^\d+ /, '') },
    { value: c.fixed, label: N.fixed },
  ];

  return (
    <Page
      band={
        <View style={styles.band}>
          <Pressable accessibilityRole="button" accessibilityLabel={t.practice.back} onPress={goBack} style={styles.back}>
            <Svg
              width={18}
              height={18}
              viewBox="0 0 24 24"
              fill="none"
              stroke="#fff"
              strokeWidth={2.4}
              strokeLinecap="round"
              strokeLinejoin="round"
            >
              <Path d="M15 6l-6 6 6 6" />
            </Svg>
          </Pressable>
          <Text accessibilityRole="header" style={styles.title}>
            {N.title}
          </Text>
          <Text style={styles.lead}>{N.lead}</Text>
          <View style={styles.stats}>
            {stats.map((s) => (
              <View key={s.label} style={styles.stat}>
                <Text style={styles.statValue}>{s.value}</Text>
                <Text style={styles.statLabel}>{s.label}</Text>
              </View>
            ))}
          </View>
        </View>
      }
      footer={
        c.due > 0 ? (
          <Button title={N.fix(c.due)} onPress={() => router.push({ pathname: '/practice', params: { kind: 'mistakes' } })} />
        ) : undefined
      }
    >
      {c.open === 0 ? (
        <Card>
          <Lead>{N.empty}</Lead>
        </Card>
      ) : c.due === 0 ? (
        <Lead muted>{N.caughtUp}</Lead>
      ) : null}
      {book.groups.map((g) => (
        <View key={g.cause} style={styles.group}>
          <View style={styles.groupHead}>
            <Text style={styles.groupTitle}>{g.label}</Text>
            <Text style={styles.groupCount}>{g.items.length}</Text>
          </View>
          {(all[g.cause] ? g.items : g.items.slice(0, SHOWN)).map((m) => (
            <View key={m.id} style={[styles.item, m.due && styles.itemDue]}>
              <Text style={styles.stem} numberOfLines={3}>
                {m.stem}
              </Text>
              <View style={styles.meta}>
                {m.sure_but_wrong ? <Text style={[styles.pill, styles.pillSure]}>{N.sure}</Text> : null}
                {m.right_in_a_row > 0 ? <Text style={[styles.pill, styles.pillRight]}>{N.rightOnce}</Text> : null}
                <Text style={[styles.pill, m.due && styles.pillDue]}>{N.returns(t.practice.date(m.returns_on), m.due)}</Text>
              </View>
              {m.chapter ? <Text style={styles.chapter}>{m.chapter}</Text> : null}
            </View>
          ))}
          {!all[g.cause] && g.items.length > SHOWN ? (
            <Pressable accessibilityRole="button" onPress={() => setAll({ ...all, [g.cause]: true })}>
              <Text style={styles.more}>{N.showAll(g.items.length)}</Text>
            </Pressable>
          ) : null}
        </View>
      ))}
      {book.fixed_recently.length > 0 ? (
        <Card>
          <Text style={styles.groupTitle}>{N.fixedTitle}</Text>
          {book.fixed_recently.map((f) => (
            <View key={f.id} style={styles.fixedRow}>
              <Text style={styles.tick}>✓</Text>
              <Text style={styles.fixedText} numberOfLines={2}>
                {f.stem}
              </Text>
            </View>
          ))}
        </Card>
      ) : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  band: { gap: 10, width: '100%' },
  back: { width: 44, height: 44, borderRadius: 14, borderWidth: 1, borderColor: '#23495A', alignItems: 'center', justifyContent: 'center' },
  title: { color: '#fff', fontFamily: fonts.display, fontSize: 28, letterSpacing: -0.8 },
  lead: { color: '#A9C3C5', fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  stats: { flexDirection: 'row', gap: 8, marginTop: 6 },
  stat: { flex: 1, padding: 12, borderRadius: 16, backgroundColor: '#0F2C38', gap: 2 },
  statValue: { color: colors.gold, fontFamily: fonts.display, fontSize: 22 },
  statLabel: { color: '#A9C3C5', fontFamily: fonts.strong, fontSize: 12 },
  group: { gap: 8 },
  groupHead: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between' },
  groupTitle: { color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  groupCount: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13 },
  more: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14, paddingVertical: 6 },
  item: { gap: 8, padding: 14, borderRadius: 18, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border },
  itemDue: { borderColor: colors.gold },
  stem: { color: colors.text, fontFamily: fonts.bodyBold, fontSize: 15, lineHeight: 21 },
  meta: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  pill: {
    paddingHorizontal: 9,
    paddingVertical: 4,
    borderRadius: 9,
    backgroundColor: '#EEF4F4',
    color: colors.textMuted,
    fontFamily: fonts.strong,
    fontSize: 12,
    overflow: 'hidden',
  },
  pillSure: { backgroundColor: '#FFE9EE', color: '#A3123A' },
  pillRight: { backgroundColor: '#E7F7EC', color: '#0F7A3A' },
  pillDue: { backgroundColor: '#FFF3D6', color: '#6B4A00' },
  chapter: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 12 },
  fixedRow: { flexDirection: 'row', gap: 10, alignItems: 'flex-start' },
  tick: { color: colors.success, fontFamily: fonts.display, fontSize: 15 },
  fixedText: { flex: 1, color: colors.textMuted, fontFamily: fonts.body, fontSize: 14 },
});
