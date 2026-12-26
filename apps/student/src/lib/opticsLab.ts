/**
 * Sprint 21C: the drag-the-object optics lab. Same formulas and sign convention as the scene
 * engine (NCERT Cartesian): lens 1/v − 1/u = 1/f, m = v/u; mirror 1/v + 1/u = 1/f, m = −v/u.
 * Distances are in cm; the object stands at u < 0.
 */
export type Optic = 'convex_lens' | 'concave_lens' | 'concave_mirror' | 'convex_mirror';

export interface LabImage {
  v: number;
  m: number;
  atInfinity: boolean;
  real: boolean;
  upright: boolean;
  larger: boolean;
}

const mirror = (o: Optic) => o === 'concave_mirror' || o === 'convex_mirror';

export function labImage(optic: Optic, focal: number, objectDistance: number): LabImage {
  const f = optic === 'convex_lens' || optic === 'convex_mirror' ? Math.abs(focal) : -Math.abs(focal);
  const u = -Math.abs(objectDistance);
  const inv = mirror(optic) ? 1 / f - 1 / u : 1 / f + 1 / u;
  if (Math.abs(inv) < 1e-9) return { v: Infinity, m: Infinity, atInfinity: true, real: true, upright: false, larger: true };
  const v = 1 / inv;
  const m = mirror(optic) ? -v / u : v / u;
  // A real image is on the outgoing side: behind a lens (v > 0), in front of a mirror (v < 0).
  const real = mirror(optic) ? v < 0 : v > 0;
  return { v, m, atInfinity: false, real, upright: m > 0, larger: Math.abs(m) > 1 + 1e-6 };
}

/** The optics setting of a problem scene (the first rays object), if it has one. */
export function opticsOf(scene: unknown): { optic: Optic; f: number; u: number } | null {
  const objects = (scene as { objects?: unknown[] } | null)?.objects;
  const rays = Array.isArray(objects)
    ? (objects.find((o) => (o as { kind?: string }).kind === 'rays') as Record<string, unknown> | undefined)
    : undefined;
  if (!rays || typeof rays.focalLength !== 'number' || typeof rays.objectDistance !== 'number') return null;
  return { optic: (rays.optic as Optic) ?? 'convex_lens', f: rays.focalLength, u: rays.objectDistance };
}
