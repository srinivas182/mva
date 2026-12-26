/**
 * Student-app player entry (dist/scene-player.js, global MVAPlayer). Runs inside the app's
 * WebView on Android and iOS, and inside an iframe on the web, so all three use the same
 * engine as HQ and the video renderer.
 *
 * Messages in:  { type: 'load', doc, models: { [id]: url }, quality? } · play · pause · seek { t }
 *               · rays { id, objectDistance } (the student moves the object) · camera (back to the timeline)
 *               · view (Sprint 13D: the student is reporting what they see)
 * Messages out: ready · time { t, duration } · end · nogl (no WebGL: the app shows the 2D view) · error { message }
 *               · quality { value: 'low' } (the phone was too slow, so the scene stepped down)
 *               · view { camera, target, t, image } (a small JPEG data URL, or null)
 */
import { SceneEngine } from './engine.ts';
import type { RaysObject, SceneDoc } from './types.ts';

type Out = { type: string; [k: string]: unknown };
type In =
    | { type: 'load'; doc: SceneDoc; models: Record<string, string>; autoplay?: boolean; quality?: 'low' | 'normal' }
    | { type: 'play' }
    | { type: 'pause' }
    | { type: 'seek'; t: number }
    | { type: 'rays'; id: string; objectDistance: number }
    | { type: 'camera' }
    | { type: 'view' }
    | { type: 'rate'; value: number };

declare global {
    interface Window {
        ReactNativeWebView?: { postMessage(data: string): void };
    }
}

function send(msg: Out): void {
    const data = JSON.stringify(msg);
    if (window.ReactNativeWebView) window.ReactNativeWebView.postMessage(data);
    else window.parent?.postMessage(data, '*');
}

function hasWebGL(): boolean {
    try {
        const c = document.createElement('canvas');
        return !!(c.getContext('webgl2') || c.getContext('webgl'));
    } catch {
        return false;
    }
}

let engine: SceneEngine | null = null;
let doc: SceneDoc | null = null;
let playing = false;
let t = 0;
let last = 0;
let lastSent = -1;
// Sprint 8D: low-end phones draw at most 30 frames a second while playing, at 1× pixels without
// smoothing; any phone whose frames take too long steps down to that by itself.
let quality: 'low' | 'normal' = 'normal';
let lastDraw = 0;
const slow: number[] = [];

function watchSpeed(gap: number): void {
    if (quality === 'low' || !playing) return;
    slow.push(gap);
    if (slow.length < 90) return;
    const avg = slow.reduce((a, b) => a + b, 0) / slow.length;
    slow.length = 0;
    if (avg > 45) {
        quality = 'low';
        engine?.setPixelRatio(1);
        send({ type: 'quality', value: 'low' });
    }
}

function frame(now: number): void {
    if (engine && doc && quality === 'low' && playing && now - lastDraw < 33) {
        requestAnimationFrame(frame); // keep the clock, skip the drawing
        return;
    }
    if (engine && doc) {
        watchSpeed(now - (lastDraw || now));
        lastDraw = now;
        if (playing) {
            t = Math.min(doc.duration, t + ((now - last) / 1000) * rate);
            if (t >= doc.duration) {
                playing = false;
                send({ type: 'end' });
            }
            engine.setTime(t);
        } else {
            engine.renderIfMoving(); // paused: draw only while the camera moves
        }
        if (Math.floor(t * 4) !== lastSent) {
            lastSent = Math.floor(t * 4);
            send({ type: 'time', t, duration: doc.duration });
        }
    }
    last = now;
    requestAnimationFrame(frame);
}

/** Sprint 18B: a slower pace (0.8×) for students who want more time. */
let rate = 1;

async function handle(msg: In): Promise<void> {
    switch (msg.type) {
        case 'load': {
            if (!hasWebGL()) {
                send({ type: 'nogl' });
                return;
            }
            const canvas = document.getElementById('c') as HTMLCanvasElement;
            if (!engine) {
                quality = msg.quality ?? 'normal';
                const ratio = quality === 'low' ? 1 : Math.min(window.devicePixelRatio || 1, 2); // cheap phones: never above 2×
                engine = new SceneEngine({
                    canvas,
                    width: window.innerWidth,
                    height: window.innerHeight,
                    pixelRatio: ratio,
                    antialias: quality !== 'low',
                    finish: quality === 'low' ? 'lite' : 'studio', // Sprint 21D
                    interactive: true,
                    modelUrl: (id) => msg.models[String(id)] ?? '',
                });
                window.addEventListener('resize', () => engine?.resize(window.innerWidth, window.innerHeight));
            }
            doc = msg.doc;
            t = 0;
            await engine.load(doc);
            playing = msg.autoplay ?? true;
            send({ type: 'ready', duration: doc.duration });
            return;
        }
        case 'play':
            if (doc && t >= doc.duration) t = 0;
            playing = true;
            slow.length = 0; // a pause is not a slow frame
            lastDraw = 0;
            return;
        case 'pause':
            playing = false;
            return;
        case 'rate':
            rate = Math.min(1.25, Math.max(0.5, msg.value));
            return;
        case 'seek':
            t = Math.max(0, Math.min(doc?.duration ?? 0, msg.t));
            engine?.setTime(t);
            return;
        case 'camera':
            engine?.followTimeline();
            engine?.setTime(t);
            return;
        case 'view':
            if (!engine) {
                send({ type: 'view', camera: null, target: null, t, image: null });
                return;
            }
            send({ type: 'view', ...engine.view(), t: Math.round(t * 100) / 100, image: engine.snapshot() });
            return;
        case 'rays': {
            if (!doc || !engine) return;
            doc = { ...doc, objects: doc.objects.map((o) => (o.id === msg.id && o.kind === 'rays' ? ({ ...o, objectDistance: msg.objectDistance } as RaysObject) : o)) };
            playing = false;
            await engine.load(doc);
            t = doc.duration; // show the finished diagram
            engine.setTime(t);
            return;
        }
    }
}

function onMessage(e: MessageEvent | { data: unknown }): void {
    try {
        const msg = typeof e.data === 'string' ? (JSON.parse(e.data) as In) : (e.data as In);
        if (msg && typeof msg === 'object' && 'type' in msg) handle(msg).catch((err) => send({ type: 'error', message: String(err) }));
    } catch {
        /* not ours */
    }
}

window.addEventListener('message', onMessage);
document.addEventListener('message', onMessage as unknown as EventListener); // Android WebView
requestAnimationFrame((now) => {
    last = now;
    frame(now);
});
send({ type: 'boot' });
