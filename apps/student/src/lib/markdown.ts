/**
 * Sprint 19A: a small, safe Markdown reader for topic notes — headings, paragraphs, bullet and
 * numbered lists, bold and inline code. No HTML, links or images are ever rendered: the notes are
 * plain study text, and nothing in them can run or load anything.
 */
export type Inline = { text: string; bold?: boolean; code?: boolean };
export type Block =
  | { kind: 'heading'; level: 1 | 2 | 3; parts: Inline[] }
  | { kind: 'paragraph'; parts: Inline[] }
  | { kind: 'bullet'; ordered: boolean; n: number; parts: Inline[] };

export function inline(text: string): Inline[] {
  const out: Inline[] = [];
  const re = /(\*\*[^*]+\*\*|`[^`]+`)/g;
  let last = 0;
  for (const m of text.matchAll(re)) {
    if (m.index! > last) out.push({ text: text.slice(last, m.index) });
    const tok = m[0];
    out.push(tok.startsWith('**') ? { text: tok.slice(2, -2), bold: true } : { text: tok.slice(1, -1), code: true });
    last = m.index! + tok.length;
  }
  if (last < text.length) out.push({ text: text.slice(last) });
  return out.map((p) => ({ ...p, text: stripTags(p.text) })).filter((p) => p.text !== '');
}

function stripTags(s: string): string {
  // Links keep their words only; HTML tags are dropped.
  return s.replace(/!?\[([^\]]*)\]\([^)]*\)/g, '$1').replace(/<[^>]*>/g, '');
}

export function parseMarkdown(src: string): Block[] {
  const blocks: Block[] = [];
  let para: string[] = [];
  const flush = () => {
    if (para.length) blocks.push({ kind: 'paragraph', parts: inline(para.join(' ')) });
    para = [];
  };
  for (const raw of src.replace(/\r/g, '').split('\n')) {
    const line = raw.trim();
    if (!line) {
      flush();
      continue;
    }
    const h = /^(#{1,6})\s+(.*)$/.exec(line);
    const b = /^[-*•]\s+(.*)$/.exec(line);
    const o = /^(\d+)[.)]\s+(.*)$/.exec(line);
    if (h) {
      flush();
      blocks.push({ kind: 'heading', level: Math.min(3, h[1].length) as 1 | 2 | 3, parts: inline(h[2]) });
    } else if (b) {
      flush();
      blocks.push({ kind: 'bullet', ordered: false, n: 0, parts: inline(b[1]) });
    } else if (o) {
      flush();
      blocks.push({ kind: 'bullet', ordered: true, n: Number(o[1]), parts: inline(o[2]) });
    } else {
      para.push(line);
    }
  }
  flush();
  return blocks.filter((b) => b.parts.length > 0);
}
