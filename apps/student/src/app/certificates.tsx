import { ApiError, type CertificateItem, type CertificatesState, type CertificateStatus, colors, radius } from '@mva/shared';
import { useCallback, useEffect, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, Card, Chip, Chips, ErrorText, Label, Lead, Loading, Page, Progress } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const C = t.certificates;
const STATUSES: CertificateStatus[] = ['not_started', 'applied', 'ready', 'not_needed'];

/**
 * Sprint 22A: certificates ready early. Seven answers give the student their own list for KEA,
 * MCC and JoSAA; each card says why, where from, the form and how long offices usually take.
 * The student marks each one; the parent can get the same list in Kannada on WhatsApp.
 */
export default function Certificates() {
  const { api } = useSession();
  const [data, setData] = useState<CertificatesState | null>(null);
  const [answers, setAnswers] = useState<Record<string, string>>({});
  const [editing, setEditing] = useState(false);
  const [open, setOpen] = useState<string | null>(null);
  const [note, setNote] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const fail = useCallback((e: unknown) => setError(e instanceof ApiError ? e.message : t.common.offline), []);

  useEffect(() => {
    api.certificates().then((d) => {
      setData(d);
      setAnswers(d.answers);
    }, fail);
  }, [api, fail]);

  async function save() {
    setBusy(true);
    setError(null);
    try {
      const d = await api.saveCertificateAnswers(answers);
      setData(d);
      setEditing(false);
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  }

  async function mark(item: CertificateItem, status: CertificateStatus) {
    if (!data) return;
    setError(null);
    setData({ ...data, items: data.items.map((i) => (i.key === item.key ? { ...i, status } : i)) });
    try {
      setData(await api.setCertificate(item.key, status));
    } catch (e) {
      fail(e);
    }
  }

  async function toParent() {
    setBusy(true);
    setError(null);
    try {
      const r = await api.sendCertificatesToParent();
      setNote(r.sent > 0 ? C.parentSent : C.parentNone);
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  }

  if (!data && !error) return <Loading />;
  const asking = data && (!data.answered || editing);
  // Still to do first, longest office wait at the top; ready and not-needed ones sink to the bottom.
  const rank = (i: CertificateItem) => (i.status === 'ready' || i.status === 'not_needed' ? 1 : 0);
  const ready = data ? data.items.filter((i) => !i.after_results).sort((a, b) => rank(a) - rank(b) || b.usual_days - a.usual_days) : [];
  const later = data ? data.items.filter((i) => i.after_results) : [];
  const complete = data?.questions.every((q) => answers[q.key]) ?? false;

  return (
    <Page>
      <Text accessibilityRole="header" style={styles.heading}>
        {C.title}
      </Text>
      {data ? <Lead muted>{data.phase_line}</Lead> : null}
      {asking && data ? (
        <>
          <Lead>{C.lead}</Lead>
          {data.questions.map((q) => (
            <Card key={q.key}>
              <Label>{q.label}</Label>
              <Chips>
                {q.options.map((o) => (
                  <Chip
                    key={o.value}
                    label={o.label}
                    selected={answers[q.key] === o.value}
                    onPress={() => setAnswers({ ...answers, [q.key]: o.value })}
                  />
                ))}
              </Chips>
            </Card>
          ))}
          <Button title={C.see} onPress={save} disabled={!complete || busy} />
        </>
      ) : null}
      {data && !asking ? (
        <>
          <Card>
            <Text style={styles.progress}>{data.ready >= data.total ? C.allReady : C.progress(data.ready, data.total)}</Text>
            <Progress value={data.total ? data.ready / data.total : 0} />
            {data.next && data.ready < data.total ? <Lead>{data.next}</Lead> : null}
            <Text style={styles.small}>{C.forLine(data.counsellings.map((c) => C.counsellings[c] ?? c).join(', '))}</Text>
            <Text style={styles.small}>{C.tapHint}</Text>
          </Card>
          {ready.map((i) => (
            <ItemCard
              key={i.key}
              item={i}
              open={open === i.key}
              onToggle={() => setOpen(open === i.key ? null : i.key)}
              onMark={(s) => mark(i, s)}
            />
          ))}
          {later.length ? (
            <>
              <Text accessibilityRole="header" style={styles.group}>
                {C.afterResults}
              </Text>
              {later.map((i) => (
                <ItemCard key={i.key} item={i} open={open === i.key} onToggle={() => setOpen(open === i.key ? null : i.key)} />
              ))}
            </>
          ) : null}
          <Card>
            <Label>{C.carry}</Label>
            {data.carry.map((c) => (
              <Text key={c} style={styles.bullet}>
                • {c}
              </Text>
            ))}
          </Card>
          {data.parent ? <Button title={C.parent} kind="secondary" onPress={toParent} disabled={busy} /> : null}
          {note ? <Lead>{note}</Lead> : null}
          <Pressable accessibilityRole="button" onPress={() => setEditing(true)} style={styles.link}>
            <Text style={styles.linkText}>{C.change}</Text>
          </Pressable>
          <Text style={styles.small}>{C.noNumbers}</Text>
        </>
      ) : null}
      {error ? <ErrorText>{error}</ErrorText> : null}
    </Page>
  );
}

function ItemCard({
  item,
  open,
  onToggle,
  onMark,
}: {
  item: CertificateItem;
  open: boolean;
  onToggle: () => void;
  onMark?: (s: CertificateStatus) => void;
}) {
  const done = item.status === 'ready' || item.status === 'not_needed';
  return (
    <Card style={done ? styles.cardDone : undefined}>
      <Pressable accessibilityRole="button" accessibilityState={{ expanded: open }} onPress={onToggle} style={styles.itemHead}>
        <View style={[styles.dot, styles[`dot_${item.status}`]]} />
        <View style={styles.flex}>
          <Text style={styles.itemTitle}>{item.name}</Text>
          <Text style={styles.small}>{item.after_results ? C.usual(0) : `${C.status[item.status]} · ${C.usual(item.usual_days)}`}</Text>
        </View>
        <Text style={styles.chev}>{open ? '–' : '+'}</Text>
      </Pressable>
      {open ? (
        <View style={styles.detail}>
          <Text style={styles.body}>{item.why}</Text>
          <Text style={styles.small}>
            {C.office}: {item.office}
            {item.form ? ` · ${C.form}: ${item.form}` : ''}
          </Text>
          <Text style={styles.small}>{C.forLine(item.for.map((c) => C.counsellings[c] ?? c).join(', '))}</Text>
          {item.applied_on && item.status === 'applied' ? (
            <Text style={styles.small}>{C.applied(new Date(item.applied_on).toLocaleDateString('en-IN'))}</Text>
          ) : null}
          {item.link ? (
            <Pressable accessibilityRole="link" onPress={() => Linking.openURL(item.link as string).catch(() => undefined)}>
              <Text style={styles.linkText}>{C.official}</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}
      {onMark && open ? (
        <Chips>
          {STATUSES.map((s) => (
            <Chip key={s} label={C.status[s]} selected={item.status === s} onPress={() => onMark(s)} />
          ))}
        </Chips>
      ) : null}
    </Card>
  );
}

const styles = StyleSheet.create({
  heading: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 24 },
  progress: { color: colors.primary, fontFamily: fonts.strong, fontSize: 16 },
  group: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16, marginTop: 8 },
  itemHead: { flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 48 },
  flex: { flex: 1 },
  itemTitle: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 16, lineHeight: 22 },
  chev: { color: colors.primary, fontFamily: fonts.strong, fontSize: 22, width: 24, textAlign: 'center' },
  dot: { width: 14, height: 14, borderRadius: radius.pill, borderWidth: 2, borderColor: colors.primary },
  dot_not_started: {},
  dot_applied: { backgroundColor: '#E8B84A', borderColor: '#E8B84A' },
  dot_ready: { backgroundColor: colors.primary },
  dot_not_needed: { backgroundColor: '#B9C4CA', borderColor: '#B9C4CA' },
  cardDone: { opacity: 0.85 },
  detail: { gap: 6, marginTop: 4 },
  body: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
  small: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 13, lineHeight: 19 },
  bullet: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 15, lineHeight: 24 },
  link: { minHeight: 44, justifyContent: 'center' },
  linkText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 15, textDecorationLine: 'underline' },
});
