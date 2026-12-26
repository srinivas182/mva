import { ApiError, colors, radius, type ScholarshipItem, type ScholarshipsState } from '@mva/shared';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, Card, ErrorText, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const A = t.admission;

/**
 * Sprint 22D: the scholarship finder. Government scholarships that may fit (from the certificate
 * answers and exams) and ones to check, each with who, amount, documents, deadline and portal.
 * Marking one applied or not for me stops its reminders.
 */
export default function Scholarships() {
  const { api } = useSession();
  const [data, setData] = useState<ScholarshipsState | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api.scholarships().then(setData, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
  }, [api]);

  async function mark(id: number, status: 'applied' | 'not_for_me' | null) {
    setError(null);
    try {
      setData(await api.markScholarship(id, status));
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    }
  }

  if (!data && !error) return <Loading />;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {A.scholarships}
      </Text>
      <Lead muted>{A.scholarshipsLead}</Lead>
      {data && !data.answered ? (
        <Card>
          <Lead>{A.answerFirst}</Lead>
          <Button title={t.certificates.see} kind="secondary" onPress={() => router.push('/certificates')} />
        </Card>
      ) : null}
      {data?.fits.length ? (
        <>
          <Text accessibilityRole="header" style={styles.group}>
            {A.mayFit}
          </Text>
          {data.fits.map((s) => (
            <Item key={s.id} s={s} onMark={mark} />
          ))}
        </>
      ) : null}
      {data?.check.length ? (
        <>
          <Text accessibilityRole="header" style={styles.group}>
            {A.toCheck}
          </Text>
          {data.check.map((s) => (
            <Item key={s.id} s={s} onMark={mark} />
          ))}
        </>
      ) : null}
      {data ? <Text style={styles.small}>{data.note}</Text> : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

function Item({ s, onMark }: { s: ScholarshipItem; onMark: (id: number, status: 'applied' | 'not_for_me' | null) => void }) {
  const [open, setOpen] = useState(false);
  const done = s.status !== null;
  return (
    <Card style={done ? styles.done : undefined}>
      <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={() => setOpen(!open)} style={styles.head}>
        <View style={styles.flex}>
          <Text style={styles.title}>{s.name}</Text>
          <Text style={styles.small}>{s.provider}</Text>
          <Text style={[styles.deadline, !s.deadline && styles.muted]}>
            {s.deadline
              ? A.closes(new Date(s.deadline).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }))
              : A.noDeadline}
          </Text>
        </View>
        <Text style={styles.chev}>{open ? '–' : '+'}</Text>
      </Pressable>
      {open ? (
        <View style={styles.detail}>
          <Text style={styles.body}>{s.who}</Text>
          {s.amount ? (
            <Text style={styles.small}>
              <Text style={styles.strong}>{A.amount}: </Text>
              {s.amount}
            </Text>
          ) : null}
          {s.documents ? (
            <Text style={styles.small}>
              <Text style={styles.strong}>{A.docs}: </Text>
              {s.documents}
            </Text>
          ) : null}
          {s.check ? (
            <Text style={styles.check}>
              <Text style={styles.strong}>{A.confirm}: </Text>
              {s.check}
            </Text>
          ) : null}
          <Pressable accessibilityRole="link" onPress={() => Linking.openURL(s.link).catch(() => undefined)}>
            <Text style={styles.link}>{A.portal}</Text>
          </Pressable>
        </View>
      ) : null}
      {done ? (
        <View style={styles.row}>
          <Text style={styles.small}>{s.status === 'applied' ? A.markedApplied : A.markedNot}</Text>
          <Pressable accessibilityRole="button" onPress={() => onMark(s.id, null)}>
            <Text style={styles.link}>{A.undo}</Text>
          </Pressable>
        </View>
      ) : (
        <View style={styles.row}>
          <Button title={A.applied} kind="secondary" onPress={() => onMark(s.id, 'applied')} />
          <Pressable accessibilityRole="button" onPress={() => onMark(s.id, 'not_for_me')} style={styles.notFor}>
            <Text style={styles.link}>{A.notForMe}</Text>
          </Pressable>
        </View>
      )}
    </Card>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  group: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16, marginTop: 8 },
  head: { flexDirection: 'row', gap: 10, alignItems: 'flex-start' },
  flex: { flex: 1, gap: 2 },
  title: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16, lineHeight: 22 },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  deadline: { color: colors.primary, fontFamily: fonts.strong, fontSize: 13 },
  muted: { color: '#5B6B73' },
  chev: { color: colors.primary, fontFamily: fonts.strong, fontSize: 22, width: 24, textAlign: 'center' },
  detail: { gap: 6 },
  body: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  strong: { fontFamily: fonts.strong },
  check: {
    color: colors.primaryDeep,
    fontFamily: fonts.body,
    fontSize: 13,
    lineHeight: 19,
    backgroundColor: '#FFF6E0',
    borderRadius: radius.sm,
    padding: 8,
  },
  link: { color: colors.primary, fontFamily: fonts.strong, fontSize: 15, textDecorationLine: 'underline' },
  row: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 10 },
  notFor: { minHeight: 44, justifyContent: 'center' },
  done: { opacity: 0.8 },
});
