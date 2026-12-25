import { type Access, ApiError, colors, type Invoice, type Plan, radius, spacing } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { Alert, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, Card, ErrorText, HeroLead, HeroTitle, Label, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { paymentsHere } from '@/lib/config';
import { openCheckout, openLink, returnAddress } from '@/lib/pay';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const T = t.plans;
const day = (iso: string | null) =>
  iso ? new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'long', year: 'numeric' }) : '';
const wait = (ms: number) => new Promise((r) => setTimeout(r, ms));

/** Sprint 7C: the student's plan, packages, paying, codes and invoices. */
export default function Plans() {
  const { api } = useSession();
  const params = useLocalSearchParams<{ paid?: string; needed?: string }>();
  const [access, setAccess] = useState<Access | null>(null);
  const [plans, setPlans] = useState<Plan[]>([]);
  const [states, setStates] = useState<string[]>([]);
  const [state, setState] = useState<string | null>(null);
  const [picking, setPicking] = useState(false);
  const [filter, setFilter] = useState('');
  const [chosen, setChosen] = useState<number | null>(null);
  const [invoices, setInvoices] = useState<Invoice[]>([]);
  const [code, setCode] = useState('');
  const [collegeId, setCollegeId] = useState('');
  const [busy, setBusy] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function load() {
    try {
      const [p, i] = await Promise.all([api.plans(), api.invoices()]);
      setPlans(p.packages);
      setStates(p.states);
      setState((s) => s ?? p.state);
      setAccess(p.access);
      setInvoices(i.invoices);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.common.offline);
    }
  }

  async function waitForPayment(id: number) {
    setBusy('checking');
    for (let i = 0; i < 10; i++) {
      try {
        const r = await api.paymentStatus(id);
        if (r.status === 'paid') {
          setAccess(r.access);
          setMessage(T.paid(r.invoice?.number ?? null));
          break;
        }
        if (i === 9) setMessage(T.notYet);
      } catch {
        /* keep trying */
      }
      await wait(2500);
    }
    setBusy(null);
    load();
  }

  useEffect(() => {
    const paid = params.paid ? Number(params.paid) : null;
    // After the first render: load the plans, and if we came back from paying, wait for the payment.
    Promise.resolve().then(() => {
      load();
      if (paid) waitForPayment(paid);
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [params.paid]);

  const shown = useMemo(() => states.filter((s) => s.toLowerCase().includes(filter.trim().toLowerCase())), [states, filter]);
  const plan = plans.find((p) => p.id === chosen) ?? null;

  async function pay() {
    if (!plan || !state) return;
    setBusy('opening');
    setError(null);
    setMessage(null);
    try {
      const r = await api.checkout(plan.id, state, returnAddress());
      await openCheckout(r.url);
      if (Platform.OS !== 'web') await waitForPayment(r.payment_id);
    } catch (e) {
      setError(e instanceof ApiError ? (e.field('package') ?? e.message) : t.common.offline);
    } finally {
      if (Platform.OS !== 'web') setBusy(null);
    }
  }

  async function useCode() {
    setBusy('code');
    setError(null);
    try {
      const r = await api.redeem(code, collegeId.trim() || undefined);
      setAccess(r.access);
      setMessage(
        r.college
          ? T.collegeJoined(r.college.college, r.college.status, r.college.covered)
          : r.group
            ? T.groupJoined(r.group.name)
            : r.batch
              ? T.classFound(r.batch.batch, r.batch.college)
              : r.invited
                ? T.invited(r.invited.days, r.invited.from)
                : r.redeemed
                  ? T.redeemed(r.redeemed.days, day(r.redeemed.until))
                  : null,
      );
      setCode('');
    } catch (e) {
      setError(e instanceof ApiError ? (e.field('code') ?? e.field('college_id') ?? e.message) : t.common.offline);
    } finally {
      setBusy(null);
    }
  }

  function stopRenewal() {
    const go = async () => {
      try {
        const r = await api.cancelRenewal();
        setAccess(r.access);
        setMessage(T.cancelled);
      } catch (e) {
        setError(e instanceof ApiError ? e.message : t.common.offline);
      }
    };
    if (Platform.OS === 'web') {
      if (window.confirm(T.cancelConfirm)) go();
    } else {
      Alert.alert(T.cancel, T.cancelConfirm, [
        { text: T.back, style: 'cancel' },
        { text: T.cancel, style: 'destructive', onPress: go },
      ]);
    }
  }

  const status = !access
    ? null
    : access.state === 'open'
      ? T.open
      : access.state === 'trial'
        ? `${T.trial(access.days_left)}. ${T.trialNote}`
        : access.state === 'active'
          ? `${T.active(access.package)}. ${access.renews ? T.renews(day(access.until)) : T.until(day(access.until))}`
          : access.state === 'past_due'
            ? T.pastDue
            : paymentsHere
              ? T.ended
              : T.endedApp;
  const back = () => (router.canGoBack() ? router.back() : router.replace('/home'));

  return (
    <Screen
      hero={
        <>
          <HeroTitle>{T.title}</HeroTitle>
          <HeroLead>
            {params.needed && access?.state === 'ended'
              ? paymentsHere
                ? T.needed
                : T.neededApp
              : (status ?? (paymentsHere ? T.lead : T.leadApp))}
          </HeroLead>
        </>
      }
      footer={<Button title={T.back} kind="secondary" onPress={back} />}
    >
      {message ? (
        <View style={styles.ok} accessibilityRole="alert">
          <Text style={styles.okText}>{message}</Text>
        </View>
      ) : null}
      {busy === 'checking' ? <Lead muted>{T.checking}</Lead> : null}
      {error ? <ErrorText>{error}</ErrorText> : null}

      {paymentsHere ? <Label>{T.choose}</Label> : null}
      {paymentsHere && !access?.payments_open && access ? <Lead muted>{T.soon}</Lead> : null}
      {(paymentsHere ? plans : []).map((p) => {
        const on = chosen === p.id;
        return (
          <Pressable
            key={p.id}
            accessibilityRole="radio"
            accessibilityState={{ checked: on }}
            onPress={() => setChosen(p.id)}
            style={[styles.plan, on && styles.planOn]}
          >
            <View style={styles.planTop}>
              <Text style={[styles.planName, on && styles.onText]}>{p.billing === 'monthly' ? T.monthly : T.once(p.months)}</Text>
              <Text style={[styles.price, on && styles.onText]}>₹{p.price.toLocaleString('en-IN')}</Text>
            </View>
            <Text style={[styles.planSub, on && styles.onSub]}>
              {p.billing === 'monthly' ? T.autopay : `${T.perMonth(p.per_month)} · ${T.noRenew}`}
            </Text>
            {p.saves ? <Text style={[styles.planSub, on && styles.onSub]}>{T.bundleSaves(p.saves)}</Text> : null}
            {p.summary ? <Text style={[styles.planSub, on && styles.onSub]}>{p.summary}</Text> : null}
          </Pressable>
        );
      })}

      {plan && paymentsHere ? (
        <Card>
          <Label>{T.state}</Label>
          {!picking ? (
            <Pressable accessibilityRole="button" onPress={() => setPicking(true)} style={styles.field}>
              <Text style={state ? styles.fieldText : styles.placeholder}>{state ?? T.statePick}</Text>
            </Pressable>
          ) : (
            <View style={styles.picker}>
              <TextInput
                accessibilityLabel={T.stateSearch}
                placeholder={T.stateSearch}
                placeholderTextColor={colors.textMuted}
                style={styles.field}
                value={filter}
                onChangeText={setFilter}
                autoFocus
              />
              {shown.slice(0, 8).map((s) => (
                <Pressable
                  key={s}
                  accessibilityRole="button"
                  onPress={() => {
                    setState(s);
                    setPicking(false);
                    setFilter('');
                  }}
                  style={styles.option}
                >
                  <Text style={styles.fieldText}>{s}</Text>
                </Pressable>
              ))}
            </View>
          )}
          <Button
            title={busy === 'opening' ? T.opening : T.pay(plan.price)}
            onPress={pay}
            busy={busy === 'opening'}
            disabled={!state || !access?.payments_open || busy !== null}
          />
        </Card>
      ) : null}

      <Card>
        <Label>{T.code}</Label>
        <TextInput
          accessibilityLabel={T.code}
          placeholder={T.codePlaceholder}
          placeholderTextColor={colors.textMuted}
          autoCapitalize="characters"
          style={styles.field}
          value={code}
          onChangeText={setCode}
        />
        <TextInput
          accessibilityLabel={T.collegeId}
          placeholder={T.collegeId}
          placeholderTextColor={colors.textMuted}
          autoCapitalize="characters"
          style={styles.field}
          value={collegeId}
          onChangeText={setCollegeId}
        />
        <Button
          title={T.redeem}
          kind="secondary"
          onPress={useCode}
          busy={busy === 'code'}
          disabled={code.trim().length < 6 || busy !== null}
        />
      </Card>

      {access?.renews ? <Button title={T.cancel} kind="secondary" onPress={stopRenewal} /> : null}

      {invoices.length > 0 ? (
        <View style={styles.list}>
          <Label>{T.invoices}</Label>
          {invoices.map((i) => (
            <View key={i.id} style={styles.invoice}>
              <View style={styles.flex}>
                <Text style={styles.fieldText}>{i.kind === 'credit_note' ? `${T.creditNote} ${i.number}` : i.number}</Text>
                <Text style={styles.planSub}>
                  {day(i.issued_at)} · ₹{i.total.toLocaleString('en-IN')} · {i.description}
                </Text>
              </View>
              <Pressable
                accessibilityRole="button"
                onPress={() =>
                  api.invoiceLink(i.id).then(
                    (r) => openLink(r.url),
                    () => setError(t.common.offline),
                  )
                }
              >
                <Text style={styles.link}>{T.download}</Text>
              </Pressable>
            </View>
          ))}
        </View>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1, gap: 2 },
  ok: { backgroundColor: '#E8F7EE', borderColor: '#BFE5CC', borderWidth: 1, borderRadius: radius.lg, padding: spacing.md },
  okText: { color: '#0F5132', fontFamily: fonts.bodyBold, fontSize: 15, lineHeight: 21 },
  plan: {
    backgroundColor: colors.surface,
    borderWidth: 1.5,
    borderColor: colors.border,
    borderRadius: radius.lg,
    padding: spacing.lg,
    gap: 4,
  },
  planOn: { backgroundColor: colors.primary, borderColor: colors.primary },
  planTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline', gap: spacing.md },
  planName: { color: colors.text, fontFamily: fonts.heading, fontSize: 17 },
  price: { color: colors.text, fontFamily: fonts.display, fontSize: 22 },
  planSub: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 14, lineHeight: 20 },
  onText: { color: '#fff' },
  onSub: { color: '#CFE6E7' },
  field: {
    borderWidth: 1.5,
    borderColor: colors.border,
    borderRadius: radius.md,
    padding: spacing.md,
    fontFamily: fonts.bodyBold,
    fontSize: 16,
    color: colors.text,
  },
  fieldText: { color: colors.text, fontFamily: fonts.bodyBold, fontSize: 16 },
  placeholder: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 16 },
  picker: { gap: 4 },
  option: { paddingVertical: 10, paddingHorizontal: spacing.md, borderRadius: radius.md, backgroundColor: colors.background },
  list: { gap: spacing.sm },
  invoice: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
  },
  link: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
});
