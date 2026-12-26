import type { LiteSetting } from './deviceTier';
import type { ApiClient, Lesson, PlanDay, PracticePack } from '@mva/shared';

/** The web app is a study screen only: it streams and never stores lessons (decision 13 Dec 2026). */
export const offlineSupported = false;
export interface DownloadMeta {
  id: number;
  title: string;
  subject: string;
  bytes: number;
  version: number;
  saved_at: string;
  expires_at: string;
  models: number[];
}
export interface PhoneSettings {
  mobileData: boolean;
  lite: LiteSetting;
  steppedDown: boolean;
}
const KEY = 'mva.settings';
const DEFAULTS: PhoneSettings = { mobileData: false, lite: 'auto', steppedDown: false };
/** On the web, light mode is remembered in this browser only. */
export async function getSettings(): Promise<PhoneSettings> {
  try {
    return { ...DEFAULTS, ...JSON.parse(window.localStorage.getItem(KEY) ?? '{}') };
  } catch {
    return DEFAULTS;
  }
}
export async function setSettings(s: Partial<PhoneSettings>) {
  try {
    window.localStorage.setItem(KEY, JSON.stringify({ ...(await getSettings()), ...s }));
  } catch {
    /* private browsing: not remembered */
  }
}
export async function canDownloadNow() {
  return false;
}
export function listDownloads(): DownloadMeta[] {
  return [];
}
export function removeDownload(_: number) {}
export function cleanup() {}
export async function downloadLesson(_api: ApiClient, _id: number): Promise<DownloadMeta> {
  throw new Error('Downloads are available in the Android and iPhone app.');
}
export async function loadDownloaded(_: number): Promise<{ lesson: Lesson; models: Record<string, string> } | null> {
  return null;
}
export async function downloadAhead(_: ApiClient) {
  return 0;
}
export function queue(_: unknown) {}
// Sprint 15A: on the web a crash is reported straight away (the page stays open), so nothing is kept.
export function saveCrash(_: unknown): void {}
export function takeCrashes(): [] {
  return [];
}
export async function flush(_: ApiClient) {
  return 0;
}
export function cachePlan(_: PlanDay) {}
export function cachedPlan(): PlanDay | null {
  return null;
}
export async function wipe() {}
export async function wipePersonal(_: ApiClient) {}
export async function downloadPracticePack(_api: ApiClient, _unitId: number) {}
export async function loadPracticePack(_: number): Promise<PracticePack | null> {
  return null;
}
// Tests in progress: kept in this browser so a refresh or a dropped signal loses nothing.
export function saveTestState(id: number, state: unknown): void {
  try {
    globalThis.localStorage?.setItem(`mva.test.${id}`, JSON.stringify(state));
  } catch {
    /* private mode: kept only in memory */
  }
}
export function loadTestState<T>(id: number): T | null {
  try {
    const raw = globalThis.localStorage?.getItem(`mva.test.${id}`);
    return raw ? (JSON.parse(raw) as T) : null;
  } catch {
    return null;
  }
}
export function clearTestState(id: number): void {
  try {
    globalThis.localStorage?.removeItem(`mva.test.${id}`);
  } catch {
    /* nothing to clear */
  }
}
