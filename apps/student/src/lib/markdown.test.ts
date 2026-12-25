import assert from 'node:assert/strict';
import { test } from 'node:test';
import { parseMarkdown } from './markdown.ts';

test('notes markdown becomes headings, paragraphs and lists with bold and code', () => {
  const b = parseMarkdown('## Thin lens\nA convex lens **converges**\nlight.\n\n- u is `negative`\n1. Draw rays');
  assert.equal(b.length, 4);
  assert.deepEqual(b[0], { kind: 'heading', level: 2, parts: [{ text: 'Thin lens' }] });
  assert.deepEqual(b[1].parts, [{ text: 'A convex lens ' }, { text: 'converges', bold: true }, { text: ' light.' }]);
  assert.deepEqual(b[2], { kind: 'bullet', ordered: false, n: 0, parts: [{ text: 'u is ' }, { text: 'negative', code: true }] });
  assert.equal(b[3].kind === 'bullet' && b[3].ordered && b[3].n, 1);
});

test('HTML, links and images never come through', () => {
  const b = parseMarkdown('Read <script>alert(1)</script>[this](javascript:x) ![pic](http://x/y.png) now');
  assert.equal(b[0].parts.map((p) => p.text).join(''), 'Read alert(1)this pic now');
});
