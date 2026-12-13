import type { ApiClient } from '@mva/shared';
import Constants from 'expo-constants';
import * as Notifications from 'expo-notifications';
import { AndroidImportance } from 'expo-notifications/build/NotificationChannelManager.types';
import { router } from 'expo-router';
import { Platform } from 'react-native';

/**
 * App notifications for Gargi's tips (Sprint 7A). Only asked for when the student said yes in
 * onboarding. Tips arrive on the "Tips from Gargi" channel; tapping one opens the tips screen.
 */
Notifications.setNotificationHandler({
  handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: false, shouldSetBadge: false }),
});

let registered = false;

export async function registerForTips(api: ApiClient): Promise<boolean> {
  if (registered) return true;
  try {
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('tips', {
        name: 'Tips from Gargi',
        description: 'Your morning and night tips',
        importance: AndroidImportance.DEFAULT,
      });
    }
    let { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') status = (await Notifications.requestPermissionsAsync()).status;
    if (status !== 'granted') return false;
    const projectId = (Constants.expoConfig?.extra as { eas?: { projectId?: string } } | undefined)?.eas?.projectId;
    const { data } = await Notifications.getExpoPushTokenAsync(projectId ? { projectId } : undefined);
    await api.pushToken(data, Platform.OS === 'ios' ? 'ios' : 'android');
    registered = true;
    return true;
  } catch {
    return false; // no network or no build credentials yet: the tips stay in the app
  }
}

/** Opens the tips screen when a tip notification is tapped. Returns a function to stop listening. */
export function listenForTipTaps(): () => void {
  const sub = Notifications.addNotificationResponseReceivedListener((r) => {
    if ((r.notification.request.content.data as { tip_id?: number } | undefined)?.tip_id) router.push('/tips');
  });
  return () => sub.remove();
}
