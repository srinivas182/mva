import { paymentsHere } from '@/lib/config';
import { type Access, colors, type Invite, type PartnerShare, type MyReport, radius, spacing } from '@mva/shared';
import { router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, Share, StyleSheet, Switch, Text, TextInput, View } from 'react-native';
import { CollegeCard } from '@/components/CollegeCard';
import { MentorCard } from '@/components/MentorCard';
import { SponsorThanksCard } from '@/components/SponsorThanksCard';
import { Button, Card, Chip, Chips, HeroLead, HeroTitle, Label, Lead, Screen } from '@/components/ui';
import type { LiteSetting } from '@/lib/deviceTier';
import { t } from '@/i18n/en';
import {
  canDownloadNow,
  downloadAhead,
  getSettings,
  listDownloads,
  offlineSupported,
  removeDownload,
  setSettings,
  type DownloadMeta,
} from '@/lib/offline';
import { friendlySize } from '@/lib/offlineRules';
import { useSession } from '@/lib/session';
import { LanguageSwitch } from '@/components/LanguageSwitch';
import { WhatsappCard } from '@/components/WhatsappCard';
import { fonts } from '@/lib/theme';

/** Me: who is signed in, lessons on this phone, the mobile-data switch, and signing out of this phone. */
export default function Me() {
  const { api, student, signOut, mode } = useSession();
  const [exam, setExam] = useState<string | null>(null);
  const [items, setItems] = useState<DownloadMeta[]>(() => listDownloads());
  const [mobileData, setMobileData] = useState(false);
  const [lite, setLite] = useState<LiteSetting>('auto');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [confirm, setConfirm] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [typed, setTyped] = useState('');
  const [deleteError, setDeleteError] = useState<string | null>(null);
  const [reports, setReports] = useState<MyReport[]>([]);
  const [access, setAccess] = useState<Access | null>(null);
  const [invite, setInvite] = useState<Invite | null>(null);
  const [partner, setPartner] = useState<PartnerShare | null>(null);
  const [parent, setParent] = useState<{ linked: boolean; parent: string | null; share_marks: boolean } | null>(null);

  useEffect(() => {
    getSettings().then((s) => {
      setMobileData(s.mobileData);
      setLite(s.lite);
    });
    api.onboarding().then(
      (o) => setExam(o.profile ? (t.me.exam[o.profile.exam_choice] ?? null) : null),
      () => undefined,
    );
    api.myReports().then(
      (r) => setReports(r.reports),
      () => undefined,
    );
    api.billing().then(
      (r) => setAccess(r.access),
      () => undefined,
    );
    api.invite().then(
      (r) => setInvite(r.invite),
      () => undefined,
    );
    api.partnerShare().then(
      (r) => setPartner(r.share),
      () => undefined,
    );
    api.parentShare().then(
      (r) => setParent(r),
      () => undefined,
    );
  }, [api]);

  const refresh = useCallback(() => setItems(listDownloads()), []);
  const total = items.reduce((n, m) => n + m.bytes, 0);

  return (
    <Screen
      tabbed
      hero={
        <>
          <HeroTitle>{student?.name ?? t.me.title}</HeroTitle>
          <HeroLead>{[exam, student?.phone].filter(Boolean).join(' · ')}</HeroLead>
        </>
      }
    >
      {/* Sprint 23F: on a shared tablet or a lab computer, switching or signing out comes first. */}
      {mode === 'family' ? (
        <Card>
          <Label>{t.shared.meTitle}</Label>
          <Lead muted>{t.shared.meLead}</Lead>
          <Button title={t.shared.switch} onPress={() => signOut()} />
          <Lead muted>{t.shared.leaveLead}</Lead>
          <Button
            title={t.shared.leave}
            kind="link"
            onPress={() =>
              api.sharedLeave().then(
                () => signOut(),
                () => undefined,
              )
            }
          />
        </Card>
      ) : null}
      {mode === 'lab' ? (
        <Card>
          <Label>{t.collegeLab.meTitle}</Label>
          <Lead muted>{t.collegeLab.meLead}</Lead>
          <Button title={t.collegeLab.signOut} onPress={() => signOut()} />
        </Card>
      ) : null}
      <Pressable accessibilityRole="button" onPress={() => router.push('/plans')} style={styles.planRow}>
        <View style={styles.flex}>
          <Text style={styles.itemTitle}>{t.plans.meRow}</Text>
          <Text style={styles.small}>
            {!access
              ? ' '
              : access.state === 'trial'
                ? t.plans.trial(access.days_left)
                : access.state === 'active'
                  ? t.plans.active(access.package)
                  : access.state === 'open'
                    ? t.plans.open
                    : access.state === 'past_due'
                      ? t.plans.pastDue
                      : paymentsHere
                        ? t.plans.ended
                        : t.plans.endedApp}
          </Text>
        </View>
        <Text style={styles.link}>›</Text>
      </Pressable>
      {invite?.on ? (
        <Card>
          <Label>{t.invite.title}</Label>
          <Lead
            muted
          >{`${t.invite.lead(invite.friend_days)} ${t.invite.reward(invite.mode, invite.referrer_days, invite.cashback_inr)}`}</Lead>
          <Text style={styles.code} selectable accessibilityLabel={`Your code ${invite.code}`}>
            {invite.code}
          </Text>
          <Button
            title={t.invite.share}
            kind="secondary"
            onPress={() => Share.share({ message: t.invite.message(invite.code) }).catch(() => undefined)}
          />
          {invite.joined > 0 ? <Text style={styles.small}>{t.invite.stats(invite.joined, invite.paid)}</Text> : null}
          {invite.days_earned || invite.cashback_earned ? (
            <Text style={styles.small}>{t.invite.earned(invite.days_earned, invite.cashback_earned)}</Text>
          ) : null}
          {invite.cashback_waiting ? <Text style={styles.small}>{t.invite.waiting(invite.cashback_waiting)}</Text> : null}
          <Text style={styles.small}>{t.invite.how(invite.hold_days)}</Text>
        </Card>
      ) : null}
      <Card>
        <Label>{t.alumni.title}</Label>
        <Lead muted>{t.alumni.meLead}</Lead>
        <Button title={t.admission.open} kind="secondary" onPress={() => router.push('/alumni')} />
      </Card>
      <Card>
        <Label>{t.batchWeek.title}</Label>
        <Lead muted>{t.batchWeek.meLead}</Lead>
        <Button title={t.admission.open} kind="secondary" onPress={() => router.push('/batch')} />
      </Card>
      <Card>
        <Label>{t.collegeSessions.title}</Label>
        <Lead muted>{t.collegeSessions.lead}</Lead>
        <Button title={t.admission.open} kind="secondary" onPress={() => router.push('/sessions')} />
      </Card>
      <WhatsappCard />
      <Card>
        <Label>{t.admission.title}</Label>
        <Lead muted>{t.admission.lead}</Lead>
        <Button title={t.admission.open} kind="secondary" onPress={() => router.push('/admission')} />
      </Card>
      {mode === 'own' ? (
        <Card>
          <Label>{t.myData.title}</Label>
          <Lead muted>{t.myData.meLead}</Lead>
          <Button title={t.admission.open} kind="secondary" onPress={() => router.push('/my-data')} />
        </Card>
      ) : null}
      <Card>
        <Label>{t.staySafe.title}</Label>
        <Lead muted>{t.staySafe.meLead}</Lead>
        <Button title={t.staySafe.more} kind="secondary" onPress={() => router.push('/stay-safe')} />
      </Card>
      <Card>
        <Label>{t.language.title}</Label>
        <Lead muted>{t.language.lead}</Lead>
        <LanguageSwitch />
      </Card>
      {mode !== 'lab' ? (
        <Card>
          <Label>{t.wellbeing.title}</Label>
          <Lead muted>{t.wellbeing.lead}</Lead>
          <Button title={t.wellbeing.open} kind="secondary" onPress={() => router.push('/wellbeing')} />
        </Card>
      ) : null}
      {mode === 'own' ? (
        <Card>
          <Label>{t.collegeLab.pinTitle}</Label>
          <Lead muted>{t.collegeLab.pinLead}</Lead>
          <Button title={t.admission.open} kind="secondary" onPress={() => router.push('/lab-pin')} />
        </Card>
      ) : null}
      <MentorCard />
      <SponsorThanksCard />
      <CollegeCard />
      <Card>
        <Label>{t.groups.title}</Label>
        <Lead muted>{t.groups.lead}</Lead>
        <Button title={t.groups.title} kind="secondary" onPress={() => router.push('/groups')} />
      </Card>
      {partner ? (
        <Card>
          <Label>{t.partnerShare.title(partner.partner)}</Label>
          <Lead muted>{t.partnerShare.lead(partner.partner)}</Lead>
          <View style={styles.item}>
            <View style={styles.flex}>
              <Text style={styles.itemTitle}>{t.partnerShare.share}</Text>
              <Text style={styles.small}>{t.partnerShare.status[partner.status]}</Text>
            </View>
            <Switch
              accessibilityLabel={t.partnerShare.share}
              trackColor={{ true: colors.primary, false: colors.border }}
              value={partner.status === 'on' || partner.status === 'waiting_parent'}
              onValueChange={(on) => {
                const before = partner;
                setPartner({ ...partner, status: on ? (partner.needs_parent ? 'waiting_parent' : 'on') : 'off' });
                api.setPartnerShare(on).then(
                  (r) => setPartner(r.share),
                  () => setPartner(before),
                );
              }}
            />
          </View>
        </Card>
      ) : null}
      {parent?.linked ? (
        <Card>
          <Label>{t.parentShare.title}</Label>
          <Lead muted>{t.parentShare.lead(parent.parent ?? 'your parent')}</Lead>
          <View style={styles.item}>
            <View style={styles.flex}>
              <Text style={styles.itemTitle}>{t.parentShare.share}</Text>
              <Text style={styles.small}>{parent.share_marks ? t.parentShare.shareOn : t.parentShare.shareOff}</Text>
            </View>
            <Switch
              accessibilityLabel={t.parentShare.share}
              value={parent.share_marks}
              onValueChange={(on) => {
                setParent({ ...parent, share_marks: on });
                api.setShareMarks(on).then(
                  (r) => setParent(r),
                  () => setParent({ ...parent, share_marks: !on }),
                );
              }}
              trackColor={{ true: colors.primary, false: colors.border }}
            />
          </View>
        </Card>
      ) : null}
      <Card>
        <Label>{t.me.downloads}</Label>
        {offlineSupported ? (
          <>
            <Lead muted>{t.me.downloadsLead}</Lead>
            {items.length === 0 ? <Lead muted>{t.me.none}</Lead> : null}
            {items.map((m) => (
              <View key={m.id} style={styles.item}>
                <View style={styles.flex}>
                  <Text style={styles.itemTitle}>{m.title}</Text>
                  <Text style={styles.small}>
                    {m.subject} · {friendlySize(m.bytes)} ·{' '}
                    {t.me.expires(new Date(m.expires_at).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' }))}
                  </Text>
                </View>
                <Pressable
                  accessibilityRole="button"
                  onPress={() => {
                    removeDownload(m.id);
                    refresh();
                  }}
                >
                  <Text style={styles.link}>{t.me.remove}</Text>
                </Pressable>
              </View>
            ))}
            {items.length > 0 ? <Text style={styles.small}>{t.me.total(friendlySize(total))}</Text> : null}
            {message ? <Lead>{message}</Lead> : null}
            <Button
              title={busy ? t.me.downloading : t.me.downloadNow}
              kind="secondary"
              busy={busy}
              onPress={async () => {
                setMessage(null);
                if (!(await canDownloadNow())) {
                  setMessage(t.me.noWifi);
                  return;
                }
                setBusy(true);
                const n = await downloadAhead(api).catch(() => 0);
                setBusy(false);
                setMessage(t.me.downloaded(n));
                refresh();
              }}
            />
            <View style={styles.item}>
              <View style={styles.flex}>
                <Text style={styles.itemTitle}>{t.me.mobileData}</Text>
                <Text style={styles.small}>{t.me.mobileDataLead}</Text>
              </View>
              <Switch
                accessibilityLabel={t.me.mobileData}
                value={mobileData}
                trackColor={{ true: colors.primary, false: colors.border }}
                onValueChange={(v) => {
                  setMobileData(v);
                  setSettings({ mobileData: v });
                }}
              />
            </View>
          </>
        ) : (
          <Lead muted>{t.me.webOnly}</Lead>
        )}
      </Card>

      <Card>
        <Label>{t.lite.title}</Label>
        <Lead muted>{t.lite.lead}</Lead>
        <Chips>
          {(['auto', 'on', 'off'] as const).map((v) => (
            <Chip
              key={v}
              label={t.lite.options[v]}
              selected={lite === v}
              onPress={() => {
                setLite(v);
                setSettings({ lite: v, steppedDown: false });
              }}
            />
          ))}
        </Chips>
      </Card>

      {reports.length > 0 ? (
        <Card>
          <Label>{t.report.mine}</Label>
          {reports.some((r) => r.new) ? <Text style={styles.thanks}>{t.report.fixedNew(reports.filter((r) => r.new).length)}</Text> : null}
          <Lead muted>{t.report.mineLead}</Lead>
          {reports.slice(0, 10).map((r) => (
            <View key={r.id} style={styles.report}>
              <Text style={styles.itemTitle} numberOfLines={2}>
                {r.what}
              </Text>
              <Text style={[styles.small, r.status === 'fixed' && styles.fixed]}>
                {t.report.reasons[r.reason]} · {t.report.status[r.status]}
              </Text>
              {r.reached ? <Text style={[styles.small, styles.fixed]}>{t.report.reached(r.reached)}</Text> : null}
            </View>
          ))}
        </Card>
      ) : null}

      {/* Own phone only: a shared tablet switches and a lab computer signs out from the card at the top. */}
      {mode === 'own' ? (
        <>
          <Card>
            <Label>{t.me.signOut}</Label>
            <Lead muted>{t.me.signOutLead}</Lead>
            {confirm ? (
              <View style={styles.row}>
                <View style={styles.flex}>
                  <Button title={t.me.cancel} kind="secondary" onPress={() => setConfirm(false)} />
                </View>
                <View style={styles.flex}>
                  <Button
                    title={t.me.signOutConfirm}
                    onPress={async () => {
                      await signOut();
                      if (mode === 'own') router.replace('/sign-in');
                    }}
                  />
                </View>
              </View>
            ) : (
              <Button title={t.me.signOut} kind="link" onPress={() => setConfirm(true)} />
            )}
          </Card>

          <Card>
            <Label>{t.deleteAccount.title}</Label>
            <Lead muted>{t.deleteAccount.lead}</Lead>
            {deleting ? (
              <>
                <TextInput
                  accessibilityLabel={t.deleteAccount.typeLabel}
                  placeholder={t.deleteAccount.typeLabel}
                  placeholderTextColor={colors.textMuted}
                  autoCapitalize="characters"
                  style={styles.input}
                  value={typed}
                  onChangeText={setTyped}
                />
                {deleteError ? <Text style={styles.danger}>{deleteError}</Text> : null}
                <View style={styles.row}>
                  <View style={styles.flex}>
                    <Button title={t.me.cancel} kind="secondary" onPress={() => setDeleting(false)} />
                  </View>
                  <View style={styles.flex}>
                    <Button
                      title={t.deleteAccount.confirm}
                      disabled={typed.trim().toUpperCase() !== 'DELETE'}
                      onPress={async () => {
                        setDeleteError(null);
                        try {
                          await api.deleteAccount(typed.trim());
                          await signOut();
                          router.replace('/sign-in');
                        } catch {
                          setDeleteError(t.deleteAccount.failed);
                        }
                      }}
                    />
                  </View>
                </View>
              </>
            ) : (
              <Button title={t.deleteAccount.title} kind="link" onPress={() => setDeleting(true)} />
            )}
          </Card>
        </>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  input: {
    borderWidth: 1.5,
    borderColor: colors.border,
    borderRadius: radius.md,
    padding: spacing.md,
    fontFamily: fonts.bodyBold,
    fontSize: 16,
    color: colors.text,
  },
  danger: { color: '#B42318', fontFamily: fonts.body, fontSize: 14 },
  code: { color: colors.text, fontFamily: fonts.display, fontSize: 26, letterSpacing: 2, textAlign: 'center', paddingVertical: spacing.sm },
  planRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.lg,
  },
  thanks: {
    padding: 12,
    borderRadius: 14,
    backgroundColor: '#E7F7EC',
    color: '#0F7A3A',
    fontFamily: fonts.strong,
    fontSize: 14,
    overflow: 'hidden',
  },
  report: { gap: 2, paddingVertical: 8, borderTopWidth: 1, borderTopColor: colors.border },
  fixed: { color: '#0F7A3A', fontFamily: fonts.strong },
  flex: { flex: 1, gap: 2 },
  row: { flexDirection: 'row', gap: spacing.md },
  item: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, paddingVertical: spacing.sm, borderRadius: radius.md },
  itemTitle: { color: colors.text, fontFamily: fonts.heading, fontSize: 15 },
  small: { color: colors.textMuted, fontFamily: fonts.body, fontSize: 13 },
  link: { color: colors.primary, fontFamily: fonts.strong, fontSize: 14 },
});
