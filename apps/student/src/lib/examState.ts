import type { TestPaper, TestResponseState } from '@mva/shared';

/**
 * The NTA computer-based test rules (Sprint 6), kept pure so they are tested:
 * - five palette states: not visited, not answered, answered, marked for review, answered and
 *   marked (still evaluated);
 * - an answer counts only once it is saved ("Save & Next" or "Mark for Review & Next");
 *   moving away without saving keeps the last saved answer, as in the real exam.
 */
export type PaletteState = 'not_visited' | 'not_answered' | 'answered' | 'marked' | 'answered_marked';

export function hasAnswer(a: TestResponseState['answer']): boolean {
  if (a === null || a === undefined) return false;
  if (Array.isArray(a)) return a.length > 0;
  return String(a).trim() !== '';
}

export function stateOf(r: TestResponseState | undefined): PaletteState {
  if (!r || !r.visited) return 'not_visited';
  const answered = hasAnswer(r.answer);
  if (r.marked) return answered ? 'answered_marked' : 'marked';
  return answered ? 'answered' : 'not_answered';
}

export function counts(responses: Record<number, TestResponseState>, ids: number[]): Record<PaletteState, number> {
  const out: Record<PaletteState, number> = { not_visited: 0, not_answered: 0, answered: 0, marked: 0, answered_marked: 0 };
  for (const id of ids) out[stateOf(responses[id])] += 1;
  return out;
}

/** Saved answers from the server and from this phone: the phone's copy wins (it is never older). */
export function merge(server: TestResponseState[], local: Record<number, TestResponseState> | null): Record<number, TestResponseState> {
  const out: Record<number, TestResponseState> = {};
  for (const r of server) out[r.question_id] = r;
  for (const [id, r] of Object.entries(local ?? {})) {
    const s = out[Number(id)];
    out[Number(id)] = { ...r, seconds: Math.max(r.seconds, s?.seconds ?? 0), visited: r.visited || !!s?.visited };
  }
  return out;
}

/** mm:ss, or h:mm:ss for long papers. */
export function clock(seconds: number): string {
  const s = Math.max(0, Math.floor(seconds));
  const h = Math.floor(s / 3600);
  const m = Math.floor((s % 3600) / 60);
  const sec = String(s % 60).padStart(2, '0');
  return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${sec}` : `${m}:${sec}`;
}

/**
 * Sprint 14A: "First time on a computer?" A ten-minute practice round on the real exam screen,
 * with questions about the screen itself, never saved or marked. It teaches the mouse, scrolling
 * a long passage, the palette, Mark for Review and the numeric keypad.
 */
export function tourPaper(now: number): TestPaper {
  const q = (id: number, position: number, stem: string, options: string[] | null) => ({
    id,
    position,
    stem,
    answer_type: options ? ('single' as const) : ('numerical' as const),
    options: (options ?? []).map((text, i) => ({ label: String.fromCharCode(65 + i), text })),
    demo: true,
  });
  const passage =
    'Read this the way you will read a long Biology question on a computer: scroll with the mouse wheel or drag the bar on the side, and keep your eyes on one line at a time. ' +
    'In the hall you get a rough sheet for working; on screen nothing can be underlined, so note the key words on paper. '.repeat(6);
  return {
    id: -1,
    kind: 'mini_mock',
    title: 'Practice round · the exam screen',
    status: 'in_progress',
    exam: null,
    minutes: 10,
    marking: { right: 4, wrong: -1, blank: 0 },
    started_at: new Date(now).toISOString(),
    deadline_at: new Date(now + 10 * 60 * 1000).toISOString(),
    seconds_left: 600,
    sections: [
      {
        label: 'Using the screen',
        subject: 'Practice',
        questions: [
          q(-11, 1, 'Click option B with the mouse, then press "Save & next". Which button saves your answer and moves on?', [
            'Clear',
            'Save & next',
            'Mark for review & next',
            'Submit test',
          ]),
          q(-12, 2, passage + ' Which part of the screen shows how much time is left?', [
            'The top right',
            'The palette',
            'The bottom',
            'Nowhere',
          ]),
          q(-13, 3, 'Use the on-screen keypad (not your keyboard) to enter 12.5, then press "Save & next".', null),
          q(-14, 4, 'Choose any option and press "Mark for review & next". Does an answered and marked question count?', [
            'Yes, it is evaluated',
            'No, never',
          ]),
          q(
            -15,
            5,
            'Open the palette (on a computer it is always on the right). Click question 2 to go back to it. Then submit this practice round.',
            ['Done'],
          ),
        ],
      },
    ],
    responses: [],
  };
}
