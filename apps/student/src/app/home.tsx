import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Button, Card, HeroLead, HeroTitle, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { friendlyTime } from '@/lib/rules';
import { useSession } from '@/lib/session';

/** Placeholder home until the daily plan and lessons arrive (Sprint 4). */
export default function Home() {
  const { api, student, signOut } = useSession();
  const [tip, setTip] = useState<string | null>(null);

  useEffect(() => {
    api.onboarding().then(
      (o) => {
        if (o.profile) setTip((o.profile.notifications_ok ? t.home.tipSoon : t.home.tipInApp)(friendlyTime(o.profile.tip_morning)));
      },
      () => undefined,
    );
  }, [api]);
  return (
    <Screen
      footer={
        <Button
          title={t.home.signOut}
          kind="link"
          onPress={async () => {
            await signOut();
            router.replace('/sign-in');
          }}
        />
      }
      hero={
        <>
          <HeroTitle>{t.home.greeting(student?.name ?? null)}</HeroTitle>
          <HeroLead>{t.home.partOfDay(new Date().getHours())}</HeroLead>
        </>
      }
    >
      {tip ? (
        <Card>
          <Lead>{tip}</Lead>
        </Card>
      ) : null}
      <Card>
        <Lead muted>{t.home.soon}</Lead>
      </Card>
    </Screen>
  );
}
