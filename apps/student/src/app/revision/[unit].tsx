import type { RevisionPackView } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, ErrorText, Lead, Loading, Page, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const R = t.revision;
const K = t.chapterPack;

/** Sprint 19C: the revision pack for a part of the syllabus — cheat sheets, notebook, most-asked types, part test. */
export default function RevisionScreen() {
  const { api } = useSession();
  const { unit } = useLocalSearchParams<{ unit: string }>();
  const [pack, setPack] = useState<RevisionPackView | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    api.revisionPack(Number(unit)).then(setPack, () => setError(t.common.offline));
  }, [api, unit]);
  if (!pack) return <Page>{error ? <ErrorText>{error}</ErrorText> : <Loading />}</Page>;
  return (
    <Page>
      <Title>{pack.title}</Title>
      <Lead muted>{R.lead}</Lead>

      {pack.notebook > 0 ? (
        <View style={[styles.card, styles.due]}>
          <Text style={styles.body}>{R.notebookAll(pack.notebook)}</Text>
          <Button title={R.openNotebook} kind="secondary" onPress={() => router.push('/notebook')} />
        </View>
      ) : null}

      <View style={styles.card}>
        <Text style={styles.cardTitle}>{R.chapters}</Text>
        {pack.chapters.map((c) => (
          <Pressable
            key={c.id}
            accessibilityRole="button"
            onPress={() => router.push({ pathname: '/chapter/[id]', params: { id: String(c.id) } })}
            style={styles.row}
          >
            <View style={styles.flex}>
              <Text style={styles.strong}>{c.title}</Text>
              <Text style={styles.small}>
                {c.cheat_sheet ? R.sheetReady : R.sheetSoon} · {R.notebook(c.notebook)}
              </Text>
            </View>
            <Text style={styles.chev}>›</Text>
          </Pressable>
        ))}
        {pack.pdf_url ? <Button title={R.pdf} kind="link" onPress={() => Linking.openURL(pack.pdf_url!)} /> : null}
      </View>

      {pack.most_asked.length ? (
        <View style={styles.card}>
          <Text style={styles.cardTitle}>{R.mostAsked}</Text>
          {pack.most_asked.map((m, i) => (
            <View key={i} style={styles.row}>
              <View style={styles.flex}>
                <Text style={styles.body}>{m.name}</Text>
                <Text style={styles.small}>
                  {m.chapter} · {K.times(m.asked)}
                </Text>
              </View>
              <Text
                style={[styles.badge, m.you === 'strong' ? styles.badgeGood : m.you === 'practising' ? styles.badgeMid : styles.badgeNew]}
              >
                {K.you[m.you]}
              </Text>
            </View>
          ))}
        </View>
      ) : null}

      <View style={styles.card}>
        <Text style={styles.cardTitle}>{R.test}</Text>
        <Text style={styles.small}>
          {pack.test.last?.status === 'submitted' ? R.testDone(pack.test.last.score ?? 0, pack.test.last.max ?? 0) : R.testLead}
        </Text>
        <Button
          title={R.testStart}
          onPress={() => router.push({ pathname: '/exam', params: { kind: 'part', unit: String(pack.unit_id) } })}
        />
      </View>
    </Page>
  );
}

const styles = StyleSheet.create({
  card: {
    backgroundColor: '#fff',
    borderRadius: radius.lg,
    padding: spacing.md,
    borderWidth: 1,
    borderColor: '#E1EAEA',
    marginTop: spacing.sm,
    gap: 8,
  },
  due: { borderColor: colors.gold, backgroundColor: '#FFF8E8' },
  cardTitle: { color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 6 },
  flex: { flex: 1, gap: 2 },
  strong: { color: colors.text, fontFamily: fonts.strong, fontSize: 15 },
  body: { color: colors.text, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  chev: { color: colors.primary, fontFamily: fonts.strong, fontSize: 20 },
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
});
