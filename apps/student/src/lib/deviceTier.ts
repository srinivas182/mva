/**
 * Which phones get the light experience (Sprint 8D). Budget Android phones are heading back to
 * 4 GB of memory, and older Android versions have slower WebViews, so those start in light mode:
 * 3D at 1× pixels without edge smoothing, capped at 30 frames a second, and fewer animations.
 * The student can choose light mode on or off in Me; "auto" follows the phone (and remembers if a
 * lesson once had to step down because the phone was too slow).
 */
export type LiteSetting = 'auto' | 'on' | 'off';
export type Tier = 'low' | 'normal';

export const LOW_MEMORY_BYTES = 4.5 * 1024 ** 3; // 4 GB phones report a little under 4 GB
export const OLD_ANDROID_API = 29; // before Android 10

export function tierFor(p: {
  os: string;
  memoryBytes: number | null;
  androidApi: number | null;
  setting: LiteSetting;
  steppedDown?: boolean;
}): Tier {
  if (p.setting === 'on') return 'low';
  if (p.setting === 'off') return 'normal';
  if (p.steppedDown) return 'low';
  if (p.os !== 'android') return 'normal'; // iPhones and the web keep full quality
  if (p.memoryBytes !== null && p.memoryBytes > 0 && p.memoryBytes < LOW_MEMORY_BYTES) return 'low';
  if (p.androidApi !== null && p.androidApi < OLD_ANDROID_API) return 'low';
  return 'normal';
}
