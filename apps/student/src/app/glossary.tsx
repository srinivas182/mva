import type { GlossaryEntry } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { ErrorText, Field, Lead, Loading, Page, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const G = t.glossary;

/** Sprint 19D: English–Kannada science words, for a chapter or a search. Teacher-approved terms only. */
export default function GlossaryScreen() {
  const { api } = useSession();
  const { unit } = useLocalSearchParams<{ unit?: string }>();
  const [q, setQ] = useState('');
  const [terms, setTerms] = useState<GlossaryEntry[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    const h = setTimeout(() => {
      api.glossary({ unit_id: unit && !q ? Number(unit) : undefined, q: q || undefined }).then(
        (r) => setTerms(r.terms),
        () => setError(t.common.offline),
      );
    }, 250);
    return () => clearTimeout(h);
  }, [api, unit, q]);
  return (
    <Page>
      <Title>{G.title}</Title>
      <Lead muted>{G.lead}</Lead>
      <Field label={G.search} value={q} onChangeText={setQ} autoCapitalize="none" />
      {error ? <ErrorText>{error}</ErrorText> : null}
      {!terms ? (
        <Loading />
      ) : terms.length === 0 ? (
        <Lead muted>{G.empty}</Lead>
      ) : (
        terms.map((g) => (
          <View key={g.id} style={styles.card}>
            <View style={styles.head}>
              <Text style={styles.en}>{g.term_en}</Text>
              {g.term_kn ? <Text style={styles.kn}>{g.term_kn}</Text> : null}
            </View>
            <Text style={styles.body}>{g.meaning_en}</Text>
            {g.meaning_kn ? <Text style={styles.bodyKn}>{g.meaning_kn}</Text> : null}
            {g.example ? <Text style={styles.small}>{G.example(g.example)}</Text> : null}
            {g.chapter && q ? <Text style={styles.small}>{g.chapter}</Text> : null}
          </View>
        ))
      )}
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
    gap: 4,
  },
  head: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'baseline', gap: 10 },
  en: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  kn: { color: colors.primary, fontSize: 17, fontWeight: '700' },
  body: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  bodyKn: { color: colors.text, fontSize: 15, lineHeight: 24 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
});
