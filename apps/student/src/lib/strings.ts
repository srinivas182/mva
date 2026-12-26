/**
 * Sprint 24D: the app's words as flat "key → text" pairs, for HQ to translate into languages it
 * adds. Plain strings and lists of strings only; a word built by code (with numbers or names put
 * in) keeps its English until a developer writes it for that language.
 */
export function flatStrings(obj: unknown, prefix = '', out: Record<string, string> = {}): Record<string, string> {
  if (typeof obj === 'string') {
    out[prefix] = obj;
  } else if (Array.isArray(obj)) {
    obj.forEach((v, i) => flatStrings(v, `${prefix}.${i}`, out));
  } else if (obj !== null && typeof obj === 'object') {
    for (const [k, v] of Object.entries(obj)) flatStrings(v, prefix ? `${prefix}.${k}` : k, out);
  }
  return out;
}

/** The other way: flat pairs from the server back into the nested shape the app reads. */
export function nestStrings(flat: Record<string, string>): Record<string, unknown> {
  const root: Record<string, unknown> = {};
  for (const [key, text] of Object.entries(flat)) {
    const parts = key.split('.');
    let node: Record<string, unknown> | unknown[] = root;
    parts.forEach((p, i) => {
      const last = i === parts.length - 1;
      const nextIsIndex = !last && /^\d+$/.test(parts[i + 1]);
      const slot = (node as Record<string, unknown>)[p];
      if (last) (node as Record<string, unknown>)[p] = text;
      else {
        if (slot === undefined || slot === null || typeof slot !== 'object') (node as Record<string, unknown>)[p] = nextIsIndex ? [] : {};
        node = (node as Record<string, unknown>)[p] as Record<string, unknown>;
      }
    });
  }
  return root;
}

/** Sprint 24D: HQ's words laid over the app's own (HQ edits win); lists and texts are whole values. */
export function mergeStrings(base: unknown, over: unknown): unknown {
  if (over === undefined) return base;
  if (
    base === null ||
    typeof base !== 'object' ||
    Array.isArray(base) ||
    over === null ||
    typeof over !== 'object' ||
    Array.isArray(over)
  ) {
    if (Array.isArray(base) && Array.isArray(over)) return base.map((b, i) => mergeStrings(b, over[i]));
    return over;
  }
  const out: Record<string, unknown> = { ...(base as Record<string, unknown>) };
  for (const [k, v] of Object.entries(over as Record<string, unknown>)) out[k] = mergeStrings(out[k], v);
  return out;
}
