import { type AccountData, ApiError, colors } from '@mva/shared';
import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { Card, ErrorText, Label, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const D = t.myData;

/** Sprint 25C (DPDP): a summary of everything Mayura holds about the student. */
export default function MyData() {
  const { api } = useSession();
  const [data, setData] = useState<AccountData | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    api.accountData().then(setData, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
  }, [api]);
  if (!data && !error) return <Loading />;
  const show = (k: string, v: string | number | boolean): string => {
    if (k === 'daily_minutes' && typeof v === 'number') return D.minutes(v);
    if (k === 'created' && typeof v === 'string')
      return new Date(v).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
    return D.values[String(v)] ?? String(v).replace(/_/g, ' ');
  };
  const row = (k: string, v: string | number | boolean, label?: string) => (
    <View key={k} style={styles.row}>
      <Text style={styles.k}>{label ?? D.fields[k] ?? k.replace(/_/g, ' ')}</Text>
      <Text style={styles.v}>{show(k, v)}</Text>
    </View>
  );
  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {D.title}
      </Text>
      <Lead muted>{D.lead}</Lead>
      {error ? <ErrorText>{error}</ErrorText> : null}
      {data ? (
        <>
          <Card>
            <Label>{D.account}</Label>
            {Object.entries(data.account)
              .filter(([, v]) => v !== null)
              .map(([k, v]) => row(k, v as string))}
          </Card>
          <Card>
            <Label>{D.profile}</Label>
            {Object.entries(data.profile).map(([k, v]) => row(k, v))}
          </Card>
          <Card>
            <Label>{D.records}</Label>
            {Object.entries(data.records).map(([k, n]) => row(k, n, D.kinds[k] ?? k.replace(/_/g, ' ')))}
          </Card>
          <Card>
            <Label>{D.kept}</Label>
            <Lead muted>{D.keptLine(data.kept_by_law.payments, data.kept_by_law.invoices)}</Lead>
          </Card>
          <Card>
            <Label>{D.consents}</Label>
            {data.consents.map((c, i) => (
              <Lead key={i} muted>
                {D.consentLine(c.given_by, c.status, new Date(c.created_at).toLocaleDateString('en-IN'))}
              </Lead>
            ))}
          </Card>
          <Lead>{D.correct}</Lead>
        </>
      ) : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  row: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    gap: 12,
    paddingVertical: 4,
    borderBottomWidth: 1,
    borderBottomColor: '#EEF3F4',
  },
  k: { flex: 1, color: '#3F5560', fontFamily: fonts.body, fontSize: 14 },
  v: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14 },
});
