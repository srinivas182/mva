import { colors, spacing } from '@mva/shared';
import { useMemo } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { fonts } from '@/lib/theme';
import { type Inline, parseMarkdown } from '@/lib/markdown';
import { TermText } from './Terms';

/** Sprint 19A: topic notes in the app (safe Markdown: no HTML, links or images). */
export function Markdown({ source }: { source: string }) {
  const blocks = useMemo(() => parseMarkdown(source), [source]);
  return (
    <View style={styles.wrap}>
      {blocks.map((b, i) =>
        b.kind === 'heading' ? (
          <Text key={i} accessibilityRole="header" style={[styles.h, b.level === 1 ? styles.h1 : b.level === 2 ? styles.h2 : styles.h3]}>
            <Parts parts={b.parts} />
          </Text>
        ) : b.kind === 'bullet' ? (
          <View key={i} style={styles.li}>
            <Text style={styles.mark}>{b.ordered ? `${b.n}.` : '•'}</Text>
            <Text style={styles.p}>
              <Parts parts={b.parts} />
            </Text>
          </View>
        ) : (
          <Text key={i} style={styles.p}>
            <Parts parts={b.parts} />
          </Text>
        ),
      )}
    </View>
  );
}

function Parts({ parts }: { parts: Inline[] }) {
  return (
    <>
      {parts.map((p, i) => (
        <Text key={i} style={p.bold ? styles.bold : p.code ? styles.code : undefined}>
          {p.code ? p.text : <TermText text={p.text} />}
        </Text>
      ))}
    </>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 8 },
  h: { color: colors.text, fontFamily: fonts.heading, marginTop: spacing.sm },
  h1: { fontSize: 20 },
  h2: { fontSize: 18 },
  h3: { fontSize: 16 },
  p: { flex: 1, color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 23 },
  li: { flexDirection: 'row', gap: 8, paddingLeft: 4 },
  mark: { color: colors.primary, fontFamily: fonts.strong, fontSize: 15, lineHeight: 23, minWidth: 16 },
  bold: { fontFamily: fonts.strong },
  code: { fontFamily: fonts.strong, backgroundColor: '#EEF3F4', color: colors.primary },
});
