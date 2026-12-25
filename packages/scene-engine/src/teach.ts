/**
 * Sprint 18A: board, slide, equation and graph scenes. Pure helpers (no three.js), so the builder,
 * the video renderer, the student app and the tests all agree.
 */

/** A run of text drawn at one height: normal, raised (superscript) or lowered (subscript). */
export interface MathRun {
    text: string;
    shift: 'none' | 'sup' | 'sub';
}

/** One line of a formula: runs, or a fraction with a numerator and denominator. */
export type MathPiece = { kind: 'runs'; runs: MathRun[] } | { kind: 'frac'; top: MathRun[]; bottom: MathRun[] };

const SYMBOLS: Record<string, string> = {
    alpha: 'α', beta: 'β', gamma: 'γ', delta: 'δ', Delta: 'Δ', theta: 'θ', lambda: 'λ', mu: 'μ', pi: 'π', rho: 'ρ', sigma: 'σ',
    omega: 'ω', Omega: 'Ω', epsilon: 'ε', phi: 'φ', tau: 'τ', nu: 'ν', times: '×', cdot: '·', div: '÷', pm: '±', approx: '≈',
    neq: '≠', le: '≤', ge: '≥', to: '→', rightarrow: '→', infty: '∞', degree: '°', propto: '∝', sqrt: '√',
};

/** Reads a group: {…} or one character. Returns the group text and the index after it. */
function group(s: string, i: number): [string, number] {
    if (s[i] === '{') {
        let depth = 0;
        for (let j = i; j < s.length; j++) {
            if (s[j] === '{') depth++;
            else if (s[j] === '}' && --depth === 0) return [s.slice(i + 1, j), j + 1];
        }
        return [s.slice(i + 1), s.length];
    }
    return [s[i] ?? '', i + 1];
}

/** Turns a small TeX-like string into runs: x^2, v_0, \lambda, \sqrt{2gh}. */
export function mathRuns(src: string): MathRun[] {
    const runs: MathRun[] = [];
    const push = (text: string, shift: MathRun['shift'] = 'none') => {
        if (!text) return;
        const last = runs[runs.length - 1];
        if (last && last.shift === shift) last.text += text;
        else runs.push({ text, shift });
    };
    let i = 0;
    while (i < src.length) {
        const c = src[i];
        if (c === '\\') {
            const m = /^[a-zA-Z]+/.exec(src.slice(i + 1));
            const name = m?.[0] ?? '';
            i += 1 + name.length;
            if (name === 'sqrt') {
                const [inner, next] = group(src, i);
                push('√(' + mathRuns(inner).map((r) => r.text).join('') + ')');
                i = next;
            } else push(SYMBOLS[name] ?? name);
        } else if (c === '^' || c === '_') {
            const [inner, next] = group(src, i + 1);
            push(mathRuns(inner).map((r) => r.text).join(''), c === '^' ? 'sup' : 'sub');
            i = next;
        } else if (c === '{' || c === '}') {
            i++;
        } else {
            push(c);
            i++;
        }
    }
    return runs;
}

/** A whole formula: \frac{a}{b} becomes a stacked fraction; anything else is runs. */
export function mathPieces(src: string): MathPiece[] {
    const pieces: MathPiece[] = [];
    let rest = src;
    for (;;) {
        const at = rest.indexOf('\\frac');
        if (at < 0) break;
        if (at > 0) pieces.push({ kind: 'runs', runs: mathRuns(rest.slice(0, at)) });
        const [top, i1] = group(rest, at + 5);
        const [bottom, i2] = group(rest, i1);
        pieces.push({ kind: 'frac', top: mathRuns(top), bottom: mathRuns(bottom) });
        rest = rest.slice(i2);
    }
    if (rest) pieces.push({ kind: 'runs', runs: mathRuns(rest) });
    return pieces;
}

/** Steps of a board or bullets of a slide revealed by time t (each has its own t). */
export function revealed<T extends { t: number }>(items: T[], t: number): T[] {
    return items.filter((x) => x.t <= t);
}

// ---------------------------------------------------------------------------------------------
// A small, safe expression evaluator for graphs (no eval): numbers, x, the graph's parameter,
// + − × ÷ ^, brackets and common functions. Mirrors the backend's SafeMath names.

type Tok = { k: 'num'; v: number } | { k: 'id'; v: string } | { k: 'op'; v: string };

const FUNCS: Record<string, (a: number) => number> = {
    sin: Math.sin, cos: Math.cos, tan: Math.tan, sqrt: Math.sqrt, abs: Math.abs, exp: Math.exp, ln: Math.log, log: Math.log10,
    sind: (a) => Math.sin((a * Math.PI) / 180), cosd: (a) => Math.cos((a * Math.PI) / 180),
};
const CONSTS: Record<string, number> = { pi: Math.PI, e: Math.E };

function tokens(src: string): Tok[] {
    const out: Tok[] = [];
    const re = /\s*(?:(\d+(?:\.\d+)?(?:e[+-]?\d+)?)|([A-Za-z_][A-Za-z0-9_]*)|(\*\*|[-+*/^(),]))/y;
    let m: RegExpExecArray | null;
    re.lastIndex = 0;
    while (re.lastIndex < src.length) {
        const start = re.lastIndex;
        m = re.exec(src);
        if (!m) {
            if (/^\s*$/.test(src.slice(start))) break;
            throw new Error(`Unexpected "${src.slice(start, start + 6)}"`);
        }
        if (m[1]) out.push({ k: 'num', v: Number(m[1]) });
        else if (m[2]) out.push({ k: 'id', v: m[2] });
        else if (m[3]) out.push({ k: 'op', v: m[3] === '**' ? '^' : m[3] });
    }
    return out;
}

/** Evaluates an expression with the given variables; throws on anything unknown or not finite. */
export function evalExpr(src: string, vars: Record<string, number>): number {
    const ts = tokens(src);
    let i = 0;
    const peek = () => ts[i];
    const take = (v?: string) => {
        const t = ts[i];
        if (v !== undefined && !(t?.k === 'op' && t.v === v)) throw new Error(`Expected "${v}"`);
        i++;
        return t;
    };
    const primary = (): number => {
        const t = take();
        if (!t) throw new Error('Unexpected end');
        if (t.k === 'num') return t.v;
        if (t.k === 'op' && t.v === '(') {
            const v = expr();
            take(')');
            return v;
        }
        if (t.k === 'op' && t.v === '-') return -power();
        if (t.k === 'op' && t.v === '+') return power();
        if (t.k === 'id') {
            if (FUNCS[t.v] && peek()?.k === 'op' && peek()?.v === '(') {
                take('(');
                const a = expr();
                take(')');
                return FUNCS[t.v](a);
            }
            if (t.v in vars) return vars[t.v];
            if (t.v in CONSTS) return CONSTS[t.v];
            throw new Error(`Unknown name "${t.v}"`);
        }
        throw new Error(`Unexpected "${t.v}"`);
    };
    const power = (): number => {
        const base = primary();
        if (peek()?.k === 'op' && peek()?.v === '^') {
            take('^');
            return Math.pow(base, unary());
        }
        return base;
    };
    const unary = (): number => {
        if (peek()?.k === 'op' && peek()?.v === '-') {
            take('-');
            return -unary();
        }
        return power();
    };
    const term = (): number => {
        let v = unary();
        while (peek()?.k === 'op' && (peek()!.v === '*' || peek()!.v === '/')) {
            const op = take()!.v;
            const r = unary();
            v = op === '*' ? v * r : v / r;
        }
        return v;
    };
    const expr = (): number => {
        let v = term();
        while (peek()?.k === 'op' && (peek()!.v === '+' || peek()!.v === '-')) {
            const op = take()!.v;
            const r = term();
            v = op === '+' ? v + r : v - r;
        }
        return v;
    };
    const v = expr();
    if (i < ts.length) throw new Error('Unexpected text after the expression');
    if (!Number.isFinite(v)) throw new Error('Not a finite number');
    return v;
}

/** Points of y = f(x) across the range; gaps where the function is undefined or out of view. */
export function samplePath(expr: string, x: [number, number], y: [number, number], vars: Record<string, number>, n = 160): [number, number][][] {
    const lines: [number, number][][] = [];
    let current: [number, number][] = [];
    for (let k = 0; k <= n; k++) {
        const xv = x[0] + ((x[1] - x[0]) * k) / n;
        let yv: number | null = null;
        try {
            yv = evalExpr(expr, { ...vars, x: xv });
        } catch {
            yv = null;
        }
        if (yv === null || yv < y[0] || yv > y[1]) {
            if (current.length > 1) lines.push(current);
            current = [];
        } else current.push([xv, yv]);
    }
    if (current.length > 1) lines.push(current);
    return lines;
}

/** Checks an expression once, so a scene with a broken graph is caught before it reaches students. */
export function exprProblem(expr: string, vars: Record<string, number>): string | null {
    try {
        evalExpr(expr, { ...vars, x: 1 });
        return null;
    } catch (e) {
        const msg = (e as Error).message;
        return msg === 'Not a finite number' ? null : msg;
    }
}
