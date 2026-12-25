import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { BoxBreathing } from '@/components/BoxBreathing';
import { Button, HeroTitle, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';

const C = t.calm;

/** Sprint 20B: two minutes of box breathing, then on to the paper (only paths inside the app). */
export default function CalmScreen() {
  const { next } = useLocalSearchParams<{ next?: string }>();
  const [done, setDone] = useState(false);
  const target = typeof next === 'string' && next.startsWith('/') && !next.startsWith('//') ? next : null;
  const go = () => (target ? router.replace(target as never) : router.canGoBack() ? router.back() : router.replace('/home'));
  return (
    <Screen
      hero={<HeroTitle>{C.title}</HeroTitle>}
      footer={<Button title={done ? C.continue : C.skip} kind={done ? 'primary' : 'secondary'} onPress={go} />}
    >
      <Lead>{C.lead}</Lead>
      <BoxBreathing onDone={() => setDone(true)} />
      {done ? <Lead>{C.done}</Lead> : null}
    </Screen>
  );
}
