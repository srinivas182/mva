<?php

namespace App\Services\Learning;

use App\Models\AppSetting;
use App\Models\Mistake;
use App\Models\PracticeAttempt;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The self-fixing mistake notebook (Sprint 5).
 *
 * - Every wrong or skipped practice answer goes in. The student can say why it went wrong
 *   (cause), which is used to group the notebook.
 * - It comes back after 1, 3, 7 and 14 days (HQ can change these). A right answer moves it to the
 *   next gap; a wrong one starts the gaps again. Two right answers in a row and it is fixed.
 * - "Sure but wrong" mistakes (the student tapped "Sure") are misconceptions: they come first.
 */
class Mistakes
{
    public const DEFAULTS = ['return_days' => [1, 3, 7, 14], 'fixed_after_right' => 2];

    public const CAUSES = ['concept', 'formula', 'calculation', 'misread', 'trap', 'time', 'guessed', 'new'];

    public function rules(): array
    {
        $saved = (array) AppSetting::get('mistakes.rules', []);
        $days = array_values(array_filter(array_map('intval', (array) ($saved['return_days'] ?? [])), fn ($d) => $d > 0));

        return [
            'return_days' => $days ?: self::DEFAULTS['return_days'],
            'fixed_after_right' => max(1, (int) ($saved['fixed_after_right'] ?? self::DEFAULTS['fixed_after_right'])),
        ];
    }

    /** A wrong (or skipped) practice answer: into the notebook, or back to the start of its gaps. */
    public function record(PracticeAttempt $attempt, ?CarbonImmutable $today = null): Mistake
    {
        return $this->recordAnswer($attempt->student_id, $attempt->question_id, $attempt->unit_id, $attempt->answer, $attempt->skipped, $attempt->confidence, $attempt->id, $today);
    }

    /** A wrong answer from practice or a test. */
    public function recordAnswer(int $studentId, int $questionId, ?int $unitId, ?array $answer, bool $skipped = false, ?string $confidence = null, ?int $practiceAttemptId = null, ?CarbonImmutable $today = null): Mistake
    {
        $today ??= Planner::today();
        $rules = $this->rules();
        $mistake = Mistake::query()->firstOrNew(['student_id' => $studentId, 'question_id' => $questionId]);
        $mistake->fill([
            'unit_id' => $unitId,
            'practice_attempt_id' => $practiceAttemptId,
            'cause' => $skipped ? 'new' : ($confidence === 'guess' ? 'guessed' : null),
            'sure_but_wrong' => $confidence === 'sure',
            'wrong_answer' => $answer,
            'stage' => 0,
            'right_in_a_row' => 0,
            'due_on' => $today->addDays($rules['return_days'][0])->toDateString(),
            'status' => 'open',
            'fixed_at' => null,
        ])->save();

        return $mistake;
    }

    /** A right answer to a question that is in the notebook. Returns 'fixed' or 'right'. */
    public function rightAgain(Mistake $mistake, ?CarbonImmutable $today = null): string
    {
        $today ??= Planner::today();
        $rules = $this->rules();
        $inARow = $mistake->right_in_a_row + 1;
        if ($inARow >= $rules['fixed_after_right']) {
            $mistake->update(['right_in_a_row' => $inARow, 'status' => 'fixed', 'fixed_at' => now()]);

            return 'fixed';
        }
        $stage = min($mistake->stage + 1, count($rules['return_days']) - 1);
        $mistake->update(['right_in_a_row' => $inARow, 'stage' => $stage, 'due_on' => $today->addDays($rules['return_days'][$stage])->toDateString()]);

        return 'right';
    }

    public function open(Student $student, int $questionId): ?Mistake
    {
        return Mistake::query()->where('student_id', $student->id)->where('question_id', $questionId)->where('status', 'open')->first();
    }

    /** Open mistakes due today or earlier: misconceptions first, then the oldest. */
    public function dueIds(Student $student, int $limit, ?int $unitId = null, ?CarbonImmutable $today = null): array
    {
        $today ??= Planner::today();

        return Mistake::query()->where('student_id', $student->id)->where('status', 'open')
            ->whereDate('due_on', '<=', $today->toDateString())
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->orderByDesc('sure_but_wrong')->orderBy('due_on')->orderBy('id')
            ->limit($limit)->pluck('question_id')->all();
    }

    public function counts(Student $student, ?CarbonImmutable $today = null): array
    {
        $today ??= Planner::today();
        $base = Mistake::query()->where('student_id', $student->id);

        return [
            'due' => (clone $base)->where('status', 'open')->whereDate('due_on', '<=', $today->toDateString())->count(),
            'open' => (clone $base)->where('status', 'open')->count(),
            'fixed' => (clone $base)->where('status', 'fixed')->count(),
        ];
    }

    /** The notebook: open mistakes grouped by why they went wrong, plus recently fixed ones. */
    public function notebook(Student $student, ?CarbonImmutable $today = null): array
    {
        $today ??= Planner::today();
        $open = Mistake::query()->with(['question:id,stem,level,concept', 'unit:id,title'])
            ->where('student_id', $student->id)->where('status', 'open')
            ->orderByDesc('sure_but_wrong')->orderBy('due_on')->get();
        $row = fn (Mistake $m) => [
            'id' => $m->id,
            'question_id' => $m->question_id,
            'stem' => Str::limit((string) $m->question?->stem, 140),
            'concept' => $m->question?->concept,
            'chapter' => $m->unit?->title,
            'cause' => $m->cause,
            'sure_but_wrong' => $m->sure_but_wrong,
            'returns_on' => $m->due_on->toDateString(),
            'due' => $m->due_on->toDateString() <= $today->toDateString(),
            'right_in_a_row' => $m->right_in_a_row,
        ];
        $groups = $open->groupBy(fn (Mistake $m) => $m->cause ?? 'untagged');
        $order = [...self::CAUSES, 'untagged'];

        return [
            'counts' => $this->counts($student, $today) + ['to_fix' => $this->rules()['fixed_after_right']],
            'groups' => collect($order)->filter(fn ($c) => $groups->has($c))->map(fn ($c) => [
                'cause' => $c,
                'label' => $c === 'untagged' ? 'Not sorted yet' : __("practice.causes.$c"),
                'items' => $groups[$c]->map($row)->values()->all(),
            ])->values()->all(),
            'fixed_recently' => Mistake::query()->with(['question:id,stem', 'unit:id,title'])->where('student_id', $student->id)
                ->where('status', 'fixed')->latest('fixed_at')->limit(5)->get()
                ->map(fn (Mistake $m) => ['id' => $m->id, 'stem' => Str::limit((string) $m->question?->stem, 100), 'chapter' => $m->unit?->title])->all(),
        ];
    }

    /** Records why a mistake happened, chosen by the student after seeing the solution. */
    public function tag(PracticeAttempt $attempt, string $cause): void
    {
        $attempt->update(['cause' => $cause]);
        Mistake::query()->where('student_id', $attempt->student_id)->where('question_id', $attempt->question_id)->update(['cause' => $cause]);
    }
}
