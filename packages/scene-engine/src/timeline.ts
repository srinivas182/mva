/**
 * Evaluates a scene's timeline at a moment in time — pure, so the builder, the video renderer
 * and the student app all show exactly the same thing at the same second.
 */
import { CAMERA_PRESETS, type CameraPreset, type SceneDoc, type SceneEvent, type Vec3 } from './types.ts';

export interface ObjectState {
    visible: boolean;
    opacity: number;
    position?: Vec3;
    rotation?: Vec3;
    /** part name ('' = whole object) → colour */
    highlights: Record<string, string>;
    explode: number;
    /** Sprint 18A: a graph's parameter now. */
    param?: number;
}

export interface CameraState {
    position: Vec3;
    target: Vec3;
}

export interface SceneState {
    t: number;
    objects: Record<string, ObjectState>;
    camera: CameraState;
}

const FADE = 0.4;

/** Smooth start and stop. */
export function ease(x: number): number {
    const c = Math.min(1, Math.max(0, x));
    return c * c * (3 - 2 * c);
}

const lerp = (a: Vec3, b: Vec3, k: number): Vec3 => [a[0] + (b[0] - a[0]) * k, a[1] + (b[1] - a[1]) * k, a[2] + (b[2] - a[2]) * k];

function initialPose(doc: SceneDoc, id: string): { position?: Vec3; rotation?: Vec3 } {
    const o = doc.objects.find((x) => x.id === id);
    if (!o) return {};
    if (o.kind === 'model') return { position: o.position, rotation: o.rotation };
    if (o.kind === 'arrow') return {};
    return { position: o.position };
}

export function stateAt(doc: SceneDoc, time: number): SceneState {
    const t = Math.max(0, Math.min(time, doc.duration));
    const events = [...doc.events].sort((a, b) => a.t - b.t);
    const objects: Record<string, ObjectState> = {};

    for (const o of doc.objects) {
        const own = events.filter((e) => e.target === o.id);
        // An object whose first visibility event is "show" starts hidden.
        const firstVis = own.find((e) => e.action === 'show' || e.action === 'hide');
        const pose = initialPose(doc, o.id);
        const state: ObjectState = {
            visible: firstVis?.action !== 'show',
            opacity: firstVis?.action === 'show' ? 0 : 1,
            position: pose.position,
            rotation: pose.rotation,
            highlights: {},
            explode: 0,
            ...(o.kind === 'graph' && o.param ? { param: o.param.value } : {}),
            ...(o.kind === 'specimen' ? { param: o.value ?? 0 } : {}),
        };
        for (const e of own) {
            if (e.t > t) break;
            const k = ease((t - e.t) / (e.duration ?? (e.action === 'show' || e.action === 'hide' ? FADE : 1)));
            switch (e.action) {
                case 'show':
                    state.visible = true;
                    state.opacity = k;
                    break;
                case 'hide':
                    state.opacity = 1 - k;
                    state.visible = k < 1;
                    break;
                case 'move':
                    if (e.to && state.position) state.position = lerp(state.position, e.to, k);
                    break;
                case 'rotate':
                    if (e.to && state.rotation) state.rotation = lerp(state.rotation, e.to, k);
                    break;
                case 'highlight':
                    if (e.color) state.highlights[e.part ?? ''] = e.color;
                    else delete state.highlights[e.part ?? ''];
                    break;
                case 'explode':
                    state.explode = state.explode + ((e.amount ?? 1) - state.explode) * k;
                    break;
                case 'set':
                    if (state.param !== undefined && e.value !== undefined) state.param = state.param + (e.value - state.param) * k;
                    break;
            }
        }
        objects[o.id] = state;
    }

    let camera: CameraState = { ...CAMERA_PRESETS[doc.camera] };
    for (const e of events.filter((x) => x.action === 'camera' && x.preset)) {
        if (e.t > t) break;
        const next = CAMERA_PRESETS[e.preset as CameraPreset];
        const k = ease((t - e.t) / (e.duration ?? 1.5));
        camera = { position: lerp(camera.position, next.position, k), target: lerp(camera.target, next.target, k) };
    }
    return { t, objects, camera };
}

/** Suggested scene length from narration: about 2.4 words a second at a clear teaching pace. */
export function durationForNarration(narration: string, min = 6): number {
    const words = narration.trim().split(/\s+/).filter(Boolean).length;
    return Math.max(min, Math.round((words / 2.4) * 10) / 10 + 1);
}

export function sortedEvents(doc: SceneDoc): SceneEvent[] {
    return [...doc.events].sort((a, b) => a.t - b.t);
}
