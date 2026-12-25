import type { ApiClient, PromiseStatus } from '@mva/shared';
import { colors, radius, spacing } from '@mva/shared';
import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { Button, Card, ErrorText } from '@/components/ui';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

const P = t.promise;

/** Sprint 18D: the improvement promise — progress in weeks, and the claim button when it is due. */
export function PromiseCard({ api }: { api: ApiClient }) {
  const [status, setStatus] = useState<PromiseStatus | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    api.promise().then(setStatus, () => null);
  }, [api]);
  if (!status) return null;
  const claim = async () => {
    setBusy(true);
    setError(null);
    try {
      const r = await api.claimPromise();
      setMessage(r.message);
      setStatus(await api.promise());
    } catch {
      setError(t.common.offline);
    } finally {
      setBusy(false);
    }
  };
  const recent = status.claim;
  return (
    <Card>
      <Text style={styles.title}>{P.title}</Text>
      <Text style={styles.lead}>{P.lead(status.days_per_week, status.weeks_needed)}</Text>
      <View style={styles.weeks} accessibilityLabel={P.progress(status.weeks_on_plan, status.weeks_needed)}>
        {Array.from({ length: status.weeks_needed }, (_, i) => (
          <View key={i} style={[styles.week, i < status.weeks_on_plan && styles.weekOn]} />
        ))}
      </View>
      <Text style={styles.line}>{P.progress(status.weeks_on_plan, status.weeks_needed)}</Text>
      <Text style={styles.muted}>{P.thisWeek(Math.min(status.this_week, 7), status.days_per_week)}</Text>
      {message ? <Text style={styles.good}>{message}</Text> : null}
      {!message && recent ? <Text style={styles.good}>{recent.review_status === 'done' ? P.reviewed : P.claimed}</Text> : null}
      {status.eligible ? <Button title={P.claim} disabled={busy} onPress={claim} /> : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Card>
  );
}

const styles = StyleSheet.create({
  title: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  lead: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 20, marginTop: 4 },
  weeks: { flexDirection: 'row', gap: 6, marginTop: spacing.md },
  week: { flex: 1, height: 10, borderRadius: radius.pill, backgroundColor: '#E1EAEA' },
  weekOn: { backgroundColor: colors.primaryDeep },
  line: { color: colors.text, fontFamily: fonts.strong, fontSize: 14, marginTop: 8 },
  muted: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13, marginTop: 2 },
  good: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 14, marginTop: 8, lineHeight: 20 },
});
