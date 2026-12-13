import { Platform } from 'react-native';
import * as Device from 'expo-device';
import Constants from 'expo-constants';
import type { DeviceInfo } from '@mva/shared';
import { storage } from './storage';
import { newInstallId } from './rules';
import { type Tier, tierFor } from './deviceTier';
import { getSettings } from './offline';

const KEY = 'mva.install-id';

/** This installation: a random id kept on the phone (no hardware identifiers are read). */
export async function deviceInfo(): Promise<DeviceInfo> {
  let uid = await storage.get(KEY);
  if (!uid) {
    uid = newInstallId();
    await storage.set(KEY, uid);
  }
  const platform = Platform.OS === 'android' || Platform.OS === 'ios' ? Platform.OS : 'web';
  return {
    uid,
    platform,
    model: platform === 'web' ? null : [Device.manufacturer, Device.modelName].filter(Boolean).join(' ').slice(0, 80) || null,
    app_version: Constants.expoConfig?.version ?? null,
  };
}

/** Sprint 8D: this phone's tier, from its memory, Android version and the student's light-mode choice. */
export async function deviceTier(): Promise<Tier> {
  const s = await getSettings();
  return tierFor({
    os: Platform.OS,
    memoryBytes: Device.totalMemory ?? null,
    androidApi: Platform.OS === 'android' ? Number(Platform.Version) : null,
    setting: s.lite,
    steppedDown: s.steppedDown,
  });
}
