<?php

namespace App\Services\Learning;

use App\Models\CollegeTarget;
use App\Models\Exam;
use App\Models\ItemStat;
use App\Models\PastQuestion;
use App\Models\Pattern;
use App\Models\PracticeAttempt;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\TestResponse;
use App\Models\Unit;
use App\Support\Levels;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sprint 17B: the personal skill score, exam readiness and the predicted score range.
 *
 * Skill score per chapter (0–100, the student's own, never compared):
 *   100 × accuracy × reach × coverage × confidence, where
 *   - accuracy: share right, each answer weighted by recency (half-life 30 days), level (L1 1.0 … L5 2.0)
 *     and how hard the question really is for students (item analytics);
 *   - reach: 0.4 + 0.6 × (average level of right answers ÷ 5);
 *   - coverage: 0.6 + 0.4 × (question types met ÷ question types of the chapter);
 *   - confidence: answers ÷ (answers + 8), so a few lucky answers never look like mastery.
 * Exam readiness: chapter scores weighted by the marks each chapter carries (blueprint marks per subject,
 * shared by how often each chapter appeared in past papers, else equally).
 * Predicted score: a range, from mocks (normalised to the exam's maximum) and readiness; wider with fewer mocks.
 */
class Skills
{
    public const HALF_LIFE_DAYS = 30;

    public function __construct(private readonly Tests $tests) {}

    /** Every answer of the student in a chapter set: practice and submitted tests. */
    private function answers(Student $student, Collection $unitIds, CarbonInterface $until): Collection
    {
        $since = $until->copy()->subDays(180);
        $practice = PracticeAttempt::query()->with('question:id,level,pattern_id')->where('student_id', $student->id)->whereIn('unit_id', $unitIds)
            ->where('skipped', false)->whereBetween('created_at', [$since, $until])->get()
            ->map(fn ($a) => ['unit' => $a->unit_id, 'q' => $a->question, 'right' => (bool) $a->correct, 'at' => $a->created_at]);
        $tests = TestResponse::query()->join('test_attempts', 'test_attempts.id', '=', 'test_responses.test_attempt_id')
            ->join('questions', 'questions.id', '=', 'test_responses.question_id')->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->where('test_attempts.student_id', $student->id)->whereNotNull('test_attempts.submitted_at')->whereNotNull('test_responses.answer')
            ->whereIn('topics.unit_id', $unitIds)->whereBetween('test_attempts.submitted_at', [$since, $until])
            ->get(['topics.unit_id', 'questions.id as qid', 'questions.level', 'questions.pattern_id', 'test_responses.correct', 'test_attempts.submitted_at'])
            ->map(fn ($r) => ['unit' => $r->unit_id, 'q' => (object) ['id' => $r->qid, 'level' => $r->level, 'pattern_id' => $r->pattern_id], 'right' => (bool) $r->correct,
                'at' => Carbon::parse($r->submitted_at)]);

        return $practice->concat($tests)->filter(fn ($a) => $a['q'] !== null)->values();
    }

    /**
     * @return array{score: int, answers: int, patterns_met: int, patterns: int, focus: ?array}
     */
    public function chapter(Collection $answers, int $patternTotal, Collection $difficulty, CarbonInterface $now, array $patternNames, array $unmetNames, int $top = Levels::NEET_TOP): array
    {
        $n = $answers->count();
        if ($n === 0) {
            return ['score' => 0, 'answers' => 0, 'patterns_met' => 0, 'patterns' => $patternTotal, 'stale' => false,
                'focus' => $unmetNames ? ['kind' => 'unmet', 'pattern' => $unmetNames[0]] : null];
        }
        $sumW = 0.0;
        $sumRight = 0.0;
        foreach ($answers as $a) {
            $age = max(0, $a['at']->diffInDays($now));
            $p = $difficulty[$a['q']->id] ?? null;
            $w = pow(0.5, $age / self::HALF_LIFE_DAYS) * (1 + ((int) $a['q']->level - 1) * 0.25) * ($p === null ? 1 : max(0.6, min(1.6, 1 + (0.6 - $p))));
            $sumW += $w;
            $sumRight += $a['right'] ? $w : 0;
        }
        $accuracy = $sumW > 0 ? $sumRight / $sumW : 0;
        // Sprint 19F: reach is measured against the exam's top level; levels above it (beyond-exam stretch) count as the top, never against.
        $rightLevels = $answers->where('right', true)->map(fn ($a) => min($top, (int) $a['q']->level));
        $reach = 0.4 + 0.6 * ($rightLevels->isEmpty() ? 0.2 : $rightLevels->avg() / $top);
        $met = $answers->pluck('q.pattern_id')->filter()->unique()->count();
        $coverage = 0.6 + 0.4 * ($patternTotal > 0 ? min(1, $met / $patternTotal) : 1);
        $confidence = $n / ($n + 8);
        $score = (int) round(100 * $accuracy * $reach * $coverage * $confidence);

        // Focus here next: the question type with the most recent misses, else a type not met yet.
        $byPattern = $answers->filter(fn ($a) => $a['q']->pattern_id)->sortByDesc('at')->groupBy(fn ($a) => $a['q']->pattern_id)
            ->map(fn ($g) => $g->take(5))->filter(fn ($g) => $g->count() >= 2)
            ->map(fn ($g) => ['wrong' => $g->where('right', false)->count(), 'of' => $g->count()])
            ->filter(fn ($s) => $s['wrong'] >= 2 || $s['wrong'] / $s['of'] >= 0.5)->sortByDesc(fn ($s) => $s['wrong'] / $s['of']);
        $focus = null;
        if ($byPattern->isNotEmpty()) {
            $pid = $byPattern->keys()->first();
            $focus = ['kind' => 'misses', 'pattern' => $patternNames[$pid] ?? 'one question type', 'wrong' => $byPattern->first()['wrong'], 'of' => $byPattern->first()['of']];
        } elseif ($unmetNames) {
            $focus = ['kind' => 'unmet', 'pattern' => $unmetNames[0]];
        } elseif ($rightLevels->isNotEmpty() && $rightLevels->max() < $top) {
            $focus = ['kind' => 'climb', 'level' => $rightLevels->max() + 1];
        }

        // Sprint 17D: a chapter not practised for 21 days offers a refresh session.
        $stale = $answers->max('at')?->diffInDays($now, true) > 21;

        return ['score' => min(100, $score), 'answers' => $n, 'patterns_met' => $met, 'patterns' => $patternTotal, 'focus' => $focus, 'stale' => $stale];
    }

    /** The whole picture for one exam of the student's path. */
    public function forExam(Student $student, Exam $exam, ?CarbonInterface $at = null): array
    {
        $now = $at ?? now();
        $bp = $this->tests->blueprint($exam);
        $maxMarks = 0;
        $weights = [];
        foreach ($bp['sections'] ?? [] as $section) {
            $count = collect($section['parts'])->sum('count');
            $marks = $count * (int) ($bp['marking']['right'] ?? 4);
            $maxMarks += $marks;
            $units = $this->tests->sectionUnits($exam, $section);
            if ($units->isEmpty()) {
                continue;
            }
            // Past-paper share of each chapter (plus one so no chapter is ever weighted zero).
            $past = PastQuestion::query()->join('topics', 'topics.id', '=', 'past_questions.topic_id')->whereIn('topics.unit_id', $units)
                ->selectRaw('topics.unit_id as u, count(*) as n')->groupBy('topics.unit_id')->pluck('n', 'u');
            $total = $units->sum(fn ($u) => (int) ($past[$u] ?? 0) + 1);
            foreach ($units as $u) {
                $weights[$u] = ['marks' => $marks * (((int) ($past[$u] ?? 0) + 1) / $total), 'subject' => $section['subject']];
            }
        }
        $unitIds = collect(array_keys($weights));
        $answers = $this->answers($student, $unitIds, $now)->groupBy('unit');
        $difficulty = ItemStat::query()->whereIn('question_id', $answers->flatten(1)->pluck('q.id'))->pluck('p_right', 'question_id');
        $patterns = Pattern::query()->join('topics', 'topics.id', '=', 'patterns.topic_id')->whereIn('topics.unit_id', $unitIds)->where('patterns.is_active', true)
            ->get(['patterns.id', 'patterns.name', 'topics.unit_id'])->groupBy('unit_id');
        $units = Unit::query()->whereIn('id', $unitIds)->get(['id', 'title', 'position'])->keyBy('id');

        $chapters = [];
        foreach ($weights as $u => $w) {
            $mine = $answers[$u] ?? collect();
            $pats = $patterns[$u] ?? collect();
            $metIds = $mine->pluck('q.pattern_id')->filter()->unique();
            $c = $this->chapter($mine, $pats->count(), $difficulty, $now, $pats->pluck('name', 'id')->all(),
                $pats->reject(fn ($p) => $metIds->contains($p->id))->pluck('name')->values()->all(), str_starts_with($exam->code, 'jee') ? Levels::JEE_TOP : Levels::NEET_TOP);
            // Sprint 19F: students see the chapter score out of 10.
            $chapters[] = ['unit_id' => $u, 'chapter' => $units[$u]->title ?? '', 'subject' => $w['subject'], 'marks' => round($w['marks'], 1), 'score10' => round($c['score'] / 10, 1)] + $c;
        }
        $totalMarks = array_sum(array_column($chapters, 'marks')) ?: 1;
        $readiness = (int) round(array_sum(array_map(fn ($c) => $c['score'] * $c['marks'], $chapters)) / $totalMarks);

        $answered = array_sum(array_column($chapters, 'answers'));

        return ['answered' => $answered, 'exam' => ['id' => $exam->id, 'code' => $exam->code, 'name' => $exam->name, 'max' => $maxMarks], 'readiness' => $readiness,
            'chapters' => $chapters, 'predicted' => $this->predicted($student, $exam, $readiness, $maxMarks, $now)];
    }

    /** A score range, never one number. */
    public function predicted(Student $student, Exam $exam, int $readiness, int $max, CarbonInterface $now): array
    {
        $mocks = TestAttempt::query()->where('student_id', $student->id)->where('exam_id', $exam->id)->whereIn('kind', ['mock'])
            ->whereNotNull('submitted_at')->where('submitted_at', '>=', $now->copy()->subDays(60))->where('max_score', '>', 0)
            ->latest('submitted_at')->take(3)->get(['score', 'max_score']);
        $fromReadiness = $readiness / 100 * $max;
        if ($mocks->isEmpty()) {
            $centre = $fromReadiness;
            $spread = 0.12 * $max;
            $basis = 'readiness';
        } else {
            $mockAvg = $mocks->avg(fn ($m) => max(0, $m->score) / $m->max_score) * $max; // normalised to this exam's maximum
            $centre = 0.6 * $mockAvg + 0.4 * $fromReadiness;
            $spread = [1 => 0.09, 2 => 0.07, 3 => 0.05][$mocks->count()] * $max;
            $basis = 'mocks';
        }
        $low = (int) max(0, round(($centre - $spread) / 5) * 5);
        $high = (int) min($max, round(($centre + $spread) / 5) * 5);

        // Learner walkthrough (Sprint 17): an early range like "0–110" only discourages, so it waits for enough answers or a mock.
        $answered = TestResponse::query()->join('test_attempts', 'test_attempts.id', '=', 'test_responses.test_attempt_id')
            ->where('test_attempts.student_id', $student->id)->whereNotNull('test_responses.answer')->count()
            + PracticeAttempt::query()->where('student_id', $student->id)->where('skipped', false)->count();

        return ['low' => $low, 'high' => max($low, $high), 'max' => $max, 'basis' => $basis, 'mocks' => $mocks->count(),
            'ready' => $mocks->isNotEmpty() || $answered >= 60];
    }

    /** The student's skill picture for every exam of their path, with the dream-college distance. */
    public function overview(Student $student): array
    {
        $targetId = $student->profile()->value('college_target_id');
        $target = $targetId ? CollegeTarget::query()->find($targetId) : null;
        $exams = $this->tests->exams($student)->map(function (Exam $exam) use ($student, $target) {
            $now = $this->forExam($student, $exam);
            $before = $this->forExam($student, $exam, now()->subDays(7));
            $old = collect($before['chapters'])->keyBy('unit_id');
            $now['chapters'] = collect($now['chapters'])->map(fn ($c) => $c + ['change' => $c['score'] - ($old[$c['unit_id']]['score'] ?? 0)])->all();
            $now['readiness_change'] = $now['readiness'] - $before['readiness'];
            if ($target && $target->exam_id === $exam->id) {
                $now['goal'] = $this->goal($target, $now);
            }

            return $now;
        })->values()->all();

        return ['exams' => $exams, 'targets' => CollegeTarget::query()->where('active', true)->whereIn('exam_id', $this->tests->exams($student)->pluck('id'))
            ->orderBy('name')->get(['id', 'exam_id', 'name', 'category', 'closing_score', 'year'])->all(), 'target_id' => $target?->id];
    }

    /** Distance to last year's closing score, and the chapters worth the most marks. */
    public function goal(CollegeTarget $target, array $exam): array
    {
        $p = $exam['predicted'];
        $chapters = collect($exam['chapters'])->map(fn ($c) => $c + ['worth' => (int) round($c['marks'] * (1 - $c['score'] / 100) * 0.5)])
            ->sortByDesc('worth')->take(2)->values();

        return [
            'target' => ['id' => $target->id, 'name' => $target->name, 'category' => $target->category, 'closing_score' => $target->closing_score, 'year' => $target->year],
            'gap_low' => max(0, $target->closing_score - $p['high']), 'gap_high' => max(0, $target->closing_score - $p['low']),
            'reached' => $p['low'] >= $target->closing_score,
            'best_chapters' => $chapters->map(fn ($c) => ['chapter' => $c['chapter'], 'worth' => $c['worth'], 'focus' => $c['focus']])->all(),
        ];
    }

    /** One chapter's "focus here next", for the morning tip (cheap: one chapter only). */
    public function focusFor(Student $student, int $unitId): ?array
    {
        $now = now();
        $answers = $this->answers($student, collect([$unitId]), $now);
        $pats = Pattern::query()->join('topics', 'topics.id', '=', 'patterns.topic_id')->where('topics.unit_id', $unitId)->where('patterns.is_active', true)
            ->get(['patterns.id', 'patterns.name']);
        $met = $answers->pluck('q.pattern_id')->filter()->unique();
        $c = $this->chapter($answers, $pats->count(), collect(), $now, $pats->pluck('name', 'id')->all(), $pats->reject(fn ($p) => $met->contains($p->id))->pluck('name')->values()->all());

        return $answers->isEmpty() ? null : $c['focus'];
    }

    /** "Focus here next" as one plain sentence. */
    public static function focusLine(?array $focus, string $chapter): ?string
    {
        return match ($focus['kind'] ?? null) {
            'misses' => __('skills.focus_misses', ['pattern' => $focus['pattern'], 'chapter' => $chapter, 'wrong' => $focus['wrong'], 'of' => $focus['of']]),
            'unmet' => __('skills.focus_unmet', ['pattern' => $focus['pattern'], 'chapter' => $chapter]),
            'climb' => __('skills.focus_climb', ['level' => $focus['level'], 'chapter' => $chapter]),
            default => null,
        };
    }
}
