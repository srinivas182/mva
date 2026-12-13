// Sprint 8D: fails CI when the Android app's code or built-in assets grow past the budget in
// packages/shared/src/budgets.ts. Run after `expo export -p android --output-dir <dir>`.
import { readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { appBudgets } from '../../../packages/shared/src/budgets.ts';

const dir = process.argv[2] ?? 'dist-android';
const size = (p) => (statSync(p).isDirectory() ? readdirSync(p).reduce((n, f) => n + size(join(p, f)), 0) : statSync(p).size);
const jsDir = join(dir, '_expo/static/js/android');
const js = readdirSync(jsDir)
  .filter((f) => f.endsWith('.hbc') || f.endsWith('.js'))
  .reduce((n, f) => n + size(join(jsDir, f)), 0);
let assets = 0;
try {
  assets = size(join(dir, 'assets'));
} catch {
  assets = 0;
}
const mb = (b) => (b / 1024 / 1024).toFixed(2);
const rows = [
  ['App code (Hermes)', js, appBudgets.androidJsBundleMb],
  ['Built-in assets', assets, appBudgets.androidAssetsMb],
];
let failed = false;
for (const [label, bytes, limit] of rows) {
  const over = bytes > limit * 1024 * 1024;
  failed ||= over;
  console.log(`${over ? '✖' : '✓'} ${label}: ${mb(bytes)} MB (budget ${limit} MB)`);
}
process.exit(failed ? 1 : 0);
