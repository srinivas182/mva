<?php

namespace App\Services\Admission;

use App\Models\Student;
use App\Models\TalentEntry;
use App\Models\TalentSearch;
use App\Models\TestAttempt;
use App\Models\TestResponse;
use App\Services\Billing\Access;
use App\Services\Learning\Tests;
use App\Services\Messaging\Push;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 22E: the free MVA talent search and scholarship seats. One paper for everyone (fair),
 * on the exam's CBT screen. Light proctoring only: leaving the test screen is counted, and very
 * fast high scores and identical answer patterns are flagged for HQ. No camera, no photo. Seats
 * go to top scorers by need; winners get free access at once. No public rank list: each student
 * sees only their own result.
 */
class TalentSearches
{
    public const AWAY_LIMIT = 3;

    public const FAST_SECONDS = 8;

    public function __construct(private readonly Tests $tests, private readonly Access $access, private readonly Push $push, private readonly Certificates $certificates) {}

    /** Build the shared paper and open the search. */
    public function open(TalentSearch $search): TalentSearch
    {
        if (! $search->paper) {
            $paper = $this->tests->sharedPaper('mini_mock', $search->exam);
            $search->paper = ['sections' => $paper['sections'], 'marking' => $paper['marking'], 'minutes' => $paper['minutes']];
        }
        $search->status = 'open';
        $search->save();

        return $search;
    }

    /** Searches for the student's exams: open now, coming up, or with a result to show. */
    public function forStudent(Student $student): array
    {
        $exams = $this->tests->exams($student)->pluck('id');
        $entries = TalentEntry::query()->where('student_id', $student->id)->with('attempt')->get()->keyBy('talent_search_id');

        return TalentSearch::query()->with('exam')->whereIn('exam_id', $exams)
            ->where(fn ($q) => $q->where('status', '!=', 'draft')->orWhere('opens_at', '>', now()))
            ->orderByDesc('opens_at')->limit(10)->get()
            ->map(function (TalentSearch $s) use ($entries) {
                $e = $entries->get($s->id);
                $a = $e?->attempt;
                $state = match (true) {
                    (bool) $e && $e->award === 'awarded' => 'awarded',
                    $a && $a->status === 'submitted' => 'done',
                    $a && $a->status === 'in_progress' && $s->status === 'open' => 'in_progress',
                    $s->status === 'open' && now()->between($s->opens_at, $s->closes_at) => 'open',
                    now()->lt($s->opens_at) => 'upcoming',
                    default => 'closed',
                };

                return [
                    'id' => $s->id, 'title' => $s->title, 'exam' => $s->exam?->name, 'state' => $state,
                    'opens_at' => $s->opens_at->toIso8601String(), 'closes_at' => $s->closes_at->toIso8601String(),
                    'minutes' => (int) ($s->paper['minutes'] ?? 0), 'seats' => $s->seats, 'sponsor' => $s->sponsor,
                    'test_id' => $a?->id,
                    'result' => $a && $a->status === 'submitted' ? ['score' => $a->score, 'max' => $a->max_score, 'percent' => $a->max_score ? (int) round(max(0, $a->score) / $a->max_score * 100) : 0] : null,
                    'award_days' => $s->award_days,
                    'rules' => __('talent.rules'),
                ];
            })->values()->all();
    }

    public function start(Student $student, TalentSearch $search): TestAttempt
    {
        abort_unless($search->status === 'open' && now()->between($search->opens_at, $search->closes_at), 409, __('talent.closed'));
        abort_unless($this->tests->exams($student)->contains('id', $search->exam_id), 422, 'Choose this exam in your profile first.');

        return DB::transaction(function () use ($student, $search) {
            $entry = TalentEntry::query()->lockForUpdate()->firstOrCreate(['talent_search_id' => $search->id, 'student_id' => $student->id]);
            if ($entry->attempt) {
                return $entry->attempt; // one go only: an open test resumes, a finished one stays finished
            }
            $minutes = (int) $search->paper['minutes'];
            $attempt = $this->tests->startFixed($student, 'talent', $search->exam, null, [
                'title' => 'Talent search · '.$search->title, 'sections' => $search->paper['sections'], 'marking' => $search->paper['marking'], 'minutes' => $minutes,
            ], ['talent_search_id' => $search->id]);
            $deadline = now()->addMinutes($minutes);
            $attempt->update(['deadline_at' => $deadline->lt($search->closes_at) ? $deadline : $search->closes_at]);
            $entry->update(['test_attempt_id' => $attempt->id]);

            return $attempt;
        });
    }

    /** Light proctoring: the student left the test screen while it was open. */
    public function away(Student $student, TestAttempt $attempt): int
    {
        abort_unless($attempt->student_id === $student->id && $attempt->kind === 'talent', 404);
        $entry = TalentEntry::query()->where('test_attempt_id', $attempt->id)->firstOrFail();
        if ($attempt->status === 'in_progress') {
            $entry->increment('away_count');
        }

        return (int) $entry->fresh()->away_count;
    }

    /** After it closes: scores and flags for HQ. */
    public function close(TalentSearch $search): TalentSearch
    {
        $entries = TalentEntry::query()->where('talent_search_id', $search->id)->with('attempt')->get();
        foreach ($entries as $e) {
            if ($e->attempt?->status === 'in_progress') {
                $this->tests->submit($e->attempt); // time is up: what was saved counts
                $e->load('attempt');
            }
        }
        $answers = $entries->filter(fn ($e) => $e->attempt?->status === 'submitted')->mapWithKeys(fn ($e) => [$e->id => TestResponse::query()
            ->where('test_attempt_id', $e->test_attempt_id)->orderBy('position')->get(['answer', 'seconds', 'correct'])]);
        // Same right answers are expected; the same wrong answers (three or more, in the same places) are not.
        $signatures = $answers->map(function ($rows) {
            $wrong = $rows->values()->map(fn ($r, $i) => $r->correct === false ? $i.':'.json_encode($r->answer) : null)->filter();

            return $wrong->count() >= 3 ? md5($wrong->implode('|')) : null;
        })->filter();
        foreach ($entries as $e) {
            $a = $e->attempt;
            if (! $a || $a->status !== 'submitted') {
                continue;
            }
            $flags = [];
            if ($e->away_count >= self::AWAY_LIMIT) {
                $flags[] = __('talent.flags.away', ['n' => $e->away_count]);
            }
            $rows = $answers[$e->id];
            $answered = $rows->filter(fn ($r) => $r->answer !== null);
            $median = $answered->pluck('seconds')->sort()->values()->get(intdiv(max(1, $answered->count()) - 1, 2)) ?? 0;
            $percent = $a->max_score ? max(0, $a->score) / $a->max_score : 0;
            if ($answered->count() >= 10 && $median < self::FAST_SECONDS && $percent >= 0.7) {
                $flags[] = __('talent.flags.fast', ['s' => $median]);
            }
            if (($sig = $signatures->get($e->id)) && $signatures->filter(fn ($x) => $x === $sig)->count() > 1) {
                $flags[] = __('talent.flags.same');
            }
            $e->update(['score' => $a->score, 'max_score' => $a->max_score, 'flags' => $flags ?: null]);
        }
        $search->update(['status' => 'closed']);

        return $search;
    }

    /**
     * Seats go to top scorers by need: the best scorers (twice as many as seats, unflagged or
     * cleared) are ordered by family income band (lowest first), then score.
     */
    public function award(TalentSearch $search): int
    {
        abort_unless($search->status === 'closed', 409, 'Close the talent search first.');
        $bands = config('certificates.questions.income');
        $pool = TalentEntry::query()->where('talent_search_id', $search->id)->whereNotNull('score')->with('student.profile')->get()
            ->filter(fn ($e) => empty($e->flags) || $e->cleared)
            ->sortByDesc('score')->take(max(0, $search->seats * 2))
            ->sortBy([
                fn ($a, $b) => $this->need($a, $bands) <=> $this->need($b, $bands),
                fn ($a, $b) => $b->score <=> $a->score,
            ])->take($search->seats);
        foreach ($pool as $e) {
            $this->access->extend($e->student, 'talent', $search->package_id, 0, (int) $search->award_days);
            $e->update(['award' => 'awarded', 'awarded_at' => now()]);
            $this->push->toStudent($e->student, __('talent.push.title'), __('talent.push.body', ['days' => $search->award_days, 'sponsor' => $search->sponsor ?: 'Mayura']), ['screen' => 'talent'], 'tips', true);
        }
        $search->update(['status' => 'awarded']);

        return $pool->count();
    }

    private function need(TalentEntry $e, array $bands): int
    {
        $income = $this->certificates->answers($e->student)['income'] ?? null;
        $i = $income ? array_search($income, $bands, true) : false;

        return $i === false ? count($bands) : (int) $i; // unknown income goes after known need
    }

    /** Hourly: open searches whose time has come and close the ones that have ended. */
    public function tick(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $opened = 0;
        $closed = 0;
        foreach (TalentSearch::query()->where('status', 'draft')->where('opens_at', '<=', $now)->where('closes_at', '>', $now)->get() as $s) {
            try {
                $this->open($s);
                $opened++;
            } catch (\Throwable) {
                // not enough checked questions yet: HQ sees it as still a draft
            }
        }
        foreach (TalentSearch::query()->where('status', 'open')->where('closes_at', '<=', $now)->get() as $s) {
            $this->close($s);
            $closed++;
        }

        return ['opened' => $opened, 'closed' => $closed];
    }
}
