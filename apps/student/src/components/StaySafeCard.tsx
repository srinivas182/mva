import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { Button, Card, Label, Lead } from '@/components/ui';
import { t } from '@/i18n/en';
import { storage } from '@/lib/storage';

const KEY = 'mva.staySafe.seen';

/** Sprint 26B: a one-time card on Today about fake messages; afterwards it lives on Me. */
export function StaySafeCard() {
  const [show, setShow] = useState(false);
  useEffect(() => {
    storage.get(KEY).then((v) => setShow(v !== '1'));
  }, []);
  if (!show) return null;
  const done = () => {
    setShow(false);
    void storage.set(KEY, '1');
  };
  return (
    <Card>
      <Label>{t.staySafe.title}</Label>
      <Lead>{t.staySafe.cardLead}</Lead>
      <View style={styles.row}>
        <Button
          title={t.staySafe.more}
          kind="secondary"
          onPress={() => {
            done();
            router.push('/stay-safe');
          }}
        />
        <Button title={t.staySafe.gotIt} kind="secondary" onPress={done} />
      </View>
    </Card>
  );
}

const styles = StyleSheet.create({ row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 } });
