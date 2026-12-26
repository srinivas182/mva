import assert from 'node:assert/strict';
import test from 'node:test';
import { balanceLength, bundleLayout, screenPosition } from './specimens.ts';

test('plant sections follow the NCERT bundle arrangements', () => {
    assert.equal(bundleLayout('root_dicot').length, 4); // tetrarch xylem star
    assert.ok(bundleLayout('root_monocot').length > 6); // polyarch, around a pith
    const ring = bundleLayout('stem_dicot').map((b) => Math.hypot(b.x, b.y));
    assert.ok(Math.max(...ring) - Math.min(...ring) < 1e-9); // one ring
    const scattered = bundleLayout('stem_monocot').map((b) => Math.hypot(b.x, b.y));
    assert.ok(Math.max(...scattered) - Math.min(...scattered) > 0.4); // scattered, not a ring
    const outer = bundleLayout('stem_monocot').filter((b) => Math.hypot(b.x, b.y) > 0.6);
    const innerCount = bundleLayout('stem_monocot').length - outer.length;
    assert.ok(outer.length > innerCount); // more bundles near the edge
});

test('meter bridge balance and optical bench screen follow the formulas', () => {
    assert.equal(balanceLength(2, 3), 40);
    assert.equal(balanceLength(5, 5), 50);
    assert.equal(Math.round(screenPosition(20, 60)!), 30);
    assert.equal(screenPosition(20, 10), null); // inside F: no real image on a screen
});

test('set 2: the eye focuses, sound travels in order, chromosome types, sperm, phage', async () => {
    const { eyePower, earStage, EAR_PATH, centromereAt, SPERM_LENGTHS, sheathLength, buildSet2, SET2 } = await import('./specimens2.ts');
    assert.equal(Math.round(eyePower(1e9)), 40); // far: about 40 D
    assert.equal(Math.round(eyePower(25)), 44); // near point: about 44 D (accommodation adds 4 D)
    assert.ok(eyePower(10) > eyePower(25));
    assert.equal(earStage(0), 'pinna');
    assert.equal(earStage(1), 'auditory_nerve');
    const seen = Array.from({ length: 70 }, (_, i) => earStage(i / 69));
    assert.deepEqual([...new Set(seen)], [...EAR_PATH]); // every stage, in order
    assert.equal(centromereAt('metacentric'), 0.5);
    assert.ok(centromereAt('submetacentric') < 0.5 && centromereAt('acrocentric') < centromereAt('submetacentric'));
    assert.equal(centromereAt('telocentric'), 0);
    assert.ok(SPERM_LENGTHS.tail > 4 * (SPERM_LENGTHS.head + SPERM_LENGTHS.middle) / 2);
    assert.equal(sheathLength(0), 1);
    assert.equal(sheathLength(1), 0.5);
    for (const p of SET2) {
        const { group } = buildSet2(p, 0.5);
        assert.ok(group.children.length > 0, p);
        assert.ok(group.children.every((c) => c.name !== ''), `${p}: every part is named`);
    }
});

test('set 3: glands, follicle stages in order, the embryo sac, anther wall, flows, every part named', async () => {
    const { GLANDS, FOLLICLE_STAGES, follicleStage, EMBRYO_SAC, ANTHER_WALL, SPERM_PATH, flowDirection, buildSet3, SET3 } = await import('./specimens3.ts');
    assert.equal(GLANDS.length, 9);
    assert.equal(follicleStage(0), 'primary');
    assert.equal(follicleStage(1), 'corpus_luteum');
    const seen = Array.from({ length: 60 }, (_, i) => follicleStage(i / 59));
    assert.deepEqual([...new Set(seen)], [...FOLLICLE_STAGES]);
    assert.equal(EMBRYO_SAC.cells.length, 7);
    assert.equal(EMBRYO_SAC.nuclei, 8);
    assert.deepEqual([...ANTHER_WALL], ['epidermis', 'endothecium', 'middle_layers', 'tapetum']);
    assert.equal(SPERM_PATH[3], 'epididymis');
    assert.equal(flowDirection('xylem', true), 'up');
    assert.equal(flowDirection('phloem', true), 'down');
    assert.equal(flowDirection('phloem', false), 'up');
    for (const p of SET3) {
        const { group, update } = buildSet3(p, 0.5);
        assert.ok(group.children.length > 0, p);
        group.traverse((o) => {
            if ((o as { isMesh?: boolean }).isMesh && o.parent === group.children[0]) assert.ok(o.name !== '', `${p}: every part is named`);
        });
        update?.(0.9);
    }
});

test('set 4: impulse path, sliding filaments, mitosis order, base pairing, double fertilisation, every part named', async () => {
    const { NEURON_PATH, impulseAt, sarcomere, MITOSIS, mitosisStage, PAIR, TO_MRNA, DOUBLE_FERTILISATION, HEART_PATH, NEPHRON_PATH, buildSet4, SET4 } = await import('./specimens4.ts');
    assert.equal(impulseAt(0), 'dendrites');
    assert.equal(impulseAt(1), 'synapse');
    assert.deepEqual([...new Set(Array.from({ length: 60 }, (_, i) => impulseAt(i / 59)))], [...NEURON_PATH]);
    const rest = sarcomere(0);
    const tight = sarcomere(1);
    assert.equal(rest.aBand, tight.aBand); // the A band does not change
    assert.ok(tight.iBand < rest.iBand && tight.hZone < rest.hZone && tight.length < rest.length);
    assert.equal(tight.hZone, 0);
    assert.deepEqual([...new Set(Array.from({ length: 60 }, (_, i) => mitosisStage(i / 59)))], [...MITOSIS]);
    assert.equal(PAIR.A, 'T');
    assert.equal(TO_MRNA.A, 'U');
    assert.deepEqual(DOUBLE_FERTILISATION, { zygote: 2, endosperm: 3 });
    assert.equal(HEART_PATH[0], 'vena_cava');
    assert.equal(NEPHRON_PATH.at(-1), 'collecting_duct');
    for (const p of SET4) {
        const { group, update } = buildSet4(p, 0.5);
        assert.ok(group.children[0].children.length > 0, p);
        assert.ok(group.children[0].children.every((c) => c.name !== ''), `${p}: every part is named`);
        update?.(0.95);
        update?.(0.1);
    }
});
