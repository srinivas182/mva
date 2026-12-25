<?php

namespace App\Services\Learning;

use App\Models\PracticeAttempt;
use App\Models\Student;
use App\Models\Topic;
use App\Support\Levels;
use Illuminate\Support\Collection;

/**
 * Sprint 19F: where a student stands on a topic's depth ladder, and a score out of 10 that only ever
 * rises as new levels are cleared. A level is cleared with at least 3 answers there and 70% right
 * (last 120 days). Score = 10 × (highest cleared level + progress on the next) ÷ the exam's top level.
 * The message always names the next step; levels above the exam's top are "beyond" stretch.
 */
class LevelLadder
{
    public const MIN_ANSWERS = 3;

    public const CLEAR_SHARE = 0.7;

    /** @param Collection<int, object{level:int, n:int, r:int}>|null $rows */
    public function forTopic(Topic $topic, Student $student, ?Collection $rows = null): array
    {
        $rows ??= PracticeAttempt::query()->join('questions', 'questions.id', '=', 'practice_attempts.question_id')
            ->where('practice_attempts.student_id', $student->id)->where('questions.topic_id', $topic->id)
            ->where('practice_attempts.skipped', false)->where('practice_attempts.created_at', '>=', now()->subDays(120))
            ->selectRaw('questions.level as level, count(*) as n, sum(case when practice_attempts.correct then 1 else 0 end) as r')
            ->groupBy('questions.level')->get();

        return $this->ladder($rows->keyBy('level'), Levels::topFor($student));
    }

    public function ladder(Collection $byLevel, int $top): array
    {
        $cleared = 0;
        $levels = [];
        foreach (range(1, Levels::MAX) as $l) {
            $row = $byLevel->get($l);
            $n = (int) ($row->n ?? 0);
            $r = (int) ($row->r ?? 0);
            $isCleared = $n >= self::MIN_ANSWERS && $r / max(1, $n) >= self::CLEAR_SHARE;
            if ($isCleared) {
                $cleared = max($cleared, $l);
            }
            $levels[$l] = ['level' => $l, 'name' => Levels::NAMES[$l], 'answered' => $n, 'right' => $r, 'cleared' => $isCleared, 'beyond' => $l > $top];
        }
        $next = min(Levels::MAX, $cleared + 1);
        $nextRow = $levels[$next];
        $progress = $cleared >= $top ? 0 : min(1, $nextRow['right'] / self::MIN_ANSWERS) * 0.9;
        $score = round(10 * min(1, ($cleared + $progress) / $top), 1);
        foreach ($levels as $l => &$v) {
            $v['state'] = $v['cleared'] || $l <= $cleared ? 'cleared' : ($l === $next ? 'next' : ($v['answered'] > 0 ? 'trying' : 'ahead'));
        }
        unset($v);

        return [
            'score' => $score, 'top' => $top, 'cleared' => $cleared, 'next' => $cleared >= Levels::MAX ? null : $next,
            'levels' => array_values($levels),
            'message' => match (true) {
                $cleared === 0 => __('levels.start'),
                $cleared >= Levels::MAX => __('levels.all'),
                $cleared >= $top => __('levels.top_done', ['level' => $cleared, 'next' => $next]),
                default => __('levels.next', ['level' => $cleared, 'next' => $next, 'name' => Levels::NAMES[$next]]),
            },
        ];
    }
}
