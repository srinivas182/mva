/**
 * Sprint 24G: engine-built visuals, set 4 (the last Biology set): neuron and synapse (an impulse
 * travels), nephron (filtrate moves along it), heart section, alveoli, sarcomere (it contracts),
 * DNA replication fork (it opens), transcription and translation, cell division (mitosis stages),
 * leaf section with a chloroplast, and double fertilisation (the pollen tube grows). Every part is
 * a named mesh; the rules behind the motion are pure and tested.
 */
import * as THREE from 'three';
import { mat, named } from './specimens.ts';

// ---------- pure rules ----------

const clamp01 = (p: number) => Math.min(1, Math.max(0, Number.isFinite(p) ? p : 0));

/** Where the impulse is along the neuron, for progress 0–1. */
export const NEURON_PATH = ['dendrites', 'cell_body', 'axon_hillock', 'axon', 'axon_terminal', 'synapse'] as const;
export function impulseAt(p: number): (typeof NEURON_PATH)[number] {
    return NEURON_PATH[Math.min(NEURON_PATH.length - 1, Math.floor(clamp01(p) * 0.9999 * NEURON_PATH.length))];
}

/** The filtrate's path through a nephron (NCERT Class 11). */
export const NEPHRON_PATH = ['glomerulus', 'bowmans_capsule', 'pct', 'loop_of_henle', 'dct', 'collecting_duct'] as const;

/** Blood through the heart: right side to the lungs, left side to the body. */
export const HEART_PATH = ['vena_cava', 'right_atrium', 'right_ventricle', 'pulmonary_artery', 'pulmonary_vein', 'left_atrium', 'left_ventricle', 'aorta'] as const;

/**
 * Sliding filaments: as a sarcomere contracts the A band keeps its length while the I band and
 * H zone shorten. Lengths in micrometres for contraction 0 (rest) to 1 (fully contracted).
 */
export function sarcomere(c: number): { length: number; aBand: number; iBand: number; hZone: number } {
    const k = clamp01(c);
    const aBand = 1.6;
    const length = 2.5 - 0.7 * k;
    const hZone = Math.max(0, 0.5 - 0.5 * k);
    return { length, aBand, iBand: (length - aBand) / 2, hZone };
}

/** Mitosis stages in order; progress 0–1 runs through them. */
export const MITOSIS = ['interphase', 'prophase', 'metaphase', 'anaphase', 'telophase', 'cytokinesis'] as const;
export function mitosisStage(p: number): (typeof MITOSIS)[number] {
    return MITOSIS[Math.min(MITOSIS.length - 1, Math.floor(clamp01(p) * 0.9999 * MITOSIS.length))];
}

/** Complementary base pairing (DNA) and the mRNA base read off a template base. */
export const PAIR: Record<string, string> = { A: 'T', T: 'A', G: 'C', C: 'G' };
export const TO_MRNA: Record<string, string> = { A: 'U', T: 'A', G: 'C', C: 'G' };

/** Double fertilisation: one male gamete + egg → zygote (2n); the other + two polar nuclei → endosperm (3n). */
export const DOUBLE_FERTILISATION = { zygote: 2, endosperm: 3 } as const;

// ---------- meshes ----------

const sphere = (r: number, color: number, extra = {}) => new THREE.Mesh(new THREE.SphereGeometry(r, 28, 18), mat(color, 'tissue', extra));
const glass = (color: number, opacity = 0.35) => ({ transparent: true, opacity, depthWrite: false, color });

function tube(points: THREE.Vector3[], radius: number, color: number, segments = 64, extra = {}): THREE.Mesh {
    return new THREE.Mesh(new THREE.TubeGeometry(new THREE.CatmullRomCurve3(points), segments, radius, 12, false), mat(color, 'tissue', extra));
}

const V = (x: number, y: number, z = 0) => new THREE.Vector3(x, y, z);

function neuron(p: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const body = sphere(0.28, 0xf48fb1);
    body.position.set(-1.1, 0.2, 0);
    g.add(named(body, 'cell_body'));
    const nucleus = sphere(0.1, 0x7b1fa2);
    nucleus.position.set(-1.1, 0.2, 0.18);
    g.add(named(nucleus, 'nucleus'));
    const dendrites = new THREE.Group();
    for (let i = 0; i < 6; i++) {
        const a = Math.PI * 0.55 + (i / 5) * Math.PI * 0.9;
        dendrites.add(tube([V(-1.1, 0.2), V(-1.1 + 0.45 * Math.cos(a), 0.2 + 0.45 * Math.sin(a)), V(-1.1 + 0.75 * Math.cos(a + 0.2), 0.2 + 0.75 * Math.sin(a + 0.2))], 0.03, 0xf06292, 24));
    }
    g.add(named(dendrites, 'dendrites'));
    const hillock = new THREE.Mesh(new THREE.ConeGeometry(0.12, 0.25, 16), mat(0xec407a, 'tissue'));
    hillock.rotation.z = Math.PI / 2;
    hillock.position.set(-0.75, 0.2, 0);
    g.add(named(hillock, 'axon_hillock'));
    const axon = tube([V(-0.65, 0.2), V(0, 0.1), V(0.7, 0.15), V(1.05, 0.05)], 0.045, 0xf8bbd0, 64);
    g.add(named(axon, 'axon'));
    const myelin = new THREE.Group();
    for (let i = 0; i < 5; i++) {
        const s = new THREE.Mesh(new THREE.CapsuleGeometry(0.075, 0.2, 6, 12), mat(0xfff8e1, 'tissue'));
        s.rotation.z = Math.PI / 2 - 0.05;
        s.position.set(-0.45 + i * 0.32, 0.17 - i * 0.015, 0);
        myelin.add(s);
    }
    g.add(named(myelin, 'myelin_sheath'));
    const nodes = new THREE.Group();
    for (let i = 0; i < 4; i++) {
        const n = sphere(0.05, 0xad1457);
        n.position.set(-0.29 + i * 0.32, 0.165 - i * 0.015, 0);
        nodes.add(n);
    }
    g.add(named(nodes, 'nodes_of_ranvier'));
    const terminal = sphere(0.13, 0xf06292);
    terminal.scale.set(0.8, 1.1, 0.8);
    terminal.position.set(1.15, 0.05, 0);
    g.add(named(terminal, 'axon_terminal'));
    const vesicles = new THREE.Group();
    for (let i = 0; i < 6; i++) {
        const v = sphere(0.025, 0xffd54f);
        v.position.set(1.13 + 0.06 * Math.cos(i), 0.05 + 0.08 * Math.sin(i * 1.7), 0.08);
        vesicles.add(v);
    }
    g.add(named(vesicles, 'synaptic_vesicles'));
    const post = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.5, 0.3), mat(0x90caf9, 'tissue'));
    post.position.set(1.42, 0.05, 0);
    g.add(named(post, 'postsynaptic_membrane'));
    const cleft = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.4, 0.25), mat(0xe1f5fe, 'tissue', glass(0xe1f5fe, 0.3)));
    cleft.position.set(1.32, 0.05, 0);
    g.add(named(cleft, 'synapse'));
    const spark = sphere(0.07, 0xffeb3b, { emissive: 0xffc107, emissiveIntensity: 0.9 });
    g.add(named(spark, 'impulse'));
    const route = new THREE.CatmullRomCurve3([V(-1.7, 0.75), V(-1.1, 0.2), V(-0.75, 0.2), V(0, 0.1), V(0.7, 0.15), V(1.15, 0.05), V(1.38, 0.05)]);
    const transmitters = new THREE.Group();
    for (let i = 0; i < 5; i++) transmitters.add(sphere(0.018, 0xffa000));
    g.add(named(transmitters, 'neurotransmitter'));
    const update = (v: number) => {
        const t = clamp01(v);
        spark.position.copy(route.getPoint(Math.min(0.86, t)));
        transmitters.visible = t > 0.86;
        transmitters.children.forEach((m, i) => m.position.set(1.27 + (t - 0.86) * 0.6 + 0.01 * i, -0.08 + i * 0.06, 0.05));
    };
    update(p);
    return { group: g, update };
}

function nephron(p: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const capsule = new THREE.Mesh(new THREE.SphereGeometry(0.28, 32, 16, 0, Math.PI * 2, 0, Math.PI * 0.7), mat(0xce93d8, 'tissue', { side: THREE.DoubleSide, transparent: true, opacity: 0.6 }));
    capsule.rotation.z = Math.PI;
    capsule.position.set(-1.0, 0.9, 0);
    g.add(named(capsule, 'bowmans_capsule'));
    const glom = new THREE.Group();
    for (let i = 0; i < 14; i++) {
        const b = sphere(0.06, 0xe53935);
        b.position.set(-1.0 + 0.12 * Math.cos(i * 2.4), 0.9 + 0.12 * Math.sin(i * 1.7), 0.08 * Math.sin(i));
        glom.add(b);
    }
    g.add(named(glom, 'glomerulus'));
    const pathPts = {
        pct: [V(-0.75, 0.85), V(-0.4, 1.05), V(-0.2, 0.75), V(-0.45, 0.55), V(-0.15, 0.35)],
        loop_of_henle: [V(-0.15, 0.35), V(-0.1, -0.6), V(0.05, -1.05), V(0.2, -0.6), V(0.25, 0.3)],
        dct: [V(0.25, 0.3), V(0.5, 0.55), V(0.35, 0.8), V(0.65, 0.95), V(0.85, 0.7)],
        collecting_duct: [V(0.85, 0.7), V(1.05, 0.4), V(1.1, -0.4), V(1.12, -1.2)],
    };
    const colours = { pct: 0xffb74d, loop_of_henle: 0x4fc3f7, dct: 0xaed581, collecting_duct: 0xfff176 };
    for (const [name, pts] of Object.entries(pathPts)) g.add(named(tube(pts, name === 'collecting_duct' ? 0.07 : 0.05, colours[name as keyof typeof colours]), name));
    const drop = sphere(0.06, 0x29b6f6, { emissive: 0x0288d1, emissiveIntensity: 0.5 });
    g.add(named(drop, 'filtrate'));
    const all = new THREE.CatmullRomCurve3([V(-1.0, 0.9), ...pathPts.pct, ...pathPts.loop_of_henle.slice(1), ...pathPts.dct.slice(1), ...pathPts.collecting_duct.slice(1)]);
    const update = (v: number) => drop.position.copy(all.getPoint(clamp01(v)));
    update(p);
    g.position.y = 0.05;
    return { group: g, update };
}

function heart(): THREE.Group {
    const g = new THREE.Group();
    const chamber = (name: string, color: number, x: number, y: number, sx: number, sy: number) => {
        const m = sphere(0.42, color, { side: THREE.DoubleSide });
        m.scale.set(sx, sy, 0.55);
        m.position.set(x, y, 0);
        return named(m, name);
    };
    g.add(chamber('right_atrium', 0x5c6bc0, -0.45, 0.45, 0.9, 0.8));
    g.add(chamber('left_atrium', 0xef5350, 0.45, 0.5, 0.85, 0.75));
    g.add(chamber('right_ventricle', 0x3949ab, -0.38, -0.35, 1.0, 1.25));
    g.add(chamber('left_ventricle', 0xc62828, 0.38, -0.4, 1.05, 1.35));
    const septum = new THREE.Mesh(new THREE.BoxGeometry(0.08, 1.4, 0.4), mat(0x8d3a3a, 'tissue'));
    septum.position.set(0, -0.1, 0.05);
    g.add(named(septum, 'septum'));
    const valves = new THREE.Group();
    for (const [x, y, name] of [
        [-0.42, 0.08, 'tricuspid_valve'],
        [0.42, 0.08, 'bicuspid_valve'],
    ] as const) {
        const v = new THREE.Mesh(new THREE.TorusGeometry(0.12, 0.025, 8, 24), mat(0xfff59d, 'tissue'));
        v.rotation.x = Math.PI / 2;
        v.position.set(x, y, 0.1);
        valves.add(named(v, name));
    }
    g.add(named(valves, 'valves'));
    g.add(named(tube([V(0.15, 0.2), V(0.25, 0.9), V(0.6, 1.25), V(1.0, 1.0), V(1.05, 0.6)], 0.11, 0xd32f2f), 'aorta'));
    g.add(named(tube([V(-0.2, 0.1), V(-0.15, 0.95), V(-0.5, 1.2)], 0.1, 0x3f51b5), 'pulmonary_artery'));
    g.add(named(tube([V(-0.55, 0.85), V(-0.62, 1.4)], 0.1, 0x283593), 'vena_cava'));
    g.add(named(tube([V(0.6, 0.65), V(1.05, 0.75)], 0.07, 0xe57373), 'pulmonary_vein'));
    g.position.y = -0.1;
    return g;
}

function alveoli(): THREE.Group {
    const g = new THREE.Group();
    g.add(named(tube([V(0, 1.3), V(0, 0.6), V(0.05, 0.2)], 0.12, 0xb0bec5), 'bronchiole'));
    const sacs = new THREE.Group();
    const cap = new THREE.Group();
    for (let i = 0; i < 9; i++) {
        const a = (i / 9) * Math.PI * 2;
        const s = sphere(0.24, 0xf8bbd0, { transparent: true, opacity: 0.7 });
        s.position.set(0.42 * Math.cos(a), -0.15 + 0.38 * Math.sin(a), 0.15 * Math.sin(a * 2));
        sacs.add(s);
        const ring = new THREE.Mesh(new THREE.TorusGeometry(0.24, 0.015, 6, 32), mat(i % 2 ? 0xc62828 : 0x3949ab, 'tissue'));
        ring.position.copy(s.position);
        ring.rotation.set(a, a * 0.5, 0);
        cap.add(ring);
    }
    g.add(named(sacs, 'alveolus'), named(cap, 'capillaries'));
    const o2 = new THREE.Group();
    const co2 = new THREE.Group();
    for (let i = 0; i < 6; i++) {
        const a = sphere(0.035, 0x29b6f6);
        a.position.set(-0.4 + i * 0.16, -0.12, 0.3);
        o2.add(a);
        const b = sphere(0.04, 0x9e9e9e);
        b.position.set(-0.4 + i * 0.16, 0.08, 0.32);
        co2.add(b);
    }
    g.add(named(o2, 'oxygen'), named(co2, 'carbon_dioxide'));
    return g;
}

function sarcomereMesh(c: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const zLines = new THREE.Group();
    const zL = new THREE.Mesh(new THREE.BoxGeometry(0.05, 1.2, 0.3), mat(0x37474f, 'tissue'));
    const zR = zL.clone();
    zLines.add(zL, zR);
    g.add(named(zLines, 'z_line'));
    const myosin = new THREE.Group();
    for (let i = 0; i < 4; i++) {
        const m = new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.05, 1.6, 10), mat(0xe53935, 'tissue'));
        m.rotation.z = Math.PI / 2;
        m.position.y = -0.36 + i * 0.24;
        myosin.add(m);
    }
    g.add(named(myosin, 'myosin_thick_filament'));
    const actinL = new THREE.Group();
    const actinR = new THREE.Group();
    for (let i = 0; i < 5; i++) {
        for (const grp of [actinL, actinR]) {
            const a = new THREE.Mesh(new THREE.CylinderGeometry(0.022, 0.022, 1.0, 8), mat(0x43a047, 'tissue'));
            a.rotation.z = Math.PI / 2;
            a.position.y = -0.48 + i * 0.24;
            grp.add(a);
        }
    }
    g.add(named(actinL, 'actin_thin_filament'), named(actinR, 'actin_right'));
    const hZone = new THREE.Mesh(new THREE.PlaneGeometry(1, 1.15), mat(0xfff59d, 'tissue', { transparent: true, opacity: 0.25, side: THREE.DoubleSide }));
    hZone.position.z = -0.2;
    g.add(named(hZone, 'h_zone'));
    const aBand = new THREE.Mesh(new THREE.PlaneGeometry(1.6, 1.25), mat(0xffcdd2, 'tissue', { transparent: true, opacity: 0.2, side: THREE.DoubleSide }));
    aBand.position.z = -0.25;
    g.add(named(aBand, 'a_band'));
    const update = (v: number) => {
        const s = sarcomere(v);
        const half = s.length / 2;
        zL.position.x = -half;
        zR.position.x = half;
        actinL.position.x = -half + 0.5;
        actinR.position.x = half - 0.5;
        hZone.scale.x = Math.max(0.001, s.hZone);
    };
    update(c);
    return { group: g, update };
}

function replication(p: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const parentTop = new THREE.Group();
    const parentBottom = new THREE.Group();
    const leading = new THREE.Group();
    const lagging = new THREE.Group();
    const seq = 'ATGCGTACGATCGGAT';
    const colour: Record<string, number> = { A: 0xe53935, T: 0xfdd835, G: 0x43a047, C: 0x1e88e5 };
    for (let i = 0; i < seq.length; i++) {
        const x = -1.4 + i * 0.18;
        const b = seq[i];
        const top = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.18, 0.08), mat(colour[b], 'tissue'));
        top.position.set(x, 0.12, 0);
        const bot = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.18, 0.08), mat(colour[PAIR[b]], 'tissue'));
        bot.position.set(x, -0.12, 0);
        parentTop.add(top);
        parentBottom.add(bot);
        const nT = bot.clone();
        nT.material = mat(colour[b] ?? 0xffffff, 'tissue', { emissive: 0x222222 });
        leading.add(nT);
        const nB = top.clone();
        nB.material = mat(colour[PAIR[b]], 'tissue', { emissive: 0x222222 });
        lagging.add(nB);
    }
    g.add(named(parentTop, 'template_strand'), named(parentBottom, 'complementary_strand'), named(leading, 'leading_strand'), named(lagging, 'lagging_strand'));
    const helicase = sphere(0.16, 0x8e24aa);
    g.add(named(helicase, 'helicase'));
    const polymerase = sphere(0.12, 0x00897b);
    g.add(named(polymerase, 'dna_polymerase'));
    const update = (v: number) => {
        const t = clamp01(v);
        const fork = -1.4 + t * (seq.length * 0.18);
        helicase.position.set(fork + 0.1, 0, 0.05);
        polymerase.position.set(fork - 0.15, 0.45, 0.05);
        [parentTop, parentBottom].forEach((strand, s) =>
            strand.children.forEach((m) => {
                const open = m.position.x < fork ? 1 : 0;
                m.position.y = (s === 0 ? 1 : -1) * (0.12 + open * 0.4);
            }),
        );
        leading.children.forEach((m, i) => {
            m.position.set(-1.4 + i * 0.18, 0.28, 0);
            m.visible = m.position.x < fork - 0.1;
        });
        lagging.children.forEach((m, i) => {
            m.position.set(-1.4 + i * 0.18, -0.28, 0);
            m.visible = m.position.x < fork - 0.4;
        });
    };
    update(p);
    return { group: g, update };
}

function transcription(p: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const nucleus = new THREE.Mesh(new THREE.SphereGeometry(0.75, 32, 20, 0, Math.PI * 2, 0, Math.PI), mat(0xd1c4e9, 'tissue', { transparent: true, opacity: 0.25, side: THREE.DoubleSide, depthWrite: false }));
    nucleus.position.set(-0.8, 0, 0);
    g.add(named(nucleus, 'nucleus'));
    g.add(named(tube([V(-1.4, -0.2), V(-0.8, -0.25), V(-0.2, -0.2)], 0.035, 0x1e88e5), 'dna_template'));
    const polymerase = sphere(0.14, 0x6a1b9a);
    g.add(named(polymerase, 'rna_polymerase'));
    const mrna = new THREE.Group();
    for (let i = 0; i < 12; i++) {
        const b = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.06, 0.06), mat([0xef5350, 0xffee58, 0x66bb6a, 0x42a5f5][i % 4], 'tissue'));
        b.position.set(-1.3 + i * 0.22, 0.15, 0);
        mrna.add(b);
    }
    g.add(named(mrna, 'mrna'));
    const ribosome = new THREE.Group();
    const big = sphere(0.22, 0x8d6e63);
    big.scale.y = 0.7;
    big.position.y = 0.12;
    const small = sphere(0.15, 0xa1887f);
    small.scale.y = 0.6;
    small.position.y = -0.1;
    ribosome.add(big, small);
    g.add(named(ribosome, 'ribosome'));
    const chain = new THREE.Group();
    for (let i = 0; i < 6; i++) chain.add(sphere(0.06, [0xffa726, 0x26a69a, 0xab47bc][i % 3]));
    g.add(named(chain, 'polypeptide'));
    const trna = new THREE.Mesh(new THREE.TorusKnotGeometry(0.06, 0.018, 40, 6, 2, 3), mat(0xff7043, 'tissue'));
    g.add(named(trna, 'trna'));
    const update = (v: number) => {
        const t = clamp01(v);
        const tx = Math.min(1, t * 2);
        const tl = Math.max(0, t * 2 - 1);
        polymerase.position.set(-1.3 + tx * 1.0, -0.05, 0.1);
        mrna.children.forEach((b, i) => {
            b.visible = i < Math.round(tx * 12);
            b.position.x = -1.3 + i * 0.22 + (t > 0.5 ? 0.9 : 0);
        });
        ribosome.position.set(-0.3 + 0.9 + tl * 2.0, 0.15, 0.05);
        chain.children.forEach((c, i) => {
            c.visible = i < Math.round(tl * 6);
            c.position.set(ribosome.position.x - 0.05 * i, 0.45 + 0.1 * i, 0.05);
        });
        trna.position.set(ribosome.position.x + 0.05, 0.42, 0.12);
        trna.visible = tl > 0;
    };
    update(p);
    return { group: g, update };
}

function division(p: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const cellA = sphere(0.9, 0xe8f5e9, { transparent: true, opacity: 0.35, depthWrite: false });
    g.add(named(cellA, 'cell_membrane'));
    const nucleus = sphere(0.45, 0xb39ddb, { transparent: true, opacity: 0.4, depthWrite: false });
    g.add(named(nucleus, 'nuclear_envelope'));
    const chromosomes = new THREE.Group();
    for (let i = 0; i < 4; i++) {
        const c = new THREE.Group();
        for (const s of [-1, 1]) {
            const arm = new THREE.Mesh(new THREE.CapsuleGeometry(0.035, 0.22, 6, 10), mat([0xe53935, 0x1e88e5][i % 2], 'tissue'));
            arm.position.x = s * 0.04;
            c.add(arm);
        }
        chromosomes.add(c);
    }
    g.add(named(chromosomes, 'chromosomes'));
    const spindle = new THREE.Group();
    for (let i = 0; i < 8; i++) {
        const y = -0.3 + i * 0.085;
        spindle.add(tube([V(-0.85, 0), V(0, y), V(0.85, 0)], 0.006, 0x90a4ae, 24));
    }
    g.add(named(spindle, 'spindle_fibres'));
    const centrioles = new THREE.Group();
    for (const s of [-1, 1]) {
        const c = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.04, 0.12, 9), mat(0xffb300, 'tissue'));
        c.position.x = s * 0.85;
        centrioles.add(c);
    }
    g.add(named(centrioles, 'centrioles'));
    const furrow = new THREE.Mesh(new THREE.TorusGeometry(0.85, 0.03, 8, 48), mat(0x66bb6a, 'tissue'));
    furrow.rotation.y = Math.PI / 2;
    g.add(named(furrow, 'cleavage_furrow'));
    const update = (v: number) => {
        const stage = mitosisStage(v);
        nucleus.visible = stage === 'interphase' || stage === 'prophase' || stage === 'telophase' || stage === 'cytokinesis';
        spindle.visible = stage === 'metaphase' || stage === 'anaphase';
        furrow.visible = stage === 'telophase' || stage === 'cytokinesis';
        furrow.scale.setScalar(stage === 'cytokinesis' ? 0.35 : 0.8);
        cellA.scale.set(stage === 'telophase' || stage === 'cytokinesis' ? 1.35 : 1, 1, 1);
        chromosomes.children.forEach((c, i) => {
            const [a, b] = c.children;
            c.visible = stage !== 'interphase';
            if (stage === 'prophase') c.position.set(-0.15 + 0.1 * i, 0.15 * Math.sin(i * 2), 0);
            else if (stage === 'metaphase') c.position.set(0, -0.3 + i * 0.2, 0);
            else c.position.set(0, -0.3 + i * 0.2, 0);
            const apart = stage === 'anaphase' ? 0.5 : stage === 'telophase' || stage === 'cytokinesis' ? 0.85 : 0.04;
            a.position.x = -apart;
            b.position.x = apart;
        });
    };
    update(p);
    return { group: g, update };
}

function leafSection(): THREE.Group {
    const g = new THREE.Group();
    const layer = (name: string, color: number, y: number, h: number, extra = {}) => {
        const m = new THREE.Mesh(new THREE.BoxGeometry(2.6, h, 0.6), mat(color, 'tissue', extra));
        m.position.y = y;
        return named(m, name);
    };
    g.add(layer('cuticle', 0xfff9c4, 0.78, 0.04));
    g.add(layer('upper_epidermis', 0xc5e1a5, 0.68, 0.14));
    const palisade = new THREE.Group();
    for (let i = 0; i < 14; i++) {
        const c = new THREE.Mesh(new THREE.CapsuleGeometry(0.07, 0.3, 6, 10), mat(0x66bb6a, 'tissue'));
        c.position.set(-1.2 + i * 0.185, 0.38, 0);
        palisade.add(c);
    }
    g.add(named(palisade, 'palisade_mesophyll'));
    const spongy = new THREE.Group();
    for (let i = 0; i < 16; i++) {
        const c = sphere(0.09, 0x9ccc65);
        c.position.set(-1.2 + (i % 8) * 0.34 + (i > 7 ? 0.17 : 0), i > 7 ? -0.28 : -0.05, 0);
        spongy.add(c);
    }
    g.add(named(spongy, 'spongy_mesophyll'));
    g.add(layer('lower_epidermis', 0xc5e1a5, -0.5, 0.12));
    const guard = new THREE.Group();
    for (const s of [-1, 1]) {
        const gc = sphere(0.07, 0x7cb342);
        gc.scale.set(1.3, 0.8, 1);
        gc.position.set(0.3 + s * 0.09, -0.5, 0.3);
        guard.add(gc);
    }
    g.add(named(guard, 'stoma_guard_cells'));
    const bundle = new THREE.Group();
    const xy = sphere(0.12, 0x795548);
    xy.position.set(-0.4, 0.05, 0.1);
    const ph = sphere(0.1, 0x8bc34a);
    ph.position.set(-0.4, -0.15, 0.1);
    bundle.add(named(xy, 'xylem'), named(ph, 'phloem'));
    g.add(named(bundle, 'vascular_bundle'));
    const chloro = new THREE.Group();
    const shell = sphere(0.22, 0x2e7d32, { transparent: true, opacity: 0.55, depthWrite: false });
    shell.scale.set(1.7, 0.9, 0.9);
    chloro.add(named(shell, 'chloroplast'));
    for (let i = 0; i < 5; i++) {
        const stack = new THREE.Group();
        for (let k = 0; k < 4; k++) {
            const d = new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.05, 0.015, 16), mat(0x1b5e20, 'tissue'));
            d.position.y = k * 0.022;
            stack.add(d);
        }
        stack.position.set(-0.24 + i * 0.12, -0.03, 0.05);
        chloro.add(named(stack, i === 0 ? 'granum' : `granum_${i}`));
    }
    chloro.position.set(1.05, 1.15, 0.2);
    g.add(named(chloro, 'chloroplast_zoom'));
    g.position.y = -0.1;
    return g;
}

function doubleFertilisation(p: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const ovule = sphere(0.55, 0xa5d6a7, { transparent: true, opacity: 0.45, depthWrite: false });
    ovule.scale.set(0.8, 1.1, 0.5);
    ovule.position.y = -0.55;
    g.add(named(ovule, 'ovule'));
    const sac = sphere(0.32, 0xfffde7, { transparent: true, opacity: 0.85 });
    sac.scale.set(0.6, 1, 0.3);
    sac.position.y = -0.55;
    g.add(named(sac, 'embryo_sac'));
    const egg = sphere(0.06, 0xec407a);
    egg.position.set(0, -0.8, 0.05);
    g.add(named(egg, 'egg_cell'));
    const polar = sphere(0.055, 0xab47bc);
    polar.position.set(0, -0.55, 0.06);
    g.add(named(polar, 'central_cell'));
    const stigma = sphere(0.12, 0xffa726);
    stigma.scale.y = 0.5;
    stigma.position.y = 1.15;
    g.add(named(stigma, 'stigma'));
    g.add(named(new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.07, 1.1, 12), mat(0xffe082, 'tissue', { transparent: true, opacity: 0.5, depthWrite: false })), 'style'));
    (g.getObjectByName('style') as THREE.Mesh).position.y = 0.55;
    const pollen = sphere(0.07, 0xfff176);
    pollen.position.set(0.02, 1.22, 0.05);
    g.add(named(pollen, 'pollen_grain'));
    const route = new THREE.CatmullRomCurve3([V(0.02, 1.2), V(0, 0.6), V(0.02, 0), V(0.12, -0.95), V(0.02, -0.9)]);
    const pollenTube = tube(route.getPoints(40), 0.018, 0xfbc02d, 80);
    g.add(named(pollenTube, 'pollen_tube'));
    const gametes = new THREE.Group();
    for (let i = 0; i < 2; i++) gametes.add(sphere(0.03, 0x1e88e5));
    g.add(named(gametes, 'male_gametes'));
    const zygote = sphere(0.08, 0xd81b60, { emissive: 0x880e4f, emissiveIntensity: 0.4 });
    zygote.position.copy(egg.position);
    g.add(named(zygote, 'zygote'));
    const pen = sphere(0.075, 0x8e24aa, { emissive: 0x4a148c, emissiveIntensity: 0.4 });
    pen.position.copy(polar.position);
    g.add(named(pen, 'primary_endosperm_nucleus'));
    const update = (v: number) => {
        const t = clamp01(v);
        const grow = Math.min(1, t / 0.75);
        pollenTube.geometry.setDrawRange(0, Math.floor(pollenTube.geometry.index ? pollenTube.geometry.index.count * grow : 0));
        const head = route.getPoint(Math.min(0.999, grow));
        gametes.children[0].position.set(head.x - 0.03, head.y + 0.04, 0.06);
        gametes.children[1].position.set(head.x + 0.03, head.y + 0.08, 0.06);
        const fused = t >= 0.85;
        gametes.visible = !fused;
        zygote.visible = fused;
        pen.visible = fused;
        egg.visible = !fused;
        polar.visible = !fused;
    };
    update(p);
    return { group: g, update };
}

export type Set4Preset =
    | 'neuron'
    | 'nephron'
    | 'heart_section'
    | 'alveoli'
    | 'sarcomere'
    | 'dna_replication'
    | 'transcription_translation'
    | 'cell_division'
    | 'leaf_section'
    | 'double_fertilisation';

export const SET4: readonly Set4Preset[] = [
    'neuron',
    'nephron',
    'heart_section',
    'alveoli',
    'sarcomere',
    'dna_replication',
    'transcription_translation',
    'cell_division',
    'leaf_section',
    'double_fertilisation',
];

const SIZE: Record<Set4Preset, number> = {
    neuron: 1.45,
    nephron: 1.4,
    heart_section: 1.4,
    alveoli: 1.6,
    sarcomere: 1.15,
    dna_replication: 1.05,
    transcription_translation: 1.1,
    cell_division: 1.4,
    leaf_section: 1.1,
    double_fertilisation: 1.6,
};

/** Builds a set-4 specimen; "update" moves its one quantity, when it has one. */
export function buildSet4(preset: Set4Preset, value: number | undefined): { group: THREE.Group; update?: (v: number) => void } {
    const built = make(preset, value ?? 0);
    const outer = new THREE.Group();
    built.group.scale.multiplyScalar(SIZE[preset]);
    outer.add(named(built.group, preset));
    return { group: outer, update: built.update };
}

function make(preset: Set4Preset, v: number): { group: THREE.Group; update?: (v: number) => void } {
    switch (preset) {
        case 'neuron':
            return neuron(v);
        case 'nephron':
            return nephron(v);
        case 'heart_section':
            return { group: heart() };
        case 'alveoli':
            return { group: alveoli() };
        case 'sarcomere':
            return sarcomereMesh(v);
        case 'dna_replication':
            return replication(v);
        case 'transcription_translation':
            return transcription(v);
        case 'cell_division':
            return division(v);
        case 'leaf_section':
            return { group: leafSection() };
        case 'double_fertilisation':
            return doubleFertilisation(v);
    }
}
