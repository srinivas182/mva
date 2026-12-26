// Sprint 24D: writes the app's English words (and the Kannada written so far) for HQ translation.
// Run: npm run strings:export (from apps/student). The app test checks the files are up to date.
import { writeFileSync } from 'node:fs';
import { en } from '../src/i18n/en.ts';
import { kn } from '../src/i18n/kn.ts';
import { flatStrings } from '../src/lib/strings.ts';

const dir = new URL('../../../backend/resources/i18n/', import.meta.url);
const sorted = (o: Record<string, string>) => Object.fromEntries(Object.entries(o).sort(([a], [b]) => a.localeCompare(b)));
writeFileSync(new URL('en.json', dir), JSON.stringify(sorted(flatStrings(en)), null, 1) + '\n');
writeFileSync(new URL('kn.json', dir), JSON.stringify(sorted(flatStrings(kn)), null, 1) + '\n');
console.log('Wrote backend/resources/i18n/en.json and kn.json');
