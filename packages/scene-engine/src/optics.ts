/**
 * Ray diagrams from the lens and mirror formulas (Cartesian sign convention, NCERT):
 *   lens:   1/v − 1/u = 1/f      magnification m = v/u
 *   mirror: 1/v + 1/u = 1/f      magnification m = −v/u
 * Light travels left to right; the lens or mirror is at x = 0; the object stands at x = u (< 0).
 * Inputs are positive magnitudes in cm; signs are applied here so HQ never has to.
 */
import type { Optic } from './types.ts';

export type Point = [number, number];

export interface RayPath {
    /** Solid path of the light. */
    points: Point[];
    /** Dashed back-extension to a virtual image (if any). */
    virtual?: Point[];
}

export interface RayDiagram {
    optic: Optic;
    u: number;
    v: number;
    f: number;
    magnification: number;
    imageHeight: number;
    real: boolean;
    upright: boolean;
    /** Object at the focus: the rays come out parallel and no image forms. */
    atInfinity: boolean;
    rays: RayPath[];
}

const isMirror = (o: Optic) => o === 'concave_mirror' || o === 'convex_mirror';

/** Signed focal length: convex lens and concave mirror converge. */
export function signedFocal(optic: Optic, magnitude: number): number {
    const f = Math.abs(magnitude);
    if (optic === 'convex_lens') return f;
    if (optic === 'concave_lens') return -f;
    if (optic === 'concave_mirror') return -f;
    return f; // convex mirror
}

export function imageOf(optic: Optic, focalLength: number, objectDistance: number): { v: number; m: number; atInfinity: boolean } {
    const f = signedFocal(optic, focalLength);
    const u = -Math.abs(objectDistance);
    const inv = isMirror(optic) ? 1 / f - 1 / u : 1 / f + 1 / u;
    if (Math.abs(inv) < 1e-9) return { v: Infinity, m: Infinity, atInfinity: true };
    const v = 1 / inv;
    return { v, m: isMirror(optic) ? -v / u : v / u, atInfinity: false };
}

function extend(from: Point, through: Point, toX: number): Point {
    const dx = through[0] - from[0];
    if (Math.abs(dx) < 1e-9) return through;
    const k = (toX - from[0]) / dx;
    return [toX, from[1] + k * (through[1] - from[1])];
}

/**
 * Three principal rays from the tip of the object:
 * 1. parallel to the axis, then through (or away from) the image point;
 * 2. through the optical centre / pole;
 * 3. towards the lens at the image height, then parallel to the axis.
 * For a real image all three meet at the image tip; for a virtual image their dashed
 * back-extensions meet there.
 */
export function rayDiagram(optic: Optic, focalLength: number, objectDistance: number, objectHeight: number): RayDiagram {
    const mirror = isMirror(optic);
    const f = signedFocal(optic, focalLength);
    const u = -Math.abs(objectDistance);
    const h = Math.abs(objectHeight);
    const { v, m, atInfinity } = imageOf(optic, focalLength, objectDistance);
    const tip: Point = [u, h];
    const reach = Math.max(Math.abs(u), Math.abs(focalLength) * 2, 10) * 1.4;
    const outX = mirror ? -reach : reach; // where outgoing light ends
    const rays: RayPath[] = [];

    if (atInfinity) {
        // rays leave parallel to the line from the object tip through the centre
        const slope = -h / u;
        rays.push({ points: [tip, [0, h], [outX, h + slope * outX * (mirror ? -1 : 1)]] });
        rays.push({ points: [tip, [0, 0], extend(tip, [0, 0], outX)] });
        return { optic, u, v, f, magnification: m, imageHeight: Infinity, real: false, upright: true, atInfinity, rays };
    }

    const hi = m * h;
    const image: Point = [v, hi];
    const real = mirror ? v < 0 : v > 0;

    const outgoing = (hit: Point): RayPath => {
        if (real) return { points: [hit, extend(hit, image, outX)] };
        // virtual: light leaves as if it came from the image point
        const end = extend(image, hit, outX);
        return { points: [hit, end], virtual: [hit, image] };
    };

    // 1. parallel ray
    const r1 = outgoing([0, h]);
    rays.push({ points: [tip, ...r1.points], virtual: r1.virtual });

    // 2. through the centre (lens: straight on; mirror: reflected symmetrically about the axis)
    if (mirror) {
        const back: Point = extend(tip, [0, 0], tip[0]);
        const reflected: Point = [back[0], -back[1]];
        const end = extend([0, 0], reflected, outX);
        rays.push({ points: [tip, [0, 0], end], virtual: real ? undefined : [[0, 0], image] });
    } else {
        const end = extend(tip, [0, 0], outX);
        rays.push({ points: [tip, [0, 0], end], virtual: real ? undefined : [[0, 0], image] });
    }

    // 3. leaves parallel to the axis at the image height
    const r3hit: Point = [0, hi];
    rays.push({ points: [tip, r3hit, [outX, hi]], virtual: real ? undefined : [r3hit, image] });

    return { optic, u, v, f, magnification: m, imageHeight: hi, real, upright: hi > 0, atInfinity, rays };
}

/** Sprint 18D: the incoming part of a ray only — from the object up to the optic (x = 0). */
export function raysToOptic(points: Point[]): Point[] {
    const out: Point[] = [];
    for (let i = 0; i < points.length; i++) {
        const p = points[i];
        if (p[0] <= 0) {
            out.push(p);
            continue;
        }
        const prev = points[i - 1];
        if (prev && prev[0] < 0) {
            const k = -prev[0] / (p[0] - prev[0]);
            out.push([0, prev[1] + k * (p[1] - prev[1])]);
        }
        break;
    }
    return out;
}
