/**
 * Sprint 22F: engine-built visuals, set 2 — the human eye (it focuses), the ear (a sound pulse
 * travels its path), a chromosome (four centromere positions), sperm (the tail beats), ovum,
 * blastocyst, a bacterium, a bacteriophage (it injects) and HIV. Every part is a named mesh, so
 * labels and highlights can point at it; the rules behind the motion are pure and tested.
 */
import * as THREE from 'three';
import { mat, named } from './specimens.ts';

// ---------- pure rules ----------

/** The eye's lens power (dioptres) to focus an object at `u` cm on the retina about 2.5 cm behind the lens. */
export function eyePower(u: number): number {
    const v = 2.5;
    return 100 * (1 / v + (Number.isFinite(u) && u > 0 ? 1 / u : 0));
}

/** Where a sound pulse is on its way through the ear, for progress 0–1. */
export const EAR_PATH = ['pinna', 'ear_canal', 'eardrum', 'ossicles', 'oval_window', 'cochlea', 'auditory_nerve'] as const;
export function earStage(p: number): (typeof EAR_PATH)[number] {
    const i = Math.min(EAR_PATH.length - 1, Math.max(0, Math.floor(Math.min(0.9999, Math.max(0, p)) * EAR_PATH.length)));
    return EAR_PATH[i];
}

/** Chromosome types by where the centromere sits (fraction of the length from the top). */
export const CHROMOSOME_TYPES = ['metacentric', 'submetacentric', 'acrocentric', 'telocentric'] as const;
export function centromereAt(type: (typeof CHROMOSOME_TYPES)[number]): number {
    return { metacentric: 0.5, submetacentric: 0.35, acrocentric: 0.12, telocentric: 0 }[type];
}

/** Human sperm proportions (micrometres): head, middle piece, tail. */
export const SPERM_LENGTHS = { head: 5, middle: 5, tail: 45 };

/** A bacteriophage's tail sheath shortens to about half as it injects its DNA (0 = resting, 1 = injected). */
export function sheathLength(p: number): number {
    return 1 - 0.5 * Math.min(1, Math.max(0, p));
}

// ---------- meshes ----------

const C = {
    sclera: 0xf4f1ea,
    cornea: 0xcfeef5,
    iris: 0x2f7d6d,
    lens: 0xe9f6ff,
    retina: 0xe57373,
    nerve: 0xf2c14e,
    choroid: 0x6d3b47,
    skin: 0xe2a77f,
    bone: 0xf1e6c8,
    drum: 0xf4b6a6,
    cochlea: 0xf28b82,
    canal: 0x9fd3c7,
    tube: 0xc5a3d9,
    pulse: 0xffd54f,
    chromatid: 0x7e57c2,
    centromere: 0xffb300,
    acrosome: 0x4fc3f7,
    head: 0x5c6bc0,
    mito: 0xff8a65,
    tail: 0xb0bec5,
    zona: 0xe1f5fe,
    corona: 0xffcc80,
    yolk: 0xfff3e0,
    polar: 0xffab91,
    tropho: 0x81c784,
    icm: 0x388e3c,
    capsule: 0xd1c4e9,
    wall: 0x43a047,
    membrane: 0xffca28,
    cytoplasm: 0xe8f5e9,
    dna: 0x1e88e5,
    plasmid: 0xe53935,
    ribosome: 0x6d4c41,
    flagellum: 0x8d6e63,
    phage: 0x90a4ae,
    phageDna: 0x26c6da,
    envelope: 0xffb74d,
    spike: 0x8e24aa,
    capsid: 0xef5350,
    rna: 0x42a5f5,
    enzyme: 0x66bb6a,
};

function tube(points: THREE.Vector3[], radius: number, color: number, segments = 64): THREE.Mesh {
    return new THREE.Mesh(new THREE.TubeGeometry(new THREE.CatmullRomCurve3(points), segments, radius, 12, false), mat(color, 'tissue'));
}

function eye(u: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const sclera = new THREE.Mesh(new THREE.SphereGeometry(1, 48, 32, 0.35, Math.PI * 2 - 0.7), mat(C.sclera, 'tissue', { side: THREE.DoubleSide }));
    sclera.rotation.y = Math.PI / 2;
    g.add(named(sclera, 'sclera'));
    const choroid = new THREE.Mesh(new THREE.SphereGeometry(0.97, 48, 32, 0.4, Math.PI * 2 - 0.8), mat(C.choroid, 'tissue', { side: THREE.BackSide }));
    choroid.rotation.y = Math.PI / 2;
    g.add(named(choroid, 'choroid'));
    const retina = new THREE.Mesh(new THREE.SphereGeometry(0.94, 48, 32, 0.6, Math.PI * 2 - 1.2, 0.35, Math.PI - 0.7), mat(C.retina, 'tissue', { side: THREE.BackSide }));
    retina.rotation.y = Math.PI / 2;
    g.add(named(retina, 'retina'));
    const cornea = new THREE.Mesh(new THREE.SphereGeometry(0.45, 32, 16, 0, Math.PI * 2, 0, 1.0), mat(C.cornea, 'glass'));
    cornea.rotation.z = -Math.PI / 2;
    cornea.position.x = 0.62;
    g.add(named(cornea, 'cornea'));
    const iris = new THREE.Mesh(new THREE.RingGeometry(0.16, 0.42, 48), mat(C.iris, 'tissue', { side: THREE.DoubleSide }));
    iris.rotation.y = Math.PI / 2;
    iris.position.x = 0.78;
    g.add(named(iris, 'iris'));
    const lens = new THREE.Mesh(new THREE.SphereGeometry(0.3, 40, 24), mat(C.lens, 'glass'));
    lens.position.x = 0.62;
    g.add(named(lens, 'lens'));
    const nerve = new THREE.Mesh(new THREE.CylinderGeometry(0.13, 0.15, 0.7, 24), mat(C.nerve, 'tissue'));
    nerve.rotation.z = Math.PI / 2;
    nerve.position.set(-1.25, -0.12, 0);
    g.add(named(nerve, 'optic_nerve'));
    const spot = new THREE.Mesh(new THREE.CircleGeometry(0.08, 24), mat(0xffee58, 'tissue', { side: THREE.DoubleSide }));
    spot.rotation.y = Math.PI / 2;
    spot.position.set(-0.93, 0.05, 0);
    g.add(named(spot, 'yellow_spot'));
    // Rays from the object meet on the retina: the lens fattens for near objects (accommodation).
    const rays = new THREE.Group();
    g.add(named(rays, 'light_rays'));
    const update = (v: number) => {
        const p = eyePower(v);
        lens.scale.set(0.42 + (p - 40) * 0.035, 1, 1);
        rays.clear();
        const spread = Number.isFinite(v) && v < 400 ? Math.min(0.32, 6 / v) : 0;
        for (const y of [-0.22, 0, 0.22]) {
            // Far objects send parallel rays; near ones send rays that spread from a point.
            const start = new THREE.Vector3(2.4, y * (1 - spread), 0);
            const mid = new THREE.Vector3(0.62, y, 0);
            const end = new THREE.Vector3(-0.92, 0.05, 0);
            const line = new THREE.Line(new THREE.BufferGeometry().setFromPoints([start, mid, end]), new THREE.LineBasicMaterial({ color: 0xfff59d }));
            rays.add(line);
        }
    };
    update(u);
    return { group: g, update };
}

function ear(p: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const pinna = new THREE.Mesh(new THREE.TorusGeometry(0.42, 0.12, 16, 40, Math.PI * 1.6), mat(C.skin, 'tissue'));
    pinna.position.set(-1.6, 0.2, 0);
    pinna.rotation.z = Math.PI / 2.4;
    g.add(named(pinna, 'pinna'));
    const canal = tube([new THREE.Vector3(-1.3, 0.1, 0), new THREE.Vector3(-0.9, 0.05, 0), new THREE.Vector3(-0.5, 0, 0)], 0.12, C.canal);
    g.add(named(canal, 'ear_canal'));
    const drum = new THREE.Mesh(new THREE.CircleGeometry(0.17, 32), mat(C.drum, 'tissue', { side: THREE.DoubleSide }));
    drum.rotation.y = Math.PI / 2.3;
    drum.position.set(-0.45, 0, 0);
    g.add(named(drum, 'eardrum'));
    const ossicles = new THREE.Group();
    const malleus = new THREE.Mesh(new THREE.CapsuleGeometry(0.04, 0.22, 6, 12), mat(C.bone, 'tissue'));
    malleus.position.set(-0.35, 0.08, 0);
    malleus.rotation.z = 0.4;
    const incus = new THREE.Mesh(new THREE.CapsuleGeometry(0.045, 0.14, 6, 12), mat(C.bone, 'tissue'));
    incus.position.set(-0.2, 0.14, 0);
    incus.rotation.z = -0.9;
    const stapes = new THREE.Mesh(new THREE.TorusGeometry(0.05, 0.015, 8, 20), mat(C.bone, 'tissue'));
    stapes.position.set(-0.06, 0.06, 0);
    ossicles.add(named(malleus, 'malleus'), named(incus, 'incus'), named(stapes, 'stapes'));
    g.add(named(ossicles, 'ossicles'));
    const oval = new THREE.Mesh(new THREE.CircleGeometry(0.05, 20), mat(0xffffff, 'tissue', { side: THREE.DoubleSide }));
    oval.rotation.y = Math.PI / 2;
    oval.position.set(0.02, 0.06, 0);
    g.add(named(oval, 'oval_window'));
    // Cochlea: a spiral tube of two and a half turns.
    const spiral: THREE.Vector3[] = [];
    for (let i = 0; i <= 80; i++) {
        const a = (i / 80) * Math.PI * 5;
        const r = 0.32 * (1 - i / 110);
        spiral.push(new THREE.Vector3(0.45 + r * Math.cos(a), -0.1 + r * Math.sin(a), (i / 80) * 0.25));
    }
    g.add(named(tube(spiral, 0.07, C.cochlea, 160), 'cochlea'));
    const canals = new THREE.Group();
    for (const [rx, ry] of [
        [0, 0],
        [Math.PI / 2, 0],
        [0, Math.PI / 2],
    ]) {
        const ring = new THREE.Mesh(new THREE.TorusGeometry(0.18, 0.025, 10, 40), mat(C.canal, 'tissue'));
        ring.rotation.set(rx, ry, 0);
        ring.position.set(0.25, 0.45, 0);
        canals.add(ring);
    }
    g.add(named(canals, 'semicircular_canals'));
    const nerve = tube([new THREE.Vector3(0.55, -0.1, 0.25), new THREE.Vector3(0.95, 0.05, 0.2), new THREE.Vector3(1.4, 0.15, 0.1)], 0.05, C.nerve);
    g.add(named(nerve, 'auditory_nerve'));
    const eustachian = tube([new THREE.Vector3(-0.25, -0.05, 0), new THREE.Vector3(-0.15, -0.45, 0.05), new THREE.Vector3(0.05, -0.8, 0.1)], 0.045, C.tube);
    g.add(named(eustachian, 'eustachian_tube'));
    // The sound pulse: a glowing bead that moves stage by stage.
    const pulse = new THREE.Mesh(new THREE.SphereGeometry(0.07, 16, 12), new THREE.MeshBasicMaterial({ color: C.pulse }));
    g.add(named(pulse, 'sound_pulse'));
    const at: Record<(typeof EAR_PATH)[number], [number, number, number]> = {
        pinna: [-1.55, 0.2, 0.15],
        ear_canal: [-0.9, 0.05, 0.15],
        eardrum: [-0.45, 0, 0.1],
        ossicles: [-0.2, 0.14, 0.1],
        oval_window: [0.02, 0.06, 0.08],
        cochlea: [0.45, -0.1, 0.3],
        auditory_nerve: [1.3, 0.14, 0.15],
    };
    const update = (v: number) => {
        const [x, y, z] = at[earStage(v)];
        pulse.position.set(x, y, z);
    };
    update(p);
    return { group: g, update };
}

function chromosome(type: number): { group: THREE.Group; update: (v: number) => void } {
    const holder = new THREE.Group();
    const build = (t: number) => {
        holder.clear();
        const kind = CHROMOSOME_TYPES[Math.min(3, Math.max(0, Math.round(t)))];
        const c = centromereAt(kind);
        const len = 1.6;
        const cy = len / 2 - c * len;
        for (const side of [-1, 1]) {
            const arm = (from: number, to: number, name: string) => {
                const h = Math.abs(to - from);
                if (h < 0.02) return;
                const m = new THREE.Mesh(new THREE.CapsuleGeometry(0.15, Math.max(0.01, h - 0.3), 8, 16), mat(C.chromatid, 'tissue'));
                m.position.set(side * 0.17, (from + to) / 2, 0);
                m.rotation.z = side * -0.06;
                holder.add(named(m, name));
            };
            arm(len / 2, cy, side < 0 ? 'chromatid_left_short_arm' : 'chromatid_right_short_arm');
            arm(cy, -len / 2, side < 0 ? 'chromatid_left_long_arm' : 'chromatid_right_long_arm');
        }
        const cen = new THREE.Mesh(new THREE.SphereGeometry(0.12, 24, 16), mat(C.centromere, 'tissue'));
        cen.scale.set(1.8, 0.8, 1);
        cen.position.y = cy;
        holder.add(named(cen, 'centromere'));
        for (const side of [-1, 1]) {
            const k = new THREE.Mesh(new THREE.BoxGeometry(0.05, 0.12, 0.12), mat(0xff7043, 'tissue'));
            k.position.set(side * 0.33, cy, 0);
            holder.add(named(k, side < 0 ? 'kinetochore_left' : 'kinetochore_right'));
        }
    };
    build(type);
    return { group: holder, update: build };
}

function sperm(phase: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const scale = 2.6 / (SPERM_LENGTHS.head + SPERM_LENGTHS.middle + SPERM_LENGTHS.tail);
    const headLen = SPERM_LENGTHS.head * scale;
    const midLen = SPERM_LENGTHS.middle * scale;
    const tailLen = SPERM_LENGTHS.tail * scale;
    const x0 = -1.3;
    const head = new THREE.Mesh(new THREE.SphereGeometry(0.5, 32, 24), mat(C.head, 'tissue'));
    head.scale.set(headLen * 1.1, 0.24, 0.16);
    head.position.x = x0 + headLen / 2;
    g.add(named(head, 'nucleus'));
    const acro = new THREE.Mesh(new THREE.SphereGeometry(0.5, 32, 16, 0, Math.PI * 2, 0, Math.PI / 2.2), mat(C.acrosome, 'tissue', { transparent: true, opacity: 0.85 }));
    acro.scale.set(0.11, headLen * 0.65, 0.14);
    acro.rotation.z = Math.PI / 2;
    acro.position.x = x0 + 0.02;
    g.add(named(acro, 'acrosome'));
    const neck = new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.035, 0.04, 16), mat(0x9575cd, 'tissue'));
    neck.rotation.z = Math.PI / 2;
    neck.position.x = x0 + headLen + 0.02;
    g.add(named(neck, 'neck'));
    const middle = new THREE.Group();
    const core = new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.03, midLen, 16), mat(C.tail, 'tissue'));
    core.rotation.z = Math.PI / 2;
    middle.add(core);
    for (let i = 0; i < 14; i++) {
        const m = new THREE.Mesh(new THREE.TorusGeometry(0.045, 0.014, 8, 16), mat(C.mito, 'tissue'));
        m.rotation.y = Math.PI / 2 + 0.3;
        m.position.x = -midLen / 2 + (i + 0.5) * (midLen / 14);
        middle.add(m);
    }
    middle.position.x = x0 + headLen + 0.04 + midLen / 2;
    g.add(named(middle, 'middle_piece'));
    const tailHolder = new THREE.Group();
    g.add(named(tailHolder, 'tail'));
    const start = x0 + headLen + 0.04 + midLen;
    const update = (v: number) => {
        tailHolder.clear();
        const pts: THREE.Vector3[] = [];
        for (let i = 0; i <= 40; i++) {
            const s = i / 40;
            pts.push(new THREE.Vector3(start + s * tailLen, 0.12 * s * Math.sin(s * Math.PI * 3 - v * Math.PI * 2), 0));
        }
        tailHolder.add(tube(pts, 0.024, C.tail, 80));
    };
    update(phase);
    return { group: g, update };
}

function ovum(): THREE.Group {
    const g = new THREE.Group();
    const corona = new THREE.Group();
    for (let i = 0; i < 70; i++) {
        const a = i * 2.39996;
        const y = 1 - (i / 69) * 2;
        const r = Math.sqrt(1 - y * y);
        const cell = new THREE.Mesh(new THREE.SphereGeometry(0.09, 12, 8), mat(C.corona, 'tissue'));
        cell.position.set(1.12 * r * Math.cos(a), 1.12 * y, 1.12 * r * Math.sin(a) * 0.4);
        corona.add(cell);
    }
    g.add(named(corona, 'corona_radiata'));
    const zona = new THREE.Mesh(new THREE.SphereGeometry(0.98, 48, 32), mat(C.zona, 'glass', { transparent: true, opacity: 0.35, depthWrite: false }));
    g.add(named(zona, 'zona_pellucida'));
    const cell = new THREE.Mesh(new THREE.SphereGeometry(0.8, 48, 32), mat(C.yolk, 'tissue'));
    g.add(named(cell, 'cytoplasm'));
    const membrane = new THREE.Mesh(new THREE.SphereGeometry(0.81, 48, 32), mat(0xffe082, 'tissue', { transparent: true, opacity: 0.25, depthWrite: false }));
    g.add(named(membrane, 'plasma_membrane'));
    const nucleus = new THREE.Mesh(new THREE.SphereGeometry(0.2, 24, 16), mat(0x7e57c2, 'tissue'));
    nucleus.position.set(-0.2, 0.15, 0.55);
    g.add(named(nucleus, 'nucleus'));
    const polar = new THREE.Mesh(new THREE.SphereGeometry(0.12, 20, 14), mat(C.polar, 'tissue'));
    polar.position.set(0.55, 0.62, 0.1);
    g.add(named(polar, 'first_polar_body'));
    return g;
}

function blastocyst(): THREE.Group {
    const g = new THREE.Group();
    const ring = 26;
    for (let i = 0; i < ring; i++) {
        const a = (i / ring) * Math.PI * 2;
        const c = new THREE.Mesh(new THREE.BoxGeometry(0.22, 0.12, 0.5), mat(C.tropho, 'tissue'));
        c.position.set(0.95 * Math.cos(a), 0.95 * Math.sin(a), 0);
        c.rotation.z = a + Math.PI / 2;
        g.add(named(c, 'trophoblast'));
    }
    const icm = new THREE.Group();
    for (let i = 0; i < 9; i++) {
        const c = new THREE.Mesh(new THREE.SphereGeometry(0.13, 16, 12), mat(C.icm, 'tissue'));
        c.position.set(-0.3 + (i % 3) * 0.24, 0.62 - Math.floor(i / 3) * 0.17, ((i * 7) % 3) * 0.08 - 0.08);
        icm.add(c);
    }
    g.add(named(icm, 'inner_cell_mass'));
    const cavity = new THREE.Mesh(new THREE.CircleGeometry(0.85, 48), mat(0xe3f2fd, 'liquid', { transparent: true, opacity: 0.45, side: THREE.DoubleSide }));
    cavity.position.z = -0.05;
    g.add(named(cavity, 'blastocoel'));
    const zona = new THREE.Mesh(new THREE.TorusGeometry(1.12, 0.04, 12, 80), mat(C.zona, 'glass'));
    g.add(named(zona, 'zona_pellucida'));
    g.rotation.y = 0.6; // the section faces the camera
    return g;
}

function bacterium(): THREE.Group {
    const g = new THREE.Group();
    const capsule = new THREE.Mesh(new THREE.CapsuleGeometry(0.55, 1.5, 12, 32), mat(C.capsule, 'tissue', { transparent: true, opacity: 0.25, depthWrite: false }));
    capsule.rotation.z = Math.PI / 2;
    g.add(named(capsule, 'capsule'));
    const wall = new THREE.Mesh(new THREE.CapsuleGeometry(0.47, 1.5, 12, 32), mat(C.wall, 'tissue', { transparent: true, opacity: 0.45, depthWrite: false }));
    wall.rotation.z = Math.PI / 2;
    g.add(named(wall, 'cell_wall'));
    const membrane = new THREE.Mesh(new THREE.CapsuleGeometry(0.42, 1.5, 12, 32), mat(C.membrane, 'tissue', { transparent: true, opacity: 0.4, depthWrite: false }));
    membrane.rotation.z = Math.PI / 2;
    g.add(named(membrane, 'plasma_membrane'));
    const dna: THREE.Vector3[] = [];
    for (let i = 0; i <= 120; i++) {
        const a = i * 0.45;
        dna.push(new THREE.Vector3(-0.5 + (i / 120) * 1.0 + 0.12 * Math.sin(a * 1.3), 0.18 * Math.sin(a), 0.18 * Math.cos(a)));
    }
    g.add(named(tube(dna, 0.018, C.dna, 300), 'nucleoid'));
    const plasmid = new THREE.Mesh(new THREE.TorusGeometry(0.1, 0.015, 8, 32), mat(C.plasmid, 'tissue'));
    plasmid.position.set(0.75, -0.18, 0.1);
    g.add(named(plasmid, 'plasmid'));
    const ribosomes = new THREE.Group();
    for (let i = 0; i < 60; i++) {
        const a = i * 2.4;
        const r = new THREE.Mesh(new THREE.SphereGeometry(0.022, 8, 6), mat(C.ribosome, 'tissue'));
        r.position.set(-1.0 + ((i * 37) % 100) / 50, 0.3 * Math.sin(a), 0.3 * Math.cos(a));
        ribosomes.add(r);
    }
    g.add(named(ribosomes, 'ribosomes'));
    const meso = new THREE.Mesh(new THREE.TorusKnotGeometry(0.08, 0.02, 48, 8), mat(C.membrane, 'tissue'));
    meso.position.set(-0.8, 0.28, 0.05);
    g.add(named(meso, 'mesosome'));
    const flagellum = tube(
        Array.from({ length: 30 }, (_, i) => new THREE.Vector3(1.3 + i * 0.05, 0.08 * Math.sin(i * 0.7), 0)),
        0.014,
        C.flagellum,
    );
    g.add(named(flagellum, 'flagellum'));
    const pili = new THREE.Group();
    for (let i = 0; i < 16; i++) {
        const a = (i / 16) * Math.PI * 2;
        const x = -0.9 + (i % 8) * 0.25;
        const p = new THREE.Mesh(new THREE.CylinderGeometry(0.006, 0.006, 0.16, 6), mat(C.flagellum, 'tissue'));
        p.position.set(x, 0.6 * Math.cos(a), 0.6 * Math.sin(a));
        p.lookAt(new THREE.Vector3(x, 2 * Math.cos(a), 2 * Math.sin(a)));
        p.rotateX(Math.PI / 2);
        pili.add(p);
    }
    g.add(named(pili, 'pili'));
    return g;
}

function phage(p: number): { group: THREE.Group; update: (v: number) => void } {
    const g = new THREE.Group();
    const head = new THREE.Mesh(new THREE.IcosahedronGeometry(0.42, 0), mat(C.phage, 'metal', { flatShading: true }));
    head.scale.set(1, 1.35, 1);
    g.add(named(head, 'head_capsid'));
    const dna: THREE.Vector3[] = [];
    for (let i = 0; i <= 90; i++) {
        const a = i * 0.6;
        dna.push(new THREE.Vector3(0.2 * Math.cos(a) * (1 - i / 160), 1.0 + 0.4 * Math.sin(i * 0.11) - 0.2, 0.2 * Math.sin(a)));
    }
    const dnaMesh = tube(dna, 0.02, C.phageDna, 200);
    dnaMesh.position.y = -1.0;
    g.add(named(dnaMesh, 'dna'));
    const collar = new THREE.Mesh(new THREE.CylinderGeometry(0.14, 0.14, 0.06, 24), mat(C.phage, 'metal'));
    g.add(named(collar, 'collar'));
    const sheath = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.09, 1, 24, 10), mat(0xb0bec5, 'metal'));
    g.add(named(sheath, 'tail_sheath'));
    const core = new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.035, 1, 12), mat(0x78909c, 'metal'));
    g.add(named(core, 'tail_core'));
    const plate = new THREE.Mesh(new THREE.CylinderGeometry(0.2, 0.2, 0.06, 6), mat(C.phage, 'metal'));
    g.add(named(plate, 'base_plate'));
    const fibres = new THREE.Group();
    g.add(named(fibres, 'tail_fibres'));
    const update = (v: number) => {
        const L = 0.8 * sheathLength(v);
        const top = -0.58;
        collar.position.y = top;
        sheath.scale.set(1 + 0.4 * Math.min(1, Math.max(0, v)), L, 1 + 0.4 * Math.min(1, Math.max(0, v)));
        sheath.position.y = top - 0.03 - L / 2;
        const coreLen = 0.8;
        core.scale.y = coreLen;
        core.position.y = top - 0.03 - coreLen / 2 + (0.8 - L) * 0; // the core stays; the sheath slides up it
        plate.position.y = top - 0.06 - coreLen;
        dnaMesh.visible = v < 0.95;
        fibres.clear();
        for (let i = 0; i < 6; i++) {
            const a = (i / 6) * Math.PI * 2;
            const y = plate.position.y;
            const knee = new THREE.Vector3(0.45 * Math.cos(a), y + 0.05, 0.45 * Math.sin(a));
            const foot = new THREE.Vector3(0.6 * Math.cos(a), y - 0.4, 0.6 * Math.sin(a));
            fibres.add(tube([new THREE.Vector3(0.18 * Math.cos(a), y, 0.18 * Math.sin(a)), knee, foot], 0.015, 0x90a4ae, 24));
        }
    };
    update(p);
    g.position.y = 0.5;
    return { group: g, update };
}

function hiv(): THREE.Group {
    const g = new THREE.Group();
    const env = new THREE.Mesh(new THREE.SphereGeometry(0.9, 48, 32), mat(C.envelope, 'tissue', { transparent: true, opacity: 0.55, depthWrite: false }));
    g.add(named(env, 'lipid_envelope'));
    const spikes = new THREE.Group();
    for (let i = 0; i < 48; i++) {
        const y = 1 - (i / 47) * 2;
        const r = Math.sqrt(1 - y * y);
        const a = i * 2.39996;
        const dir = new THREE.Vector3(r * Math.cos(a), y, r * Math.sin(a));
        const stalk = new THREE.Mesh(new THREE.CylinderGeometry(0.015, 0.015, 0.14, 6), mat(0x6a1b9a, 'tissue'));
        const knob = new THREE.Mesh(new THREE.SphereGeometry(0.05, 10, 8), mat(C.spike, 'tissue'));
        stalk.position.copy(dir.clone().multiplyScalar(0.97));
        stalk.lookAt(dir.clone().multiplyScalar(2));
        stalk.rotateX(Math.PI / 2);
        knob.position.copy(dir.clone().multiplyScalar(1.06));
        spikes.add(stalk, knob);
    }
    g.add(named(spikes, 'gp120_spikes'));
    const matrix = new THREE.Mesh(new THREE.SphereGeometry(0.8, 40, 24), mat(0xffe0b2, 'tissue', { transparent: true, opacity: 0.3, depthWrite: false }));
    g.add(named(matrix, 'matrix_protein'));
    const capsid = new THREE.Mesh(new THREE.ConeGeometry(0.28, 0.9, 6, 1, true), mat(C.capsid, 'tissue', { side: THREE.DoubleSide, flatShading: true }));
    capsid.rotation.z = 0.5;
    g.add(named(capsid, 'capsid'));
    for (const [dx, name] of [
        [-0.04, 'rna_strand_1'],
        [0.04, 'rna_strand_2'],
    ] as const) {
        const pts = Array.from({ length: 30 }, (_, i) => new THREE.Vector3(dx + 0.05 * Math.sin(i * 0.8), -0.3 + i * 0.022, 0.05 * Math.cos(i * 0.8)));
        const s = tube(pts, 0.012, C.rna, 60);
        s.rotation.z = 0.5;
        g.add(named(s, name));
    }
    const rt = new THREE.Group();
    for (const [x, y] of [
        [0.05, 0.1],
        [-0.06, -0.05],
    ]) {
        const e = new THREE.Mesh(new THREE.DodecahedronGeometry(0.045, 0), mat(C.enzyme, 'tissue'));
        e.position.set(x, y, 0.06);
        rt.add(e);
    }
    g.add(named(rt, 'reverse_transcriptase'));
    return g;
}

export type Set2Preset = 'eye' | 'ear' | 'chromosome' | 'sperm' | 'ovum' | 'blastocyst' | 'bacterium' | 'bacteriophage' | 'hiv';

export const SET2: readonly Set2Preset[] = ['eye', 'ear', 'chromosome', 'sperm', 'ovum', 'blastocyst', 'bacterium', 'bacteriophage', 'hiv'];

/** How much each specimen is enlarged so it fills the stage like set 1 (about 3 units across). */
const SIZE: Record<Set2Preset, number> = { eye: 1.35, ear: 1.45, chromosome: 1.7, sperm: 1.6, ovum: 1.3, blastocyst: 1.3, bacterium: 1.3, bacteriophage: 1.45, hiv: 1.45 };

/** Builds a set-2 specimen; "update" moves its one quantity, when it has one. */
export function buildSet2(preset: Set2Preset, value: number | undefined): { group: THREE.Group; update?: (v: number) => void } {
    const built = make(preset, value);
    const outer = new THREE.Group();
    built.group.scale.multiplyScalar(SIZE[preset]);
    outer.add(named(built.group, preset));
    return { group: outer, update: built.update };
}

function make(preset: Set2Preset, value: number | undefined): { group: THREE.Group; update?: (v: number) => void } {
    switch (preset) {
        case 'eye':
            return eye(value ?? Infinity);
        case 'ear':
            return ear(value ?? 0);
        case 'chromosome':
            return chromosome(value ?? 0);
        case 'sperm':
            return sperm(value ?? 0);
        case 'ovum':
            return { group: ovum() };
        case 'blastocyst':
            return { group: blastocyst() };
        case 'bacterium':
            return { group: bacterium() };
        case 'bacteriophage':
            return phage(value ?? 0);
        case 'hiv':
            return { group: hiv() };
    }
}
