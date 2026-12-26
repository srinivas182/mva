/// <reference types="node" />
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { splitTerms } from './terms.ts';

test('glossary words are found whole, longest first, once each', () => {
  const terms = [
    { id: 1, term_en: 'field' },
    { id: 2, term_en: 'electric field' },
    { id: 3, term_en: 'focal length' },
    { id: 4, term_en: 'ion' },
  ];
  const s = splitTerms('The Electric field near a charge; the field lines and the focal length. Motion is not an ion.', terms);
  assert.deepEqual(
    s.filter((x) => x.term).map((x) => [x.text, x.term]),
    [
      ['Electric field', 2],
      ['field', 1],
      ['focal length', 3],
      ['ion', 4],
    ],
  );
  assert.equal(
    s.map((x) => x.text).join(''),
    'The Electric field near a charge; the field lines and the focal length. Motion is not an ion.',
  );
  assert.ok(!s.some((x) => x.text === 'ion' && x.term && s.indexOf(x) < 4)); // "Motion" is not "ion"
  assert.deepEqual(splitTerms('No words here', terms), [{ text: 'No words here' }]);
  assert.deepEqual(splitTerms('anything', []), [{ text: 'anything' }]);
});
