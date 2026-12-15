/**
 * three.js engine for lesson scenes. Framework-free so it runs in the HQ builder (browser),
 * the headless video renderer, and the student app (expo-gl provides the WebGL context).
 */
import * as THREE from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { rayDiagram } from './optics.ts';
import { stateAt, type ObjectState } from './timeline.ts';
import type { RaysObject, SceneDoc, SceneObject, Vec3 } from './types.ts';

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
}

const CM = 0.1; // ray diagrams: 1 cm = 0.1 scene units
const GOLD = 0xf2b233;
const INK = 0x0a2e3f;
const TEAL = 0x0e6b73;
const deg = (v: Vec3): THREE.Euler => new THREE.Euler(THREE.MathUtils.degToRad(v[0]), THREE.MathUtils.degToRad(v[1]), THREE.MathUtils.degToRad(v[2]));

interface Built {
    def: SceneObject;
    root: THREE.Object3D;
    /** model parts by name, with their home position for exploded views */
    parts: Map<string, { node: THREE.Object3D; home: THREE.Vector3; dir: THREE.Vector3 }>;
    meshes: THREE.Mesh[];
    baseEmissive: Map<THREE.Mesh, THREE.Color>;
    leader?: THREE.Line;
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

function textSprite(text: string, opts: { size?: number; bg?: string; fg?: string; max?: number } = {}): THREE.Sprite {
    const size = opts.size ?? 1;
    const font = 48;
    const lineHeight = font * 1.25;
    const lines = wrapText(text, opts.max ?? 34);
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d')!;
    const fontSpec = `600 ${font}px Manrope, "Manrope Variable", system-ui, sans-serif`;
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
    g.add(line([[x, 0], [x, tipY]], color, dashed));
    const s = Math.sign(tipY || 1) * Math.min(Math.abs(tipY) * 0.25, 1);
    g.add(line([[x - 0.6, tipY - s], [x, tipY], [x + 0.6, tipY - s]], color, dashed));
    return g;
}

/** Builds the 3D group for a ray diagram (axis, optic, F and 2F, object, image and three rays). */
export function buildRays(o: RaysObject): THREE.Group {
    const d = rayDiagram(o.optic, o.focalLength, o.objectDistance, o.objectHeight);
    const g = new THREE.Group();
    const span = Math.max(o.objectDistance, o.focalLength * 2.5, Math.abs(Number.isFinite(d.v) ? d.v : 0)) * 1.35;
    g.add(line([[-span, 0], [span, 0]], 0x94a3b8));
    const mirror = o.optic.endsWith('mirror');
    const lensH = Math.max(o.objectHeight * 2.2, Math.abs(Number.isFinite(d.imageHeight) ? d.imageHeight : 0) * 1.3, 4);
    if (mirror) {
        const bulge = o.optic === 'concave_mirror' ? -0.8 : 0.8;
        const pts: [number, number][] = [];
        for (let i = -10; i <= 10; i++) pts.push([bulge * (1 - (i / 10) ** 2) * -1, (i / 10) * lensH]);
        g.add(line(pts, INK));
    } else {
        const w = o.optic === 'convex_lens' ? 0.7 : -0.5;
        const left: [number, number][] = [];
        const right: [number, number][] = [];
        for (let i = -10; i <= 10; i++) {
            const k = 1 - (i / 10) ** 2;
            left.push([-0.15 - w * k, (i / 10) * lensH]);
            right.push([0.15 + w * k, (i / 10) * lensH]);
        }
        g.add(line(left, TEAL), line(right, TEAL));
    }
    const f = Math.abs(o.focalLength);
    for (const [x, label] of [[-f, 'F'], [f, 'F'], [-2 * f, '2F'], [2 * f, '2F']] as const) {
        if (mirror && x > 0) continue;
        g.add(line([[x, -0.4], [x, 0.4]], INK));
        const s = textSprite(mirror && label === '2F' ? 'C' : label, { size: 0.7, bg: 'rgba(0,0,0,0)' });
        s.position.set(x * CM, -0.25, 0);
        g.add(s);
    }
    g.add(arrowShape(d.u, o.objectHeight, 0x3b4cca, false));
    if (!d.atInfinity) g.add(arrowShape(d.v, d.imageHeight, 0xe11d48, !d.real));
    for (const ray of d.rays) {
        g.add(line(ray.points, GOLD));
        if (ray.virtual) g.add(line(ray.virtual, 0x94a3b8, true));
    }
    g.position.set(...o.position);
    g.userData.diagram = d;
    return g;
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
        this.scene.add(new THREE.HemisphereLight(0xffffff, 0xcfe7e9, 1.6));
        const key = new THREE.DirectionalLight(0xffffff, 2.2);
        key.position.set(4, 8, 6);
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
        this.scene.background = new THREE.Color(doc.background);
        await Promise.all(doc.objects.map((o) => this.build(o)));
        for (const b of this.built.values()) if (b.def.kind === 'label') this.attachLeader(b);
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
            root.scale.setScalar(def.scale);
            const centre = new THREE.Box3().setFromObject(root).getCenter(new THREE.Vector3());
            root.traverse((n) => {
                if (n.name && n !== root && (n as THREE.Mesh).isMesh !== undefined) {
                    const c = new THREE.Box3().setFromObject(n).getCenter(new THREE.Vector3());
                    const dir = c.sub(centre);
                    if (dir.lengthSq() < 1e-6) dir.set(0, 1, 0);
                    parts.set(n.name, { node: n, home: n.position.clone(), dir: dir.normalize().multiplyScalar(0.6) });
                }
            });
        } else if (def.kind === 'label') {
            root = textSprite(def.text);
        } else if (def.kind === 'text') {
            root = textSprite(def.text, { size: def.size, bg: 'rgba(10,46,63,0.92)', fg: '#ffffff' });
        } else if (def.kind === 'arrow') {
            const from = new THREE.Vector3(...def.from);
            const dir = new THREE.Vector3(...def.to).sub(from);
            root = new THREE.ArrowHelper(dir.clone().normalize(), from, dir.length(), new THREE.Color(def.color).getHex(), 0.25, 0.14);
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

    private attachLeader(b: Built): void {
        const def = b.def;
        if (def.kind !== 'label' || !def.target) return;
        const geometry = new THREE.BufferGeometry().setFromPoints([new THREE.Vector3(), new THREE.Vector3()]);
        b.leader = new THREE.Line(geometry, new THREE.LineBasicMaterial({ color: INK, transparent: true, depthTest: false }));
        b.leader.renderOrder = 9;
        this.scene.add(b.leader);
    }

    private targetPoint(target: { object: string; part?: string }): THREE.Vector3 | null {
        const t = this.built.get(target.object);
        if (!t) return null;
        const node = target.part ? (t.parts.get(target.part)?.node ?? t.root) : t.root;
        return new THREE.Box3().setFromObject(node).getCenter(new THREE.Vector3());
    }

    private apply(b: Built, s: ObjectState): void {
        b.root.visible = s.visible;
        b.root.traverse((n) => {
            const mat = (n as THREE.Mesh | THREE.Sprite | THREE.Line).material as THREE.Material | THREE.Material[] | undefined;
            for (const m of Array.isArray(mat) ? mat : mat ? [mat] : []) {
                m.transparent = s.opacity < 1 || m.transparent;
                m.opacity = s.opacity;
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
                mat.emissiveIntensity = 0.55;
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
            if (s) this.apply(b, s);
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
