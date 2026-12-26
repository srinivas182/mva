import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ApiError, colors, type PrivacyNotice, radius, spacing, typeScale } from '@mva/shared';
import { Button, Card, Chip, Chips, ErrorText, Field, Label, Lead, Loading, Screen, Title } from '@/components/ui';
import { t } from '@/i18n/en';
import { birthYears, routeFor } from '@/lib/rules';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

export default function Consent() {
  const { api, student, setStudent } = useSession();
  const [notice, setNotice] = useState<PrivacyNotice | null>(null);
  const [name, setName] = useState(student?.name ?? '');
  const [month, setMonth] = useState<number | null>(null);
  const [year, setYear] = useState<number | null>(null);
  const [agree, setAgree] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api.notice().then(setNotice, () => setError(t.common.offline));
  }, [api]);

  if (!notice)
    return error ? (
      <Screen>
        <ErrorText>{error}</ErrorText>
      </Screen>
    ) : (
      <Loading />
    );
  const ready = name.trim().length >= 2 && month && year && agree;

  async function submit() {
    setBusy(true);
    setError(null);
    try {
      const r = await api.consent(name.trim(), year!, month!, notice!.version);
      setStudent(r.student);
      router.replace(routeFor(r.student.next));
    } catch (e) {
      setError(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : t.common.offline);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen footer={<Button title={t.consent.submit} onPress={submit} busy={busy} disabled={!ready} />}>
      <Title>{t.consent.title}</Title>
      <Lead>{t.consent.lead}</Lead>
      <Card>
        <Label>{t.consent.collected}</Label>
        {notice.collected.map((line) => (
          <Lead key={line} muted>
            • {line}
          </Lead>
        ))}
        <Label>{t.consent.why}</Label>
        {Object.values(notice.purposes).map((line) => (
          <Lead key={line} muted>
            • {line}
          </Lead>
        ))}
        <Label>{t.consent.promises}</Label>
        {notice.promises.map((line) => (
          <Lead key={line} muted>
            • {line}
          </Lead>
        ))}
        {notice.rights?.length ? (
          <>
            <Label>{t.consent.rights}</Label>
            {notice.rights.map((line) => (
              <Lead key={line}>• {line}</Lead>
            ))}
          </>
        ) : null}
        {notice.retention?.length ? (
          <>
            <Label>{t.consent.retention}</Label>
            {notice.retention.map((line) => (
              <Lead key={line}>• {line}</Lead>
            ))}
          </>
        ) : null}
        <Lead muted>{notice.contact}</Lead>
      </Card>
      <Field label={t.consent.name} value={name} onChangeText={setName} autoComplete="name" textContentType="name" maxLength={80} />
      <Label>{t.consent.born}</Label>
      <Chips>
        {t.consent.months.map((m, i) => (
          <Chip key={m} label={m} selected={month === i + 1} onPress={() => setMonth(i + 1)} />
        ))}
      </Chips>
      <Chips>
        {birthYears().map((y) => (
          <Chip key={y} label={String(y)} selected={year === y} onPress={() => setYear(y)} />
        ))}
      </Chips>
      <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: agree }} onPress={() => setAgree(!agree)} style={styles.check}>
        <View style={[styles.box, agree && styles.boxOn]}>{agree ? <Text style={styles.tick}>✓</Text> : null}</View>
        <Text style={styles.checkText}>{t.consent.agree}</Text>
      </Pressable>
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  check: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    minHeight: 48,
  },
  box: {
    width: 28,
    height: 28,
    borderRadius: radius.sm,
    borderWidth: 2,
    borderColor: colors.primary,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.surface,
  },
  boxOn: { backgroundColor: colors.primary },
  tick: {
    color: colors.surface,
    fontFamily: fonts.strong,
    fontSize: typeScale.bodyLarge,
  },
  checkText: {
    flex: 1,
    color: colors.text,
    fontSize: typeScale.bodyLarge,
    fontFamily: fonts.bodyBold,
  },
});
