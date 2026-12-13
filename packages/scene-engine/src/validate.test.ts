import assert from 'node:assert/strict';
import { test } from 'node:test';
import { emptyScene } from './types.ts';
import { modelIds, validateScene } from './validate.ts';

test('an empty scene is valid', () => {
    assert.deepEqual(validateScene(emptyScene()), []);
});

test('problems are explained in plain words', () => {
    const doc = emptyScene(10);
    doc.objects.push({ id: 'a', kind: 'rays', optic: 'convex_lens', focalLength: 0, objectDistance: 20, objectHeight: 2, position: [0, 0, 0] });
    doc.events.push({ t: 12, action: 'show', target: 'missing' });
    const errors = validateScene(doc);
    assert.ok(errors.some((e) => e.includes('focal length')));
    assert.ok(errors.some((e) => e.includes('outside the scene')));
    assert.ok(errors.some((e) => e.includes('points at nothing')));
});

test('lists the library models used', () => {
    const doc = emptyScene();
    doc.objects.push({ id: 'm1', kind: 'model', modelId: 7, position: [0, 0, 0], rotation: [0, 0, 0], scale: 1 });
    doc.objects.push({ id: 'm2', kind: 'model', modelId: 7, position: [1, 0, 0], rotation: [0, 0, 0], scale: 1 });
    assert.deepEqual(modelIds(doc), [7]);
});
