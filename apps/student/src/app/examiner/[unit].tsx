import { ApiError, colors, type ExaminerCard } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { ReportButton } from '@/components/ReportButton';
import { Button, Card, ErrorText, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const E = t.examiner;

function goBack() {
  if (router.canGoBack()) router.back();
  else router.replace('/practise');
}

/** The examiner card of a chapter: what gets asked, every question type, the traps and time savers. */
export default function Examiner() {
  const { api } = useSession();
  const { unit } = useLocalSearchParams<{ unit: string }>();
  const [card, setCard] = useState<ExaminerCard | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api.examiner(Number(unit)).then(setCard, (e) => setError(e instanceof ApiError ? e.message : t.common.offline));
  }, [api, unit]);

  if (!card)
    return error ? (
      <Page footer={<Button title={t.practice.back} onPress={goBack} />}>
        <ErrorText>{error}</ErrorText>
      </Page>
    ) : (
      <Loading />
    );

  return (
    <Page
      band={
        <View style={styles.band}>
          <View style={styles.topRow}>
            <Pressable accessibilityRole="button" accessibilityLabel={t.practice.back} onPress={goBack} style={styles.close}>
              <Svg
                width={18}
                height={18}
                viewBox="0 0 24 24"
                fill="none"
                stroke="#fff"
                strokeWidth={2.4}
                strokeLinecap="round"
                strokeLinejoin="round"
              >
                <Path d="M15 6l-6 6 6 6" />
              </Svg>
            </Pressable>
            <Text style={styles.chapter} numberOfLines={1}>
              {card.chapter}
            </Text>
          </View>
          <Text accessibilityRole="header" style={styles.title}>
            {E.title}
          </Text>
          <Text style={styles.lead}>{E.lead}</Text>
          {card.demo ? <Text style={styles.demo}>{E.demo}</Text> : null}
        </View>
      }
      footer={
        <Button
          title={t.practise.practiseThis}
          onPress={() => router.replace({ pathname: '/practice', params: { kind: 'practice', unit: String(unit) } })}
        />
      }
    >
      {!card.ready ? (
        <Card>
          <Lead>{E.notReady}</Lead>
        </Card>
      ) : null}
      {card.what_gets_asked.length ? (
        <Card>
          <Text style={styles.h}>{E.asked}</Text>
          {card.what_gets_asked.map((x) => (
            <Text key={x} style={styles.li}>
              • {x}
            </Text>
          ))}
        </Card>
      ) : null}
      {card.types.length ? (
        <Card>
          <Text style={styles.h}>{E.types}</Text>
          <Lead muted>{E.typesLead}</Lead>
          <Text style={styles.small}>
            {E.mapCount(card.types.filter((x) => x.state === 'mastered').length, card.types.filter((x) => x.met).length, card.types.length)}
          </Text>
          {card.types.map((ty) => (
            <View key={ty.name} style={styles.type}>
              <View style={styles.flex}>
                <Text style={styles.typeName}>{ty.name}</Text>
                <Text style={[styles.small, !ty.in_past_papers && styles.fresh]}>
                  {ty.in_past_papers ? E.inPast(ty.times_asked) : E.notPast}
                </Text>
              </View>
              <Text style={[styles.met, ty.met ? styles.metOn : null]}>
                {ty.state === 'mastered' ? E.mastered : ty.met ? E.met : E.notMet}
              </Text>
            </View>
          ))}
        </Card>
      ) : null}
      {card.traps.length ? (
        <Card>
          <Text style={styles.h}>{E.traps}</Text>
          {card.traps.map((tr) => (
            <View key={tr.trap} style={styles.trap}>
              <Text style={styles.typeName}>{tr.trap}</Text>
              <Text style={styles.li}>
                <Text style={styles.label}>{E.why}: </Text>
                {tr.why_students_fall}
              </Text>
              <Text style={styles.li}>
                <Text style={styles.label}>{E.avoid}: </Text>
                {tr.how_to_avoid}
              </Text>
            </View>
          ))}
        </Card>
      ) : null}
      {card.time_savers.length ? (
        <Card>
          <Text style={styles.h}>{E.timeSavers}</Text>
          {card.time_savers.map((x) => (
            <Text key={x} style={styles.li}>
              • {x}
            </Text>
          ))}
        </Card>
      ) : null}
      {card.ready ? <ReportButton kind="examiner" id={Number(unit)} /> : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  band: { gap: 10, width: '100%' },
  topRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  close: {
    width: 44,
    height: 44,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: '#23495A',
    alignItems: 'center',
    justifyContent: 'center',
  },
  chapter: { flex: 1, color: '#8FB3B6', fontFamily: fonts.strong, fontSize: 14 },
  title: { color: '#fff', fontFamily: fonts.display, fontSize: 28, letterSpacing: -0.8 },
  lead: { color: '#A9C3C5', fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  demo: {
    alignSelf: 'flex-start',
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: 10,
    backgroundColor: '#EDEBFF',
    color: colors.indigo,
    fontFamily: fonts.strong,
    fontSize: 12,
    overflow: 'hidden',
  },
  h: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  li: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  label: { fontFamily: fonts.strong, color: colors.primary },
  flex: { flex: 1, gap: 2 },
  type: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10, borderTopWidth: 1, borderTopColor: colors.border },
  typeName: { color: colors.text, fontFamily: fonts.strong, fontSize: 15 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  fresh: { color: '#6B4A00' },
  met: {
    color: colors.textMuted,
    fontFamily: fonts.strong,
    fontSize: 12,
    paddingHorizontal: 10,
    paddingVertical: 5,
    borderRadius: 10,
    backgroundColor: '#EEF4F4',
    overflow: 'hidden',
  },
  metOn: { color: '#0F7A3A', backgroundColor: '#E7F7EC' },
  trap: { gap: 4, paddingVertical: 8, borderTopWidth: 1, borderTopColor: colors.border },
});
