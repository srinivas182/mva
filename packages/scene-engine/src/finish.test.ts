import assert from 'node:assert/strict';
import test from 'node:test';
import { glow, LOOKS, materialRole } from './finish.ts';

test('parts get a material role from their names', () => {
    assert.equal(materialRole('beaker_body'), 'glass');
    assert.equal(materialRole('Liebig condenser'), 'glass');
    assert.equal(materialRole('copper_coil'), 'metal');
    assert.equal(materialRole('left_ventricle'), 'tissue');
    assert.equal(materialRole('blood'), 'liquid');
    assert.equal(materialRole('mesh_0'), 'matte');
});

test('glass transmits light and metal reflects', () => {
    assert.ok((LOOKS.glass.transmission ?? 0) > 0.8);
    assert.equal(LOOKS.metal.metalness, 1);
    assert.equal(LOOKS.tissue.metalness, 0);
});

test('the focus glow breathes within its range', () => {
    for (let t = 0; t < 4; t += 0.1) {
        const g = glow(t);
        assert.ok(g >= 0.349 && g <= 0.751);
    }
});
