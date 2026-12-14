import { ApiError, colors, type GroupChallenge, type GroupDetail, type GroupList, radius, spacing } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, Card, Chip, Chips, ErrorText, HeroLead, HeroTitle, Label, Lead, Loading, Progress, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

const T = t.groups;

type Target = { post_id?: number; member_id?: number; name: string };

/**
 * Sprint 10D: inside a study group. "Studying now", the shared weekly goal, the weekly challenge
 * (only the group's score is shown), quick messages, cheers, and report or block on everything.
 */
export default function Group() {
  const { api } = useSession();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const [g, setG] = useState<GroupDetail | null>(null);
  const [meta, setMeta] = useState<Pick<GroupList, 'presets' | 'cheers' | 'reasons'> | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [note, setNote] = useState<string | null>(null);
  const [challenge, setChallenge] = useState<GroupChallenge | null>(null);
  const [qi, setQi] = useState(0);
  const [result, setResult] = useState<{ correct: boolean; answer: string } | null>(null);
  const [report, setReport] = useState<Target | null>(null);
  const [chat, setChat] = useState('');

  const fail = (e: unknown) => setError(e instanceof ApiError ? (e.field('text') ?? e.field('kind') ?? e.message) : t.common.offline);
  const load = useCallback(() => {
    api.group(id).then(setG, fail);
    api.groups().then(
      (r) => setMeta({ presets: r.presets, cheers: r.cheers, reasons: r.reasons }),
      () => undefined,
    );
  }, [api, id]);
  useEffect(load, [load]);

  async function act(fn: () => Promise<GroupDetail>) {
    setError(null);
    try {
      setG(await fn());
    } catch (e) {
      fail(e);
    }
  }

  async function openChallenge() {
    try {
      const c = await api.groupChallenge(id);
      setChallenge(c);
      setQi(
        Math.max(
          0,
          c.questions.findIndex((q) => !q.answered),
        ),
      );
      setResult(null);
    } catch (e) {
      fail(e);
    }
  }

  async function answer(label: string) {
    const q = challenge?.questions[qi];
    if (!q) return;
    try {
      const r = await api.groupAnswer(id, q.id, label);
      const right = r.feedback.options.filter((o) => o.correct).map((o) => `${o.label}. ${o.text}`);
      setResult({ correct: r.correct, answer: right.join(', ') });
      setG((x) => (x ? { ...x, challenge: r.summary } : x));
      setChallenge((c) => (c ? { ...c, questions: c.questions.map((x, i) => (i === qi ? { ...x, answered: true } : x)) } : c));
    } catch (e) {
      fail(e);
    }
  }

  function next() {
    const i = challenge?.questions.findIndex((q) => !q.answered) ?? -1;
    setResult(null);
    if (i < 0) setChallenge(null);
    else setQi(i);
  }

  async function sendReport(reason: string) {
    if (!report) return;
    try {
      const r = await api.groupReport(id, { reason, post_id: report.post_id, member_id: report.member_id });
      setNote(r.message);
      setReport(null);
    } catch (e) {
      fail(e);
    }
  }

  async function leave() {
    if (typeof window !== 'undefined' && typeof window.confirm === 'function' && !window.confirm(T.leaveConfirm)) return;
    try {
      await api.groupLeave(id);
      router.replace('/groups');
    } catch (e) {
      fail(e);
    }
  }

  if (!g) return error ? <ErrorText>{error}</ErrorText> : <Loading />;
  const q = challenge?.questions[qi];
  const c = g.challenge;
  return (
    <Screen
      hero={
        <>
          <HeroTitle>{g.group.name}</HeroTitle>
          <HeroLead>{g.group.code ? T.code(g.group.code) : T.kind[g.group.kind]}</HeroLead>
        </>
      }
      footer={<Button title={T.back} kind="secondary" onPress={() => (router.canGoBack() ? router.back() : router.replace('/groups'))} />}
    >
      {error ? <ErrorText>{error}</ErrorText> : null}
      {note ? <Lead>{note}</Lead> : null}
      {g.cheering ? (
        <Card>
          <Text style={styles.title}>💪 {T.cheering(g.cheering)}</Text>
        </Card>
      ) : null}
      {g.cheer_for.length ? (
        <Card>
          <Label>{T.cheerOn}</Label>
          <Lead muted>{T.cheerOnLead}</Lead>
          <Chips>
            {g.cheer_for.map((m) => (
              <Chip
                key={m.id}
                label={`💪 ${m.name}`}
                selected={false}
                onPress={() => act(() => api.groupPost(id, { kind: 'cheer', member_id: m.id }))}
              />
            ))}
          </Chips>
        </Card>
      ) : null}

      {challenge && q ? (
        <Card>
          <Label>
            {T.challenge} · {qi + 1} / {challenge.questions.length}
          </Label>
          <Text style={styles.stem}>{q.stem}</Text>
          {result ? (
            <>
              <Text style={[styles.title, { color: result.correct ? colors.success : colors.text }]}>
                {result.correct ? T.right : T.wrong(result.answer)}
              </Text>
              <Button title={T.next} onPress={next} />
            </>
          ) : (
            q.options.map((o) => (
              <Pressable key={o.label} accessibilityRole="button" style={styles.option} onPress={() => answer(o.label)}>
                <Text style={styles.body}>
                  {o.label}. {o.text}
                </Text>
              </Pressable>
            ))
          )}
        </Card>
      ) : (
        <>
          <Button
            title={g.group.studying_now ? T.stopStudying : T.studyingNow}
            kind={g.group.studying_now ? 'secondary' : 'primary'}
            onPress={() => act(() => api.groupStudying(id, !g.group.studying_now))}
          />
          <Card>
            <Progress
              value={Math.min(1, g.goal.done / Math.max(1, g.goal.target))}
              label={T.goal(g.goal.done, g.goal.target, g.goal.kind)}
            />
          </Card>
          <Card>
            <Label>{T.challenge}</Label>
            <Lead muted>{T.challengeLead(c?.size ?? 10)}</Lead>
            {c?.pct !== null && c?.pct !== undefined ? <Text style={styles.title}>{T.challengeScore(c.pct, c.last_pct)}</Text> : null}
            {c && c.my_answered >= c.size ? <Lead>{T.challengeDone}</Lead> : <Button title={T.challengeStart} onPress={openChallenge} />}
          </Card>
        </>
      )}

      <Label>{T.quick}</Label>
      <Chips>
        {Object.entries(meta?.presets ?? {}).map(([k, v]) => (
          <Chip key={k} label={v} selected={false} onPress={() => act(() => api.groupPost(id, { kind: 'preset', preset: k }))} />
        ))}
      </Chips>
      {g.group.chat ? (
        <View style={styles.chatRow}>
          <TextInput
            style={styles.input}
            value={chat}
            onChangeText={setChat}
            maxLength={300}
            placeholder={T.chatPlaceholder}
            placeholderTextColor={colors.textMuted}
            accessibilityLabel={T.chatPlaceholder}
          />
          <Button
            title={T.send}
            disabled={!chat.trim()}
            onPress={() => act(() => api.groupPost(id, { kind: 'chat', text: chat })).then(() => setChat(''))}
          />
        </View>
      ) : null}

      <Label>
        {T.feed} · {g.members.filter((m) => m.studying).length ? `${g.members.filter((m) => m.studying).length} ${T.studying}` : ''}
      </Label>
      <View style={styles.members}>
        {g.members.map((m) => (
          <Pressable
            key={m.id}
            accessibilityRole="button"
            accessibilityHint={m.me ? undefined : `${T.report} / ${T.block}`}
            disabled={m.me}
            onPress={() => setReport({ member_id: m.id, name: m.name })}
            style={[styles.member, m.studying && styles.memberOn]}
          >
            <Text style={styles.small}>
              {m.name}
              {m.studying ? ' ●' : ''}
            </Text>
          </Pressable>
        ))}
      </View>

      {report ? (
        <Card>
          <Label>
            {T.reportTitle} ({report.name})
          </Label>
          {Object.entries(meta?.reasons ?? {}).map(([k, v]) => (
            <Button key={k} title={v} kind="secondary" onPress={() => sendReport(k)} />
          ))}
          {report.member_id || report.post_id ? (
            <Button
              title={T.block}
              kind="link"
              onPress={() => {
                const who = report.member_id ?? g.posts.find((p) => p.id === report.post_id)?.author_id;
                setReport(null);
                if (who) act(() => api.groupBlock(id, who));
              }}
            />
          ) : null}
          <Button title={T.cancel} kind="link" onPress={() => setReport(null)} />
        </Card>
      ) : null}

      {!g.posts.length ? <Lead muted>{T.empty}</Lead> : null}
      {g.posts.map((p) => (
        <View key={p.id} style={styles.post}>
          <Text style={styles.small}>
            {p.by} · {p.at}
          </Text>
          <Text style={styles.body}>{p.text}</Text>
          {p.question ? <Text style={styles.quote}>{p.question.stem}</Text> : null}
          {p.card ? (
            <Text style={styles.quote}>
              {p.card.front} — {p.card.back}
            </Text>
          ) : null}
          <View style={styles.postActions}>
            <Button
              title={`${meta?.cheers.clap ?? '👏'} ${p.cheered ? T.cheered : T.cheer}${p.cheers ? ` (${p.cheers})` : ''}`}
              kind="link"
              disabled={p.mine || p.cheered}
              onPress={() => act(() => api.groupPost(id, { kind: 'cheer', post_id: p.id, preset: 'clap' }))}
            />
            {!p.mine ? <Button title={T.report} kind="link" onPress={() => setReport({ post_id: p.id, name: p.by })} /> : null}
          </View>
        </View>
      ))}
      <Button title={T.leave} kind="link" onPress={leave} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  stem: { fontFamily: fonts.body, fontSize: 16, color: colors.text, lineHeight: 24 },
  title: { fontFamily: fonts.heading, fontSize: 16, color: colors.text },
  body: { fontFamily: fonts.body, fontSize: 15, color: colors.text },
  small: { fontFamily: fonts.body, fontSize: 13, color: colors.textMuted },
  quote: {
    fontFamily: fonts.body,
    fontSize: 14,
    color: colors.text,
    borderLeftWidth: 3,
    borderLeftColor: colors.primary,
    paddingLeft: spacing.sm,
  },
  option: { borderWidth: 1, borderColor: colors.border, borderRadius: radius.sm, padding: spacing.md, minHeight: 48 },
  members: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs, marginBottom: spacing.sm },
  member: {
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.pill,
    paddingHorizontal: spacing.sm,
    paddingVertical: 6,
    minHeight: 32,
  },
  memberOn: { borderColor: colors.primary },
  post: { gap: 4, paddingVertical: spacing.sm, borderBottomWidth: 1, borderBottomColor: colors.border },
  postActions: { flexDirection: 'row', gap: spacing.sm, flexWrap: 'wrap' },
  chatRow: { flexDirection: 'row', gap: spacing.sm, alignItems: 'center' },
  input: {
    flex: 1,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.sm,
    paddingHorizontal: spacing.sm,
    minHeight: 48,
    color: colors.text,
    fontFamily: fonts.body,
  },
});
