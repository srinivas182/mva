/**
 * "Now you try" for lens scenes (Sprint 4B). The questions come from the thin-lens formula,
 * so they are always correct for the scene's focal length, and toughness rises with every
 * right answer: L1 object at 2f → L2 a distance to calculate → L3 object inside f (virtual
 * image) → L4 object at f (image at infinity). A wrong answer gives a hint and an easier step.
 */
export type LensOptic = 'convex_lens' | 'concave_lens';

export interface LensImage {
  /** Image distance in cm (+ other side, − same side as the object); null at infinity. */
  v: number | null;
  magnification: number | null;
  real: boolean;
  upright: boolean;
}

/** Object at `d` cm (positive) in front of a lens of focal length `f` cm (positive magnitude). */
export function lensImage(optic: LensOptic, f: number, d: number): LensImage {
  const F = optic === 'convex_lens' ? Math.abs(f) : -Math.abs(f);
  if (Math.abs(d - F) < 1e-9) return { v: null, magnification: null, real: false, upright: true };
  const v = (F * d) / (d - F); // from 1/v − 1/u = 1/f with u = −d
  const m = v / -d;
  return { v, magnification: m, real: v > 0, upright: m > 0 };
}

export interface TryOption {
  id: string;
  text: string;
  correct: boolean;
}

export interface TryStep {
  level: number;
  /** Where the app puts the object (cm) so the student sees the case in 3D. */
  objectDistance: number;
  question: string;
  options: TryOption[];
  hint: string;
}

const cm = (n: number) => `${Number.isInteger(n) ? n : n.toFixed(1)} cm`;

export const MAX_TRY_LEVEL = 4;

export function tryStep(optic: LensOptic, f: number, level: number): TryStep {
  const F = Math.abs(f);
  if (optic === 'concave_lens') {
    const d = level <= 2 ? 2 * F : F / 2;
    const img = lensImage(optic, F, d);
    return {
      level,
      objectDistance: d,
      question:
        level <= 2
          ? `The object is ${cm(d)} from a concave lens (f = ${cm(F)}). What image do you see?`
          : `Now the object is only ${cm(d)} away. Where is the image?`,
      options: [
        {
          id: 'virtual',
          text: `On the same side, upright and smaller${level > 2 ? `, ${cm(Math.abs(img.v ?? 0))} from the lens` : ''}`,
          correct: true,
        },
        { id: 'real', text: 'On the other side, upside down', correct: false },
        { id: 'none', text: 'No image forms', correct: false },
      ],
      hint: 'A concave lens spreads light out. Trace the rays back: they seem to come from a point on the same side.',
    };
  }
  switch (Math.min(Math.max(level, 1), MAX_TRY_LEVEL)) {
    case 1:
      return {
        level: 1,
        objectDistance: 2 * F,
        question: `The object is at 2f (${cm(2 * F)}) from a convex lens. Where does the image form?`,
        options: [
          { id: '2f', text: `At 2f on the other side (${cm(2 * F)}), same size, upside down`, correct: true },
          { id: 'f', text: `At f on the other side (${cm(F)})`, correct: false },
          { id: 'same', text: 'On the same side as the object', correct: false },
        ],
        hint: 'Follow the ray through the centre of the lens: it goes straight. Where does it meet the ray that passes through f?',
      };
    case 2: {
      const d = 3 * F;
      const v = lensImage(optic, F, d).v ?? 0;
      return {
        level: 2,
        objectDistance: d,
        question: `Move it further: the object is now ${cm(d)} away (f = ${cm(F)}). How far is the image?`,
        options: [
          { id: 'right', text: `${cm(v)} on the other side, smaller`, correct: true },
          { id: 'u', text: `${cm(d)} on the other side, same size`, correct: false },
          { id: 'f', text: `${cm(F)} on the other side`, correct: false },
        ],
        hint: 'Use 1/v − 1/u = 1/f with u negative: u = −3f. The image lands between f and 2f.',
      };
    }
    case 3: {
      const d = F / 2;
      const v = Math.abs(lensImage(optic, F, d).v ?? 0);
      return {
        level: 3,
        objectDistance: d,
        question: `Now the object is inside f, only ${cm(d)} from the lens. What happens to the image?`,
        options: [
          { id: 'virtual', text: `Same side, upright and bigger (${cm(v)} from the lens): a magnifying glass`, correct: true },
          { id: 'real', text: 'Other side, upside down and smaller', correct: false },
          { id: 'none', text: 'No image forms at all', correct: false },
        ],
        hint: 'Inside f, the rays still spread after the lens. Trace them backwards: they meet on the same side as the object.',
      };
    }
    default:
      return {
        level: 4,
        objectDistance: F,
        question: `The tricky one: the object sits exactly at f (${cm(F)}). Where is the image?`,
        options: [
          { id: 'inf', text: 'At infinity: the rays leave parallel', correct: true },
          { id: '2f', text: `At 2f on the other side (${cm(2 * F)})`, correct: false },
          { id: 'f', text: `At f on the other side (${cm(F)})`, correct: false },
        ],
        hint: 'Put u = −f into the lens formula: 1/v becomes 0. A favourite NEET trap.',
      };
  }
}

/** The next level after an answer: up after a right answer, one step easier after a wrong one. */
export function nextLevel(level: number, correct: boolean): number {
  return correct ? Math.min(MAX_TRY_LEVEL, level + 1) : Math.max(1, level - 1);
}

/** The first lens in a scene, if any (for "now you try"). */
export function lensIn(
  doc: { objects: { id: string; kind: string; optic?: string; focalLength?: number }[] } | null,
): { id: string; optic: LensOptic; f: number } | null {
  const o = doc?.objects.find((x) => x.kind === 'rays' && (x.optic === 'convex_lens' || x.optic === 'concave_lens'));
  return o ? { id: o.id, optic: o.optic as LensOptic, f: Number(o.focalLength) } : null;
}
