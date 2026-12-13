/** Structural checks for scene files saved by the builder or drafted by AI. */
import type { SceneDoc } from './types.ts';

const KINDS = ['model', 'label', 'arrow', 'text', 'rays'];
const ACTIONS = ['show', 'hide', 'move', 'rotate', 'highlight', 'explode', 'camera'];
const PRESETS = ['front', 'side', 'top', 'three_quarter', 'close_up', 'orbit'];
const OPTICS = ['convex_lens', 'concave_lens', 'concave_mirror', 'convex_mirror'];

const isVec3 = (v: unknown) => Array.isArray(v) && v.length === 3 && v.every((n) => typeof n === 'number' && Number.isFinite(n));

export function validateScene(doc: unknown): string[] {
    const errors: string[] = [];
    const d = doc as SceneDoc;
    if (!d || typeof d !== 'object') return ['Scene is empty.'];
    if (d.version !== 1) errors.push('Unknown scene version.');
    if (!(d.duration > 0 && d.duration <= 600)) errors.push('Duration must be between 0 and 600 seconds.');
    if (!PRESETS.includes(d.camera)) errors.push('Unknown camera preset.');
    if (!Array.isArray(d.objects)) return [...errors, 'Objects are missing.'];
    const ids = new Set<string>();
    for (const o of d.objects) {
        if (!o?.id || ids.has(o.id)) errors.push(`Object id "${o?.id}" is missing or repeated.`);
        ids.add(o?.id);
        if (!KINDS.includes(o?.kind)) errors.push(`Object "${o?.id}" has an unknown kind.`);
        if (o.kind === 'model' && !(Number.isInteger(o.modelId) && isVec3(o.position) && isVec3(o.rotation) && o.scale > 0))
            errors.push(`Model "${o.id}" needs a library model, position, rotation and scale.`);
        if ((o.kind === 'label' || o.kind === 'text') && !(o.text?.trim() && isVec3(o.position))) errors.push(`"${o.id}" needs text and a position.`);
        if (o.kind === 'arrow' && !(isVec3(o.from) && isVec3(o.to))) errors.push(`Arrow "${o.id}" needs start and end points.`);
        if (o.kind === 'rays' && !(OPTICS.includes(o.optic) && o.focalLength > 0 && o.objectDistance > 0 && o.objectHeight > 0))
            errors.push(`Ray diagram "${o.id}" needs an optic, focal length, object distance and height.`);
    }
    for (const e of d.events ?? []) {
        if (!ACTIONS.includes(e?.action)) errors.push(`Event at ${e?.t}s has an unknown action.`);
        if (!(e.t >= 0 && e.t <= d.duration)) errors.push(`Event "${e.action}" at ${e.t}s is outside the scene.`);
        if (e.action === 'camera' ? !PRESETS.includes(e.preset ?? '') : !ids.has(e.target ?? '')) errors.push(`Event "${e.action}" at ${e.t}s points at nothing.`);
        if ((e.action === 'move' || e.action === 'rotate') && !isVec3(e.to)) errors.push(`Event "${e.action}" at ${e.t}s needs a target value.`);
    }
    return errors;
}

/** Library model ids a scene uses (to check they are approved before publishing). */
export function modelIds(doc: SceneDoc): number[] {
    return [...new Set(doc.objects.flatMap((o) => (o.kind === 'model' ? [o.modelId] : [])))];
}
