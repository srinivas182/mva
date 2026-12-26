/** Structural checks for scene files saved by the builder or drafted by AI. */
import { exprProblem } from './teach.ts';
import type { SceneDoc } from './types.ts';

const KINDS = ['model', 'label', 'arrow', 'text', 'rays', 'board', 'slide', 'equation', 'graph', 'specimen'];
const SPECIMENS = ['blood_cells', 'mitochondrion', 'stomata', 'root_dicot', 'root_monocot', 'stem_dicot', 'stem_monocot', 'meter_bridge', 'optical_bench', 'eye', 'ear', 'chromosome', 'sperm', 'ovum', 'blastocyst', 'bacterium', 'bacteriophage', 'hiv', 'endocrine', 'ovary_section', 'anther', 'ovule', 'flower_ls', 'maize_grain', 'male_reproductive', 'xylem_phloem', 'neuron', 'nephron', 'heart_section', 'alveoli', 'sarcomere', 'dna_replication', 'transcription_translation', 'cell_division', 'leaf_section', 'double_fertilisation'];
const ACTIONS = ['show', 'hide', 'move', 'rotate', 'highlight', 'explode', 'camera', 'set'];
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
        // Sprint 18A: teaching scenes.
        const timed = (items: unknown) => Array.isArray(items) && items.length > 0 && items.every((x) => x && typeof x.text === 'string' && x.text.trim() && x.t >= 0 && x.t <= d.duration);
        if (o.kind === 'board' && !(isVec3(o.position) && o.width > 0 && timed(o.steps)))
            errors.push(`Board "${o.id}" needs a position, a width and steps with text and times inside the scene.`);
        if (o.kind === 'slide' && !(isVec3(o.position) && o.width > 0 && o.title?.trim() && timed(o.bullets)))
            errors.push(`Slide "${o.id}" needs a position, a width, a title and bullets with times inside the scene.`);
        if (o.kind === 'equation' && !(isVec3(o.position) && o.tex?.trim() && o.size > 0)) errors.push(`Equation "${o.id}" needs a position, a formula and a size.`);
        if (o.kind === 'specimen' && !(SPECIMENS.includes(o.preset) && isVec3(o.position) && isVec3(o.rotation) && o.scale > 0))
            errors.push(`Specimen "${o.id}" needs a known preset, a position, a rotation and a scale.`);
        if (o.kind === 'graph') {
            const ok = isVec3(o.position) && o.width > 0 && o.height > 0 && Array.isArray(o.x) && o.x[1] > o.x[0] && Array.isArray(o.y) && o.y[1] > o.y[0] && o.expr?.trim();
            if (!ok) errors.push(`Graph "${o.id}" needs a position, a size, x and y ranges and a formula.`);
            else {
                const problem = exprProblem(o.expr, o.param ? { [o.param.name]: o.param.value } : {});
                if (problem) errors.push(`Graph "${o.id}": ${problem}.`);
            }
        }
    }
    for (const e of d.events ?? []) {
        if (!ACTIONS.includes(e?.action)) errors.push(`Event at ${e?.t}s has an unknown action.`);
        if (!(e.t >= 0 && e.t <= d.duration)) errors.push(`Event "${e.action}" at ${e.t}s is outside the scene.`);
        if (e.action === 'camera' ? !PRESETS.includes(e.preset ?? '') : !ids.has(e.target ?? '')) errors.push(`Event "${e.action}" at ${e.t}s points at nothing.`);
        if ((e.action === 'move' || e.action === 'rotate') && !isVec3(e.to)) errors.push(`Event "${e.action}" at ${e.t}s needs a target value.`);
        if (e.action === 'set') {
            const g = d.objects.find((o) => o.id === e.target);
            if (!((g?.kind === 'graph' && g.param) || g?.kind === 'specimen') || !(typeof e.value === 'number' && Number.isFinite(e.value)))
                errors.push(`Event "set" at ${e.t}s needs a graph with a parameter (or a specimen) and a value.`);
        }
    }
    return errors;
}

/** Library model ids a scene uses (to check they are approved before publishing). */
export function modelIds(doc: SceneDoc): number[] {
    return [...new Set(doc.objects.flatMap((o) => (o.kind === 'model' ? [o.modelId] : [])))];
}
