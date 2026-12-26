/**
 * The practice ladder rule, the same as the server's (backend Practice::nextLevel), so offline
 * practice climbs the same way:
 * - a right answer, without a hint and not a guess, moves up one level;
 * - a right guess, or a right answer after a hint, stays at the level;
 * - `downAfter` wrong answers in a row (this one included) move one level down.
 */
export type Confidence = 'sure' | 'think' | 'guess';

export function nextLevel(
  level: number,
  correct: boolean,
  confidence: Confidence | null,
  hints: number,
  wrongInARow: number,
  max = 5,
  downAfter = 2,
): number {
  if (correct) return confidence !== 'guess' && hints === 0 ? Math.min(max, level + 1) : level;
  return wrongInARow >= downAfter ? Math.max(1, level - 1) : level;
}

/** Checks an answer the way the server does: exact labels, or a number within the tolerance. */
export function isRight(
  type: 'single' | 'multiple' | 'match' | 'numerical' | 'integer',
  answer: string | string[] | number | null,
  key: string[] | { value: number; tolerance: number },
): boolean {
  if (answer === null) return false;
  if (Array.isArray(key)) {
    const given = (Array.isArray(answer) ? answer : [String(answer)]).map(String).sort().join(',');
    return (type === 'multiple' ? Array.isArray(answer) : !Array.isArray(answer)) && given === [...key].sort().join(',');
  }
  const n = typeof answer === 'number' ? answer : Number(answer);
  return !Number.isNaN(n) && Math.abs(n - key.value) <= Math.max(key.tolerance, 1e-6);
}
