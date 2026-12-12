import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { colors, createApiClient, radius, spacing, typeScale } from '@mva/shared';
import { apiBaseUrl } from '@/lib/config';
import { greetingFor } from '@/lib/greeting';

type Connection = 'checking' | 'online' | 'offline';

async function fetchConnection(): Promise<Connection> {
  try {
    const res = await createApiClient(apiBaseUrl).health();
    return res.status === 'ok' ? 'online' : 'offline';
  } catch {
    return 'offline';
  }
}

/**
 * Sprint 0 home: proves one codebase runs on Android, iOS and web and can reach the API.
 * Replaced by onboarding and today's plan in Sprints 3–4.
 */
export default function Home() {
  const [connection, setConnection] = useState<Connection>('checking');

  function checkAgain() {
    setConnection('checking');
    fetchConnection().then(setConnection);
  }

  useEffect(() => {
    let active = true;
    fetchConnection().then((result) => {
      if (active) setConnection(result);
    });
    return () => {
      active = false;
    };
  }, []);

  return (
    <View style={styles.screen}>
      <Text style={styles.kicker}>MAYURA VIRTUAL ACADEMY</Text>
      <Text style={styles.title}>{greetingFor(new Date())}</Text>
      <Text style={styles.body}>NEET UG · JEE Main · JEE Advanced</Text>
      <View style={styles.card}>
        <Text style={styles.cardLabel}>Server connection</Text>
        <Text style={[styles.status, connection === 'online' ? styles.ok : styles.muted]}>
          {connection === 'checking' ? 'Checking…' : connection === 'online' ? 'Connected' : 'Offline — you can keep learning'}
        </Text>
        <Pressable accessibilityRole="button" onPress={checkAgain} style={styles.button}>
          <Text style={styles.buttonText}>Check again</Text>
        </Pressable>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, padding: spacing.xl, paddingTop: 72, backgroundColor: colors.background },
  kicker: { color: colors.primary, fontWeight: '700', fontSize: typeScale.caption, letterSpacing: 1 },
  title: { color: colors.text, fontWeight: '700', fontSize: typeScale.headline, marginTop: spacing.sm },
  body: { color: colors.textMuted, fontSize: typeScale.body, marginTop: spacing.xs },
  card: { backgroundColor: colors.surface, borderRadius: radius.lg, padding: spacing.lg, marginTop: spacing.xxl },
  cardLabel: { color: colors.textMuted, fontSize: typeScale.caption },
  status: { fontSize: typeScale.bodyLarge, fontWeight: '600', marginTop: spacing.xs },
  ok: { color: colors.success },
  muted: { color: colors.textMuted },
  button: {
    backgroundColor: colors.primary,
    borderRadius: radius.md,
    paddingVertical: spacing.md,
    alignItems: 'center',
    marginTop: spacing.lg,
  },
  buttonText: { color: colors.surface, fontWeight: '600', fontSize: typeScale.body },
});
