/** Browser bundle entry (dist/scene-engine.js, global MVAScene) for the headless renderer. */
export { SceneEngine, renderTurntable, buildRays } from './engine.ts';
export { stateAt, durationForNarration } from './timeline.ts';
export { rayDiagram } from './optics.ts';
export { validateScene } from './validate.ts';

import { SceneEngine } from './engine.ts';
import type { SceneDoc } from './types.ts';

let active: { engine: SceneEngine; canvas: HTMLCanvasElement } | null = null;

/** Headless video rendering: load a scene once, then pull frames in batches. */
export async function startRender(doc: SceneDoc, width: number, height: number, modelBase: string): Promise<void> {
    active?.engine.dispose();
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    document.body.appendChild(canvas);
    const engine = new SceneEngine({ canvas, width, height, pixelRatio: 1, preserveDrawingBuffer: true, modelUrl: (id) => `${modelBase}${id}.glb` });
    await engine.load(doc);
    active = { engine, canvas };
}

/** JPEG frames (base64, no data: prefix) for frames start … start+count−1 at the given fps. */
export function frames(start: number, count: number, fps: number, quality = 0.9): string[] {
    if (!active) throw new Error('startRender first');
    const out: string[] = [];
    for (let i = start; i < start + count; i++) {
        active.engine.setTime(i / fps);
        out.push(active.canvas.toDataURL('image/jpeg', quality).split(',', 2)[1]);
    }
    return out;
}
