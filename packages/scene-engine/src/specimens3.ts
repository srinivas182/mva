/**
 * Sprint 23G: engine-built visuals, set 3 — the endocrine glands map, an ovary section (a follicle
 * matures and ovulates), anther TS, an anatropous ovule (embryo sac: 7 cells, 8 nuclei), a flower
 * LS, a maize grain LS, the male reproductive system, and xylem and phloem cells (water rises,
 * food moves). Every part is a named mesh, so labels and highlights can point at it; the rules
 * behind the motion are pure and tested.
 */
import * as THREE from 'three';
import { mat, named } from './specimens.ts';

// ---------- pure rules ----------

/** The main endocrine glands (NCERT Class 11), top to bottom, with one hormone each for labels. */
export const GLANDS = [
    { id: 'hypothalamus', hormone: 'GnRH' },
    { id: 'pituitary', hormone: 'GH, TSH, FSH, LH' },
    { id: 'pineal', hormone: 'Melatonin' },
    { id: 'thyroid', hormone: 'Thyroxine' },
    { id: 'parathyroid', hormone: 'PTH' },
    { id: 'thymus', hormone: 'Thymosins' },
    { id: 'adrenal', hormone: 'Adrenaline, cortisol' },
    { id: 'pancreas', hormone: 'Insulin, glucagon' },
    { id: 'gonad', hormone: 'Testosterone / oestrogen' },
] as const;

/** Follicle stages in the ovary, in order; progress 0–1 runs through them and ends in ovulation. */
export const FOLLICLE_STAGES = ['primary', 'secondary', 'tertiary', 'graafian', 'ovulation', 'corpus_luteum'] as const;
export function follicleStage(p: number): (typeof FOLLICLE_STAGES)[number] {
    const q = Math.min(0.9999, Math.max(0, Number.isFinite(p) ? p : 0));
    return FOLLICLE_STAGES[Math.floor(q * FOLLICLE_STAGES.length)];
}

/** The mature embryo sac of an angiosperm: 7 cells and 8 nuclei (the central cell has two polar nuclei). */
export const EMBRYO_SAC = {
    cells: ['egg', 'synergid', 'synergid', 'central', 'antipodal', 'antipodal', 'antipodal'],
    nuclei: 8,
} as const;

/** Anther wall layers, outside in (a dithecous anther has 4 microsporangia). */
export const ANTHER_WALL = ['epidermis', 'endothecium', 'middle_layers', 'tapetum'] as const;

/** Male duct path, testis to outside, for the "trace the sperm" highlight. */
export const SPERM_PATH = ['seminiferous_tubules', 'rete_testis', 'vasa_efferentia', 'epididymis', 'vas_deferens', 'ejaculatory_duct', 'urethra'] as const;

/** Xylem carries water up only; phloem moves food either way from source to sink. */
export function flowDirection(tissue: 'xylem' | 'phloem', sourceAbove: boolean): 'up' | 'down' {
    return tissue === 'xylem' ? 'up' : sourceAbove ? 'down' : 'up';
}

// ---------- meshes ----------

const C = {
    body: 0xcfd8dc,
    gland: 0xff8a65,
    brain: 0xf8bbd0,
    stroma: 0xf3d6c8,
    follicle: 0xfff3e0,
    oocyte: 0xffcc80,
    antrum: 0xb3e5fc,
    granulosa: 0xffb74d,
    luteum: 0xfdd835,
    epidermis: 0x9ccc65,
    endothecium: 0x7cb342,
    middle: 0xc5e1a5,
    tapetum: 0xffb300,
    pollen: 0xfff176,
    connective: 0xdcedc8,
    vascular: 0x2e7d32,
    integument: 0xa5d6a7,
    nucellus: 0xe6ee9c,
    sac: 0xfffde7,
    egg: 0xec407a,
    synergid: 0xf48fb1,
    polar: 0xab47bc,
    antipodal: 0x7e57c2,
    funicle: 0x689f38,
    sepal: 0x66bb6a,
    petal: 0xf06292,
    filament: 0xfff59d,
    anther: 0xffca28,
    stigma: 0xffa726,
    style: 0xffe082,
    ovary: 0x9ccc65,
    thalamus: 0x8bc34a,
    pericarp: 0xd7a86e,
    endosperm: 0xfff8e1,
    aleurone: 0xffcc80,
    scutellum: 0xdce775,
    coleoptile: 0xaed581,
    radicle: 0xf5f5f5,
    coleorhiza: 0xd7ccc8,
    testis: 0xf8bbd0,
    duct: 0x4fc3f7,
    seminal: 0xce93d8,
    prostate: 0xba68c8,
    bulbo: 0x9575cd,
    bladder: 0xffe082,
    penis: 0xffccbc,
    wall: 0x43a047,
    lignin: 0x795548,
    sieve: 0x81c784,
    companion: 0x2e7d32,
    water: 0x29b6f6,
    sugar: 0xffca28,
};

const sphere = (r: number, color: number, role: Parameters<typeof mat>[1] = 'tissue', extra = {}) => new THREE.Mesh(new THREE.SphereGeometry(r, 32, 20), mat(color, role, extra));

function tube(points: THREE.Vector3[], radius: number, color: number, segments = 64): THREE.Mesh {
    return new THREE.Mesh(new THREE.TubeGeometry(new THREE.CatmullRomCurve3(points), segments, radius, 12, false), mat(color, 'tissue'));
}

const glass = (color: number, opacity = 0.25) => mat(color, 'tissue', { transparent: true, opacity, depthWrite: false });

function endocrine(): THREE.Group {
    const g = new THREE.Group();
    // A soft glass body outline so the glands sit where they are in the body.
    const body = new THREE.Group();
    const head = sphere(0.32, C.body, 'tissue', { transparent: true, opacity: 0.22, depthWrite: false });
    head.position.y = 1.55;
    const torso = new THREE.Mesh(new THREE.CapsuleGeometry(0.42, 1.2, 8, 24), glass(C.body, 0.18));
    torso.position.y = 0.45;
    const neck = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.14, 0.3, 16), glass(C.body, 0.18));
    neck.position.y = 1.2;
    body.add(head, torso, neck);
    g.add(named(body, 'body_outline'));
    const brain = sphere(0.24, C.brain, 'tissue', { transparent: true, opacity: 0.45, depthWrite: false });
    brain.position.y = 1.6;
    g.add(named(brain, 'brain'));
    const place: Record<(typeof GLANDS)[number]['id'], [number, number, number, number]> = {
        hypothalamus: [0, 1.52, 0.02, 0.05],
        pituitary: [0, 1.45, 0.06, 0.04],
        pineal: [0, 1.6, -0.12, 0.035],
        thyroid: [0, 1.14, 0.1, 0.07],
        parathyroid: [0.06, 1.15, 0.05, 0.022],
        thymus: [0, 0.92, 0.12, 0.08],
        adrenal: [0.17, 0.36, -0.08, 0.05],
        pancreas: [0.05, 0.28, 0.08, 0.06],
        gonad: [0.14, -0.22, 0.06, 0.06],
    };
    for (const { id } of GLANDS) {
        const [x, y, z, r] = place[id];
        if (id === 'thyroid') {
            // Two lobes joined by an isthmus (butterfly).
            const t = new THREE.Group();
            for (const s of [-1, 1]) {
                const lobe = sphere(r, C.gland);
                lobe.scale.set(0.7, 1.3, 0.7);
                lobe.position.x = s * 0.06;
                t.add(lobe);
            }
            const isthmus = new THREE.Mesh(new THREE.CylinderGeometry(0.02, 0.02, 0.1, 8), mat(C.gland, 'tissue'));
            isthmus.rotation.z = Math.PI / 2;
            t.add(isthmus);
            t.position.set(x, y, z);
            g.add(named(t, 'thyroid'));
            continue;
        }
        const pair = id === 'adrenal' || id === 'gonad' || id === 'parathyroid';
        const grp = new THREE.Group();
        for (const s of pair ? [-1, 1] : [1]) {
            const m = sphere(r, id === 'pancreas' ? 0xffb74d : C.gland);
            if (id === 'pancreas') m.scale.set(2.4, 0.6, 0.7);
            if (id === 'adrenal') m.scale.set(1, 0.7, 0.8);
            m.position.set(s * x, 0, 0);
            grp.add(m);
        }
        grp.position.set(pair ? 0 : x, y, z);
        g.add(named(grp, id));
    }
    // Kidneys under the adrenals, for place.
    const kidneys = new THREE.Group();
    for (const s of [-1, 1]) {
        const k = sphere(0.08, 0xa1887f, 'tissue', { transparent: true, opacity: 0.5, depthWrite: false });
        k.scale.set(0.7, 1.3, 0.6);
        k.position.set(s * 0.17, 0.22, -0.1);
        kidneys.add(k);
    }
    g.add(named(kidneys, 'kidneys'));
    g.position.y = -0.7;
    return g;
}

function ovarySection(p: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const stroma = new THREE.Mesh(new THREE.CylinderGeometry(1.1, 1.1, 0.25, 64), mat(C.stroma, 'tissue'));
    stroma.scale.z = 0.7;
    stroma.rotation.x = Math.PI / 2;
    g.add(named(stroma, 'stroma'));
    const germinal = new THREE.Mesh(new THREE.TorusGeometry(1.1, 0.03, 8, 96), mat(0xe57373, 'tissue'));
    germinal.scale.y = 0.7;
    g.add(named(germinal, 'germinal_epithelium'));
    // A follicle at each stage around the ovary, plus the one that matures (the moving one).
    const ring: [number, number, number, string][] = [
        [-0.75, 0.38, 0.07, 'primary_follicle'],
        [-0.35, 0.55, 0.12, 'secondary_follicle'],
        [0.2, 0.5, 0.18, 'tertiary_follicle'],
        [-0.55, -0.35, 0.15, 'corpus_albicans'],
    ];
    for (const [x, y, r, name] of ring) {
        const f = new THREE.Group();
        f.add(sphere(r, name === 'corpus_albicans' ? 0xeeeeee : C.granulosa));
        if (name !== 'corpus_albicans') {
            const o = sphere(r * 0.4, C.oocyte, 'tissue');
            o.position.z = 0.03;
            f.add(o);
        }
        f.position.set(x, y, 0.13);
        g.add(named(f, name));
    }
    const mover = new THREE.Group();
    const theca = sphere(0.32, C.granulosa);
    const antrum = sphere(0.24, C.antrum, 'glass');
    antrum.position.set(-0.03, 0.02, 0.06);
    const oocyte = sphere(0.07, C.oocyte);
    oocyte.position.set(0.15, -0.08, 0.12);
    const luteum = sphere(0.3, C.luteum);
    mover.add(named(theca, 'theca_granulosa'), named(antrum, 'antrum'), named(oocyte, 'secondary_oocyte'), named(luteum, 'corpus_luteum'));
    mover.position.set(0.55, -0.2, 0.13);
    g.add(named(mover, 'graafian_follicle'));
    const released = sphere(0.07, C.oocyte);
    g.add(named(released, 'released_oocyte'));
    const update = (v: number) => {
        const stage = follicleStage(v);
        const i = FOLLICLE_STAGES.indexOf(stage);
        const grow = Math.min(1, 0.35 + i * 0.2);
        theca.scale.setScalar(grow);
        antrum.visible = i >= 2 && i <= 3;
        antrum.scale.setScalar(grow);
        oocyte.visible = i <= 3;
        luteum.visible = i === 5;
        theca.visible = i <= 4;
        released.visible = i === 4;
        released.position.set(1.35, -0.25, 0.2);
    };
    update(p);
    return { group: g, update };
}

function anther(): THREE.Group {
    const g = new THREE.Group();
    const connective = sphere(0.22, C.connective);
    connective.scale.set(0.8, 1, 0.5);
    g.add(named(connective, 'connective'));
    const bundle = sphere(0.07, C.vascular);
    g.add(named(bundle, 'vascular_bundle'));
    const radii = { epidermis: 0.5, endothecium: 0.45, middle_layers: 0.4, tapetum: 0.34 } as const;
    const colours = { epidermis: C.epidermis, endothecium: C.endothecium, middle_layers: C.middle, tapetum: C.tapetum } as const;
    const sporangia = new THREE.Group();
    // Four microsporangia in two lobes (dithecous), each a stack of wall rings around pollen.
    [
        [-0.55, 0.42],
        [0.55, 0.42],
        [-0.55, -0.42],
        [0.55, -0.42],
    ].forEach(([x, y], k) => {
        const one = new THREE.Group();
        for (const layer of ANTHER_WALL) {
            const ring = new THREE.Mesh(new THREE.TorusGeometry(radii[layer], layer === 'tapetum' ? 0.05 : 0.03, 10, 64), mat(colours[layer], 'tissue'));
            ring.name = layer;
            one.add(ring);
        }
        const pollen = new THREE.Group();
        for (let i = 0; i < 18; i++) {
            const a = i * 2.39996;
            const r = 0.25 * Math.sqrt((i + 0.5) / 18);
            const grain = new THREE.Mesh(new THREE.IcosahedronGeometry(0.045, 1), mat(C.pollen, 'tissue', { flatShading: true }));
            grain.position.set(r * Math.cos(a), r * Math.sin(a), 0);
            pollen.add(grain);
        }
        one.add(named(pollen, 'pollen_grains'));
        one.position.set(x, y, 0);
        one.scale.setScalar(0.7);
        sporangia.add(named(one, `microsporangium_${k + 1}`));
    });
    g.add(named(sporangia, 'microsporangia'));
    // The four wall layers, also named once at the top level for labels.
    const key = new THREE.Group();
    for (const layer of ANTHER_WALL) {
        const m = new THREE.Mesh(new THREE.TorusGeometry(radii[layer] * 0.7, 0.001, 3, 8), mat(colours[layer], 'tissue', { transparent: true, opacity: 0 }));
        m.position.set(-0.55, 0.42, 0);
        key.add(named(m, layer));
    }
    g.add(named(key, 'wall_layers'));
    return g;
}

function ovule(): THREE.Group {
    const g = new THREE.Group();
    // Anatropous: the body is turned over, so the micropyle sits beside the funicle.
    const outer = sphere(0.9, C.integument, 'tissue', { transparent: true, opacity: 0.6, depthWrite: false, side: THREE.DoubleSide });
    outer.scale.set(0.75, 1, 0.5);
    g.add(named(outer, 'outer_integument'));
    const inner = sphere(0.78, 0x81c784, 'tissue', { transparent: true, opacity: 0.55, depthWrite: false, side: THREE.DoubleSide });
    inner.scale.set(0.72, 1, 0.45);
    g.add(named(inner, 'inner_integument'));
    const nucellus = sphere(0.65, C.nucellus, 'tissue', { transparent: true, opacity: 0.6, depthWrite: false });
    nucellus.scale.set(0.7, 1, 0.4);
    g.add(named(nucellus, 'nucellus'));
    const sac = sphere(0.45, C.sac, 'tissue', { transparent: true, opacity: 0.8 });
    sac.scale.set(0.55, 1, 0.3);
    g.add(named(sac, 'embryo_sac'));
    // Egg apparatus at the micropylar (lower) end, antipodals at the chalazal (upper) end.
    const egg = sphere(0.07, C.egg);
    egg.position.set(0, -0.3, 0.05);
    g.add(named(egg, 'egg_cell'));
    const syn = new THREE.Group();
    for (const s of [-1, 1]) {
        const c = sphere(0.055, C.synergid);
        c.scale.y = 1.4;
        c.position.set(s * 0.08, -0.36, 0.05);
        syn.add(c);
    }
    g.add(named(syn, 'synergids'));
    const polars = new THREE.Group();
    for (const s of [-1, 1]) {
        const n = sphere(0.04, C.polar);
        n.position.set(s * 0.04, 0, 0.06);
        polars.add(n);
    }
    g.add(named(polars, 'polar_nuclei'));
    const anti = new THREE.Group();
    for (const [x, y] of [
        [-0.08, 0.32],
        [0.08, 0.32],
        [0, 0.38],
    ]) {
        const c = sphere(0.045, C.antipodal);
        c.position.set(x, y, 0.05);
        anti.add(c);
    }
    g.add(named(anti, 'antipodals'));
    const micropyle = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.07, 0.25, 16, 1, true), mat(0x33691e, 'tissue', { side: THREE.DoubleSide }));
    micropyle.position.y = -0.95;
    g.add(named(micropyle, 'micropyle'));
    const chalaza = sphere(0.1, 0x558b2f);
    chalaza.position.y = 0.92;
    g.add(named(chalaza, 'chalaza'));
    const funicle = tube([new THREE.Vector3(0.25, -1.4, 0), new THREE.Vector3(0.3, -0.9, 0), new THREE.Vector3(0.5, -0.2, 0), new THREE.Vector3(0.35, 0.8, 0)], 0.07, C.funicle);
    g.add(named(funicle, 'funicle'));
    const hilum = sphere(0.09, 0x33691e);
    hilum.position.set(0.3, -0.92, 0);
    g.add(named(hilum, 'hilum'));
    g.position.y = 0.15;
    return g;
}

function flowerLs(): THREE.Group {
    const g = new THREE.Group();
    const pedicel = new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.06, 0.8, 16), mat(C.sepal, 'tissue'));
    pedicel.position.y = -1.1;
    g.add(named(pedicel, 'pedicel'));
    const thalamus = sphere(0.18, C.thalamus);
    thalamus.scale.set(1.4, 0.6, 1.4);
    thalamus.position.y = -0.68;
    g.add(named(thalamus, 'thalamus'));
    const whorl = (name: string, n: number, color: number, len: number, tilt: number, width: number, y: number) => {
        const w = new THREE.Group();
        for (let i = 0; i < n; i++) {
            const leaf = sphere(0.5, color, 'tissue', { side: THREE.DoubleSide });
            leaf.scale.set(width, len, 0.04);
            leaf.position.y = len * 0.45;
            const holder = new THREE.Group();
            holder.add(leaf);
            holder.rotation.y = (i / n) * Math.PI * 2;
            holder.rotation.order = 'YXZ';
            holder.rotation.x = tilt;
            w.add(holder);
        }
        w.position.y = y;
        return named(w, name);
    };
    g.add(whorl('calyx_sepals', 5, C.sepal, 0.7, 0.9, 0.3, -0.62));
    g.add(whorl('corolla_petals', 5, C.petal, 1.2, 0.65, 0.42, -0.58));
    const androecium = new THREE.Group();
    for (let i = 0; i < 6; i++) {
        const a = (i / 6) * Math.PI * 2;
        const st = new THREE.Group();
        const fil = new THREE.Mesh(new THREE.CylinderGeometry(0.015, 0.018, 0.7, 8), mat(C.filament, 'tissue'));
        fil.position.y = 0.35;
        const anth = sphere(0.07, C.anther);
        anth.scale.y = 1.6;
        anth.position.y = 0.75;
        st.add(named(fil, 'filament'), named(anth, 'anther'));
        st.position.set(0.28 * Math.cos(a), -0.6, 0.28 * Math.sin(a));
        st.rotation.z = -0.25 * Math.cos(a);
        st.rotation.x = 0.25 * Math.sin(a);
        androecium.add(st);
    }
    g.add(named(androecium, 'stamens'));
    const ovary = sphere(0.2, C.ovary, 'tissue', { transparent: true, opacity: 0.7, depthWrite: false });
    ovary.scale.y = 1.3;
    ovary.position.y = -0.42;
    g.add(named(ovary, 'ovary'));
    const ovules = new THREE.Group();
    for (let i = 0; i < 4; i++) {
        const o = sphere(0.04, 0xf1f8e9);
        o.position.set(i % 2 ? 0.05 : -0.05, -0.5 + Math.floor(i / 2) * 0.12, 0);
        ovules.add(o);
    }
    g.add(named(ovules, 'ovules'));
    const style = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.035, 0.7, 12), mat(C.style, 'tissue'));
    style.position.y = 0.05;
    g.add(named(style, 'style'));
    const stigma = sphere(0.07, C.stigma);
    stigma.scale.y = 0.6;
    stigma.position.y = 0.42;
    g.add(named(stigma, 'stigma'));
    g.position.y = 0.35;
    return g;
}

function maizeGrain(): THREE.Group {
    const g = new THREE.Group();
    // A longitudinal half: the rounded back behind, the cut face towards the viewer with its layers.
    const back = new THREE.Mesh(new THREE.SphereGeometry(1, 48, 32, 0, Math.PI), mat(C.pericarp, 'tissue', { side: THREE.DoubleSide }));
    back.scale.set(0.8, 1.25, 0.45);
    back.rotation.y = Math.PI;
    g.add(named(back, 'pericarp_fused_testa'));
    const face = (r: number, color: number, z: number, name: string) => {
        const m = new THREE.Mesh(new THREE.CircleGeometry(r, 64), mat(color, 'tissue', { side: THREE.DoubleSide }));
        m.scale.set(0.8, 1.25, 1);
        m.position.z = z;
        return named(m, name);
    };
    g.add(face(1.0, C.pericarp, 0.001, 'pericarp_face'));
    g.add(face(0.95, C.aleurone, 0.003, 'aleurone_layer'));
    g.add(face(0.88, C.endosperm, 0.005, 'endosperm'));
    const scut = new THREE.Mesh(new THREE.CircleGeometry(0.32, 48), mat(C.scutellum, 'tissue', { side: THREE.DoubleSide }));
    scut.scale.set(0.5, 1.4, 1);
    scut.position.set(-0.42, -0.45, 0.008);
    g.add(named(scut, 'scutellum'));
    const axis = new THREE.Group();
    const part = (rx: number, ry: number, color: number, x: number, y: number, z: number, name: string) => {
        const m = sphere(1, color);
        m.scale.set(rx, ry, 0.03);
        m.position.set(x, y, z);
        return named(m, name);
    };
    axis.add(
        part(0.08, 0.2, C.coleoptile, -0.66, -0.2, 0.02, 'coleoptile'),
        part(0.04, 0.12, 0x558b2f, -0.66, -0.22, 0.05, 'plumule'),
        part(0.09, 0.17, C.coleorhiza, -0.66, -0.78, 0.02, 'coleorhiza'),
        part(0.05, 0.11, C.radicle, -0.66, -0.78, 0.05, 'radicle'),
    );
    const stalk = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.025, 0.4, 8), mat(0x9e9d24, 'tissue'));
    stalk.position.set(-0.66, -0.5, 0.03);
    axis.add(named(stalk, 'embryonal_axis'));
    g.add(named(axis, 'embryo_axis'));
    g.rotation.y = 0.35;
    return g;
}

function maleSystem(): THREE.Group {
    const g = new THREE.Group();
    const bladder = sphere(0.35, C.bladder, 'tissue', { transparent: true, opacity: 0.7, depthWrite: false });
    bladder.scale.y = 0.85;
    bladder.position.set(0, 0.85, -0.1);
    g.add(named(bladder, 'urinary_bladder'));
    const prostate = sphere(0.16, C.prostate);
    prostate.position.set(0, 0.42, -0.05);
    g.add(named(prostate, 'prostate'));
    const seminal = new THREE.Group();
    const bulbo = new THREE.Group();
    const testes = new THREE.Group();
    const epid = new THREE.Group();
    const vas = new THREE.Group();
    for (const s of [-1, 1]) {
        const sv = sphere(0.1, C.seminal);
        sv.scale.set(0.6, 1.6, 0.6);
        sv.position.set(s * 0.25, 0.62, -0.28);
        sv.rotation.z = s * 0.5;
        seminal.add(sv);
        const bu = sphere(0.045, C.bulbo);
        bu.position.set(s * 0.08, 0.25, -0.02);
        bulbo.add(bu);
        const t = sphere(0.17, C.testis);
        t.scale.set(0.8, 1.15, 0.8);
        t.position.set(s * 0.2, -0.6, 0.1);
        testes.add(t);
        const e = tube([new THREE.Vector3(s * 0.33, -0.42, 0.06), new THREE.Vector3(s * 0.36, -0.6, 0.06), new THREE.Vector3(s * 0.33, -0.78, 0.08)], 0.04, 0x7986cb, 24);
        epid.add(e);
        const v = tube(
            [new THREE.Vector3(s * 0.33, -0.78, 0.08), new THREE.Vector3(s * 0.45, -0.3, 0.05), new THREE.Vector3(s * 0.5, 0.5, -0.1), new THREE.Vector3(s * 0.35, 1.0, -0.25), new THREE.Vector3(s * 0.15, 0.62, -0.3), new THREE.Vector3(s * 0.04, 0.45, -0.08)],
            0.022,
            C.duct,
            80,
        );
        vas.add(v);
    }
    g.add(named(seminal, 'seminal_vesicles'), named(bulbo, 'bulbourethral_glands'), named(testes, 'testes'), named(epid, 'epididymis'), named(vas, 'vas_deferens'));
    const scrotum = sphere(0.42, 0xffccbc, 'tissue', { transparent: true, opacity: 0.22, depthWrite: false });
    scrotum.scale.set(1.1, 0.8, 0.7);
    scrotum.position.set(0, -0.62, 0.1);
    g.add(named(scrotum, 'scrotum'));
    const urethra = tube([new THREE.Vector3(0, 0.6, -0.05), new THREE.Vector3(0, 0.3, 0), new THREE.Vector3(0.0, 0.05, 0.25), new THREE.Vector3(0, -0.15, 0.7)], 0.03, 0xffd54f, 48);
    g.add(named(urethra, 'urethra'));
    const penis = new THREE.Mesh(new THREE.CapsuleGeometry(0.1, 0.5, 8, 16), mat(C.penis, 'tissue', { transparent: true, opacity: 0.4, depthWrite: false }));
    penis.position.set(0, -0.08, 0.5);
    penis.rotation.x = 1.1;
    g.add(named(penis, 'penis'));
    g.position.y = -0.1;
    return g;
}

function xylemPhloem(p: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const cell = (h: number, r: number, color: number, opacity = 0.45) =>
        new THREE.Mesh(new THREE.CylinderGeometry(r, r, h, 24, 1, true), mat(color, 'tissue', { transparent: true, opacity, depthWrite: false, side: THREE.DoubleSide }));
    // Xylem: vessel elements end to end (no end walls), lignified rings, plus a tapering tracheid.
    const xylem = new THREE.Group();
    const vessel = new THREE.Group();
    for (let i = 0; i < 3; i++) {
        const v = cell(0.9, 0.22, C.lignin, 0.35);
        v.position.y = -0.9 + i * 0.9;
        vessel.add(v);
        for (let k = 0; k < 4; k++) {
            const ring = new THREE.Mesh(new THREE.TorusGeometry(0.22, 0.015, 6, 32), mat(C.lignin, 'tissue'));
            ring.rotation.x = Math.PI / 2;
            ring.position.y = v.position.y - 0.33 + k * 0.22;
            vessel.add(ring);
        }
    }
    vessel.position.x = -0.95;
    xylem.add(named(vessel, 'vessel'));
    const tracheid = new THREE.Mesh(new THREE.CylinderGeometry(0.02, 0.02, 2.4, 6), mat(C.lignin, 'tissue'));
    const tr = new THREE.Mesh(new THREE.SphereGeometry(0.12, 16, 16), mat(0x8d6e63, 'tissue', { transparent: true, opacity: 0.4, depthWrite: false }));
    tr.scale.y = 10;
    tracheid.add(tr);
    tracheid.position.x = -0.5;
    xylem.add(named(tracheid, 'tracheid'));
    g.add(named(xylem, 'xylem'));
    // Phloem: sieve tube elements with sieve plates, a companion cell beside each, phloem parenchyma.
    const phloem = new THREE.Group();
    const sieve = new THREE.Group();
    const plates = new THREE.Group();
    for (let i = 0; i < 3; i++) {
        const s = cell(0.9, 0.2, C.sieve);
        s.position.y = -0.9 + i * 0.9;
        sieve.add(s);
        if (i < 2) {
            const plate = new THREE.Mesh(new THREE.CircleGeometry(0.2, 24), mat(0x1b5e20, 'tissue', { side: THREE.DoubleSide, transparent: true, opacity: 0.85 }));
            plate.rotation.x = Math.PI / 2;
            plate.position.y = -0.45 + i * 0.9;
            plates.add(plate);
        }
    }
    sieve.position.x = 0.45;
    plates.position.x = 0.45;
    phloem.add(named(sieve, 'sieve_tube'), named(plates, 'sieve_plates'));
    const companion = new THREE.Group();
    for (let i = 0; i < 3; i++) {
        const c = sphere(0.08, C.companion);
        c.scale.set(1, 5, 1);
        c.position.set(0.72, -0.9 + i * 0.9, 0);
        const nucleus = sphere(0.035, 0x0d47a1);
        nucleus.position.set(0.72, -0.9 + i * 0.9, 0.06);
        companion.add(c, nucleus);
    }
    phloem.add(named(companion, 'companion_cells'));
    const parenchyma = cell(2.6, 0.16, 0xc5e1a5, 0.3);
    parenchyma.position.x = 1.05;
    phloem.add(named(parenchyma, 'phloem_parenchyma'));
    g.add(named(phloem, 'phloem'));
    // Moving particles: water up the vessel, sugar down the sieve tube (source above: a leaf).
    const water = new THREE.Group();
    const sugar = new THREE.Group();
    for (let i = 0; i < 8; i++) {
        water.add(sphere(0.045, C.water, 'glass'));
        sugar.add(new THREE.Mesh(new THREE.OctahedronGeometry(0.045), mat(C.sugar, 'tissue')));
    }
    g.add(named(water, 'water_flow'), named(sugar, 'sugar_flow'));
    const update = (v: number) => {
        const t = ((v % 1) + 1) % 1;
        water.children.forEach((w, i) => {
            const y = ((t + i / 8) % 1) * 2.6 - 1.3;
            w.position.set(-0.95, flowDirection('xylem', true) === 'up' ? y : -y, 0);
        });
        sugar.children.forEach((s, i) => {
            const y = ((t + i / 8) % 1) * 2.6 - 1.3;
            s.position.set(0.45, flowDirection('phloem', true) === 'down' ? -y : y, 0);
        });
    };
    update(p);
    return { group: g, update };
}

export type Set3Preset = 'endocrine' | 'ovary_section' | 'anther' | 'ovule' | 'flower_ls' | 'maize_grain' | 'male_reproductive' | 'xylem_phloem';

export const SET3: readonly Set3Preset[] = ['endocrine', 'ovary_section', 'anther', 'ovule', 'flower_ls', 'maize_grain', 'male_reproductive', 'xylem_phloem'];

/** How much each specimen is enlarged so it fills the stage like sets 1 and 2 (about 3 units across). */
const SIZE: Record<Set3Preset, number> = {
    endocrine: 1.5,
    ovary_section: 1.3,
    anther: 1.5,
    ovule: 1.5,
    flower_ls: 1.6,
    maize_grain: 1.35,
    male_reproductive: 1.65,
    xylem_phloem: 1.05,
};

/** Builds a set-3 specimen; "update" moves its one quantity, when it has one. */
export function buildSet3(preset: Set3Preset, value: number | undefined): { group: THREE.Group; update?: (v: number) => void } {
    const built = make(preset, value);
    const outer = new THREE.Group();
    built.group.scale.multiplyScalar(SIZE[preset]);
    outer.add(named(built.group, preset));
    return { group: outer, update: built.update };
}

function make(preset: Set3Preset, value: number | undefined): { group: THREE.Group; update?: (v: number) => void } {
    switch (preset) {
        case 'endocrine':
            return { group: endocrine() };
        case 'ovary_section':
            return ovarySection(value ?? 0);
        case 'anther':
            return { group: anther() };
        case 'ovule':
            return { group: ovule() };
        case 'flower_ls':
            return { group: flowerLs() };
        case 'maize_grain':
            return { group: maizeGrain() };
        case 'male_reproductive':
            return { group: maleSystem() };
        case 'xylem_phloem':
            return xylemPhloem(value ?? 0);
    }
}
