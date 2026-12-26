/**
 * Sprint 21E: specimens built by MVA in the engine, exact where AI models were not (cells, plant
 * sections, apparatus). Every visible part is a named mesh, so labels and highlights can point at
 * it. Layout rules are pure functions (tested in specimens.test.ts); the meshes follow them.
 *
 * Sizes are in scene units (about 1 unit = the specimen's height), on the dark Mayura stage.
 */
import * as THREE from 'three';
import { LOOKS, type MaterialRole } from './finish.ts';
import { imageOf } from './optics.ts';
import { buildSet2, SET2, type Set2Preset } from './specimens2.ts';
import { buildSet3, SET3, type Set3Preset } from './specimens3.ts';
import { buildSet4, SET4, type Set4Preset } from './specimens4.ts';
import type { SpecimenPreset } from './types.ts';

// ---------- pure layout rules ----------

/** Vascular bundle centres on a unit disc for each plant section (NCERT figures). */
export function bundleLayout(preset: 'root_dicot' | 'root_monocot' | 'stem_dicot' | 'stem_monocot'): { x: number; y: number; r: number }[] {
    const ring = (n: number, rad: number, r: number, phase = 0) =>
        Array.from({ length: n }, (_, i) => ({ x: rad * Math.cos(phase + (i * 2 * Math.PI) / n), y: rad * Math.sin(phase + (i * 2 * Math.PI) / n), r }));
    switch (preset) {
        case 'root_dicot':
            return ring(4, 0.16, 0.06); // four xylem arms of a central star (tetrarch), no pith
        case 'root_monocot':
            return ring(12, 0.34, 0.045); // many bundles in a ring around a large pith (polyarch)
        case 'stem_dicot':
            return ring(10, 0.48, 0.09); // one ring of wedge-shaped bundles round the pith
        case 'stem_monocot': {
            // Scattered bundles, more and smaller near the edge (golden-angle spiral, denser outward).
            const out: { x: number; y: number; r: number }[] = [];
            const n = 34;
            for (let i = 0; i < n; i++) {
                const k = Math.sqrt((i + 0.5) / n);
                const rad = 0.12 + 0.72 * Math.sqrt(k);
                const a = i * 2.39996;
                out.push({ x: rad * Math.cos(a), y: rad * Math.sin(a), r: 0.085 - 0.035 * k });
            }
            return out;
        }
    }
}

/** Meter bridge balance: the null point l (cm from the left end) for resistances R (left gap) and S (right gap). */
export function balanceLength(r: number, s: number): number {
    return (100 * r) / (r + s);
}

/** Optical bench: where the screen must stand (cm from the lens) for a convex lens, or null when no real image forms. */
export function screenPosition(focal: number, objectDistance: number): number | null {
    const { v, atInfinity } = imageOf('convex_lens', focal, objectDistance);
    return atInfinity || v <= 0 ? null : v;
}

// ---------- meshes ----------

const COLOURS = {
    rbc: 0xc62828,
    wbc: 0xd9d3ee,
    nucleus: 0x5e2fa8,
    granule: 0xf08a5d,
    platelet: 0xb49ae0,
    mitoOuter: 0xe8711f,
    mitoInner: 0xf3a347,
    matrix: 0xf6d37a,
    epidermis: 0x2f8f3e,
    cortex: 0x8fcf7a,
    endodermis: 0xc9a227,
    pericycle: 0xd8e88f,
    xylem: 0xc0392b,
    phloem: 0x2f6fde,
    pith: 0xe6dbb0,
    cambium: 0xf2b233,
    wood: 0x9c6b3f,
    copper: 0xc8763c,
    wire: 0xd9d9d9,
    rail: 0x8fa3ad,
    screen: 0xf7f7f2,
    flame: 0xffc247,
};

export function mat(color: number, role: MaterialRole = 'matte', extra: Partial<THREE.MeshPhysicalMaterialParameters> = {}): THREE.MeshPhysicalMaterial {
    return new THREE.MeshPhysicalMaterial({ color, ...LOOKS[role], ...extra });
}

export function named<T extends THREE.Object3D>(o: T, name: string): T {
    o.name = name;
    return o;
}

function bloodCells(): THREE.Group {
    const g = new THREE.Group();
    // Red blood cell: a biconcave disc (lathe profile), no nucleus.
    const pts: THREE.Vector2[] = [];
    for (let i = 0; i <= 24; i++) {
        const r = (i / 24) * 0.38;
        const x = r / 0.38;
        const h = 0.055 + 0.11 * x * x * Math.sqrt(Math.max(0, 1 - x * x)) * 1.6;
        pts.push(new THREE.Vector2(r, h));
    }
    const half = new THREE.LatheGeometry(pts, 48);
    const rbc = new THREE.Group();
    const top = new THREE.Mesh(half, mat(COLOURS.rbc, 'tissue'));
    const bottom = top.clone();
    bottom.scale.y = -1;
    rbc.add(top, bottom);
    rbc.rotation.x = Math.PI / 2.6;
    rbc.position.set(-1.65, 0.5, 0);
    g.add(named(rbc, 'red_blood_cell'));
    // White cells: a pale cell with the nucleus shape that names it.
    const wbc = (name: string, x: number, nucleus: THREE.Object3D, granules?: number) => {
        const cell = new THREE.Group();
        cell.add(new THREE.Mesh(new THREE.SphereGeometry(0.3, 40, 28), mat(COLOURS.wbc, 'tissue', { transparent: true, opacity: 0.32, depthWrite: false })));
        cell.add(nucleus);
        if (granules) {
            for (let i = 0; i < 26; i++) {
                const d = new THREE.Mesh(new THREE.SphereGeometry(0.022, 8, 6), mat(granules, 'tissue'));
                const a = i * 2.4;
                const z = ((i % 7) / 7) * 0.36 - 0.18;
                d.position.set(0.2 * Math.cos(a), 0.2 * Math.sin(a), z);
                cell.add(d);
            }
        }
        cell.position.set(x, 0.5, 0);
        g.add(named(cell, name));
    };
    const lobes = (n: number, r: number) => {
        const nu = new THREE.Group();
        for (let i = 0; i < n; i++) {
            const lobe = new THREE.Mesh(new THREE.SphereGeometry(r, 24, 16), mat(COLOURS.nucleus, 'tissue'));
            const k = n > 1 ? i / (n - 1) : 0.5;
            lobe.position.set(-0.17 + 0.34 * k, 0.08 * Math.sin(k * Math.PI) - 0.03, 0.05);
            nu.add(lobe);
        }
        return named(nu, 'nucleus');
    };
    wbc('neutrophil', -0.95, lobes(4, 0.08));
    wbc('eosinophil', -0.3, lobes(2, 0.1), 0xe8594a);
    wbc('basophil', 0.35, lobes(2, 0.09), 0x3b2d8f);
    const lympho = named(new THREE.Mesh(new THREE.SphereGeometry(0.21, 32, 24), mat(COLOURS.nucleus, 'tissue')), 'nucleus');
    lympho.position.set(0.02, 0, 0.03);
    wbc('lymphocyte', 1.0, lympho);
    const kidney = named(new THREE.Mesh(new THREE.TorusGeometry(0.13, 0.08, 18, 32, Math.PI * 1.3), mat(COLOURS.nucleus, 'tissue')), 'nucleus');
    wbc('monocyte', 1.68, kidney);
    const platelets = new THREE.Group();
    for (let i = 0; i < 5; i++) {
        const p = new THREE.Mesh(new THREE.SphereGeometry(0.05, 12, 8), mat(COLOURS.platelet, 'tissue'));
        p.scale.set(1.3, 0.6, 1);
        p.position.set(2.25 + (i % 2) * 0.12, 0.35 + i * 0.08, (i % 3) * 0.05);
        platelets.add(p);
    }
    g.add(named(platelets, 'platelets'));
    return g;
}

function mitochondrion(): THREE.Group {
    const g = new THREE.Group();
    // Cut lengthwise: the back half of the outer and inner membranes, shelf-like cristae, matrix.
    // Half a capsule (the back half), turned from its profile, so the inside shows.
    const halfCapsule = (r: number, len: number) => {
        const pts: THREE.Vector2[] = [];
        for (let i = 0; i <= 12; i++) {
            const a = -Math.PI / 2 + (i / 12) * (Math.PI / 2);
            pts.push(new THREE.Vector2(r * Math.cos(a), -len / 2 + r * Math.sin(a)));
        }
        for (let i = 0; i <= 12; i++) {
            const a = (i / 12) * (Math.PI / 2);
            pts.push(new THREE.Vector2(r * Math.cos(a), len / 2 + r * Math.sin(a)));
        }
        return new THREE.LatheGeometry(pts, 40, Math.PI / 2, Math.PI);
    };
    const outer = new THREE.Mesh(halfCapsule(0.42, 1.5), mat(COLOURS.mitoOuter, 'tissue', { side: THREE.DoubleSide }));
    const inner = new THREE.Mesh(halfCapsule(0.36, 1.42), mat(COLOURS.mitoInner, 'tissue', { side: THREE.DoubleSide }));
    for (const m of [outer, inner]) m.rotation.z = Math.PI / 2;
    g.add(named(outer, 'outer_membrane'), named(inner, 'inner_membrane'));
    const matrix = new THREE.Mesh(new THREE.BoxGeometry(2.0, 0.6, 0.02), mat(COLOURS.matrix, 'tissue'));
    matrix.position.z = -0.01;
    g.add(named(matrix, 'matrix'));
    const cristae = new THREE.Group();
    for (let i = 0; i < 9; i++) {
        const shelf = new THREE.Mesh(new THREE.BoxGeometry(0.07, 0.5, 0.32), mat(COLOURS.mitoInner, 'tissue'));
        shelf.position.set(-0.85 + i * 0.21, i % 2 ? 0.13 : -0.13, -0.08);
        cristae.add(shelf);
    }
    g.add(named(cristae, 'cristae'));
    const dna = new THREE.Mesh(new THREE.TorusGeometry(0.09, 0.012, 8, 32), mat(0x7b4cc2, 'tissue'));
    dna.position.set(0.55, 0.05, 0.02);
    g.add(named(dna, 'mitochondrial_dna'));
    const ribo = new THREE.Group();
    for (let i = 0; i < 16; i++) {
        const r = new THREE.Mesh(new THREE.SphereGeometry(0.018, 8, 6), mat(0x3b3b6b));
        r.position.set(-0.9 + ((i * 0.37) % 1.8), -0.2 + ((i * 0.53) % 0.4), 0.02);
        ribo.add(r);
    }
    g.add(named(ribo, 'ribosomes'));
    g.position.y = 0.6;
    return g;
}

function guardCell(side: 1 | -1, open: number): THREE.Mesh {
    // A kidney-shaped guard cell: half a torus; swollen and bowed apart when open.
    const bow = 0.08 + 0.12 * open;
    const geo = new THREE.TorusGeometry(0.42, 0.11 + 0.04 * open, 24, 48, Math.PI);
    const m = new THREE.Mesh(geo, mat(0x7cc576, 'tissue'));
    m.rotation.z = side === 1 ? -Math.PI / 2 : Math.PI / 2;
    m.scale.set(1, 0.45 + bow, 1);
    m.position.x = side * (0.02 + 0.06 * open);
    return m;
}

function stomata(open: number): THREE.Group {
    const g = new THREE.Group();
    const leaf = new THREE.Mesh(new THREE.BoxGeometry(2.4, 1.6, 0.06), mat(0xbfe3b4, 'tissue'));
    leaf.position.z = -0.12;
    g.add(named(leaf, 'epidermis'));
    const pair = new THREE.Group();
    pair.add(named(guardCell(-1, open), 'guard_cell_left'), named(guardCell(1, open), 'guard_cell_right'));
    const pore = new THREE.Mesh(new THREE.CircleGeometry(0.3, 32), mat(0x0b2f3a));
    pore.scale.set(0.15 + 0.35 * open, 1, 1);
    pore.position.z = -0.08;
    pair.add(named(pore, 'pore'));
    for (let i = 0; i < 6; i++) {
        const c = new THREE.Mesh(new THREE.SphereGeometry(0.035, 10, 8), mat(0x2e8b3a, 'tissue'));
        c.position.set((i < 3 ? -1 : 1) * (0.16 + 0.06 * open), -0.25 + (i % 3) * 0.25, 0.06);
        pair.add(c);
    }
    g.add(named(pair, 'stoma'));
    g.position.y = 0.6;
    return g;
}

function section(preset: 'root_dicot' | 'root_monocot' | 'stem_dicot' | 'stem_monocot'): THREE.Group {
    // A short cylinder whose top face shows the cross-section rings and bundles.
    const g = new THREE.Group();
    const h = 0.5;
    const disc = (r: number, color: number, name: string, y: number, inner = 0) => {
        const geo = inner > 0 ? new THREE.RingGeometry(inner, r, 64) : new THREE.CircleGeometry(r, 64);
        const m = new THREE.Mesh(geo, mat(color, 'matte'));
        m.rotation.x = -Math.PI / 2;
        m.position.y = y;
        g.add(named(m, name));
    };
    const body = new THREE.Mesh(new THREE.CylinderGeometry(1, 1, h, 64, 1, true), mat(preset.startsWith('root') ? 0xd7c49a : 0x8ccf7e, 'tissue', { side: THREE.DoubleSide }));
    g.add(named(body, 'epidermis'));
    const y = h / 2 + 0.002;
    const root = preset.startsWith('root');
    disc(1, COLOURS.epidermis, 'epidermis_ring', y, 0.95);
    if (preset === 'stem_monocot') {
        // No cortex, endodermis or pith to tell apart: ground tissue everywhere, a thin hypodermis.
        disc(0.95, 0xd9c98a, 'hypodermis', y + 0.001, 0.9);
        disc(0.9, COLOURS.pith, 'ground_tissue', y + 0.002);
    } else {
        disc(0.95, COLOURS.cortex, 'cortex', y + 0.001, root ? 0.48 : 0.62);
        disc(root ? 0.48 : 0.62, COLOURS.endodermis, 'endodermis', y + 0.002, root ? 0.45 : 0.6);
        if (root) disc(0.45, COLOURS.pericycle, 'pericycle', y + 0.003, 0.42);
        disc(root ? 0.42 : 0.6, COLOURS.pith, 'pith', y + 0.003);
    }
    const bundles = new THREE.Group();
    for (const [i, b] of bundleLayout(preset).entries()) {
        if (preset === 'root_dicot') {
            const arm = new THREE.Mesh(new THREE.BoxGeometry(0.3, 0.02, 0.07), mat(COLOURS.xylem, 'tissue'));
            arm.position.set(b.x / 2, y + 0.01, -b.y / 2);
            arm.rotation.y = -Math.atan2(b.y, b.x);
            bundles.add(named(arm, `xylem_${i + 1}`));
            const ph = new THREE.Mesh(new THREE.CircleGeometry(0.06, 24), mat(COLOURS.phloem, 'tissue'));
            const a = Math.atan2(b.y, b.x) + Math.PI / 4;
            ph.rotation.x = -Math.PI / 2;
            ph.position.set(0.24 * Math.cos(a), y + 0.012, -0.24 * Math.sin(a));
            bundles.add(named(ph, `phloem_${i + 1}`));
        } else if (preset === 'root_monocot') {
            const isX = i % 2 === 0;
            const m = new THREE.Mesh(new THREE.CircleGeometry(b.r, 20), mat(isX ? COLOURS.xylem : COLOURS.phloem, 'tissue'));
            m.rotation.x = -Math.PI / 2;
            m.position.set(b.x, y + 0.012, -b.y);
            bundles.add(named(m, `${isX ? 'xylem' : 'phloem'}_${Math.floor(i / 2) + 1}`));
        } else {
            const bundle = new THREE.Group();
            const xy = new THREE.Mesh(new THREE.CircleGeometry(b.r * 0.62, 20), mat(COLOURS.xylem, 'matte'));
            const ph = new THREE.Mesh(new THREE.CircleGeometry(b.r * 0.52, 20), mat(COLOURS.phloem, 'matte'));
            const len = Math.hypot(b.x, b.y) || 1;
            const out = [b.x / len, b.y / len];
            xy.position.set(-out[0] * b.r * 0.35, 0, out[1] * b.r * 0.35);
            ph.position.set(out[0] * b.r * 0.55, 0, -out[1] * b.r * 0.55);
            for (const m of [xy, ph]) m.rotation.x = -Math.PI / 2;
            bundle.add(named(xy, 'xylem'), named(ph, 'phloem'));
            if (preset === 'stem_dicot') {
                const cam = new THREE.Mesh(new THREE.PlaneGeometry(b.r * 1.2, b.r * 0.18), mat(COLOURS.cambium, 'tissue'));
                cam.rotation.x = -Math.PI / 2;
                cam.rotation.z = Math.atan2(b.y, b.x) + Math.PI / 2;
                cam.position.set(out[0] * b.r * 0.12, 0.001, -out[1] * b.r * 0.12);
                bundle.add(named(cam, 'cambium'));
            } else {
                const sheath = new THREE.Mesh(new THREE.RingGeometry(b.r * 0.95, b.r * 1.15, 24), mat(0xe6dcb8, 'tissue'));
                sheath.rotation.x = -Math.PI / 2;
                bundle.add(named(sheath, 'bundle_sheath'));
            }
            bundle.position.set(b.x, y + 0.012, -b.y);
            bundles.add(named(bundle, `vascular_bundle_${i + 1}`));
        }
    }
    g.add(named(bundles, 'vascular_bundles'));
    if (root) {
        const hairs = new THREE.Group();
        for (let i = 0; i < 14; i++) {
            const a = (i * 2 * Math.PI) / 14;
            const hair = new THREE.Mesh(new THREE.CylinderGeometry(0.012, 0.012, 0.28, 6), mat(0xe9dcb8, 'tissue'));
            hair.rotation.z = Math.PI / 2;
            hair.rotation.y = -a;
            hair.position.set(1.12 * Math.cos(a), -0.05 + (i % 3) * 0.08, 1.12 * Math.sin(a));
            hairs.add(hair);
        }
        g.add(named(hairs, 'root_hairs'));
    }
    g.position.y = 0.25;
    return g;
}

function meterBridge(l: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const board = new THREE.Mesh(new THREE.BoxGeometry(3.2, 0.12, 0.9), mat(COLOURS.wood, 'matte'));
    g.add(named(board, 'board'));
    const strip = (w: number, x: number, z: number, name: string) => {
        const m = new THREE.Mesh(new THREE.BoxGeometry(w, 0.04, 0.12), mat(COLOURS.copper, 'metal'));
        m.position.set(x, 0.08, z);
        g.add(named(m, name));
    };
    strip(0.5, -1.4, -0.3, 'copper_strip_left');
    strip(0.5, 1.4, -0.3, 'copper_strip_right');
    strip(1.6, 0, -0.3, 'copper_strip_middle');
    const wire = new THREE.Mesh(new THREE.CylinderGeometry(0.012, 0.012, 3.0, 8), mat(COLOURS.wire, 'metal'));
    wire.rotation.z = Math.PI / 2;
    wire.position.set(0, 0.09, 0.2);
    g.add(named(wire, 'resistance_wire'));
    const scale = new THREE.Mesh(new THREE.BoxGeometry(3.0, 0.01, 0.12), mat(0xf4ecd8, 'matte'));
    scale.position.set(0, 0.065, 0.36);
    g.add(named(scale, 'metre_scale'));
    for (const [x, name] of [
        [-0.7, 'resistance_r'],
        [0.7, 'resistance_s'],
    ] as const) {
        const coil = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.3, 16), mat(0x2b4c7e, 'metal'));
        coil.rotation.z = Math.PI / 2;
        coil.position.set(x, 0.14, -0.3);
        g.add(named(coil, name));
    }
    const jockey = new THREE.Group();
    const stem = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.01, 0.35, 12), mat(0xc0c7cc, 'metal'));
    stem.position.y = 0.27;
    const knob = new THREE.Mesh(new THREE.SphereGeometry(0.06, 16, 12), mat(0x111111));
    knob.position.y = 0.47;
    jockey.add(stem, knob);
    g.add(named(jockey, 'jockey'));
    const galvo = new THREE.Mesh(new THREE.CylinderGeometry(0.2, 0.2, 0.08, 32), mat(0xeeeeee, 'matte'));
    galvo.position.set(0, 0.1, -0.75);
    g.add(named(galvo, 'galvanometer'));
    const update = (v: number) => {
        jockey.position.set(-1.5 + (3.0 * Math.min(100, Math.max(0, v))) / 100, 0, 0.2);
    };
    update(l);
    g.position.y = 0.15;
    return { group: g, update };
}

function opticalBench(f: number, u: number): { group: THREE.Group; update: (v: number) => void } {
    // 1 scene unit = 25 cm on the bench; the lens stands at x = 0.
    const k = 1 / 25;
    const g = new THREE.Group();
    const rail = new THREE.Mesh(new THREE.BoxGeometry(4.4, 0.08, 0.2), mat(COLOURS.rail, 'metal'));
    g.add(named(rail, 'bench_rail'));
    const upright = (x: number) => {
        const m = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.5, 12), mat(COLOURS.rail, 'metal'));
        m.position.set(x, 0.29, 0);
        return m;
    };
    const lens = new THREE.Group();
    const glass = new THREE.Mesh(new THREE.SphereGeometry(0.32, 32, 16), mat(0xd7f3f4, 'glass'));
    glass.scale.set(0.18, 1, 1);
    glass.position.y = 0.72;
    lens.add(upright(0), glass);
    g.add(named(lens, 'convex_lens'));
    const candle = new THREE.Group();
    const wax = new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.05, 0.36, 16), mat(0xf5efe0, 'matte'));
    wax.position.y = 0.6;
    const flame = new THREE.Mesh(new THREE.ConeGeometry(0.04, 0.12, 16), new THREE.MeshBasicMaterial({ color: COLOURS.flame }));
    flame.position.y = 0.85;
    candle.add(upright(0), wax, flame);
    g.add(named(candle, 'candle'));
    const screen = new THREE.Group();
    const board = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.6, 0.6), mat(COLOURS.screen, 'matte'));
    board.position.y = 0.72;
    const image = new THREE.Mesh(new THREE.ConeGeometry(0.04, 0.12, 16), new THREE.MeshBasicMaterial({ color: COLOURS.flame }));
    image.rotation.z = Math.PI; // inverted image on the screen
    image.position.set(-0.03, 0.6, 0);
    screen.add(upright(0), board, image);
    g.add(named(screen, 'screen'));
    const update = (v: number) => {
        candle.position.x = -Math.min(2.1 / k, Math.max(f * 0.6, v)) * k;
        const at = screenPosition(f, v);
        screen.visible = true;
        image.visible = at !== null;
        screen.position.x = Math.min(2.15, (at ?? f * 4) * k);
        if (at !== null) image.scale.setScalar(Math.min(3, at / v));
    };
    update(u);
    g.position.y = 0.05;
    return { group: g, update };
}

/** Builds a specimen; "update" moves its one quantity (from "set" events), when it has one. */
export function buildSpecimen(preset: SpecimenPreset, value: number | undefined, focal = 15): { group: THREE.Group; update?: (v: number) => void } {
    if ((SET2 as readonly string[]).includes(preset)) return buildSet2(preset as Set2Preset, value);
    if ((SET3 as readonly string[]).includes(preset)) return buildSet3(preset as Set3Preset, value);
    if ((SET4 as readonly string[]).includes(preset)) return buildSet4(preset as Set4Preset, value);
    switch (preset) {
        case 'blood_cells':
            return { group: bloodCells() };
        case 'mitochondrion':
            return { group: mitochondrion() };
        case 'stomata': {
            const holder = new THREE.Group();
            let current = -1;
            const update = (v: number) => {
                const open = Math.round(Math.min(1, Math.max(0, v)) * 20) / 20;
                if (open === current) return;
                current = open;
                holder.clear();
                holder.add(stomata(open));
            };
            update(value ?? 1);
            return { group: holder, update };
        }
        case 'meter_bridge': {
            const b = meterBridge(value ?? 50);
            return { group: b.group, update: b.update };
        }
        case 'optical_bench': {
            const b = opticalBench(focal, value ?? focal * 3);
            return { group: b.group, update: b.update };
        }
        default:
            return { group: section(preset as 'root_dicot' | 'root_monocot' | 'stem_dicot' | 'stem_monocot') };
    }
}
