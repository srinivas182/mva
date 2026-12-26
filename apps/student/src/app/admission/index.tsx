import { ApiError, type CertificatesState, colors, type GuidesState, radius } from '@mva/shared';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, Card, ErrorText, Label, Lead, Loading, Page, Progress } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const A = t.admission;

function date(d: string) {
  return new Date(d).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
}

/** Sprint 22B: the admission hub — certificates, the student's counselling calendar, guides and the practice round. */
export default function Admission() {
  const { api } = useSession();
  const [data, setData] = useState<GuidesState | null>(null);
  const [certs, setCerts] = useState<CertificatesState | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api.admissionGuides().then(setData, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
    api.certificates().then(setCerts, () => undefined);
  }, [api]);

  if (!data && !error) return <Loading />;
  const mine = data?.guides.filter((g) => data.mine.includes(g.key)) ?? [];
  const others = data?.guides.filter((g) => !data.mine.includes(g.key)) ?? [];

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {A.title}
      </Text>
      <Lead muted>{A.lead}</Lead>
      <Card>
        <Label>{A.certificates}</Label>
        {certs?.answered ? (
          <>
            <Text style={styles.big}>{t.certificates.progress(certs.ready, certs.total)}</Text>
            <Progress value={certs.total ? certs.ready / certs.total : 0} />
          </>
        ) : (
          <Lead muted>{t.certificates.homeLead}</Lead>
        )}
        <Button title={t.certificates.see} kind="secondary" onPress={() => router.push('/certificates')} />
      </Card>
      {data ? (
        <>
          <Card>
            <Label>{A.calendar}</Label>
            {data.calendar.length ? (
              data.calendar.slice(0, 6).map((c) => (
                <View key={c.id} style={styles.cal}>
                  <View style={styles.calDate}>
                    <Text style={styles.calDay}>{date(c.starts_on)}</Text>
                  </View>
                  <View style={styles.flex}>
                    <Text style={styles.itemTitle}>{c.title}</Text>
                    <Text style={styles.small}>
                      {c.guide_short}
                      {c.ends_on && c.ends_on !== c.starts_on ? ` · until ${date(c.ends_on)}` : ''}
                    </Text>
                  </View>
                </View>
              ))
            ) : (
              <Lead muted>{A.calendarNone}</Lead>
            )}
          </Card>
          <Text accessibilityRole="header" style={styles.group}>
            {A.yours}
          </Text>
          {mine.map((g) => (
            <GuideRow
              key={g.key}
              name={g.name}
              who={g.who}
              onPress={() => router.push({ pathname: '/admission/[guide]', params: { guide: g.key } })}
            />
          ))}
          <Card>
            <Label>{A.results}</Label>
            <Lead muted>{A.resultsLead}</Lead>
            <Button title={A.open} kind="secondary" onPress={() => router.push('/admission/results')} />
          </Card>
          <Card>
            <Label>{A.talent}</Label>
            <Lead muted>{A.talentLead}</Lead>
            <Button title={A.open} kind="secondary" onPress={() => router.push('/admission/talent')} />
          </Card>
          <Card>
            <Label>{A.scholarships}</Label>
            <Lead muted>{A.scholarshipsLead}</Lead>
            <Button title={A.open} kind="secondary" onPress={() => router.push('/admission/scholarships')} />
          </Card>
          <Card style={styles.practice}>
            <Text style={styles.practiceTitle}>{A.practice}</Text>
            <Text style={styles.practiceText}>{data.practice.best ? A.practiceDone : A.practiceLead}</Text>
            <Button title={A.open} onPress={() => router.push('/admission/practice')} />
          </Card>
          {others.length ? (
            <>
              <Text accessibilityRole="header" style={styles.group}>
                {A.others}
              </Text>
              {others.map((g) => (
                <GuideRow
                  key={g.key}
                  name={g.name}
                  who={g.who}
                  onPress={() => router.push({ pathname: '/admission/[guide]', params: { guide: g.key } })}
                />
              ))}
            </>
          ) : null}
        </>
      ) : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

function GuideRow({ name, who, onPress }: { name: string; who: string; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" onPress={onPress} style={styles.row}>
      <View style={styles.flex}>
        <Text style={styles.itemTitle}>{name}</Text>
        <Text style={styles.small}>{who}</Text>
      </View>
      <Text style={styles.chev}>›</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  big: { color: colors.primary, fontFamily: fonts.strong, fontSize: 16 },
  group: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16, marginTop: 8 },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    backgroundColor: '#fff',
    borderRadius: radius.lg,
    padding: 16,
    minHeight: 64,
  },
  flex: { flex: 1 },
  itemTitle: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16, lineHeight: 22 },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  chev: { color: colors.primary, fontFamily: fonts.strong, fontSize: 26 },
  cal: { flexDirection: 'row', gap: 12, alignItems: 'center', paddingVertical: 6 },
  calDate: {
    backgroundColor: colors.primaryDeep,
    borderRadius: radius.sm,
    paddingHorizontal: 10,
    paddingVertical: 8,
    minWidth: 64,
    alignItems: 'center',
  },
  calDay: { color: '#fff', fontFamily: fonts.strong, fontSize: 13 },
  practice: { backgroundColor: colors.primaryDeep },
  practiceTitle: { color: colors.gold, fontFamily: fonts.display, fontSize: 18 },
  practiceText: { color: '#fff', fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
});
