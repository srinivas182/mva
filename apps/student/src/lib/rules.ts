/**
 * Pure helpers for the sign-in and onboarding screens (no React Native imports, so they are
 * unit-tested with node --test).
 */
import type { NextStep } from '@mva/shared';

/** Same rule as the server: 10-digit Indian mobile starting 6–9; returns digits only. */
export function normalisePhone(raw: string): string | null {
  let d = raw.replace(/\D+/g, '');
  if (d.length === 12 && d.startsWith('91')) d = d.slice(2);
  else if (d.length === 11 && d.startsWith('0')) d = d.slice(1);
  return /^[6-9]\d{9}$/.test(d) ? d : null;
}

/** Where the app goes for each next step from the server. */
export function routeFor(next: NextStep): '/consent' | '/parent' | '/onboarding' | '/check' | '/home' {
  switch (next) {
    case 'consent':
      return '/consent';
    case 'parent_consent':
      return '/parent';
    case 'onboarding':
      return '/onboarding';
    case 'diagnostic':
      return '/check';
    default:
      return '/home';
  }
}

/** Random install id, URL-safe, 32 characters. */
export function newInstallId(random: () => number = Math.random): string {
  const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
  let out = '';
  for (let i = 0; i < 32; i++) out += chars[Math.floor(random() * chars.length)];
  return out;
}

/** Birth years offered: 13 to 25 years old this year (Class 11 to repeaters), youngest first. */
export function birthYears(now: Date = new Date()): number[] {
  const y = now.getFullYear();
  return Array.from({ length: 13 }, (_, i) => y - 13 - i);
}

/** Seconds left on a countdown, never negative. */
export function secondsLeft(until: number, now: number = Date.now()): number {
  return Math.max(0, Math.ceil((until - now) / 1000));
}

/** "06:30" → "6:30 am". */
export function friendlyTime(hhmm: string): string {
  const [h, m] = hhmm.split(':').map(Number);
  const suffix = h < 12 ? 'am' : 'pm';
  const hour = h % 12 === 0 ? 12 : h % 12;
  return `${hour}:${String(m).padStart(2, '0')} ${suffix}`;
}

/** The check to start next for the student's exam choice, given the ones finished. */
export function nextTrack(choice: 'neet' | 'jee' | 'both', done: ('neet' | 'jee')[]): 'neet' | 'jee' | null {
  const tracks: ('neet' | 'jee')[] = choice === 'both' ? ['neet', 'jee'] : [choice];
  return tracks.find((t) => !done.includes(t)) ?? null;
}

/**
 * Sprint 23F: how long a shared tablet (5 minutes) or a college lab computer (10 minutes) waits
 * untouched before it locks or signs out. During a scored test it waits 30 minutes, so a long
 * think never ends a paper; the test's answers are saved anyway.
 */
export function idleLimitMs(mode: 'own' | 'family' | 'lab', pathname: string): number {
  if (mode === 'own') return Number.POSITIVE_INFINITY;
  if (/^\/(exam|paper)/.test(pathname)) return 30 * 60_000;
  return (mode === 'family' ? 5 : 10) * 60_000;
}

/** Sprint 23F: a 4-digit PIN that is not one of the easy ones. */
export function goodPin(pin: string): boolean {
  return /^\d{4}$/.test(pin) && !['0000', '1111', '1234', '4321', '2222', '9999', '1212'].includes(pin);
}
