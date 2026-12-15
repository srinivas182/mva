import { type ClientReport, createApiClient } from '@mva/shared';
import Constants from 'expo-constants';
import { Platform } from 'react-native';
import { apiBaseUrl } from './config';
import { SLOW_SCREEN_MS } from './offlineRules';

/**
 * Sprint 15A: crashes, errors, slow screens and offline items that could not be sent go to
 * HQ → System health (and Sentry, if HQ connected it). Only the error text, the first stack
 * lines and the screen name are sent: never names, phone numbers or answers. Reports are
 * batched, and a crash is written to the phone first so it is sent on the next start.
 */
const api = createApiClient(apiBaseUrl);
const platform = (Platform.OS === 'ios' || Platform.OS === 'android' ? Platform.OS : 'web') as 'android' | 'ios' | 'web';
const version = (Constants.expoConfig?.version as string | undefined) ?? undefined;
let buffer: ClientReport[] = [];
let timer: ReturnType<typeof setTimeout> | null = null;
let device: string | undefined;
const sentSlow = new Set<string>();

/** Strips anything that looks personal before it leaves the phone. */
export function clean(text: string | undefined, max: number): string | undefined {
  if (!text) return undefined;
  return text
    .replace(/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi, '[email]')
    .replace(/(\+?91[\s-]?)?[6-9]\d{9}\b/g, '[phone]')
    .replace(/\b[A-Za-z0-9|_-]{32,}\b/g, '[token]')
    .slice(0, max);
}

export function setDeviceTier(tier: string): void {
  device = tier;
}

export async function sendReports(): Promise<void> {
  if (timer) clearTimeout(timer);
  timer = null;
  const batch = buffer.splice(0, 20);
  if (batch.length === 0) return;
  try {
    await api.clientReports({ platform, app_version: version, device, reports: batch });
  } catch (e) {
    if ((e as { status?: number }).status === undefined) buffer = [...batch, ...buffer].slice(0, 40); // offline: try later
  }
  if (buffer.length) timer = setTimeout(sendReports, 30000);
}

export function report(r: ClientReport): void {
  buffer.push({ ...r, message: clean(r.message, 500), stack: clean(r.stack, 4000), screen: r.screen?.slice(0, 80) });
  if (!timer) timer = setTimeout(sendReports, 5000);
}

/** A screen took this long to show its first content; reported once per screen per session. */
export function reportSlow(screen: string, ms: number): void {
  if (ms < SLOW_SCREEN_MS || sentSlow.has(screen)) return;
  sentSlow.add(screen);
  report({ kind: 'slow', screen, ms: Math.round(ms) });
}

/** Installs the global handlers once, and sends crashes saved before the last close. */
export function startReporting(saved: ClientReport[], saveCrash: (r: ClientReport) => void): void {
  for (const r of saved) report(r);
  const g = globalThis as unknown as {
    ErrorUtils?: {
      getGlobalHandler: () => (e: Error, fatal?: boolean) => void;
      setGlobalHandler: (h: (e: Error, fatal?: boolean) => void) => void;
    };
    addEventListener?: (type: string, h: (ev: { error?: Error; reason?: unknown; message?: string }) => void) => void;
  };
  if (g.ErrorUtils) {
    const previous = g.ErrorUtils.getGlobalHandler();
    g.ErrorUtils.setGlobalHandler((error, fatal) => {
      const r: ClientReport = { kind: fatal ? 'crash' : 'error', message: clean(error?.message, 500), stack: clean(error?.stack, 4000) };
      if (fatal)
        saveCrash(r); // the app is about to close: keep it for the next start
      else report(r);
      previous(error, fatal);
    });
  } else if (g.addEventListener) {
    g.addEventListener('error', (ev) => report({ kind: 'error', message: ev.error?.message ?? ev.message, stack: ev.error?.stack }));
    g.addEventListener('unhandledrejection', (ev) => {
      const reason = ev.reason as Error | undefined;
      report({ kind: 'error', message: reason?.message ?? String(ev.reason), stack: reason?.stack });
    });
  }
}
