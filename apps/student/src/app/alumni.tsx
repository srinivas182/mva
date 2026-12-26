import { type AlumniItem, type AlumniState, ApiError, colors, radius } from '@mva/shared';
import { useEffect, useState } from 'react';
import { StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, Card, ErrorText, Label, Lead, Loading, Page } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const A = t.alumni;

/**
 * Sprint 23E: alumni mentors from the student's own district, checked by HQ. The student asks
 * one; once they accept, mentoring runs in MVA's mentor system (screened, no phone numbers).
 */
export default function Alumni() {
  const { api } = useSession();
  const [data, setData] = useState<AlumniState | null>(null);
  const [district, setDistrict] = useState('');
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api.alumni().then(
      (d) => {
        setData(d);
        setDistrict(d.district ?? '');
      },
      (e) => setError(e instanceof ApiError ? e.message : t.common.offline),
    );
  }, [api]);

  const fail = (e: unknown) => setError(e instanceof ApiError ? e.message : t.common.offline);
  if (!data && !error) return <Loading />;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {A.title}
      </Text>
      <Lead muted>{A.lead}</Lead>
      {data?.mentor ? (
        <Card style={styles.mine}>
          <Text style={styles.mineText}>{A.yours(data.mentor.name)}</Text>
        </Card>
      ) : null}
      <Card>
        <Label>{A.district}</Label>
        <View style={styles.row}>
          <TextInput
            accessibilityLabel={A.district}
            placeholder={A.districtPlaceholder}
            value={district}
            onChangeText={setDistrict}
            style={[styles.input, styles.flex]}
          />
          <Button
            title={A.save}
            kind="secondary"
            onPress={() => api.setDistrict(district.trim()).then(setData, fail)}
            disabled={district.trim().length < 3 || district.trim() === (data?.district ?? '')}
          />
        </View>
      </Card>
      {data?.pending ? <Lead>{A.onePending}</Lead> : null}
      {data && !data.alumni.length ? <Lead muted>{A.none}</Lead> : null}
      {data?.alumni.map((a) => (
        <Person key={a.id} a={a} canAsk={!data.mentor && !data.pending} onAsk={(msg) => api.askAlumni(a.id, msg).then(setData, fail)} />
      ))}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

function Person({ a, canAsk, onAsk }: { a: AlumniItem; canAsk: boolean; onAsk: (message?: string) => void }) {
  const [open, setOpen] = useState(false);
  const [msg, setMsg] = useState('');
  return (
    <Card>
      <View style={styles.head}>
        <Text style={styles.name}>{a.name}</Text>
        {a.same_district ? <Text style={styles.tag}>{A.sameDistrict}</Text> : <Text style={styles.small}>{a.district}</Text>}
      </View>
      <Text style={styles.small}>{A.studying(a.now_studying, a.exam, a.exam_year)}</Text>
      {a.languages.length ? <Text style={styles.small}>{A.speaks(a.languages.join(', '))}</Text> : null}
      {a.story ? <Text style={styles.story}>“{a.story}”</Text> : null}
      {a.request === 'pending' ? <Text style={styles.note}>{A.asked}</Text> : null}
      {a.request === 'declined' ? <Text style={styles.small}>{A.declined}</Text> : null}
      {!a.has_room && a.request !== 'pending' ? <Text style={styles.small}>{A.full}</Text> : null}
      {canAsk && a.has_room && !a.request ? (
        open ? (
          <>
            <TextInput
              accessibilityLabel={A.message}
              placeholder={A.message}
              value={msg}
              onChangeText={setMsg}
              maxLength={300}
              multiline
              style={styles.input}
            />
            <Button title={A.ask} onPress={() => onAsk(msg.trim() || undefined)} />
          </>
        ) : (
          <Button title={A.ask} kind="secondary" onPress={() => setOpen(true)} />
        )
      ) : null}
    </Card>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  mine: { backgroundColor: colors.primary },
  mineText: { color: '#fff', fontFamily: fonts.strong, fontSize: 15, lineHeight: 22 },
  row: { flexDirection: 'row', gap: 10, alignItems: 'center' },
  flex: { flex: 1 },
  input: {
    borderWidth: 1.5,
    borderColor: '#D5E3E3',
    borderRadius: radius.md,
    padding: 12,
    fontFamily: fonts.body,
    fontSize: 15,
    color: colors.primaryDeep,
  },
  head: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  name: { flex: 1, color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 18 },
  tag: {
    color: colors.primaryDeep,
    backgroundColor: colors.gold,
    fontFamily: fonts.strong,
    fontSize: 12,
    borderRadius: radius.pill,
    paddingHorizontal: 10,
    paddingVertical: 3,
    overflow: 'hidden',
  },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  story: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 15, lineHeight: 22, fontStyle: 'italic' },
  note: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
});
