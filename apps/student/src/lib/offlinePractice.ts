import type {
  Confidence,
  PackChanges,
  MistakeCause,
  OfflineAnswer,
  OfflineSitting,
  PackQuestion,
  PracticePack,
  PracticeResult,
  PracticeStep,
  PracticeSummary,
} from '@mva/shared';
import { isRight, nextLevel } from './ladder.ts';

/**
 * Practice without a signal (Sprint 5D). Works from an offline pack: picks questions the way
 * the server does (the level wanted, the question type met least, a varied answer format),
 * checks answers on the phone, climbs the same ladder, and keeps every answer for sync. The
 * server checks every answer again when the phone is back online.
 */
export type CheerKey = 'up' | 'top' | 'right_guess' | 'right_hint' | 'wrong' | 'wrong_sure' | 'wrong_down' | 'skipped';

export interface Words {
  cheer: (key: CheerKey, level: number) => string;
  done: (levelStart: number, levelBest: number, level: number) => string;
}

export class OfflineRun {
  readonly pack: PracticePack;
  readonly size: number;
  level: number;
  readonly levelStart: number;
  levelBest: number;
  current: PackQuestion | null = null;
  readonly answers: OfflineAnswer[] = [];
  private readonly results: { q: PackQuestion; correct: boolean }[] = [];
  private hints = 0;
  private wrongInARow = 0;
  private readonly words: Words;
  private readonly newId: () => string;
  private readonly rand: () => number;

  constructor(pack: PracticePack, kind: 'practice' | 'revise', words: Words, newId: () => string, rand: () => number = Math.random) {
    this.pack = pack;
    this.words = words;
    this.newId = newId;
    this.rand = rand;
    this.size = Math.min(kind === 'revise' ? pack.rules.revise_size : pack.rules.session_size, pack.questions.length);
    this.level = kind === 'revise' ? Math.max(1, pack.level - 1) : pack.level;
    this.levelStart = this.level;
    this.levelBest = this.level;
    this.current = this.pick();
  }

  private pick(): PackQuestion | null {
    if (this.answers.length >= this.size) return null;
    const asked = new Set(this.answers.map((a) => a.question_id));
    const pool = this.pack.questions.filter((q) => !asked.has(q.id));
    if (pool.length === 0) return null;
    const patterns = new Map<number, number>();
    const formats = new Map<string, number>();
    for (const r of this.results) {
      patterns.set(r.q.pattern_id ?? 0, (patterns.get(r.q.pattern_id ?? 0) ?? 0) + 1);
      formats.set(r.q.answer_type, (formats.get(r.q.answer_type) ?? 0) + 1);
    }
    const score = (q: PackQuestion) =>
      Math.abs(q.level - this.level) * 1000 +
      (q.level < this.level ? 1 : 0) +
      (patterns.get(q.pattern_id ?? 0) ?? 0) * 10 +
      (formats.get(q.answer_type) ?? 0) * 3 +
      this.rand() * 0.5;
    return pool.map((q) => ({ q, s: score(q) })).sort((a, b) => a.s - b.s)[0].q;
  }

  step(): PracticeStep | null {
    if (!this.current) return null;
    const { answer: _a, solution: _s, concept: _c, credit: _cr, hint_texts: _h, pattern_id: _p, ...q } = this.current;
    return {
      question: { ...q, options: q.options.map((o) => ({ label: o.label, text: o.text })) } as PracticeStep['question'],
      progress: { asked: this.answers.length, total: this.size, level: this.level, max_level: this.pack.rules.max_level },
    };
  }

  hint(): { hint: string; index: number; total: number } | null {
    const texts = this.current?.hint_texts ?? [];
    if (texts.length === 0) return null;
    this.hints = Math.min(texts.length, this.hints + 1);
    return { hint: texts[this.hints - 1], index: this.hints, total: texts.length };
  }

  answer(
    given: string | string[] | number | null,
    confidence: Confidence | null,
    skipped: boolean,
    seconds: number,
  ): { result: PracticeResult; next: PracticeStep | null; summary: PracticeSummary | null } {
    const q = this.current;
    if (!q) throw new Error('No question on screen.');
    const correct = !skipped && isRight(q.answer_type, given, q.answer);
    const from = this.level;
    this.wrongInARow = correct ? 0 : this.wrongInARow + 1;
    const to = nextLevel(
      from,
      correct,
      confidence,
      this.hints,
      this.wrongInARow,
      this.pack.rules.max_level,
      this.pack.rules.down_after_wrong,
    );
    const id = this.newId();
    this.answers.push({
      client_id: id,
      question_id: q.id,
      answer: skipped ? null : given,
      skipped,
      confidence,
      hints_used: this.hints,
      seconds,
    });
    this.results.push({ q, correct });
    this.level = to;
    this.levelBest = Math.max(this.levelBest, to);
    const key: CheerKey = skipped
      ? 'skipped'
      : !correct && confidence === 'sure'
        ? 'wrong_sure'
        : !correct && to < from
          ? 'wrong_down'
          : !correct
            ? 'wrong'
            : to > from
              ? 'up'
              : confidence === 'guess'
                ? 'right_guess'
                : this.hints > 0
                  ? 'right_hint'
                  : 'top';
    const chosen = (Array.isArray(given) ? given : given === null ? [] : [String(given)]).map(String);
    const result: PracticeResult = {
      attempt_id: -1,
      correct,
      skipped,
      answer: q.answer,
      options: q.options.map((o) => ({ ...o, chosen: chosen.includes(o.label) })),
      solution: q.solution,
      concept: q.concept,
      credit: q.credit ?? null,
      level: { from, to },
      cheer: this.words.cheer(key, to),
      notebook: correct ? null : { added: true, returns_on: tomorrow(), ask_cause: !skipped },
    };
    this.hints = 0;
    this.current = this.pick();
    return { result, next: this.step(), summary: this.current ? null : this.summary() };
  }

  /** Records why the last wrong answer went wrong (sent with the answers on sync). */
  tagLast(cause: MistakeCause): void {
    const last = this.answers[this.answers.length - 1];
    if (last) last.cause = cause;
  }

  summary(): PracticeSummary {
    const right = this.results.filter((r) => r.correct).length;
    return {
      message: this.words.done(this.levelStart, this.levelBest, this.level),
      answered: this.results.length,
      right,
      level_start: this.levelStart,
      level_best: this.levelBest,
      types_met: new Set(this.results.map((r) => r.q.pattern_id).filter((p) => p !== null)).size,
      to_fix: this.results.length - right,
      fixed: 0,
    };
  }

  toSitting(planTaskId: number | null, finished: boolean): OfflineSitting {
    return { unit_id: this.pack.unit_id, plan_task_id: planTaskId, finished, answers: this.answers };
  }
}

/**
 * Sprint 13D: brings a pack on the phone up to date without downloading it again: fixed
 * questions are replaced, hidden or removed ones go, new live ones are added. Order is kept, so
 * a sitting in progress is not disturbed.
 */
export function applyPackChanges(pack: PracticePack, changes: PackChanges): PracticePack {
  const gone = new Set(changes.remove);
  const fixed = new Map(changes.replace.map((q) => [q.id, q]));
  const kept = pack.questions.filter((q) => !gone.has(q.id)).map((q) => fixed.get(q.id) ?? q);
  const have = new Set(kept.map((q) => q.id));
  return { ...pack, version: changes.version, questions: [...kept, ...changes.add.filter((q) => !have.has(q.id))] };
}

function tomorrow(now = new Date()): string {
  const d = new Date(now.getTime() + 86400000);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
