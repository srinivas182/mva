import { ApiError, colors, type ExamChecklist, radius } from '@mva/shared';
import { useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { CountdownCard } from '@/components/CountdownCard';
import { ErrorText, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const L = t.checklist;

/**
 * Sprint 14D: the exam-day checklist, drafted from NTA's bulletin and approved by Mayura HQ
 * each year. Ticks are saved, so the list carries over from the night before to the morning.
 */
export default function Checklist() {
  const { api } = useSession();
  const { task } = useLocalSearchParams<{ task?: string }>();
  const [data, setData] = useState<ExamChecklist | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api.examChecklist().then(setData, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
  }, [api]);

  const total = data?.groups?.reduce((n, g) => n + g.items.length, 0) ?? 0;
  const done = data?.groups?.reduce((n, g) => n + g.items.filter((i) => i.ticked).length, 0) ?? 0;

  // The "Get ready" task on the day before is done once everything is ticked.
  useEffect(() => {
    if (task && total > 0 && done === total) api.completeTask(Number(task)).catch(() => undefined);
  }, [api, task, total, done]);

  async function toggle(id: string, ticked: boolean) {
    if (!data?.exam) return;
    setError(null);
    // Ticks show at once; the server's copy replaces it when it answers.
    setData({ ...data, groups: data.groups?.map((g) => ({ ...g, items: g.items.map((i) => (i.id === id ? { ...i, ticked } : i)) })) });
    try {
      setData(await api.tickChecklist(data.exam.code, id, ticked));
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    }
  }

  if (!data && !error) return <Loading />;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {L.title}
      </Text>
      {data?.exam && data.date ? <CountdownCard data={{ ...data, groups: [] }} /> : null}
      {!data?.groups?.length ? (
        <Lead muted>{L.none}</Lead>
      ) : (
        <>
          <Lead>{done === total ? L.allDone : L.lead}</Lead>
          <Text style={styles.progress}>{L.progress(done, total)}</Text>
          {data.groups.map((g) => (
            <View key={g.group} style={styles.group}>
              <Text accessibilityRole="header" style={styles.groupTitle}>
                {L.groups[g.group] ?? g.group}
              </Text>
              {g.items.map((i) => (
                <Pressable
                  key={i.id}
                  accessibilityRole="checkbox"
                  accessibilityState={{ checked: i.ticked }}
                  onPress={() => toggle(i.id, !i.ticked)}
                  style={styles.item}
                >
                  <View style={[styles.box, i.ticked && styles.boxOn]}>{i.ticked ? <Text style={styles.tick}>✓</Text> : null}</View>
                  <Text style={[styles.text, i.ticked && styles.textDone]}>{i.text}</Text>
                </Pressable>
              ))}
            </View>
          ))}
          {data.source && data.approved_at ? (
            <Text style={styles.source}>{L.source(data.source, new Date(data.approved_at).toLocaleDateString('en-IN'))}</Text>
          ) : null}
        </>
      )}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  progress: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
  group: { gap: 4, marginTop: 8 },
  groupTitle: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16, marginBottom: 4 },
  item: { flexDirection: 'row', gap: 12, alignItems: 'flex-start', minHeight: 48, paddingVertical: 8 },
  box: {
    width: 26,
    height: 26,
    borderRadius: radius.sm,
    borderWidth: 2,
    borderColor: colors.primary,
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 1,
  },
  boxOn: { backgroundColor: colors.primary },
  tick: { color: '#fff', fontFamily: fonts.strong, fontSize: 15 },
  text: { flex: 1, color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  textDone: { color: '#5B6B73' },
  source: { marginTop: 12, color: '#5B6B73', fontFamily: fonts.body, fontSize: 12, lineHeight: 18 },
});
