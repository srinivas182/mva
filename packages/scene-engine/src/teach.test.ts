import assert from 'node:assert/strict';
import { test } from 'node:test';
import { contrast, evalExpr, exprProblem, mathPieces, mathRuns, PALETTE, revealed, samplePath, STAGE, stageColours } from './teach.ts';
import { stateAt } from './timeline.ts';
import type { SceneDoc } from './types.ts';
import { validateScene } from './validate.ts';

test('formulas become runs with powers, subscripts, symbols and fractions', () => {
    assert.deepEqual(mathRuns('v^2 = u^2 + 2gh'), [
        { text: 'v', shift: 'none' }, { text: '2', shift: 'sup' }, { text: ' = u', shift: 'none' }, { text: '2', shift: 'sup' }, { text: ' + 2gh', shift: 'none' },
    ]);
    assert.deepEqual(mathRuns('v_{0} \\times \\lambda'), [{ text: 'v', shift: 'none' }, { text: '0', shift: 'sub' }, { text: ' × λ', shift: 'none' }]);
    assert.equal(mathRuns('\\sqrt{2gh}')[0].text, '√(2gh)');
    const p = mathPieces('\\frac{1}{v} - \\frac{1}{u} = \\frac{1}{f}');
    assert.deepEqual(p.map((x) => x.kind), ['frac', 'runs', 'frac', 'runs', 'frac']);
});

test('the evaluator is safe and right', () => {
    assert.equal(evalExpr('2^3^2', {}), 512);
    assert.equal(evalExpr('-x^2', { x: 3 }), -9);
    assert.equal(evalExpr('k*x + 1', { k: 2, x: 4 }), 9);
    assert.ok(Math.abs(evalExpr('sin(pi/2)', {}) - 1) < 1e-12);
    for (const bad of ['alert(1)', 'x;y', '2 +', 'constructor', '`ls`']) assert.throws(() => evalExpr(bad, { x: 1 }));
    assert.equal(exprProblem('1/x', {}), null);
    assert.match(exprProblem('foo(x)', {}) ?? '', /Unknown name/);
});

test('graphs break where the function is undefined', () => {
    const paths = samplePath('1/x', [-2, 2], [-5, 5], {}, 40);
    assert.ok(paths.length >= 2);
    assert.equal(samplePath('sqrt(x)', [-1, 1], [0, 2], {}, 20).length, 1);
});

const doc: SceneDoc = {
    version: 1, duration: 20, background: '#fff', camera: 'front',
    objects: [
        { id: 'b', kind: 'board', position: [0, 1, 0], width: 4, title: 'Lens formula', steps: [{ t: 1, text: '\\frac{1}{v} - \\frac{1}{u} = \\frac{1}{f}', math: true }, { t: 5, text: 'u = -30 cm' }] },
        { id: 's', kind: 'slide', position: [0, 1, 0], width: 4, title: 'Remember', bullets: [{ t: 2, text: 'u is negative' }] },
        { id: 'e', kind: 'equation', position: [0, 0, 0], tex: 'P = \\frac{1}{f}', size: 1 },
        { id: 'g', kind: 'graph', position: [0, 0, 0], width: 3, height: 2, x: [0, 5], y: [0, 25], expr: 'k*x^2', param: { name: 'k', value: 1 } },
    ],
    events: [{ t: 10, action: 'set', target: 'g', value: 3, duration: 2 }],
};

test('teaching scenes validate, reveal in time and move a graph', () => {
    assert.deepEqual(validateScene(doc), []);
    assert.equal(revealed((doc.objects[0] as { steps: { t: number }[] }).steps, 4).length, 1);
    assert.equal(stateAt(doc, 0).objects.g.param, 1);
    assert.equal(stateAt(doc, 13).objects.g.param, 3);
    const bad = structuredClone(doc);
    (bad.objects[3] as { expr: string }).expr = 'boom(x)';
    (bad.objects[0] as { steps: unknown[] }).steps = [];
    bad.events.push({ t: 3, action: 'set', target: 'b', value: 2 });
    const errors = validateScene(bad);
    assert.ok(errors.some((e) => e.includes('Board "b"')));
    assert.ok(errors.some((e) => e.includes('Graph "g"')));
    assert.ok(errors.some((e) => e.includes('"set"')));
});

test('scene colours reach AA contrast on both ends of the stage', () => {
    const colours = [PALETTE.label, PALETTE.axis, PALETTE.optic, PALETTE.object, PALETTE.image, PALETTE.virtual, ...PALETTE.rays];
    for (const c of colours) {
        assert.ok(contrast(c, STAGE.top) >= 4.5, `${c} on ${STAGE.top}: ${contrast(c, STAGE.top).toFixed(2)}`);
        assert.ok(contrast(c, STAGE.bottom) >= 4.5, `${c} on ${STAGE.bottom}: ${contrast(c, STAGE.bottom).toFixed(2)}`);
    }
});

test('pale backgrounds from older scenes are drawn on the brand stage', () => {
    assert.deepEqual(stageColours('#eef3f4'), { top: STAGE.top, bottom: STAGE.bottom });
    assert.equal(stageColours('#071A24').top, '#071A24');
    assert.equal(Math.round(contrast('#ffffff', '#000000')), 21);
});
