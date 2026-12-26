/**
 * Sprint 24B: finding glossary words in a piece of text, so each can be tapped for its Kannada
 * meaning. Whole words only, longest match first ("electric field" before "field"), case-insensitive,
 * and each term marked once per text so a paragraph is not covered in underlines.
 */
export interface TermEntry {
  id: number;
  term_en: string;
}

export type Segment = { text: string; term?: number };

const escape = (s: string) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

export function buildMatcher(terms: TermEntry[]): RegExp | null {
  const words = [...new Set(terms.map((x) => x.term_en.trim()).filter((w) => w.length >= 3))].sort((a, b) => b.length - a.length);
  if (!words.length) return null;
  return new RegExp(`(?<![A-Za-z0-9])(${words.map(escape).join('|')})(?![A-Za-z0-9])`, 'gi');
}

export function splitTerms(text: string, terms: TermEntry[], matcher: RegExp | null = buildMatcher(terms)): Segment[] {
  if (!matcher || !text) return [{ text }];
  const byWord = new Map(terms.map((x) => [x.term_en.trim().toLowerCase(), x.id]));
  const seen = new Set<number>();
  const out: Segment[] = [];
  let last = 0;
  matcher.lastIndex = 0;
  for (let m = matcher.exec(text); m; m = matcher.exec(text)) {
    const id = byWord.get(m[1].toLowerCase());
    if (id === undefined || seen.has(id)) continue;
    seen.add(id);
    if (m.index > last) out.push({ text: text.slice(last, m.index) });
    out.push({ text: m[1], term: id });
    last = m.index + m[1].length;
  }
  if (last < text.length) out.push({ text: text.slice(last) });
  return out.length ? out : [{ text }];
}
