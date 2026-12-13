import type { TestResponseState } from '@mva/shared';

/**
 * The NTA computer-based test rules (Sprint 6), kept pure so they are tested:
 * - five palette states: not visited, not answered, answered, marked for review, answered and
 *   marked (still evaluated);
 * - an answer counts only once it is saved ("Save & Next" or "Mark for Review & Next");
 *   moving away without saving keeps the last saved answer, as in the real exam.
 */
export type PaletteState = 'not_visited' | 'not_answered' | 'answered' | 'marked' | 'answered_marked';

export function hasAnswer(a: TestResponseState['answer']): boolean {
  if (a === null || a === undefined) return false;
  if (Array.isArray(a)) return a.length > 0;
  return String(a).trim() !== '';
}

export function stateOf(r: TestResponseState | undefined): PaletteState {
  if (!r || !r.visited) return 'not_visited';
  const answered = hasAnswer(r.answer);
  if (r.marked) return answered ? 'answered_marked' : 'marked';
  return answered ? 'answered' : 'not_answered';
}

export function counts(responses: Record<number, TestResponseState>, ids: number[]): Record<PaletteState, number> {
  const out: Record<PaletteState, number> = { not_visited: 0, not_answered: 0, answered: 0, marked: 0, answered_marked: 0 };
  for (const id of ids) out[stateOf(responses[id])] += 1;
  return out;
}

/** Saved answers from the server and from this phone: the phone's copy wins (it is never older). */
export function merge(server: TestResponseState[], local: Record<number, TestResponseState> | null): Record<number, TestResponseState> {
  const out: Record<number, TestResponseState> = {};
  for (const r of server) out[r.question_id] = r;
  for (const [id, r] of Object.entries(local ?? {})) {
    const s = out[Number(id)];
    out[Number(id)] = { ...r, seconds: Math.max(r.seconds, s?.seconds ?? 0), visited: r.visited || !!s?.visited };
  }
  return out;
}

/** mm:ss, or h:mm:ss for long papers. */
export function clock(seconds: number): string {
  const s = Math.max(0, Math.floor(seconds));
  const h = Math.floor(s / 3600);
  const m = Math.floor((s % 3600) / 60);
  const sec = String(s % 60).padStart(2, '0');
  return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${sec}` : `${m}:${sec}`;
}
