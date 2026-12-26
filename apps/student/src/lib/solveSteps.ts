/**
 * Sprint 21C: Solve with me becomes doing. Pure helpers (tested in solveSteps.test.ts):
 * - fill a value: a step that ends "= number unit" asks the student to type the number;
 * - choose the step: the next step among three, the others being steps that come later (or
 *   jumping straight to the answer), each with a reason why not.
 */
export interface FillTarget {
  before: string;
  value: number;
  after: string;
}

const NUMBER = /^(.*=\s*)([−-]?\d+(?:[.,]\d+)?)(\s*[A-Za-z%°²³µ ]{0,12})$/u;

/** The number a step ends in, or null when the step is not a "= value" line. */
export function fillTarget(step: string): FillTarget | null {
  const m = NUMBER.exec(step.trim());
  if (!m) return null;
  const value = Number(m[2].replace('−', '-').replace(',', '.'));
  if (!Number.isFinite(value)) return null;
  return { before: m[1], value, after: m[3] ?? '' };
}

/** Right within 1% (or 0.01 for small values), as the answer key's tolerance would allow. */
export function valueIsRight(input: string, value: number): boolean {
  const n = Number(input.trim().replace('−', '-').replace(',', '.'));
  if (input.trim() === '' || Number.isNaN(n)) return false;
  return Math.abs(n - value) <= Math.max(0.01, Math.abs(value) * 0.01);
}

export interface StepChoice {
  text: string;
  right: boolean;
  /** Why it is not the next step (wrong choices only). */
  why: 'later' | 'jump' | null;
}

/** The choices for revealing step k (0-based, k ≥ 1): the right step and up to two that come later. */
export function stepChoices(steps: string[], k: number, jumpText: string): StepChoice[] | null {
  if (k < 1 || k >= steps.length) return null;
  const later = steps
    .slice(k + 1)
    .filter((s) => s !== steps[k])
    .slice(-2);
  const wrong: StepChoice[] = later.map((text) => ({ text, right: false, why: 'later' }));
  if (wrong.length < 2 && k < steps.length - 1) wrong.push({ text: jumpText, right: false, why: 'jump' });
  if (wrong.length === 0) return null;
  const all: StepChoice[] = [{ text: steps[k], right: true, why: null }, ...wrong];
  // Same order every time for the same step, so a retry is fair; the right one moves around.
  const shift = k % all.length;
  return [...all.slice(shift), ...all.slice(0, shift)];
}
