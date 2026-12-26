<?php

namespace App\Services\College;

use App\Models\AppSetting;
use App\Models\Batch;
use App\Models\BatchStudent;
use App\Models\PracticeAttempt;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Models\TestAttempt;
use App\Models\TestResponse;
use App\Services\Learning\Habit;
use App\Services\Learning\Mastery;
use App\Services\Messaging\Push;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sprint 23C: motivation without fear.
 * - Effort shout-outs: each week, only students who opted in, only the top 3–5 by effort
 *   (questions solved) and the fastest correct; never anyone at the bottom, never marks.
 * - Batch challenges: every batch of a college works towards the same weekly goal (questions per
 *   student); all can reach it, and the batch ahead is celebrated.
 * - Badges for effort and mastery (streaks, question counts, first toughest-level answer, first
 *   chapter mastered, first full mock).
 * Lecturers see every student's effort privately in their portal.
 */
class Effort
{
    public const BADGES = ['streak_7', 'streak_30', 'questions_100', 'questions_500', 'questions_1000', 'first_l5', 'first_mastered', 'first_mock'];

    public const MIN_SOLVED = 20; // a shout-out needs real work in the week

    public const MIN_FAST = 15; // fastest correct needs at least this many right answers

    public function __construct(private readonly Push $push, private readonly Habit $habit, private readonly Mastery $mastery) {}

    /** The week (Monday to Sunday, India time) that contains $now. */
    public static function week(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $from = $now->startOfWeek();

        return [$from, $from->addDays(7)];
    }

    /** Effort per student in a window: questions solved, right answers and the median seconds of right practice answers. */
    public function effort(array $ids, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $practice = PracticeAttempt::query()->whereIn('student_id', $ids)->where('skipped', false)->whereBetween('created_at', [$from->utc(), $to->utc()])
            ->get(['student_id', 'correct', 'seconds']);
        $tests = TestResponse::query()->join('test_attempts', 'test_attempts.id', '=', 'test_responses.test_attempt_id')
            ->whereIn('test_attempts.student_id', $ids)->where('test_attempts.status', 'submitted')->whereBetween('test_attempts.submitted_at', [$from->utc(), $to->utc()])
            ->whereNotNull('test_responses.answer')->get(['test_attempts.student_id', 'test_responses.correct']);

        return collect($ids)->mapWithKeys(function ($id) use ($practice, $tests) {
            $p = $practice->where('student_id', $id);
            $t = $tests->where('student_id', $id);
            $fast = $p->where('correct', true)->where('seconds', '>', 0)->pluck('seconds')->sort()->values();

            return [$id => [
                'solved' => $p->count() + $t->count(),
                'right' => $p->where('correct', true)->count() + $t->where('correct', true)->count(),
                'median_seconds' => $fast->count() >= self::MIN_FAST ? (int) $fast->get(intdiv($fast->count() - 1, 2)) : null,
            ]];
        });
    }

    private static function shortName(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        return trim(($parts[0] ?? '').(isset($parts[1]) ? ' '.mb_substr($parts[1], 0, 1).'.' : ''));
    }

    /** This week's shout-outs for a batch: the top 3–5 by effort (opted in) and the fastest correct. */
    public function shoutouts(Batch $batch, ?CarbonImmutable $now = null): array
    {
        [$from, $to] = self::week($now);
        $ids = Student::query()->whereIn('id', $batch->activeStudentIds())->whereHas('profile', fn ($q) => $q->where('shoutout_ok', true))->pluck('id')->all();
        $effort = $this->effort($ids, $from, $to);
        $names = Student::query()->whereIn('id', $ids)->pluck('name', 'id');
        $eligible = $effort->filter(fn ($e) => $e['solved'] >= self::MIN_SOLVED);
        if ($eligible->count() < 3) {
            return ['effort' => [], 'fastest' => null, 'week_of' => $from->toDateString()];
        }
        $take = count($batch->activeStudentIds()) >= 20 ? 5 : 3;
        $top = $eligible->sortByDesc('solved')->take($take)->map(fn ($e, $id) => ['name' => self::shortName($names[$id] ?? ''), 'solved' => $e['solved']])->values()->all();
        $fast = $eligible->filter(fn ($e) => $e['median_seconds'] !== null)->sortBy('median_seconds')->keys()->first();

        return [
            'effort' => $top,
            'fastest' => $fast ? ['name' => self::shortName($names[$fast] ?? ''), 'seconds' => $effort[$fast]['median_seconds']] : null,
            'week_of' => $from->toDateString(),
        ];
    }

    /** The college's batch challenge this week: every batch's progress towards the same goal. */
    public function challenge(Batch $batch, ?CarbonImmutable $now = null): array
    {
        [$from, $to] = self::week($now);
        $goal = (int) AppSetting::get('community.weekly_goal', 100);
        $rows = Batch::query()->where('partner_id', $batch->partner_id)->where('active', true)->orderBy('name')->get()->map(function (Batch $b) use ($from, $to, $goal) {
            $ids = $b->activeStudentIds();
            $solved = $ids ? (int) $this->effort($ids, $from, $to)->sum('solved') : 0;
            $per = $ids ? round($solved / count($ids), 1) : 0;

            return ['id' => $b->id, 'name' => $b->name, 'students' => count($ids), 'per_student' => $per, 'percent' => (int) min(100, round(100 * $per / max(1, $goal)))];
        });
        // "Ahead" only means something with two or more batches that have students.
        $ahead = $rows->where('students', '>', 0)->count() >= 2 ? $rows->where('students', '>', 0)->sortByDesc('per_student')->first() : null;

        return ['goal' => $goal, 'week_of' => $from->toDateString(), 'batches' => $rows->values()->all(), 'ahead' => $ahead && $ahead['per_student'] > 0 ? $ahead['name'] : null, 'yours' => $batch->id];
    }

    /** Badges earned so far (awarding any new ones). */
    public function badges(Student $student, bool $notify = false): array
    {
        $have = StudentBadge::query()->where('student_id', $student->id)->pluck('earned_at', 'badge');
        $new = [];
        $total = null;
        foreach (self::BADGES as $b) {
            if ($have->has($b)) {
                continue;
            }
            $earned = match ($b) {
                'streak_7', 'streak_30' => ($this->habit->summary($student)['streak'] ?? 0) >= (int) substr($b, 7),
                'questions_100', 'questions_500', 'questions_1000' => ($total ??= PracticeAttempt::query()->where('student_id', $student->id)->where('skipped', false)->count()) >= (int) substr($b, 10),
                'first_l5' => PracticeAttempt::query()->where('student_id', $student->id)->where('correct', true)->where('level', '>=', 5)->exists(),
                'first_mastered' => collect($this->mastery->states($student, PracticeAttempt::query()->where('student_id', $student->id)->whereNotNull('unit_id')->distinct()->pluck('unit_id')->all()))
                    ->contains(fn ($s) => ($s['state'] ?? null) === 'mastered'),
                'first_mock' => TestAttempt::query()->where('student_id', $student->id)->where('kind', 'mock')->where('status', 'submitted')->exists(),
                default => false,
            };
            if ($earned) {
                StudentBadge::query()->create(['student_id' => $student->id, 'badge' => $b, 'earned_at' => now()]);
                $new[] = $b;
                $have[$b] = now();
            }
        }
        if ($notify && $new) {
            $this->push->toStudent($student, __('badges.push.title'), __("badges.list.{$new[0]}.name").' — '.__("badges.list.{$new[0]}.why"), ['screen' => 'batch']);
        }

        return collect(self::BADGES)->map(fn ($b) => [
            'key' => $b, 'name' => __("badges.list.{$b}.name"), 'why' => __("badges.list.{$b}.why"),
            'earned_at' => isset($have[$b]) ? CarbonImmutable::parse($have[$b])->toDateString() : null, 'new' => in_array($b, $new, true),
        ])->all();
    }

    /** The student's "your batch this week" page. */
    public function forStudent(Student $student): array
    {
        $member = BatchStudent::query()->where('student_id', $student->id)->where('status', 'active')->with('batch')->first();
        [$from, $to] = self::week();

        return [
            'batch' => $member ? ['id' => $member->batch->id, 'name' => $member->batch->name] : null,
            'challenge' => $member ? $this->challenge($member->batch) : null,
            'shoutouts' => $member ? $this->shoutouts($member->batch) : null,
            'mine' => $this->effort([$student->id], $from, $to)->first(),
            'shoutout_ok' => (bool) $student->profile?->shoutout_ok,
            'badges' => $this->badges($student),
        ];
    }

    /** The lecturer's private view: every student's effort this week (never shown to students). */
    public function forLecturer(Batch $batch): array
    {
        [$from, $to] = self::week();
        $ids = $batch->activeStudentIds();
        $names = Student::query()->whereIn('id', $ids)->pluck('name', 'id');

        return $this->effort($ids, $from, $to)->map(fn ($e, $id) => ['id' => $id, 'name' => $names[$id] ?? ''] + $e + ['accuracy' => $e['solved'] ? (int) round(100 * $e['right'] / $e['solved']) : null])
            ->sortBy('name')->values()->all();
    }

    /** Daily: award new badges to students active in the last two days. */
    public function awardAll(): int
    {
        $n = 0;
        $ids = PracticeAttempt::query()->where('created_at', '>=', now()->subDays(2))->distinct()->pluck('student_id');
        foreach (Student::query()->with('profile')->whereIn('id', $ids)->get() as $s) {
            $before = StudentBadge::query()->where('student_id', $s->id)->count();
            $this->badges($s, true);
            $n += StudentBadge::query()->where('student_id', $s->id)->count() - $before;
        }

        return $n;
    }
}
