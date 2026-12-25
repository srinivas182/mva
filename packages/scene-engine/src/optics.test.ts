import assert from 'node:assert/strict';
import { test } from 'node:test';
import { imageOf, rayDiagram, raysToOptic } from './optics.ts';

const close = (a: number, b: number) => assert.ok(Math.abs(a - b) < 1e-6, `${a} ≈ ${b}`);

test('convex lens, object at 2F: real, inverted, same size at 2F', () => {
    const d = rayDiagram('convex_lens', 10, 20, 2);
    close(d.v, 20);
    close(d.magnification, -1);
    assert.equal(d.real, true);
    assert.equal(d.upright, false);
});

test('convex lens, object inside F: virtual, upright, magnified (magnifying glass)', () => {
    const d = rayDiagram('convex_lens', 10, 5, 1);
    close(d.v, -10);
    close(d.magnification, 2);
    assert.equal(d.real, false);
    assert.ok(d.rays.every((r) => r.virtual), 'virtual rays are traced back to the image');
});

test('concave lens always gives a virtual, upright, diminished image', () => {
    const d = rayDiagram('concave_lens', 10, 30, 3);
    close(d.v, -7.5);
    close(d.magnification, 0.25);
    assert.equal(d.real, false);
});

test('concave mirror beyond C: real, inverted, diminished, in front of the mirror', () => {
    const d = rayDiagram('concave_mirror', 10, 30, 2);
    close(d.v, -15);
    close(d.magnification, -0.5);
    assert.equal(d.real, true);
});

test('convex mirror: virtual, upright, diminished, behind the mirror', () => {
    const d = rayDiagram('convex_mirror', 10, 10, 2);
    close(d.v, 5);
    close(d.magnification, 0.5);
    assert.equal(d.real, false);
});

test('object at the focus forms no image', () => {
    assert.equal(imageOf('convex_lens', 10, 10).atInfinity, true);
    assert.equal(rayDiagram('concave_mirror', 10, 10, 1).atInfinity, true);
});

test('for a real image, every ray passes through the image tip', () => {
    const d = rayDiagram('convex_lens', 10, 30, 2);
    for (const ray of d.rays) {
        const [a, b] = ray.points.slice(-2);
        const y = a[1] + ((d.v - a[0]) / (b[0] - a[0])) * (b[1] - a[1]);
        close(y, d.imageHeight);
    }
});

test('problem scenes stop rays at the optic so the image is not given away', () => {
    const d = rayDiagram('convex_lens', 10, 30, 3);
    for (const ray of d.rays) {
        const cut = raysToOptic(ray.points);
        assert.ok(cut.length >= 2);
        assert.ok(cut.every(([x]) => x <= 0));
        assert.equal(cut[cut.length - 1][0], 0);
    }
});
