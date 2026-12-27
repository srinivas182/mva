<?php

namespace App\Services\Learning;

use App\Enums\ContentType;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\Encouragement;
use App\Models\Mistake;
use App\Models\PlanTask;
use App\Models\PracticeAttempt;
use App\Models\PushToken;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\TestAttempt;
use App\Models\Tip;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\WellbeingCheckin;
use App\Services\College\Faculty;
use App\Services\Content\Publishing;
use App\Services\Content\VideoSet;
use App\Services\Exams\ExamChecklist;
use App\Services\Exams\ExamDays;
use App\Services\Exams\Rehearsals;
use App\Services\Messaging\Messenger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Morning and night tips from Gargi (Sprint 7A), at the times the student chose in onboarding.
 *
 * - Morning: today's focus from the plan, one trap to watch in today's chapter, and the mistakes
 *   that come back today.
 * - Night: what went well today; a kind word when the day or the week was lighter than planned
 *   (never a red mark); what tomorrow starts with (the weekly test, or a mistake coming back).
 * - Built only from the student's own learning: no ads, no trackers, nothing shared.
 * - Every tip goes into the in-app feed. A notification is sent only when the student allowed
 *   notifications and the time is outside their quiet hours. Notifications are free (Expo push);
 *   WhatsApp tips stay off unless HQ turns them on (decision 13 Dec 2026).
 */
class Tips
{
    public const PUSH_URL = 'https://exp.host/--/api/v2/push/send';

    /** Builds (or returns) the tip for a slot on a day. */
    public function build(Student $student, string $slot, ?CarbonImmutable $day = null): Tip
    {
        $day ??= Planner::today();
        $existing = Tip::query()->where('student_id', $student->id)->whereDate('day', $day->toDateString())->where('slot', $slot)->first();
        if ($existing) {
            return $existing;
        }
        [$title, $lines, $data] = $slot === 'morning' ? $this->morning($student, $day) : $this->night($student, $day);

        return Tip::create(['student_id' => $student->id, 'day' => $day->toDateString(), 'slot' => $slot, 'title' => $title, 'lines' => array_values(array_filter($lines)), 'data' => $data]);
    }

    private function firstName(Student $student): ?string
    {
        $name = trim((string) $student->name);

        return $name !== '' ? Str::before($name, ' ') : null;
    }

    private function morning(Student $student, CarbonImmutable $day): array
    {
        $plan = app(Planner::class)->day($student, $day);
        $first = collect($plan['tasks'])->firstWhere('status', 'planned');
        $lines = [$first ? __('tips.focus', ['title' => $first['title']]) : __('tips.rest')];

        // One trap to watch, from the first chapter of the day (rotating day by day).
        $units = collect($plan['tasks'])->pluck('unit_id')->filter()->unique()->values()->all();
        $traps = Flashcards::items($units, ContentType::Traps)->flatMap(fn ($i) => $i->body['items'] ?? [])->values();
        if ($traps->isNotEmpty()) {
            $trap = $traps[$day->dayOfYear % $traps->count()];
            $lines[] = __('tips.trap', ['trap' => rtrim($trap['trap'], '.'), 'avoid' => $trap['how_to_avoid']]);
        }
        // Sprint 17B: the morning tip points to "focus here next" in the day's first chapter.
        if ($first['unit_id'] ?? null) {
            $chapter = (string) Unit::query()->whereKey($first['unit_id'])->value('title');
            if ($line = Skills::focusLine(app(Skills::class)->focusFor($student, (int) $first['unit_id']), $chapter)) {
                $lines[] = $line;
            }
        }
        $due = app(Mistakes::class)->counts($student, $day)['due'];
        if ($due > 0) {
            $lines[] = trans_choice('tips.mistakes_due', $due, ['count' => $due]);
        }
        // Sprint 12A: after a low check-in or a day that went down, the morning opens kindly.
        $low = WellbeingCheckin::query()->where('student_id', $student->id)->whereDate('day', $day->subDay()->toDateString())->where('mood', '<=', 2)->exists()
            || Encouragement::query()->where('student_id', $student->id)->whereIn('kind', ['day_down', 'week_down'])->where('created_at', '>=', $day->subDay())->exists();
        if ($low) {
            array_unshift($lines, __('tips.kind_start'));
        }
        // Sprint 20B: rehearsal morning: breathing first, then the first-10-minutes plan.
        if ($line = app(Rehearsals::class)->tipLine($student, $day, 'morning')) {
            array_unshift($lines, $line);
        }
        // Sprint 14C: Mayura Exam Day today.
        if ($line = app(ExamDays::class)->tipLine($student, $day, 'morning')) {
            array_unshift($lines, $line);
        }
        // Sprint 14D: the final week before the real exam, and the exam morning, come first of all.
        if ($line = app(ExamChecklist::class)->tipLine($student, $day, 'morning')) {
            array_unshift($lines, $line);
        }
        $name = $this->firstName($student);

        return [$name ? __('tips.morning_title', ['name' => $name]) : __('tips.morning_title_plain'), $lines, ['task_id' => $first['id'] ?? null, 'unit_id' => $first['unit_id'] ?? null]];
    }

    private function night(Student $student, CarbonImmutable $day): array
    {
        $tasks = PlanTask::query()->where('student_id', $student->id)->whereDate('day', $day->toDateString())->get();
        $done = $tasks->where('status', 'done');
        $from = $day->startOfDay()->utc();
        $right = PracticeAttempt::query()->where('student_id', $student->id)->where('correct', true)
            ->whereBetween('created_at', [$from, $from->addDay()])->count();
        $lines = [];
        if ($done->isNotEmpty()) {
            $lines[] = trans_choice('tips.did', $done->count(), ['count' => $done->count(), 'minutes' => (int) $done->sum('minutes')]);
        }
        if ($right > 0) {
            $lines[] = trans_choice('tips.right', $right, ['count' => $right]);
        }
        if ($tasks->isNotEmpty() && $done->count() === $tasks->count()) {
            $lines[] = __('tips.all_done');
        } elseif ($tasks->isNotEmpty() && $done->isEmpty() && $right === 0) {
            $lines[] = __('tips.nothing_yet');
        } elseif ($tasks->isNotEmpty()) {
            $lines[] = __('tips.light_day');
        }
        // The week: a kind word when it went down (cheering, never blame).
        $week = PlanTask::query()->where('student_id', $student->id)->whereBetween('day', [$day->subDays(6)->toDateString(), $day->toDateString()])->get();
        $data = [];
        $cheeredThisWeek = Tip::query()->where('student_id', $student->id)->where('slot', 'night')
            ->whereBetween('day', [$day->subDays(6)->toDateString(), $day->subDay()->toDateString()])->get()->contains(fn (Tip $t) => $t->data['week_cheer'] ?? false);
        if (! $cheeredThisWeek && $week->sum('minutes') >= 60 && $week->where('status', 'done')->sum('minutes') < 0.5 * $week->sum('minutes')) {
            $lines[] = __('tips.light_week');
            $data['week_cheer'] = true;
        }

        // Sprint 10B: the trap the student's lecturer picked for the batch this week, on the first night after it was set.
        $trap = Faculty::trapFor($student, $day);
        $sentTrap = $trap && Tip::query()->where('student_id', $student->id)->where('slot', 'night')
            ->whereBetween('day', [$day->startOfWeek()->toDateString(), $day->subDay()->toDateString()])->get()->contains(fn (Tip $t) => ($t->data['batch_trap_id'] ?? null) === $trap->id);
        if ($trap && ! $sentTrap) {
            $lines[] = __('tips.batch_trap', ['stem' => Str::limit((string) $trap->question?->stem, 100)]).($trap->note ? ' '.rtrim($trap->note, '.').'.' : '');
            $data['batch_trap_id'] = $trap->id;
        }

        // Sprint 19C: the day's biggest miss, linked to its topic's 60-second recap and traps chunk.
        if ($miss = $this->biggestMiss($student, $from)) {
            $lines[] = __('tips.miss_recap', ['topic' => $miss['topic']]);
            $data += array_filter(['recap_lesson_id' => $miss['recap'], 'traps_lesson_id' => $miss['traps']]);
        }

        $tomorrow = $day->addDay();
        $test = PlanTask::query()->where('student_id', $student->id)->where('kind', 'test')->where('status', 'planned')->whereDate('day', $tomorrow->toDateString())->first();
        $mistake = Mistake::query()->with('question:id,stem')->where('student_id', $student->id)->where('status', 'open')
            ->whereDate('due_on', $tomorrow->toDateString())->orderByDesc('sure_but_wrong')->first();
        $next = PlanTask::query()->where('student_id', $student->id)->where('status', 'planned')->whereDate('day', $tomorrow->toDateString())->orderBy('position')->first();
        if ($test) {
            $lines[] = __('tips.tomorrow_test');
            $data['task_id'] = $test->id;
        } elseif ($mistake) {
            $lines[] = __('tips.tomorrow_mistake', ['stem' => Str::limit((string) $mistake->question?->stem, 90)]);
            $data['mistake_id'] = $mistake->id;
        } elseif ($next) {
            $lines[] = __('tips.tomorrow_first', ['title' => $next->title]);
            $data['task_id'] = $next->id;
        }
        // Sprint 14C: the night before Mayura Exam Day, and the night of it (taken: a kind word; missed: the next date).
        $examDayLine = app(ExamDays::class)->tipLine($student, $day, 'night');
        if ($examDayLine) {
            $lines[] = $examDayLine;
        }
        // Sprint 20B: the night before a rehearsal: kit and sleep.
        if ($rehearsalLine = app(Rehearsals::class)->tipLine($student, $day, 'night')) {
            $lines[] = $rehearsalLine;
        }
        // Sprint 21A: the student's own one-or-more risk report from a test submitted today.
        $risk = TestAttempt::query()->where('student_id', $student->id)->where('status', 'submitted')
            ->where('submitted_at', '>=', $day->startOfDay())->latest('submitted_at')->first(['id', 'analysis'])?->analysis;
        if (is_array($risk) && ! empty($risk['risk']) && ($risk['risk']['over_ticked'] + $risk['risk']['under_ticked']) > 0) {
            $lines[] = __('marking.night', ['lost' => $risk['risk']['marks_lost'], 'left' => $risk['risk']['marks_left']]);
        }
        // Sprint 14D: final week, the eve of the real exam and the night after it.
        if ($finalLine = app(ExamChecklist::class)->tipLine($student, $day, 'night')) {
            $lines[] = $finalLine;
        }
        // Sprint 26B: once a month (the first Sunday), a short reminder about fake messages.
        if ($day->isSunday() && $day->day <= 7) {
            $lines[] = __('tips.stay_safe');
        }
        // Sprint 12A: a wind-down line every third night, and every night before a test (just before "tomorrow").
        if ($test || $day->dayOfYear % 3 === 0) {
            $tomorrowLine = ($test || $mistake || $next) ? array_pop($lines) : null;
            $lines[] = __('tips.wind_down');
            if ($tomorrowLine !== null) {
                $lines[] = $tomorrowLine;
            }
        }
        $name = $this->firstName($student);

        return [$name ? __('tips.night_title', ['name' => $name]) : __('tips.night_title_plain'), $lines, $data];
    }

    /** Sprint 19C: the topic with the most wrong answers today that has a recap or traps chunk to watch. */
    private function biggestMiss(Student $student, CarbonInterface $from): ?array
    {
        $topics = PracticeAttempt::query()->join('questions', 'questions.id', '=', 'practice_attempts.question_id')
            ->where('practice_attempts.student_id', $student->id)->where('practice_attempts.correct', false)
            ->whereBetween('practice_attempts.created_at', [$from, $from->copy()->addDay()])
            ->selectRaw('questions.topic_id as t, count(*) as n')->groupBy('questions.topic_id')->orderByDesc('n')->limit(3)->pluck('t');
        foreach ($topics as $topicId) {
            $chunks = Publishing::items(ContentItem::query()->where('type', ContentType::LessonScript))->where('topic_id', $topicId)->get()
                ->groupBy(fn (ContentItem $i) => VideoSet::kindOf($i));
            $recap = $chunks->get('recap')?->first()?->id;
            $traps = $chunks->get('traps')?->first()?->id;
            if ($recap || $traps) {
                return ['topic' => (string) Topic::query()->whereKey($topicId)->value('title'), 'recap' => $recap, 'traps' => $traps];
            }
        }

        return null;
    }

    /**
     * Run every few minutes: builds the tips whose time has come (within the last hour) and sends
     * notifications. Returns how many tips were built.
     */
    public function sendDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $built = 0;
        $profiles = StudentProfile::query()->whereNotNull('onboarded_at')->with('student')->get();
        foreach ($profiles as $profile) {
            $student = $profile->student;
            if (! $student || $student->status === 'blocked') {
                continue;
            }
            foreach (['morning' => $profile->tip_morning, 'night' => $profile->tip_night] as $slot => $time) {
                if (! $time || ! self::isDue($time, $now)) {
                    continue;
                }
                $day = $now->startOfDay();
                if (Tip::query()->where('student_id', $student->id)->whereDate('day', $day->toDateString())->where('slot', $slot)->exists()) {
                    continue;
                }
                $tip = $this->build($student, $slot, $day);
                $built++;
                $tip->update(['pushed' => $this->push($profile, $tip, $now)]);
                $this->whatsapp($profile, $tip, $now);
            }
        }

        return $built;
    }

    /** True from the chosen time until an hour after it (so a missed run catches up, but old tips are not sent late). */
    public static function isDue(string $time, CarbonImmutable $now): bool
    {
        [$h, $m] = array_map('intval', explode(':', $time));
        $at = $now->setTime($h, $m);

        return $now->gte($at) && $now->lt($at->addHour());
    }

    /** Is a time (HH:MM) inside the quiet hours (which may cross midnight)? */
    public static function quiet(string $start, string $end, string $time): bool
    {
        return $start <= $end ? ($time >= $start && $time < $end) : ($time >= $start || $time < $end);
    }

    /**
     * Tips on WhatsApp (Sprint 7D): only when HQ switches it on (off by default; about ₹0.12 a
     * message), only if the student agreed to tips, and never in quiet hours.
     */
    private function whatsapp(StudentProfile $profile, Tip $tip, CarbonImmutable $now): void
    {
        if (! AppSetting::get('tips.whatsapp', false) || ! $profile->notifications_ok || self::quiet($profile->quiet_start, $profile->quiet_end, $now->format('H:i'))) {
            return;
        }
        $status = app(Messenger::class)->whatsappTemplate($profile->student->phone, 'tip_template', 'mva_daily_tip', [$tip->title, $tip->lines[0] ?? ''], 'tip');
        $tip->update(['data' => array_merge((array) $tip->data, ['whatsapp' => $status])]);
    }

    private function push(StudentProfile $profile, Tip $tip, CarbonImmutable $now): string
    {
        if (! $profile->notifications_ok) {
            return 'off';
        }
        if (self::quiet($profile->quiet_start, $profile->quiet_end, $now->format('H:i'))) {
            return 'quiet';
        }
        $tokens = PushToken::query()->where('student_id', $profile->student_id)->pluck('token');
        if ($tokens->isEmpty()) {
            return 'no_token';
        }
        $messages = $tokens->map(fn ($to) => [
            'to' => $to, 'title' => $tip->title, 'body' => Str::limit(implode(' ', $tip->lines), 230), 'sound' => 'default',
            'channelId' => 'tips', 'data' => ['tip_id' => $tip->id, 'slot' => $tip->slot],
        ])->values()->all();
        try {
            $headers = config('services.expo.access_token') ? ['Authorization' => 'Bearer '.config('services.expo.access_token')] : [];
            $res = Http::timeout(10)->withHeaders($headers)->acceptJson()->post(self::PUSH_URL, $messages);
            foreach ($res->json('data') ?? [] as $i => $ticket) {
                if (($ticket['details']['error'] ?? null) === 'DeviceNotRegistered' && isset($messages[$i])) {
                    PushToken::query()->where('token', $messages[$i]['to'])->delete(); // the app was removed from that phone
                }
            }

            return $res->successful() ? 'sent' : 'failed';
        } catch (\Throwable $e) {
            Log::warning('Tip notification failed', ['tip' => $tip->id, 'error' => $e->getMessage()]);

            return 'failed';
        }
    }
}
