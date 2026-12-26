<?php

namespace App\Services\Content;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\ContentReport;
use App\Models\ItemStat;
use App\Models\LessonProgress;
use App\Models\LessonQuality;
use App\Models\LessonScene;
use App\Models\Question;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 17A: how each question and lesson really works for students.
 *
 * For every question with enough answers (practice and tests, expert learners never counted):
 * - share right, median time and which option each answer chose;
 * - discrimination: share right among stronger students minus share right among weaker students
 *   (top and bottom 27% by overall share right);
 * - the level its real difficulty matches, compared with the other questions of its chapter.
 * A question one level off is moved (HQ setting); two or more levels off waits for HQ. A question
 * that stronger students get wrong more often than weaker ones, or whose wrong option draws stronger
 * students more than the key, is held for HQ unless an expert approved it.
 */
class ItemAnalytics
{
    public const DEFAULTS = [
        'min_answers' => 30,
        'auto_relevel' => 1,
        'window_days' => 180,
    ];

    /** Expected share right per level when a chapter has too little data of its own. */
    public const LEVEL_P = [1 => 0.85, 2 => 0.72, 3 => 0.58, 4 => 0.45, 5 => 0.32, 6 => 0.22, 7 => 0.14];

    public function rules(): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key((array) AppSetting::get('items.rules', []), self::DEFAULTS));
    }

    /** @return Collection<int, object{question_id:int, student_id:int, correct:bool, seconds:?int, answer:mixed}> */
    private function answers(): Collection
    {
        $since = now()->subDays((int) $this->rules()['window_days']);
        $experts = Student::query()->where('expert_reviewer', true)->pluck('id');
        $practice = DB::table('practice_attempts')->where('created_at', '>=', $since)->where('skipped', false)
            ->whereNotIn('student_id', $experts)->select('question_id', 'student_id', 'correct', 'seconds', 'answer');
        $tests = DB::table('test_responses')->join('test_attempts', 'test_attempts.id', '=', 'test_responses.test_attempt_id')
            ->whereNotNull('test_attempts.submitted_at')->where('test_attempts.created_at', '>=', $since)->whereNotNull('test_responses.answer')
            ->whereNotIn('test_attempts.student_id', $experts)
            ->select('test_responses.question_id', 'test_attempts.student_id', 'test_responses.correct', 'test_responses.seconds', 'test_responses.answer');

        return $practice->unionAll($tests)->get()->map(function ($r) {
            $r->correct = (bool) $r->correct;
            $r->answer = is_string($r->answer) ? json_decode($r->answer, true) : $r->answer;

            return $r;
        });
    }

    /** @return array{questions: int, relevelled: int, held: int, review: int} */
    public function run(): array
    {
        $rules = $this->rules();
        $all = $this->answers();
        $ability = $all->groupBy('student_id')->map(fn ($g) => $g->count() >= 10 ? $g->avg(fn ($r) => $r->correct ? 1 : 0) : null)->filter(fn ($v) => $v !== null);
        $byQuestion = $all->groupBy('question_id')->filter(fn ($g) => $g->count() >= (int) $rules['min_answers']);
        $questions = Question::query()->with('topic:id,unit_id')->whereIn('id', $byQuestion->keys())->get()->keyBy('id');

        $stats = [];
        foreach ($byQuestion as $qid => $rows) {
            $q = $questions[$qid] ?? null;
            if (! $q) {
                continue;
            }
            $stats[$qid] = $this->measure($q, $rows, $ability);
        }

        // Each chapter's own picture of each level, where it has at least three measured questions.
        $chapterP = collect($stats)->groupBy(fn ($s) => $questions[$s['question_id']]->topic->unit_id.'|'.$questions[$s['question_id']]->level)
            ->filter(fn ($g) => $g->count() >= 3)->map(fn ($g) => $g->median('p_right'));

        $out = ['questions' => 0, 'relevelled' => 0, 'held' => 0, 'review' => 0];
        foreach ($stats as $qid => $s) {
            $q = $questions[$qid];
            $expected = [];
            foreach (self::LEVEL_P as $level => $p) {
                $expected[$level] = (float) ($chapterP["{$q->topic->unit_id}|{$level}"] ?? $p);
            }
            $s['suggested_level'] = (int) collect($expected)->map(fn ($p) => abs($p - $s['p_right']))->sort()->keys()->first();
            $gap = abs($s['suggested_level'] - $q->level);
            $flags = $s['flags'];
            $expertApproved = $q->status === ReviewStatus::Approved && $q->decisions()->exists();

            if ($gap === 1 && $rules['auto_relevel'] && ! $expertApproved) {
                $q->forceFill(['level_before' => $q->level_before ?? $q->level, 'level' => $s['suggested_level']])->saveQuietly();
                AuditLog::record('item.relevelled', $q, ['from' => $q->level_before, 'to' => $s['suggested_level'], 'p_right' => $s['p_right']]);
                $out['relevelled']++;
            } elseif ($gap >= 2 || ($gap === 1 && $expertApproved)) {
                $flags[] = 'relevel_review';
                $out['review']++;
            }
            if (array_intersect($flags, ['confusing', 'key_doubt']) && ! $expertApproved && ! $q->flagged) {
                $q->forceFill([
                    'status' => ReviewStatus::InReview, 'flagged' => true,
                    'checks' => array_merge($q->checks ?? [], ['analytics' => ['flags' => $flags, 'p_right' => $s['p_right'], 'discrimination' => $s['discrimination']]]),
                ])->saveQuietly();
                AuditLog::record('item.held', $q, ['flags' => $flags]);
                $out['held']++;
            }
            ItemStat::query()->updateOrCreate(['question_id' => $qid], array_merge($s, ['flags' => array_values(array_unique($flags))]));
            $out['questions']++;
        }

        return $out;
    }

    private function measure(Question $q, Collection $rows, Collection $ability): array
    {
        $n = $rows->count();
        $p = round($rows->filter(fn ($r) => $r->correct)->count() / $n, 3);
        $seconds = $rows->pluck('seconds')->filter()->sort()->values();
        $choice = in_array($q->answer_type, ['single', 'multiple', 'match'], true);
        $first = fn ($r) => is_array($r->answer) ? (string) ($r->answer[0] ?? $r->answer['value'] ?? '') : (string) $r->answer;
        $options = $choice ? $rows->countBy($first)->map(fn ($c) => round($c / $n, 3))->sortKeys()->all() : null;

        $ranked = $rows->filter(fn ($r) => $ability->has($r->student_id))->sortBy(fn ($r) => $ability[$r->student_id])->values();
        $k = (int) floor($ranked->count() * 0.27);
        $d = null;
        $flags = [];
        if ($k >= 5) {
            $low = $ranked->take($k);
            $high = $ranked->slice(-$k);
            $pHigh = $high->filter(fn ($r) => $r->correct)->count() / $k;
            $d = round($pHigh - $low->filter(fn ($r) => $r->correct)->count() / $k, 3);
            if ($d < 0) {
                $flags[] = 'confusing'; // stronger students get it wrong more often than weaker ones
            }
            if ($choice) {
                $key = collect($q->options ?? [])->where('is_correct', true)->pluck('label')->all();
                $wrongTop = $high->reject(fn ($r) => $r->correct)->countBy($first)->except($key)->sortDesc();
                if ($wrongTop->isNotEmpty() && $wrongTop->first() / $k > $pHigh) {
                    $flags[] = 'key_doubt'; // a wrong option draws stronger students more than the key
                }
            }
        }

        return [
            'question_id' => $q->id, 'answers' => $n, 'p_right' => $p, 'discrimination' => $d,
            'median_seconds' => $seconds->isEmpty() ? null : (int) $seconds[intdiv($seconds->count(), 2)],
            'options' => $options, 'flags' => $flags,
        ];
    }

    /**
     * Lesson quality, 0–100, from at least 10 learners: finishing the lesson, "now you try" answers
     * and open reports.
     */
    public function lessons(): int
    {
        $experts = Student::query()->where('expert_reviewer', true)->pluck('id');
        $rows = LessonProgress::query()->whereNotIn('student_id', $experts)
            ->selectRaw('content_item_id, count(distinct student_id) as learners, sum(case when completed_at is not null then 1 else 0 end) as done, count(*) as n, sum(try_right) as r, sum(try_wrong) as w')
            ->groupBy('content_item_id')->get();
        $made = 0;
        foreach ($rows as $row) {
            $item = ContentItem::query()->where('type', ContentType::LessonScript)->find($row->content_item_id);
            if (! $item) {
                continue;
            }
            $completion = $row->n ? round($row->done / $row->n, 3) : null;
            $tries = (int) $row->r + (int) $row->w;
            $right = $tries ? round($row->r / $tries, 3) : null;
            $reports = ContentReport::query()->where('status', 'open')->where(fn ($w) => $w
                ->where(fn ($x) => $x->where('reportable_type', $item->getMorphClass())->where('reportable_id', $item->id))
                ->orWhere(fn ($x) => $x->where('reportable_type', (new LessonScene)->getMorphClass())
                    ->whereIn('reportable_id', LessonScene::query()->where('content_item_id', $item->id)->select('id'))))->count();
            $score = $row->learners >= 10 ? (int) round(100 * (0.4 * $completion + 0.4 * ($right ?? $completion) + 0.2 * (1 - min(1, $reports / 5)))) : null;
            $notes = array_values(array_filter([
                $completion !== null && $completion < 0.5 ? 'Many students leave before the end: check the pacing and length.' : null,
                $right !== null && $right < 0.5 ? 'Most "now you try" answers are wrong: the explanation before them may be unclear.' : null,
                $reports > 0 ? "{$reports} open reports." : null,
            ]));
            LessonQuality::query()->updateOrCreate(['content_item_id' => $item->id], [
                'learners' => (int) $row->learners, 'completion' => $completion, 'checkpoint_right' => $right,
                'reports' => $reports, 'score' => $score, 'notes' => $notes,
            ]);
            $made++;
        }

        return $made;
    }
}
