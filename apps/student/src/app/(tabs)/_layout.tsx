import { colors } from '@mva/shared';
import { router } from 'expo-router';
import { Tabs } from 'expo-router/js-tabs';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { AskIcon, LearnIcon, MeIcon, PractiseIcon, TodayIcon } from '@/components/icons';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

/** The bottom bar from the approved design: Today, Learn, Practise, Me, with Ask Mayura one tap away on every tab. */
export default function TabsLayout() {
  return (
    <View style={styles.fill}>
      <Tabs
        screenOptions={{
          headerShown: false,
          tabBarActiveTintColor: colors.primary,
          tabBarInactiveTintColor: colors.textMuted,
          tabBarLabelStyle: { fontFamily: fonts.strong, fontSize: 12 },
          tabBarStyle: { backgroundColor: colors.surface, borderTopColor: colors.border, minHeight: 64, paddingTop: 6 },
        }}
      >
        <Tabs.Screen name="home" options={{ title: t.tabs.today, tabBarIcon: ({ color }) => <TodayIcon color={String(color)} /> }} />
        <Tabs.Screen name="learn" options={{ title: t.tabs.learn, tabBarIcon: ({ color }) => <LearnIcon color={String(color)} /> }} />
        <Tabs.Screen
          name="practise"
          options={{ title: t.tabs.practise, tabBarIcon: ({ color }) => <PractiseIcon color={String(color)} /> }}
        />
        <Tabs.Screen name="me" options={{ title: t.tabs.me, tabBarIcon: ({ color }) => <MeIcon color={String(color)} /> }} />
      </Tabs>
      <Pressable accessibilityRole="button" accessibilityLabel={t.mayura.button} onPress={() => router.push('/ask')} style={styles.ask}>
        <AskIcon color="#fff" size={20} />
        <Text style={styles.askText}>{t.mayura.button}</Text>
      </Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  fill: { flex: 1 },
  ask: {
    position: 'absolute',
    right: 16,
    bottom: 80,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    paddingHorizontal: 16,
    paddingVertical: 12,
    borderRadius: 99,
    backgroundColor: colors.primary,
    shadowColor: colors.primaryDeep,
    shadowOpacity: 0.25,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 6,
  },
  askText: { color: '#fff', fontFamily: fonts.strong, fontSize: 14 },
});
