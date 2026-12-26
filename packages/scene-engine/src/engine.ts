/**
 * three.js engine for lesson scenes. Framework-free so it runs in the HQ builder (browser),
 * the headless video renderer, and the student app (expo-gl provides the WebGL context).
 */
import * as THREE from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import { glow, LOOKS, materialRole } from './finish.ts';
import { buildSpecimen } from './specimens.ts';
import { rayDiagram, raysToOptic } from './optics.ts';
import { mathPieces, PALETTE, revealed, samplePath, stageColours, type MathPiece, type MathRun } from './teach.ts';
import { stateAt, type ObjectState } from './timeline.ts';
import type { BoardObject, EquationObject, GraphObject, RaysObject, SceneDoc, SceneObject, SlideObject, Vec3 } from './types.ts';

export interface EngineOptions {
    canvas: HTMLCanvasElement;
    width: number;
    height: number;
    pixelRatio?: number;
    /** URL of a library model's GLB. */
    modelUrl: (modelId: number) => string;
    /** Keep the last frame readable (needed for screenshots and video frames). */
    preserveDrawingBuffer?: boolean;
    /** Let the viewer orbit the camera with mouse or touch. */
    interactive?: boolean;
    /** Smooth edges; off on low-end phones (Sprint 8D). */
    antialias?: boolean;
    /**
     * Sprint 21D: the MVA visual standard. "studio" (default): image-based lighting, soft
     * shadows, contact shadows, physical glass, metal and tissue. "lite": contact shadows and
     * the same materials without the environment map or shadow maps (slow phones).
     */
    finish?: 'studio' | 'lite';
}

const CM = 0.1; // ray diagrams: 1 cm = 0.1 scene units
const GOLD = 0xf2b233;
const deg = (v: Vec3): THREE.Euler => new THREE.Euler(THREE.MathUtils.degToRad(v[0]), THREE.MathUtils.degToRad(v[1]), THREE.MathUtils.degToRad(v[2]));

interface Built {
    def: SceneObject;
    root: THREE.Object3D;
    /** model parts by name, with their home position for exploded views */
    parts: Map<string, { node: THREE.Object3D; home: THREE.Vector3; dir: THREE.Vector3 }>;
    meshes: THREE.Mesh[];
    baseEmissive: Map<THREE.Mesh, THREE.Color>;
    leader?: THREE.Line;
    /** Sprint 18A: redraws a teaching panel for time t (returns a key; redrawn only when it changes). */
    redraw?: (t: number, s: ObjectState) => string;
    drawn?: string;
    texture?: THREE.CanvasTexture;
    /** Sprint 21E: a specimen's one moving quantity (stomata open, jockey position, object distance). */
    update?: (v: number) => void;
}

/** Splits text into lines of at most `max` characters, breaking at spaces. */
export function wrapText(text: string, max = 34): string[] {
    const lines: string[] = [];
    let current = '';
    for (const word of text.split(/\s+/).filter(Boolean)) {
        if (current && (current + ' ' + word).length > max) {
            lines.push(current);
            current = word;
        } else current = current ? `${current} ${word}` : word;
    }
    if (current) lines.push(current);
    return lines.length ? lines : [''];
}

function textSprite(text: string, opts: { size?: number; bg?: string; fg?: string; max?: number; bold?: boolean } = {}): THREE.Sprite {
    const size = opts.size ?? 1;
    const font = 48;
    const lineHeight = font * 1.25;
    const lines = wrapText(text, opts.max ?? 34);
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d')!;
    const fontSpec = `${opts.bold ? 800 : 600} ${font}px Manrope, "Manrope Variable", system-ui, sans-serif`;
    ctx.font = fontSpec;
    const w = Math.ceil(Math.max(...lines.map((l) => ctx.measureText(l).width))) + 48;
    canvas.width = w;
    canvas.height = Math.ceil(lines.length * lineHeight + 30);
    ctx.font = fontSpec;
    ctx.fillStyle = opts.bg ?? 'rgba(255,255,255,0.94)';
    ctx.beginPath();
    ctx.roundRect(0, 0, canvas.width, canvas.height, 18);
    ctx.fill();
    ctx.fillStyle = opts.fg ?? '#0a2e3f';
    ctx.textBaseline = 'middle';
    lines.forEach((l, i) => ctx.fillText(l, 24, 15 + lineHeight * (i + 0.5) + 2));
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: texture, transparent: true, depthTest: false }));
    const h = 0.32 * size * (canvas.height / (font + 36));
    sprite.scale.set((h * canvas.width) / canvas.height, h, 1);
    sprite.renderOrder = 10;
    return sprite;
}


// ---------------------------------------------------------------------------------------------
// Sprint 18A: board, slide, equation and graph. Each is drawn on a canvas and shown on a flat
// panel facing the front camera; the canvas is redrawn only when what it shows changes.

const PX = 160; // canvas pixels per scene unit
const BRAND = { ink: '#0a2e3f', board: '#0d3b3a', chalk: '#f4f7f2', gold: '#f2b233', teal: '#0f7b7a', lagoon: '#2bb3a6', soft: '#e8f3f1' };
const HEAD = 'Sora, "Sora Variable", system-ui, sans-serif';
const BODY = 'Manrope, "Manrope Variable", system-ui, sans-serif';

function runsWidth(ctx: CanvasRenderingContext2D, runs: MathRun[], font: number): number {
    let w = 0;
    for (const r of runs) {
        ctx.font = `600 ${r.shift === 'none' ? font : font * 0.62}px ${BODY}`;
        w += ctx.measureText(r.text).width;
    }
    return w;
}

function drawRuns(ctx: CanvasRenderingContext2D, runs: MathRun[], x: number, y: number, font: number): number {
    for (const r of runs) {
        const f = r.shift === 'none' ? font : font * 0.62;
        ctx.font = `600 ${f}px ${BODY}`;
        const dy = r.shift === 'sup' ? -font * 0.38 : r.shift === 'sub' ? font * 0.22 : 0;
        ctx.fillText(r.text, x, y + dy);
        x += ctx.measureText(r.text).width;
    }
    return x;
}

/** Width of a formula line, and draws it when `draw` is set. Fractions are stacked. */
function formula(ctx: CanvasRenderingContext2D, pieces: MathPiece[], x: number, y: number, font: number, draw: boolean): number {
    let cx = x;
    for (const p of pieces) {
        if (p.kind === 'runs') {
            cx = draw ? drawRuns(ctx, p.runs, cx, y, font) : cx + runsWidth(ctx, p.runs, font);
        } else {
            const f = font * 0.8;
            const w = Math.max(runsWidth(ctx, p.top, f), runsWidth(ctx, p.bottom, f)) + 12;
            if (draw) {
                drawRuns(ctx, p.top, cx + (w - runsWidth(ctx, p.top, f)) / 2, y - f * 0.55, f);
                drawRuns(ctx, p.bottom, cx + (w - runsWidth(ctx, p.bottom, f)) / 2, y + f * 0.75, f);
                ctx.fillRect(cx, y + f * 0.05, w, Math.max(2, f * 0.06));
            }
            cx += w + 6;
        }
    }
    return cx - x;
}

function panel(width: number, height: number): { mesh: THREE.Mesh; canvas: HTMLCanvasElement; texture: THREE.CanvasTexture } {
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(64, Math.round(width * PX));
    canvas.height = Math.max(64, Math.round(height * PX));
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    const mesh = new THREE.Mesh(new THREE.PlaneGeometry(width, height), new THREE.MeshBasicMaterial({ map: texture, transparent: true, depthTest: false, toneMapped: false }));
    mesh.renderOrder = 8;
    return { mesh, canvas, texture };
}

/** A step with a stacked fraction needs more room than a line of text. */
const stepHeight = (step: { text: string; math?: boolean }) => (step.math && step.text.includes('\\frac') ? 0.66 : 0.44);

function boardHeight(o: BoardObject): number {
    return 0.5 + (o.title ? 0.45 : 0) + o.steps.reduce((h, s) => h + stepHeight(s), 0);
}

/** Draws the board with the steps revealed by time t; the newest step is gold for a moment. */
function drawBoard(canvas: HTMLCanvasElement, o: BoardObject, t: number): void {
    const ctx = canvas.getContext('2d')!;
    const u = PX;
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = BRAND.board;
    ctx.beginPath();
    ctx.roundRect(0, 0, canvas.width, canvas.height, 0.12 * u);
    ctx.fill();
    // Sprint 20: a chalk-gold frame so the board stands out on the dark stage.
    ctx.strokeStyle = BRAND.gold;
    ctx.lineWidth = 0.05 * u;
    ctx.stroke();
    let y = 0.3 * u;
    ctx.textBaseline = 'middle';
    if (o.title) {
        ctx.fillStyle = BRAND.gold;
        ctx.font = `700 ${0.26 * u}px ${HEAD}`;
        ctx.fillText(o.title, 0.25 * u, y + 0.12 * u);
        y += 0.45 * u;
    }
    const shown = revealed(o.steps, t);
    shown.forEach((step, i) => {
        const fresh = i === shown.length - 1 && t - step.t < 1.2;
        ctx.fillStyle = step.highlight || fresh ? BRAND.gold : BRAND.chalk;
        const h = stepHeight(step) * u;
        const room = canvas.width - 0.6 * u;
        let font = 0.24 * u;
        // Long lines shrink to fit the board instead of running off its edge.
        const width = step.math ? formula(ctx, mathPieces(step.text), 0, 0, font, false) : ((ctx.font = `600 ${font}px ${BODY}`), ctx.measureText(step.text).width);
        if (width > room) font *= room / width;
        if (step.math) formula(ctx, mathPieces(step.text), 0.3 * u, y + h / 2, font, true);
        else {
            ctx.font = `600 ${font}px ${BODY}`;
            ctx.fillText(step.text, 0.3 * u, y + h / 2);
        }
        y += h;
    });
}

function slideHeight(o: SlideObject): number {
    return 1.0 + o.bullets.length * 0.5;
}

function drawSlide(canvas: HTMLCanvasElement, o: SlideObject, t: number): void {
    const ctx = canvas.getContext('2d')!;
    const u = PX;
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = '#ffffff';
    ctx.beginPath();
    ctx.roundRect(0, 0, canvas.width, canvas.height, 0.12 * u);
    ctx.fill();
    // Sprint 20: a teal header band with a white title, and gold bullets.
    ctx.save();
    ctx.beginPath();
    ctx.roundRect(0, 0, canvas.width, canvas.height, 0.12 * u);
    ctx.clip();
    ctx.fillStyle = BRAND.teal;
    ctx.fillRect(0, 0, canvas.width, 0.72 * u);
    ctx.restore();
    ctx.textBaseline = 'middle';
    ctx.fillStyle = '#ffffff';
    // Long titles and bullets shrink to fit the slide instead of running off its edge; all
    // bullets share one size so the slide stays even.
    let titleFont = 0.3 * u;
    ctx.font = `700 ${titleFont}px ${HEAD}`;
    const titleRoom = canvas.width - 0.55 * u;
    const titleWidth = ctx.measureText(o.title).width;
    if (titleWidth > titleRoom) titleFont *= titleRoom / titleWidth;
    ctx.font = `700 ${titleFont}px ${HEAD}`;
    ctx.fillText(o.title, 0.3 * u, 0.42 * u);
    let font = 0.22 * u;
    ctx.font = `600 ${font}px ${BODY}`;
    const room = canvas.width - 0.75 * u;
    const widest = Math.max(1, ...o.bullets.map((b) => ctx.measureText(b.text).width));
    if (widest > room) font *= room / widest;
    revealed(o.bullets, t).forEach((b, i) => {
        const y = 1.05 * u + i * 0.5 * u;
        ctx.fillStyle = BRAND.gold;
        ctx.beginPath();
        ctx.arc(0.38 * u, y, 0.07 * u, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = BRAND.ink;
        ctx.font = `700 ${font}px ${BODY}`;
        ctx.fillText(b.text, 0.55 * u, y);
    });
}

function equationSize(o: EquationObject): [number, number] {
    const c = document.createElement('canvas').getContext('2d')!;
    const font = 0.34 * PX * o.size;
    const w = formula(c, mathPieces(o.tex), 0, 0, font, false);
    return [w / PX + 0.6 * o.size, 1.1 * o.size];
}

function drawEquation(canvas: HTMLCanvasElement, o: EquationObject): void {
    const ctx = canvas.getContext('2d')!;
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = '#071A24';
    ctx.beginPath();
    ctx.roundRect(0, 0, canvas.width, canvas.height, 0.14 * PX);
    ctx.fill();
    ctx.strokeStyle = BRAND.gold;
    ctx.lineWidth = 6;
    ctx.stroke();
    ctx.fillStyle = '#ffffff';
    ctx.textBaseline = 'middle';
    formula(ctx, mathPieces(o.tex), 0.3 * PX * o.size, canvas.height / 2, 0.34 * PX * o.size, true);
}

/** Axes, labels, the curve for the current parameter, and any marked points. */
function drawGraph(canvas: HTMLCanvasElement, o: GraphObject, param: number | undefined): void {
    const ctx = canvas.getContext('2d')!;
    const W = canvas.width;
    const H = canvas.height;
    const pad = 0.35 * PX;
    ctx.clearRect(0, 0, W, H);
    // Sprint 20: a dark panel with a bright curve, framed in lagoon, instead of a pale card.
    ctx.fillStyle = '#071A24';
    ctx.beginPath();
    ctx.roundRect(0, 0, W, H, 0.12 * PX);
    ctx.fill();
    ctx.strokeStyle = BRAND.lagoon;
    ctx.lineWidth = 6;
    ctx.stroke();
    const sx = (x: number) => pad + ((x - o.x[0]) / (o.x[1] - o.x[0])) * (W - 2 * pad);
    const sy = (y: number) => H - pad - ((y - o.y[0]) / (o.y[1] - o.y[0])) * (H - 2 * pad);
    ctx.strokeStyle = PALETTE.axis;
    ctx.lineWidth = 3;
    const x0 = sx(Math.min(Math.max(0, o.x[0]), o.x[1]));
    const y0 = sy(Math.min(Math.max(0, o.y[0]), o.y[1]));
    ctx.beginPath();
    ctx.moveTo(pad, y0);
    ctx.lineTo(W - pad, y0);
    ctx.moveTo(x0, pad);
    ctx.lineTo(x0, H - pad);
    ctx.stroke();
    ctx.fillStyle = PALETTE.label;
    ctx.font = `700 ${0.2 * PX}px ${BODY}`;
    ctx.textBaseline = 'middle';
    if (o.xLabel) ctx.fillText(o.xLabel, W - pad - ctx.measureText(o.xLabel).width, y0 - 0.16 * PX);
    if (o.yLabel) ctx.fillText(o.yLabel, x0 + 0.1 * PX, pad - 0.12 * PX);
    const vars = o.param ? { [o.param.name]: param ?? o.param.value } : {};
    ctx.strokeStyle = PALETTE.optic;
    ctx.lineWidth = 8;
    for (const path of samplePath(o.expr, o.x, o.y, vars)) {
        ctx.beginPath();
        path.forEach(([x, y], i) => (i ? ctx.lineTo(sx(x), sy(y)) : ctx.moveTo(sx(x), sy(y))));
        ctx.stroke();
    }
    for (const p of o.points ?? []) {
        ctx.fillStyle = BRAND.gold;
        ctx.beginPath();
        ctx.arc(sx(p.x), sy(p.y), 0.1 * PX, 0, Math.PI * 2);
        ctx.fill();
        if (p.label) {
            ctx.fillStyle = BRAND.gold;
            ctx.fillText(p.label, sx(p.x) + 0.1 * PX, sy(p.y) - 0.12 * PX);
        }
    }
    if (o.param) {
        ctx.fillStyle = BRAND.gold;
        ctx.font = `700 ${0.2 * PX}px ${BODY}`;
        const v = Math.round((param ?? o.param.value) * 100) / 100;
        const text = `${o.param.label ?? o.param.name} = ${v}`;
        ctx.fillText(text, W - pad - ctx.measureText(text).width, pad - 0.12 * PX);
    }
}

/** Sprint 20: the stage, a deep-ink to teal gradient (pale backgrounds of older scenes included). */
function stageTexture(background: string | undefined): THREE.Texture {
    const { top, bottom } = stageColours(background);
    const canvas = document.createElement('canvas');
    canvas.width = 4;
    canvas.height = 256;
    const ctx = canvas.getContext('2d')!;
    const g = ctx.createLinearGradient(0, 0, 0, 256);
    g.addColorStop(0, top);
    g.addColorStop(1, bottom);
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, 4, 256);
    const t = new THREE.CanvasTexture(canvas);
    t.colorSpace = THREE.SRGBColorSpace;
    return t;
}

const hex = (c: string): number => parseInt(c.replace('#', ''), 16);

/**
 * Sprint 20: a thick line drawn as a flat ribbon, because WebGL lines are always one pixel wide and
 * vanish on a small screen. Width is in scene units; dashed ribbons are cut into short pieces.
 */
function ribbon(points: [number, number][], color: number, width = 0.045, dashed = false): THREE.Mesh {
    const pts = points.map(([x, y]) => new THREE.Vector2(x * CM, y * CM));
    const pieces: [THREE.Vector2, THREE.Vector2][] = [];
    for (let i = 1; i < pts.length; i++) {
        const a = pts[i - 1];
        const b = pts[i];
        if (!dashed) {
            pieces.push([a, b]);
            continue;
        }
        const len = a.distanceTo(b);
        for (let d = 0; d < len; d += 0.2) pieces.push([a.clone().lerp(b, d / len), a.clone().lerp(b, Math.min(1, (d + 0.12) / len))]);
    }
    const pos: number[] = [];
    const h = width / 2;
    for (const [a, b] of pieces) {
        const dir = b.clone().sub(a);
        if (dir.lengthSq() === 0) continue;
        dir.normalize();
        const n = new THREE.Vector2(-dir.y * h, dir.x * h);
        // Extend each piece by half a width so corners join without gaps.
        const a2 = a.clone().sub(dir.clone().multiplyScalar(h));
        const b2 = b.clone().add(dir.clone().multiplyScalar(h));
        const q = [a2.clone().add(n), a2.clone().sub(n), b2.clone().add(n), b2.clone().sub(n)];
        pos.push(q[0].x, q[0].y, 0, q[1].x, q[1].y, 0, q[2].x, q[2].y, 0, q[2].x, q[2].y, 0, q[1].x, q[1].y, 0, q[3].x, q[3].y, 0);
    }
    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
    const mesh = new THREE.Mesh(geometry, new THREE.MeshBasicMaterial({ color, side: THREE.DoubleSide, toneMapped: false }));
    mesh.renderOrder = 4;
    return mesh;
}

function line(points: [number, number][], color: number, dashed = false): THREE.Line {
    const geometry = new THREE.BufferGeometry().setFromPoints(points.map(([x, y]) => new THREE.Vector3(x * CM, y * CM, 0)));
    const material = dashed ? new THREE.LineDashedMaterial({ color, dashSize: 0.12, gapSize: 0.08 }) : new THREE.LineBasicMaterial({ color });
    const l = new THREE.Line(geometry, material);
    if (dashed) l.computeLineDistances();
    return l;
}

function arrowShape(x: number, height: number, color: number, dashed: boolean): THREE.Group {
    const g = new THREE.Group();
    const tipY = height;
    g.add(ribbon([[x, 0], [x, tipY]], color, 0.1, dashed));
    const s = Math.sign(tipY || 1) * Math.min(Math.abs(tipY) * 0.25, 1);
    g.add(ribbon([[x - 0.8, tipY - s], [x, tipY], [x + 0.8, tipY - s]], color, 0.1, dashed));
    return g;
}

/** Builds the 3D group for a ray diagram (axis, optic, F and 2F, object, image and three rays). */
export function buildRays(o: RaysObject): THREE.Group {
    const d = rayDiagram(o.optic, o.focalLength, o.objectDistance, o.objectHeight);
    const g = new THREE.Group();
    const span = Math.max(o.objectDistance, o.focalLength * 2.5, Math.abs(Number.isFinite(d.v) ? d.v : 0)) * 1.35;
    g.add(ribbon([[-span, 0], [span, 0]], hex(PALETTE.axis), 0.035));
    const mirror = o.optic.endsWith('mirror');
    const lensH = Math.max(o.objectHeight * 2.2, Math.abs(Number.isFinite(d.imageHeight) ? d.imageHeight : 0) * 1.3, 4);
    if (mirror) {
        const bulge = o.optic === 'concave_mirror' ? -0.8 : 0.8;
        const pts: [number, number][] = [];
        for (let i = -10; i <= 10; i++) pts.push([bulge * (1 - (i / 10) ** 2) * -1, (i / 10) * lensH]);
        g.add(ribbon(pts, hex(PALETTE.optic), 0.05));
    } else {
        const w = o.optic === 'convex_lens' ? 0.7 : -0.5;
        const left: [number, number][] = [];
        const right: [number, number][] = [];
        for (let i = -10; i <= 10; i++) {
            const k = 1 - (i / 10) ** 2;
            left.push([-0.15 - w * k, (i / 10) * lensH]);
            right.push([0.15 + w * k, (i / 10) * lensH]);
        }
        g.add(ribbon(left, hex(PALETTE.optic), 0.06), ribbon(right, hex(PALETTE.optic), 0.06));
    }
    const f = Math.abs(o.focalLength);
    for (const [x, label] of [[-f, 'F'], [f, 'F'], [-2 * f, '2F'], [2 * f, '2F']] as const) {
        if (mirror && x > 0) continue;
        g.add(ribbon([[x, -0.8], [x, 0.8]], hex(PALETTE.label), 0.045));
        const s = textSprite(mirror && label === '2F' ? 'C' : label, { size: 1.7, bg: 'rgba(0,0,0,0)', fg: PALETTE.label, bold: true });
        s.position.set(x * CM, -0.42, 0);
        g.add(s);
    }
    g.add(arrowShape(d.u, o.objectHeight, hex(PALETTE.object), false));
    if (!d.atInfinity && !o.hideImage) g.add(arrowShape(d.v, d.imageHeight, hex(PALETTE.image), !d.real));
    d.rays.forEach((ray, i) => {
        const colour = hex(PALETTE.rays[i % PALETTE.rays.length]);
        if (o.hideImage) {
            g.add(ribbon(raysToOptic(ray.points), colour, 0.06));
            return;
        }
        g.add(ribbon(ray.points, colour, 0.06));
        if (ray.virtual) g.add(ribbon(ray.virtual, hex(PALETTE.virtual), 0.045, true));
    });
    g.position.set(...o.position);
    g.userData.diagram = d;
    return g;
}

/** Sprint 21D: one physical look per material role (glass, metal, liquid, tissue, matte), keeping the model's own colour and maps. */
function restyle(root: THREE.Object3D): void {
    root.traverse((n) => {
        const m = n as THREE.Mesh;
        if (!m.isMesh || !m.material) return;
        const role = materialRole(`${m.name} ${n.parent?.name ?? ''} ${Array.isArray(m.material) ? '' : m.material.name}`);
        const look = LOOKS[role];
        const convert = (old: THREE.Material): THREE.Material => {
            const src = old as THREE.MeshStandardMaterial;
            const mat = new THREE.MeshPhysicalMaterial({
                color: src.color ?? new THREE.Color(0xffffff),
                map: src.map ?? null,
                normalMap: src.normalMap ?? null,
                emissive: src.emissive ?? new THREE.Color(0),
                emissiveMap: src.emissiveMap ?? null,
                transparent: src.transparent,
                opacity: src.opacity,
                side: src.side,
                ...look,
            });
            if (src.roughnessMap) mat.roughnessMap = src.roughnessMap;
            if (src.metalnessMap) mat.metalnessMap = src.metalnessMap;
            mat.name = src.name;
            return mat;
        };
        m.material = Array.isArray(m.material) ? m.material.map(convert) : convert(m.material);
    });
}

let contact: THREE.Texture | undefined;
/** A soft radial shadow used under models (one shared texture). */
function contactTexture(): THREE.Texture {
    if (contact) return contact;
    const c = document.createElement('canvas');
    c.width = c.height = 128;
    const g = c.getContext('2d')!;
    const grad = g.createRadialGradient(64, 64, 4, 64, 64, 64);
    grad.addColorStop(0, 'rgba(0,0,0,0.45)');
    grad.addColorStop(0.6, 'rgba(0,0,0,0.15)');
    grad.addColorStop(1, 'rgba(0,0,0,0)');
    g.fillStyle = grad;
    g.fillRect(0, 0, 128, 128);
    contact = new THREE.CanvasTexture(c);
    return contact;
}

export class SceneEngine {
    readonly renderer: THREE.WebGLRenderer;
    readonly scene = new THREE.Scene();
    readonly camera: THREE.PerspectiveCamera;
    private built = new Map<string, Built>();
    private loader = new GLTFLoader();
    private modelCache = new Map<number, Promise<THREE.Group>>();
    private controls?: OrbitControls;
    private doc?: SceneDoc;
    private selection?: THREE.BoxHelper;
    freeCamera = false;

    constructor(private readonly opts: EngineOptions) {
        this.renderer = new THREE.WebGLRenderer({ canvas: opts.canvas, antialias: opts.antialias ?? true, preserveDrawingBuffer: opts.preserveDrawingBuffer ?? false, alpha: false });
        this.renderer.setPixelRatio(opts.pixelRatio ?? 1);
        this.renderer.setSize(opts.width, opts.height, false);
        this.renderer.outputColorSpace = THREE.SRGBColorSpace;
        this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
        this.camera = new THREE.PerspectiveCamera(40, opts.width / opts.height, 0.05, 200);
        const studio = (opts.finish ?? 'studio') === 'studio';
        this.scene.add(new THREE.HemisphereLight(0xffffff, 0xcfe7e9, studio ? 0.9 : 1.6));
        const key = new THREE.DirectionalLight(0xffffff, 2.2);
        key.position.set(4, 8, 6);
        if (studio) {
            // Sprint 21D: image-based lighting (a soft studio room) and soft shadows from the key light.
            const pmrem = new THREE.PMREMGenerator(this.renderer);
            this.scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
            this.scene.environmentIntensity = 0.55; // reflections without washing out the colours
            pmrem.dispose();
            this.renderer.shadowMap.enabled = true;
            this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
            key.castShadow = true;
            key.shadow.mapSize.set(1024, 1024);
            key.shadow.radius = 6;
            key.shadow.bias = -0.0005;
            Object.assign(key.shadow.camera, { left: -6, right: 6, top: 6, bottom: -6, near: 0.5, far: 30 });
        }
        this.scene.add(key);
        const rim = new THREE.DirectionalLight(0xffffff, 0.8);
        rim.position.set(-6, 3, -4);
        this.scene.add(rim);
        if (opts.interactive) {
            this.controls = new OrbitControls(this.camera, opts.canvas);
            this.controls.enableDamping = true;
            this.controls.addEventListener('start', () => (this.freeCamera = true));
        }
    }

    private loadModel(id: number): Promise<THREE.Group> {
        if (!this.modelCache.has(id)) {
            this.modelCache.set(id, this.loader.loadAsync(this.opts.modelUrl(id)).then((g) => g.scene as THREE.Group));
        }
        return this.modelCache.get(id)!.then((g) => g.clone(true));
    }

    /** Builds every object in the scene; models load in parallel. Unknown or missing models show a placeholder. */
    async load(doc: SceneDoc): Promise<void> {
        this.clear();
        this.doc = doc;
        this.scene.background = stageTexture(doc.background);
        await Promise.all(doc.objects.map((o) => this.build(o)));
        for (const b of this.built.values()) if (b.def.kind === 'label') this.attachLeader(b);
        this.addGround();
        this.setTime(0);
    }

    private async build(def: SceneObject): Promise<void> {
        let root: THREE.Object3D;
        const parts: Built['parts'] = new Map();
        if (def.kind === 'model') {
            try {
                root = await this.loadModel(def.modelId);
            } catch {
                root = new THREE.Mesh(new THREE.BoxGeometry(0.6, 0.6, 0.6), new THREE.MeshStandardMaterial({ color: 0xcbd8dc, wireframe: true }));
            }
            // Sprint 21D: AI-made and downloaded models come in any unit (0.003 or 300); one outside a
            // sensible range is fitted so its longest side is 1 before the scene's own scale.
            const raw = new THREE.Box3().setFromObject(root).getSize(new THREE.Vector3());
            const longest = Math.max(raw.x, raw.y, raw.z);
            const fit = longest > 0 && (longest < 0.3 || longest > 5) ? 1 / longest : 1;
            root.scale.setScalar(def.scale * fit);
            restyle(root);
            const centre = new THREE.Box3().setFromObject(root).getCenter(new THREE.Vector3());
            root.traverse((n) => {
                if (n.name && n !== root && (n as THREE.Mesh).isMesh !== undefined) {
                    const c = new THREE.Box3().setFromObject(n).getCenter(new THREE.Vector3());
                    const dir = c.sub(centre);
                    if (dir.lengthSq() < 1e-6) dir.set(0, 1, 0);
                    parts.set(n.name, { node: n, home: n.position.clone(), dir: dir.normalize().multiplyScalar(0.6) });
                }
            });
        } else if (def.kind === 'specimen') {
            // Sprint 21E: built by MVA in the engine; every named part can be labelled and highlighted.
            const sp = buildSpecimen(def.preset, def.value, def.focalLength);
            root = sp.group;
            root.position.set(...def.position);
            root.rotation.copy(deg(def.rotation));
            root.scale.setScalar(def.scale);
            root.traverse((n) => {
                if (n.name && n !== root) parts.set(n.name, { node: n, home: n.position.clone(), dir: new THREE.Vector3(0, 0, 0) });
            });
            const meshes: THREE.Mesh[] = [];
            const baseEmissive = new Map<THREE.Mesh, THREE.Color>();
            root.traverse((n) => {
                const m = n as THREE.Mesh;
                if (m.isMesh && m.material) {
                    meshes.push(m);
                    const mt = (Array.isArray(m.material) ? m.material[0] : m.material) as THREE.MeshStandardMaterial;
                    if (mt.emissive) baseEmissive.set(m, mt.emissive.clone());
                    m.castShadow = true;
                }
            });
            root.userData.objectId = def.id;
            this.scene.add(root);
            this.built.set(def.id, { def, root, parts, meshes, baseEmissive, update: sp.update });
            return;
        } else if (def.kind === 'label') {
            root = textSprite(def.text);
        } else if (def.kind === 'text') {
            root = textSprite(def.text, { size: def.size, bg: 'rgba(10,46,63,0.92)', fg: '#ffffff' });
        } else if (def.kind === 'arrow') {
            const from = new THREE.Vector3(...def.from);
            const dir = new THREE.Vector3(...def.to).sub(from);
            root = new THREE.ArrowHelper(dir.clone().normalize(), from, dir.length(), new THREE.Color(def.color).getHex(), 0.25, 0.14);
        } else if (def.kind === 'board' || def.kind === 'slide' || def.kind === 'equation' || def.kind === 'graph') {
            let p: ReturnType<typeof panel>;
            let redraw: Built['redraw'];
            if (def.kind === 'board') {
                p = panel(def.width, boardHeight(def));
                redraw = (t) => {
                    const n = revealed(def.steps, t).length;
                    const fresh = n > 0 && t - def.steps.filter((x) => x.t <= t).slice(-1)[0].t < 1.2;
                    const key = `${n}:${fresh}`;
                    if (key !== built.drawn) drawBoard(p.canvas, def, t);
                    return key;
                };
            } else if (def.kind === 'slide') {
                p = panel(def.width, slideHeight(def));
                redraw = (t) => {
                    const key = String(revealed(def.bullets, t).length);
                    if (key !== built.drawn) drawSlide(p.canvas, def, t);
                    return key;
                };
            } else if (def.kind === 'equation') {
                const [w, h] = equationSize(def);
                p = panel(w, h);
                drawEquation(p.canvas, def);
                redraw = () => 'static';
            } else {
                p = panel(def.width, def.height);
                redraw = (_t, st) => {
                    const key = String(Math.round((st.param ?? 0) * 1000));
                    if (key !== built.drawn) drawGraph(p.canvas, def, st.param);
                    return key;
                };
            }
            root = p.mesh;
            const built: Built = { def, root, parts, meshes: [], baseEmissive: new Map(), redraw, texture: p.texture };
            root.userData.objectId = def.id;
            this.scene.add(root);
            this.built.set(def.id, built);
            return;
        } else {
            root = buildRays(def);
        }
        const meshes: THREE.Mesh[] = [];
        const baseEmissive = new Map<THREE.Mesh, THREE.Color>();
        root.traverse((n) => {
            const m = n as THREE.Mesh;
            if (m.isMesh && m.material) {
                m.material = Array.isArray(m.material) ? m.material.map((x) => x.clone()) : m.material.clone();
                meshes.push(m);
                const mat = (Array.isArray(m.material) ? m.material[0] : m.material) as THREE.MeshStandardMaterial;
                if (mat.emissive) baseEmissive.set(m, mat.emissive.clone());
            }
        });
        root.userData.objectId = def.id;
        this.scene.add(root);
        this.built.set(def.id, { def, root, parts, meshes, baseEmissive });
    }

    /**
     * Sprint 21D: models stand on the stage: a soft contact shadow under each model (cheap, all
     * phones) and, in studio finish, a shadow-catching floor for the key light's soft shadow.
     */
    private ground?: THREE.Group;
    private addGround(): void {
        this.ground?.removeFromParent();
        const models = [...this.built.values()].filter((b) => b.def.kind === 'model' || b.def.kind === 'specimen');
        if (!models.length) return;
        const g = new THREE.Group();
        for (const b of models) {
            const box = new THREE.Box3().setFromObject(b.root);
            if (box.isEmpty()) continue;
            const size = box.getSize(new THREE.Vector3());
            const blob = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), new THREE.MeshBasicMaterial({ map: contactTexture(), transparent: true, depthWrite: false }));
            blob.rotation.x = -Math.PI / 2;
            blob.scale.set(size.x * 1.5 + 0.2, size.z * 1.5 + 0.2, 1);
            blob.position.set((box.min.x + box.max.x) / 2, box.min.y + 0.002, (box.min.z + box.max.z) / 2);
            blob.renderOrder = -1;
            g.add(blob);
            b.root.traverse((n) => {
                const m = n as THREE.Mesh;
                if (m.isMesh) m.castShadow = true;
            });
            if (this.renderer.shadowMap.enabled) {
                const floor = new THREE.Mesh(new THREE.PlaneGeometry(12, 12), new THREE.ShadowMaterial({ opacity: 0.25 }));
                floor.rotation.x = -Math.PI / 2;
                floor.position.y = box.min.y;
                floor.receiveShadow = true;
                g.add(floor);
            }
        }
        this.ground = g;
        this.scene.add(g);
    }

    private attachLeader(b: Built): void {
        const def = b.def;
        if (def.kind !== 'label' || !def.target) return;
        const geometry = new THREE.BufferGeometry().setFromPoints([new THREE.Vector3(), new THREE.Vector3()]);
        b.leader = new THREE.Line(geometry, new THREE.LineBasicMaterial({ color: hex(PALETTE.label), transparent: true, depthTest: false }));
        b.leader.renderOrder = 9;
        this.scene.add(b.leader);
    }

    private targetPoint(target: { object: string; part?: string }): THREE.Vector3 | null {
        const t = this.built.get(target.object);
        if (!t) return null;
        const node = target.part ? (t.parts.get(target.part)?.node ?? t.root) : t.root;
        return new THREE.Box3().setFromObject(node).getCenter(new THREE.Vector3());
    }

    private apply(b: Built, s: ObjectState, t = 0): void {
        if (b.update && s.param !== undefined && s.visible) b.update(s.param);
        if (b.redraw && s.visible) {
            const key = b.redraw(t, s);
            if (key !== b.drawn) {
                b.drawn = key;
                if (b.texture) b.texture.needsUpdate = true;
            }
        }
        b.root.visible = s.visible;
        b.root.traverse((n) => {
            const mat = (n as THREE.Mesh | THREE.Sprite | THREE.Line).material as THREE.Material | THREE.Material[] | undefined;
            for (const m of Array.isArray(mat) ? mat : mat ? [mat] : []) {
                // Sprint 21E: keep a part's own see-through look (a cell membrane) under fades.
                if (m.userData.baseOpacity === undefined) m.userData.baseOpacity = m.opacity;
                const base = m.userData.baseOpacity as number;
                m.transparent = s.opacity < 1 || base < 1 || m.transparent;
                m.opacity = base * s.opacity;
            }
        });
        if (s.position && b.def.kind !== 'arrow') b.root.position.set(...s.position);
        if (s.rotation) b.root.rotation.copy(deg(s.rotation));
        for (const p of b.parts.values()) p.node.position.copy(p.home).addScaledVector(p.dir, s.explode / Math.max(b.root.scale.x, 1e-6));
        for (const m of b.meshes) {
            const mat = (Array.isArray(m.material) ? m.material[0] : m.material) as THREE.MeshStandardMaterial;
            if (!mat.emissive) continue;
            const partName = [...b.parts.entries()].find(([, p]) => p.node === m || p.node.getObjectById(m.id))?.[0];
            const colour = (partName && s.highlights[partName]) || s.highlights[''];
            if (colour) {
                mat.emissive.set(colour);
                mat.emissiveIntensity = glow(t); // Sprint 21D: the focus glow breathes gently
            } else {
                mat.emissive.copy(b.baseEmissive.get(m) ?? new THREE.Color(0));
                mat.emissiveIntensity = 1;
            }
        }
        if (b.leader && b.def.kind === 'label' && b.def.target) {
            const p = this.targetPoint(b.def.target);
            const pos = b.leader.geometry.attributes.position as THREE.BufferAttribute;
            if (p) {
                pos.setXYZ(0, b.root.position.x, b.root.position.y, b.root.position.z);
                pos.setXYZ(1, p.x, p.y, p.z);
                pos.needsUpdate = true;
            }
            b.leader.visible = s.visible && !!p;
            (b.leader.material as THREE.Material).opacity = s.opacity;
        }
    }

    /** Shows the scene as it is at time t (seconds) and renders a frame. */
    setTime(t: number): void {
        if (!this.doc) return;
        const state = stateAt(this.doc, t);
        for (const [id, b] of this.built) {
            const s = state.objects[id];
            if (s) this.apply(b, s, state.t);
        }
        if (!this.freeCamera) {
            this.camera.position.set(...state.camera.position);
            this.camera.lookAt(...state.camera.target);
            this.controls?.target.set(...state.camera.target);
        }
        this.selection?.update();
        this.render();
    }

    /** Sprint 13D: where the viewer is looking, sent with a "3D looks wrong" report. */
    view(): { camera: [number, number, number]; target: [number, number, number] } {
        const r = (v: THREE.Vector3) => v.toArray().map((n) => Math.round(n * 1000) / 1000) as [number, number, number];
        return { camera: r(this.camera.position), target: r(this.controls?.target ?? new THREE.Vector3()) };
    }

    /**
     * Sprint 13D: a small JPEG of what is on screen now (drawn first, so it works without
     * preserveDrawingBuffer). Null where there is no document (the headless renderer).
     */
    snapshot(maxWidth = 480, quality = 0.6): string | null {
        const src = this.renderer.domElement as HTMLCanvasElement;
        if (typeof document === 'undefined' || typeof src.toDataURL !== 'function' || !src.width) return null;
        this.renderer.render(this.scene, this.camera);
        const scale = Math.min(1, maxWidth / src.width);
        const out = document.createElement('canvas');
        out.width = Math.max(1, Math.round(src.width * scale));
        out.height = Math.max(1, Math.round(src.height * scale));
        out.getContext('2d')?.drawImage(src, 0, 0, out.width, out.height);
        return out.toDataURL('image/jpeg', quality);
    }

    /** Returns the camera to the timeline after the viewer orbited it. */
    followTimeline(): void {
        this.freeCamera = false;
    }

    render(): void {
        this.controls?.update();
        this.renderer.render(this.scene, this.camera);
    }

    /**
     * While paused (Sprint 8D): draw only when the camera is still moving (a finger or damping), so a
     * still scene costs a phone no GPU or battery. Returns whether a frame was drawn.
     */
    renderIfMoving(): boolean {
        const moved = this.controls?.update() ?? false;
        if (moved) this.renderer.render(this.scene, this.camera);
        return moved;
    }

    /** Fewer pixels for a struggling phone. */
    setPixelRatio(ratio: number): void {
        this.renderer.setPixelRatio(ratio);
        this.render();
    }

    resize(width: number, height: number): void {
        this.renderer.setSize(width, height, false);
        this.camera.aspect = width / height;
        this.camera.updateProjectionMatrix();
        this.render();
    }

    /** Object id under a point on the canvas (0–1 coordinates), for selecting in the builder. */
    pick(x: number, y: number): string | null {
        const ray = new THREE.Raycaster();
        ray.setFromCamera(new THREE.Vector2(x * 2 - 1, -(y * 2 - 1)), this.camera);
        for (const hit of ray.intersectObjects([...this.built.values()].map((b) => b.root), true)) {
            let n: THREE.Object3D | null = hit.object;
            while (n && n.userData.objectId === undefined) n = n.parent;
            if (n?.visible) return n.userData.objectId as string;
        }
        return null;
    }

    select(id: string | null): void {
        if (this.selection) {
            this.scene.remove(this.selection);
            this.selection.dispose();
            this.selection = undefined;
        }
        const b = id ? this.built.get(id) : undefined;
        if (b && b.def.kind !== 'label' && b.def.kind !== 'text') {
            this.selection = new THREE.BoxHelper(b.root, GOLD);
            this.scene.add(this.selection);
        }
        this.render();
    }

    /** Details of a ray diagram object (image distance, magnification…), for captions and checks. */
    diagram(id: string): unknown {
        return this.built.get(id)?.root.userData.diagram ?? null;
    }

    private clear(): void {
        for (const b of this.built.values()) {
            this.scene.remove(b.root);
            if (b.leader) this.scene.remove(b.leader);
        }
        this.built.clear();
        this.select(null);
    }

    dispose(): void {
        this.clear();
        this.controls?.dispose();
        this.renderer.dispose();
    }
}

/** Renders four views (front, side, top, three-quarter) of a GLB for previews and the AI look-check. */
export async function renderTurntable(url: string, size = 512): Promise<Record<string, string>> {
    const canvas = document.createElement('canvas');
    const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, preserveDrawingBuffer: true });
    renderer.setSize(size, size, false);
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    const scene = new THREE.Scene();
    scene.background = new THREE.Color('#eef3f4');
    scene.add(new THREE.HemisphereLight(0xffffff, 0xcfe7e9, 1.6));
    const key = new THREE.DirectionalLight(0xffffff, 2.2);
    key.position.set(4, 8, 6);
    scene.add(key);
    const model = (await new GLTFLoader().loadAsync(url)).scene;
    scene.add(model);
    const sphere = new THREE.Box3().setFromObject(model).getBoundingSphere(new THREE.Sphere());
    const camera = new THREE.PerspectiveCamera(35, 1, sphere.radius / 100, sphere.radius * 20);
    const dist = sphere.radius / Math.sin(THREE.MathUtils.degToRad(35 / 2)) * 1.1;
    const views: Record<string, THREE.Vector3> = {
        front: new THREE.Vector3(0, 0, 1),
        side: new THREE.Vector3(1, 0, 0),
        top: new THREE.Vector3(0, 1, 0.001),
        three_quarter: new THREE.Vector3(1, 0.7, 1),
    };
    const out: Record<string, string> = {};
    for (const [name, dir] of Object.entries(views)) {
        camera.position.copy(sphere.center).addScaledVector(dir.normalize(), dist);
        camera.lookAt(sphere.center);
        renderer.render(scene, camera);
        out[name] = canvas.toDataURL('image/png');
    }
    renderer.dispose();
    return out;
}
