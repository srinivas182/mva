import { colors } from '@mva/shared';
import { StyleSheet, Text, View } from 'react-native';
import { Card, Lead, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

const S = t.staySafe;

/** Sprint 26B: how to spot fake MVA messages and payment requests. */
export default function StaySafe() {
  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {S.title}
      </Text>
      <Lead muted>{S.lead}</Lead>
      {S.points.map((p, i) => (
        <Card key={p.title}>
          <View style={styles.row}>
            <Text style={styles.num} accessibilityElementsHidden importantForAccessibility="no">
              {i + 1}
            </Text>
            <View style={styles.body}>
              <Text accessibilityRole="header" style={styles.title}>
                {p.title}
              </Text>
              <Lead>{p.body}</Lead>
            </View>
          </View>
        </Card>
      ))}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24, marginBottom: 4 },
  row: { flexDirection: 'row', gap: 12 },
  num: { color: colors.primary, fontFamily: fonts.display, fontSize: 22, width: 22 },
  body: { flex: 1, gap: 4 },
  title: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 16 },
});
