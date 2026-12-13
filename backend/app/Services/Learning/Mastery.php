<?php

namespace App\Services\Learning;

use App\Models\AppSetting;
use App\Models\LessonProgress;
use App\Models\Pattern;
use App\Models\PlanTask;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Student;
use App\Models\TestResponse;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Mastery of each chapter (Sprint 6). Never a score: a state the student can act on.
 *
 * - not_started: nothing yet.
 * - learning: a lesson done or begun.
 * - practising: practice or test answers in the chapter.
 * - strong: reached level 4 in practice, or one qualifying sitting, or "strong" on the starting map.
 * - mastered (business rule BR-04, the same as `isMastered` in packages/shared): every question
 *   type of the chapter met, and two qualifying sittings at least 3 days apart. A qualifying
 *   sitting (practice or chapter test, at least 5 answers) has ≥ 80% right overall and ≥ 60%
 *   right at levels 4–5.
 * - needs_refresh: was strong or mastered, but not practised for 21 days or the latest test on it
 *   went badly (under 50% with at least 3 questions).
 * HQ can change the numbers (mastery.rules).
 */
class Mastery
{
    public const DEFAULTS = ['overall' => 0.8, 'tough' => 0.6, 'min_days' => 3, 'min_answers' => 5, 'refresh_days' => 21];

    public const STATES = ['not_started', 'learning', 'practising', 'strong', 'mastered', 'needs_refresh'];

    public function rules(): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key((array) AppSetting::get('mastery.rules', []), self::DEFAULTS));
    }

    /**
     * @param  array<int, string>  $mapStates  unit_id => starting-map state
     * @param  CarbonInterface|null  $asOf  the state as it stood at that time (activity after it is ignored)
     * @return array<int, array{state: string, level: int|null, last_seen: string|null}>
     */
    public function states(Student $student, array $unitIds, array $mapStates = [], ?CarbonInterface $asOf = null): array
    {
        if ($unitIds === []) {
            return [];
        }
        $r = $this->rules();
        $sessions = PracticeSession::query()->where('student_id', $student->id)->whereIn('unit_id', $unitIds)
            ->when($asOf, fn ($q) => $q->where('created_at', '<=', $asOf))->get(['id', 'unit_id', 'level_best', 'created_at', 'completed_at']);
        $attempts = PracticeAttempt::query()->join('questions', 'questions.id', '=', 'practice_attempts.question_id')
            ->where('practice_attempts.student_id', $student->id)->whereIn('practice_attempts.unit_id', $unitIds)
            ->when($asOf, fn ($q) => $q->where('practice_attempts.created_at', '<=', $asOf))
            ->get(['practice_attempts.practice_session_id as sitting', 'practice_attempts.unit_id', 'practice_attempts.correct', 'practice_attempts.created_at', 'questions.level', 'questions.pattern_id']);
        $tests = TestResponse::query()->join('test_attempts', 'test_attempts.id', '=', 'test_responses.test_attempt_id')
            ->join('questions', 'questions.id', '=', 'test_responses.question_id')->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->where('test_attempts.student_id', $student->id)->where('test_attempts.status', 'submitted')->whereIn('topics.unit_id', $unitIds)
            ->when($asOf, fn ($q) => $q->where('test_attempts.submitted_at', '<=', $asOf))
            ->get(['test_attempts.id as test', 'test_attempts.kind', 'test_attempts.submitted_at', 'topics.unit_id', 'test_responses.correct', 'questions.level', 'questions.pattern_id']);
        $lessons = PlanTask::query()->where('student_id', $student->id)->where('kind', 'lesson')->where('status', 'done')->whereIn('unit_id', $unitIds)
            ->when($asOf, fn ($q) => $q->where('done_at', '<=', $asOf))->pluck('unit_id')->flip();
        $begun = LessonProgress::query()->join('content_items', 'content_items.id', '=', 'lesson_progress.content_item_id')
            ->join('topics', 'topics.id', '=', 'content_items.topic_id')->where('lesson_progress.student_id', $student->id)
            ->whereIn('topics.unit_id', $unitIds)->when($asOf, fn ($q) => $q->where('lesson_progress.created_at', '<=', $asOf))->pluck('topics.unit_id')->flip();
        $patterns = Pattern::query()->join('topics', 'topics.id', '=', 'patterns.topic_id')->whereIn('topics.unit_id', $unitIds)->where('patterns.is_active', true)
            ->get(['patterns.id', 'topics.unit_id'])->groupBy('unit_id')->map(fn ($g) => $g->pluck('id')->all());
        $now = $asOf ?? now();

        $out = [];
        foreach ($unitIds as $u) {
            $mine = $attempts->where('unit_id', $u);
            $myTests = $tests->where('unit_id', $u);
            // Sittings: each practice session, and each chapter test, with its answers.
            $sittings = $mine->groupBy('sitting')->map(fn (Collection $c) => ['date' => $c->max('created_at'), 'rows' => $c->map(fn ($x) => ['correct' => (bool) $x->correct, 'level' => (int) $x->level])])
                ->concat($myTests->where('kind', 'chapter')->groupBy('test')->map(fn (Collection $c) => ['date' => $c->max('submitted_at'), 'rows' => $c->map(fn ($x) => ['correct' => $x->correct === true || $x->correct === 1 || $x->correct === '1', 'level' => (int) $x->level])]))
                ->values();
            $qualifying = $sittings->filter(function ($s) use ($r) {
                $rows = collect($s['rows']);
                $tough = $rows->where('level', '>=', 4);
                if ($rows->count() < $r['min_answers'] || $tough->isEmpty()) {
                    return false;
                }

                return $rows->where('correct', true)->count() / $rows->count() >= $r['overall']
                    && $tough->where('correct', true)->count() / $tough->count() >= $r['tough'];
            })->map(fn ($s) => strtotime((string) $s['date']))->sort()->values();
            $met = $mine->pluck('pattern_id')->merge($myTests->pluck('pattern_id'))->filter()->unique();
            $all = $patterns->get($u, []);
            $allMet = $all !== [] && collect($all)->diff($met)->isEmpty();
            $mastered = $allMet && $qualifying->count() >= 2 && ($qualifying->last() - $qualifying->first()) / 86400 >= $r['min_days'];
            $level = $sessions->where('unit_id', $u)->max('level_best');
            $lastSeen = collect([$mine->max('created_at'), $myTests->max('submitted_at')])->filter()->max();

            $state = match (true) {
                $mastered => 'mastered',
                ($level ?? 0) >= 4 || $qualifying->isNotEmpty() || ($mapStates[$u] ?? null) === 'strong' => 'strong',
                $mine->isNotEmpty() || $myTests->isNotEmpty() || $sessions->where('unit_id', $u)->isNotEmpty() => 'practising',
                $lessons->has($u) || $begun->has($u) => 'learning',
                default => 'not_started',
            };
            if (in_array($state, ['strong', 'mastered'], true)) {
                $stale = $lastSeen && $now->diffInDays($lastSeen, true) >= $r['refresh_days'];
                $lastTest = $myTests->groupBy('test')->sortKeys()->last();
                $slipped = $lastTest && $lastTest->count() >= 3 && $lastTest->filter(fn ($x) => (bool) $x->correct)->count() / $lastTest->count() < 0.5;
                if ($stale || $slipped) {
                    $state = 'needs_refresh';
                }
            }
            $out[$u] = ['state' => $state, 'level' => $level !== null ? (int) $level : null, 'last_seen' => $lastSeen ? substr((string) $lastSeen, 0, 10) : null];
        }

        return $out;
    }
}
