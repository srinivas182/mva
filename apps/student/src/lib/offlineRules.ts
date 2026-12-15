/**
 * Rules for offline lessons (Sprint 4B part 2), kept pure so they are tested.
 * Decided 13 Dec 2026: download overnight on Wi-Fi by default, with a switch for mobile data.
 */
export const OFFLINE_DAYS = 7; // a downloaded copy works for 7 days, then refreshes online (appBudgets.offlineDaysMax)
export const AHEAD_DAYS = 3; // today and the next two days

export type NetType = 'WIFI' | 'CELLULAR' | 'ETHERNET' | 'NONE' | 'UNKNOWN' | string;

/** May the app use this connection for downloads? */
export function mayDownload(type: NetType | undefined, connected: boolean, mobileData: boolean): boolean {
  if (!connected) return false;
  if (type === 'WIFI' || type === 'ETHERNET') return true;
  return mobileData && type === 'CELLULAR';
}

/** The background job only downloads at night (21:00–07:00), so daytime data and battery stay free. */
export function isNight(hour: number): boolean {
  return hour >= 21 || hour < 7;
}

/** Lessons to keep on the phone: every lesson task in the next few days, in plan order, without repeats. */
export function lessonsAhead(
  days: { date: string; tasks: { kind: string; status: string; lesson_id?: number | null }[] }[],
  ahead = AHEAD_DAYS,
): number[] {
  const ids: number[] = [];
  for (const day of days.slice(0, ahead)) {
    for (const t of day.tasks) {
      if (t.kind === 'lesson' && t.status !== 'done' && t.lesson_id && !ids.includes(t.lesson_id)) ids.push(t.lesson_id);
    }
  }
  return ids;
}

export function expiresAt(savedAt: Date, days = OFFLINE_DAYS): string {
  return new Date(savedAt.getTime() + days * 86400000).toISOString();
}

export function isExpired(expires: string, now: Date): boolean {
  return Date.parse(expires) <= now.getTime();
}

/** "12.4 MB", "820 KB": sizes shown before and after downloads. */
export function friendlySize(bytes: number): string {
  if (bytes >= 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
  return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** Chapters whose practice pack should be on the phone: practice and revision in the next few days. */
export function practiceAhead(
  days: { date: string; tasks: { kind: string; status: string; unit_id: number | null }[] }[],
  ahead = AHEAD_DAYS,
): number[] {
  const ids: number[] = [];
  for (const day of days.slice(0, ahead)) {
    for (const t of day.tasks) {
      if ((t.kind === 'practice' || t.kind === 'revise') && t.status !== 'done' && t.unit_id !== null && !ids.includes(t.unit_id))
        ids.push(t.unit_id);
    }
  }
  return ids;
}

/**
 * Sprint 15A: what to do with an offline item that failed to send. No status means no
 * connection: keep it. Server trouble (5xx), "too many requests" and timeouts: keep and try
 * again later, up to MAX_TRIES. Any other answer (the server said no, or already has it) will
 * never succeed, so drop it and report it, rather than blocking the rest of the outbox.
 */
export const MAX_TRIES = 8;

export function outboxDecision(status: number | undefined, tries: number): 'keep' | 'drop' {
  if (status === undefined) return 'keep';
  const retryable = status >= 500 || status === 429 || status === 408;
  return retryable && tries < MAX_TRIES ? 'keep' : 'drop';
}

/** Screens slower than this to show their first content are reported (budget for low-end phones). */
export const SLOW_SCREEN_MS = 3000;
