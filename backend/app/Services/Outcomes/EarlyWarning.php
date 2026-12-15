<?php

namespace App\Services\Outcomes;

use App\Models\BatchFaculty;
use App\Models\BatchStudent;
use App\Models\MentorAssignment;
use App\Models\StudentProfile;
use App\Models\StudyAlert;
use App\Models\StudyDay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Sprint 15B: noticing early when a student drifts, so a person checks in before the student
 * is lost. Gargi's own kind messages to the student are unchanged; this adds the human.
 * - quiet: no study (5+ minutes) for 4 days, after at least 2 active days in the 2 weeks before.
 * - halved: the last 7 days' minutes fell below half of the 7 days before (which had 90+ minutes).
 * The student never sees an alert. Mentors and lecturers see only their own students, and
 * never anything about wellbeing.
 */
class EarlyWarning
{
    public const QUIET_DAYS = 4;

    public const ACTIVE_MINUTES = 5;

    public const REASONS = [
        'quiet' => 'No study for 4 days',
        'halved' => 'Study time halved this week',
    ];

    /** Creates new alerts and closes the ones where the student has come back. Returns how many were created. */
    public function run(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $this->closeComebacks($today);
        $ids = StudentProfile::query()->whereNotNull('onboarded_at')->pluck('student_id');
        $days = StudyDay::query()->whereIn('student_id', $ids)->where('day', '>=', $today->subDays(27)->toDateString())->get()
            ->groupBy('student_id');
        $open = StudyAlert::query()->whereNull('resolved_at')->get()->groupBy('student_id');
        $recentHalved = StudyAlert::query()->where('reason', 'halved')->where('day', '>=', $today->subDays(7)->toDateString())->pluck('student_id')->flip();
        $created = 0;
        foreach ($ids as $id) {
            $mine = $days->get($id, collect());
            $minutesIn = fn (int $fromAgo, int $toAgo) => (int) $mine->filter(fn (StudyDay $d) => $d->day->betweenIncluded($today->subDays($fromAgo), $today->subDays($toAgo)->endOfDay()))
                ->sum(fn (StudyDay $d) => $d->minutes());
            $activeIn = fn (int $fromAgo, int $toAgo) => $mine->filter(fn (StudyDay $d) => $d->minutes() >= self::ACTIVE_MINUTES && $d->day->betweenIncluded($today->subDays($fromAgo), $today->subDays($toAgo)->endOfDay()))->count();
            $hasOpen = fn (string $r) => $open->get($id, collect())->contains('reason', $r);

            if ($activeIn(self::QUIET_DAYS - 1, 0) === 0 && $activeIn(self::QUIET_DAYS + 13, self::QUIET_DAYS) >= 2 && ! $hasOpen('quiet')) {
                $last = $mine->filter(fn (StudyDay $d) => $d->minutes() >= self::ACTIVE_MINUTES)->max('day');
                $created += $this->create($id, 'quiet', $today, ['last_studied' => $last?->toDateString()]);

                continue;
            }
            $thisWeek = $minutesIn(6, 0);
            $lastWeek = $minutesIn(13, 7);
            if ($lastWeek >= 90 && $thisWeek < $lastWeek / 2 && $thisWeek > 0 && ! $hasOpen('halved') && ! $recentHalved->has($id)) {
                $created += $this->create($id, 'halved', $today, ['this_week' => $thisWeek, 'last_week' => $lastWeek]);
            }
        }

        return $created;
    }

    private function create(int $studentId, string $reason, CarbonImmutable $today, array $details): int
    {
        $alert = StudyAlert::query()->firstOrCreate(['student_id' => $studentId, 'reason' => $reason, 'day' => $today->toDateString()], ['details' => $details]);

        return $alert->wasRecentlyCreated ? 1 : 0;
    }

    /** A student who studied after an alert has come back: the alert closes on its own. */
    private function closeComebacks(CarbonImmutable $today): void
    {
        foreach (StudyAlert::query()->whereNull('resolved_at')->get() as $a) {
            $since = $a->reason === 'quiet' ? $a->day->copy()->addDay() : $a->day->copy()->addDays(3);
            $back = StudyDay::query()->where('student_id', $a->student_id)->where('day', '>=', $since->toDateString())->get()
                ->contains(fn (StudyDay $d) => $d->minutes() >= ($a->reason === 'quiet' ? self::ACTIVE_MINUTES : 30));
            if ($back) {
                $a->update(['resolved_at' => now(), 'resolution' => 'came_back']);
            }
        }
    }

    /**
     * Who should check in: the student's mentor and the lecturers of their active batches.
     *
     * @return Collection<int, int> user ids
     */
    public function peopleFor(int $studentId): Collection
    {
        $mentor = MentorAssignment::query()->where('student_id', $studentId)->whereNull('ended_at')->pluck('mentor_id');
        $batches = BatchStudent::query()->where('student_id', $studentId)->where('status', 'active')->pluck('batch_id');
        $lecturers = BatchFaculty::query()->whereIn('batch_id', $batches)->pluck('user_id');

        return $mentor->merge($lecturers)->unique()->values();
    }

    /** One short email a day to each mentor or lecturer with new alerts; no student names in the email. */
    public function notify(): int
    {
        $alerts = StudyAlert::query()->whereNull('resolved_at')->whereNull('notified_at')->get();
        $byPerson = [];
        foreach ($alerts as $a) {
            foreach ($this->peopleFor($a->student_id) as $uid) {
                $byPerson[$uid][] = $a->id;
            }
        }
        $sent = 0;
        foreach (User::query()->whereIn('id', array_keys($byPerson))->get() as $u) {
            if (! $u->email) {
                continue;
            }
            $n = count($byPerson[$u->id]);
            $where = $u->can('mentor') ? url('/mentor') : url('/faculty');
            Mail::raw(
                "Hello {$u->name},\n\n".($n === 1 ? 'One of your students has' : "{$n} of your students have")." gone quiet or slowed down this week. A short, kind check-in today often brings them back.\n\nSee who and why: {$where}\n\nMayura Virtual Academy",
                fn ($m) => $m->to($u->email)->subject($n === 1 ? 'A student to check in with today' : "{$n} students to check in with today"),
            );
            $sent++;
        }
        StudyAlert::query()->whereIn('id', $alerts->pluck('id'))->update(['notified_at' => now()]);

        return $sent;
    }

    /** Open alerts for these students, for a mentor's or lecturer's page. */
    public function openFor(array $studentIds): array
    {
        return StudyAlert::query()->with('student:id,name')->whereIn('student_id', $studentIds ?: [0])->whereNull('resolved_at')->orderBy('day')->get()
            ->map(fn (StudyAlert $a) => ['id' => $a->id, 'student_id' => $a->student_id, 'name' => $a->student?->name ?: 'Student', 'reason' => self::REASONS[$a->reason],
                'since' => $a->day->format('j M'), 'detail' => $a->reason === 'halved' ? "{$a->details['last_week']} min the week before, {$a->details['this_week']} min this week"
                    : (($a->details['last_studied'] ?? null) ? 'Last studied '.CarbonImmutable::parse($a->details['last_studied'])->format('j M') : null)])
            ->values()->all();
    }

    public function checkedIn(StudyAlert $alert, User $by): void
    {
        abort_unless($this->peopleFor($alert->student_id)->contains($by->id), 403);
        $alert->update(['resolved_at' => now(), 'resolved_by' => $by->id, 'resolution' => 'checked_in']);
    }
}
