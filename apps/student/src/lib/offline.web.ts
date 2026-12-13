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
export async function getSettings() {
  return { mobileData: false };
}
export async function setSettings(_: { mobileData: boolean }) {}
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
export async function flush(_: ApiClient) {
  return 0;
}
export function cachePlan(_: PlanDay) {}
export function cachedPlan(): PlanDay | null {
  return null;
}
export async function wipe() {}
export async function downloadPracticePack(_api: ApiClient, _unitId: number) {}
export async function loadPracticePack(_: number): Promise<PracticePack | null> {
  return null;
}
