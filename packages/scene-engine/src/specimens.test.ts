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
