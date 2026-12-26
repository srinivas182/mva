/// <reference types="node" />
/**
 * Sprint 24F: accessibility checks that keep holding as screens are added.
 * - Every pressable tells a screen reader what it is (accessibilityRole), or is marked decorative.
 * - No text refuses to grow with the phone's font size.
 * - The brand's text colours meet WCAG AA contrast (4.5:1 body, 3:1 large text and icons).
 */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { test } from 'node:test';
import { colors } from '../../../../packages/shared/src/tokens.ts';

const root = new URL('../', import.meta.url).pathname;

function files(dir: string): string[] {
  return readdirSync(dir).flatMap((n) => {
    const p = join(dir, n);
    return statSync(p).isDirectory() ? files(p) : p.endsWith('.tsx') ? [p] : [];
  });
}

/** The attributes of a JSX opening tag, read up to its closing ">" (braces counted, so arrow functions are fine). */
function openingTags(src: string, tag: string): { attrs: string; line: number }[] {
  const out: { attrs: string; line: number }[] = [];
  const re = new RegExp(`<${tag}\\b`, 'g');
  for (let m = re.exec(src); m; m = re.exec(src)) {
    let depth = 0;
    let i = m.index + m[0].length;
    for (; i < src.length; i++) {
      const c = src[i];
      if (c === '{') depth++;
      else if (c === '}') depth--;
      else if (c === '>' && depth === 0) break;
    }
    out.push({ attrs: src.slice(m.index, i), line: src.slice(0, m.index).split('\n').length });
  }
  return out;
}

test('every pressable has a role for screen readers, and text can grow', () => {
  const missing: string[] = [];
  for (const f of files(root)) {
    const src = readFileSync(f, 'utf8');
    assert.ok(!src.includes('allowFontScaling={false}'), `${f}: text must grow with the phone's font size`);
    for (const { attrs, line } of openingTags(src, 'Pressable')) {
      if (!/accessibilityRole=|accessible=\{false\}|importantForAccessibility="no-hide-descendants"/.test(attrs))
        missing.push(`${f.replace(root, '')}:${line}`);
    }
  }
  assert.deepEqual(missing, []);
});

function luminance(hex: string): number {
  const [r, g, b] = [1, 3, 5]
    .map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
    .map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function contrast(a: string, b: string): number {
  const [x, y] = [luminance(a), luminance(b)].sort((p, q) => q - p);
  return (x + 0.05) / (y + 0.05);
}

test('brand text colours meet WCAG AA', () => {
  const body: [string, string, string][] = [
    ['text on surface', colors.text, colors.surface],
    ['text on mist', colors.text, colors.background],
    ['muted text on surface', colors.textMuted, colors.surface],
    ['muted text on mist', colors.textMuted, colors.background],
    ['teal links on surface', colors.primary, colors.surface],
    ['teal links on mist', colors.primary, colors.background],
    ['white on teal buttons', '#FFFFFF', colors.primary],
    ['ink on gold buttons', colors.primaryDeep, colors.gold],
    ['white on deep ink', '#FFFFFF', colors.primaryDeep],
    ['gold on deep ink', colors.gold, colors.primaryDeep],
    ['small grey notes on white', '#5B6B73', '#FFFFFF'],
    ['danger text on white', colors.danger, '#FFFFFF'],
  ];
  for (const [name, fg, bg] of body) assert.ok(contrast(fg, bg) >= 4.5, `${name}: ${contrast(fg, bg).toFixed(2)}:1`);
  // Large text, borders that carry meaning, and icons: 3:1.
  for (const [name, fg, bg] of [
    ['success tick on white', colors.success, '#FFFFFF'],
    ['lagoon on deep ink', colors.lagoon, colors.primaryDeep],
  ] as [string, string, string][])
    assert.ok(contrast(fg, bg) >= 3, `${name}: ${contrast(fg, bg).toFixed(2)}:1`);
});
