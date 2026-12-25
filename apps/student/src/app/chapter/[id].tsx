import type { PackProgress } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ErrorText, Lead, Loading, Page, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const C = t.packs;

/** Sprint 19A: a chapter's topics, each opening its topic pack with progress. Sprint 19B adds the chapter pack here. */
export default function Chapter() {
  const { api } = useSession();
  const { id } = useLocalSearchParams<{ id: string }>();
  const [data, setData] = useState<{ chapter: string; topics: { id: number; title: string; progress: PackProgress }[] } | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    api.unitTopics(Number(id)).then(setData, () => setError(t.common.offline));
  }, [api, id]);
  if (!data) return <Page>{error ? <ErrorText>{error}</ErrorText> : <Loading />}</Page>;
  return (
    <Page>
      <Title>{data.chapter}</Title>
      <Lead muted>{C.chapterLead}</Lead>
      <View style={styles.list}>
        {data.topics.map((tp) => (
          <Pressable
            key={tp.id}
            accessibilityRole="button"
            onPress={() => router.push({ pathname: '/topic/[id]', params: { id: String(tp.id) } })}
            style={styles.row}
          >
            <View style={styles.flex}>
              <Text style={styles.title}>{tp.title}</Text>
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

const styles = StyleSheet.create({
  list: { gap: spacing.sm, marginTop: spacing.md },
  row: { backgroundColor: '#fff', borderRadius: radius.lg, padding: spacing.md, borderWidth: 1, borderColor: '#E1EAEA' },
  flex: { gap: 4 },
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  bar: { height: 6, borderRadius: radius.pill, backgroundColor: '#E1EAEA', marginTop: 4, overflow: 'hidden' },
  fill: { height: 6, backgroundColor: colors.primary },
});
