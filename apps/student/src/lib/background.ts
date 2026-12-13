import { createApiClient } from '@mva/shared';
import * as BackgroundTask from 'expo-background-task';
import * as TaskManager from 'expo-task-manager';
import { apiBaseUrl } from './config';
import { downloadAhead, flush } from './offline';
import { isNight } from './offlineRules';
import { storage } from './storage';

/**
 * Overnight downloads. The phone runs this when it decides (every few hours at most, with
 * battery and network); it only downloads between 21:00 and 07:00, on Wi-Fi unless the
 * student allowed mobile data. It also sends offline progress.
 */
export const OVERNIGHT_TASK = 'mva-overnight-downloads';

TaskManager.defineTask(OVERNIGHT_TASK, async () => {
  try {
    const token = await storage.get('mva.token');
    if (!token) return BackgroundTask.BackgroundTaskResult.Success;
    const api = createApiClient(apiBaseUrl, fetch, () => token);
    await flush(api);
    if (isNight(new Date().getHours())) await downloadAhead(api);
    return BackgroundTask.BackgroundTaskResult.Success;
  } catch {
    return BackgroundTask.BackgroundTaskResult.Failed;
  }
});

export async function registerOvernight(): Promise<void> {
  try {
    if ((await BackgroundTask.getStatusAsync()) === BackgroundTask.BackgroundTaskStatus.Available) {
      await BackgroundTask.registerTaskAsync(OVERNIGHT_TASK, { minimumInterval: 180 });
    }
  } catch {
    /* the app still downloads when opened on Wi-Fi */
  }
}
