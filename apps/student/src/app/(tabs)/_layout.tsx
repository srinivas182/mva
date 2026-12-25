import { colors } from '@mva/shared';
import { Tabs } from 'expo-router/js-tabs';
import { StyleSheet, View } from 'react-native';
import { AskFab } from '@/components/AskPill';
import { LearnIcon, MeIcon, PractiseIcon, TodayIcon } from '@/components/icons';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

/** The bottom bar from the approved design: Today, Learn, Practise, Me. Ask Mayura sits at the top of every tab (Sprint 20). */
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
      <AskFab />
    </View>
  );
}

const styles = StyleSheet.create({
  fill: { flex: 1 },
});
