import assert from 'node:assert/strict';
import { test } from 'node:test';
import { durationForNarration, stateAt } from './timeline.ts';
import type { SceneDoc } from './types.ts';

const doc: SceneDoc = {
    version: 1,
    duration: 10,
    background: '#fff',
    camera: 'front',
    objects: [
        { id: 'lens', kind: 'model', modelId: 1, position: [0, 0, 0], rotation: [0, 0, 0], scale: 1 },
        { id: 'label', kind: 'label', text: 'Principal axis', position: [1, 1, 0], target: { object: 'lens' } },
    ],
    events: [
        { t: 2, action: 'show', target: 'label' },
        { t: 3, action: 'move', target: 'lens', to: [2, 0, 0], duration: 2 },
        { t: 4, action: 'highlight', target: 'lens', part: 'Lens', color: '#f2b233' },
        { t: 6, action: 'camera', preset: 'close_up', duration: 1 },
        { t: 8, action: 'highlight', target: 'lens', part: 'Lens', color: null },
    ],
};

test('an object shown later starts hidden and fades in', () => {
    assert.equal(stateAt(doc, 0).objects.label.visible, false);
    assert.equal(stateAt(doc, 2.2).objects.label.visible, true);
    assert.ok(stateAt(doc, 2.2).objects.label.opacity < 1);
    assert.equal(stateAt(doc, 3).objects.label.opacity, 1);
});

test('moves interpolate smoothly and finish at the target', () => {
    assert.deepEqual(stateAt(doc, 2).objects.lens.position, [0, 0, 0]);
    const mid = stateAt(doc, 4).objects.lens.position!;
    assert.ok(mid[0] > 0.9 && mid[0] < 1.1);
    assert.deepEqual(stateAt(doc, 9).objects.lens.position, [2, 0, 0]);
});

test('highlights switch on and off', () => {
    assert.deepEqual(stateAt(doc, 5).objects.lens.highlights, { Lens: '#f2b233' });
    assert.deepEqual(stateAt(doc, 9).objects.lens.highlights, {});
});

test('camera moves to a preset', () => {
    assert.deepEqual(stateAt(doc, 0).camera.position, [0, 1.2, 8]);
    assert.deepEqual(stateAt(doc, 7.5).camera.position, [0, 0.9, 3.5]);
});

test('narration length sets a sensible duration', () => {
    assert.equal(durationForNarration('word '.repeat(24)), 11);
    assert.equal(durationForNarration('Hi'), 6);
});
