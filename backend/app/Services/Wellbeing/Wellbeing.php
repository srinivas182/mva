<?php

namespace App\Services\Wellbeing;

use App\Models\AppSetting;
use App\Models\Encouragement;
use App\Models\PlanTask;
use App\Models\Student;
use App\Models\WellbeingCheckin;
use App\Services\College\Faculty;
use App\Services\Learning\Planner;
use App\Services\Messaging\Push;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 12A: the student's own wellbeing. A 10-second check-in, a gentle pattern only they see,
 * encouragement that comes by itself when a day or week goes down, and a lighter day on request
 * (or offered after a low check-in) that keeps the streak of effort going. The practice ladder
 * holds its level on a lighter day: it never drops as a penalty.
 */
class Wellbeing
{
    public const HELPLINES = [
        ['name' => 'Tele-MANAS', 'number' => '14416', 'alt' => '1800-891-4416', 'about' => 'Free, confidential, 24×7, in your language (Government of India)'],
        ['name' => 'Emergency', 'number' => '112', 'alt' => null, 'about' => 'If you or someone else is in danger right now'],
    ];

    public const TOOLS = ['breathing', 'grounding', 'worry_box', 'wind_down', 'exam_calm'];

    public const LIGHT_MINUTES = 15;

    public function __construct(private readonly Faculty $faculty, private readonly Planner $planner, private readonly Push $push) {}

    public static function today(): CarbonImmutable
    {
        return Planner::today();
    }

    public static function on(): bool
    {
        return (bool) AppSetting::get('wellbeing.on', true);
    }

    /** Saves today's check-in. A low one is met with care, and a lighter day is offered. */
    public function checkin(Student $student, array $d): array
    {
        $day = self::today()->toDateString();
        $c = WellbeingCheckin::query()->updateOrCreate(['student_id' => $student->id, 'day' => $day], [
            'mood' => (int) $d['mood'], 'energy' => (int) $d['energy'], 'sleep' => isset($d['sleep']) ? (int) $d['sleep'] : null,
            'note' => isset($d['note']) && trim((string) $d['note']) !== '' ? mb_substr(trim((string) $d['note']), 0, 500) : null,
        ]);
        $reply = match (true) {
            $c->mood <= 2 => __('wellbeing.reply_low'),
            $c->mood === 3 => __('wellbeing.reply_okay'),
            default => __('wellbeing.reply_good'),
        };
        if ($c->mood <= 2) {
            $this->encourage($student, 'low_checkin', $day, __('wellbeing.cheer_low'), push: false);
        }
        $crisis = isset($d['note']) ? Safety::assess((string) $d['note']) === 'crisis' : false;
        if ($crisis) {
            app(Crisis::class)->raise($student, 'checkin', 'crisis', [(string) $d['note']]);
        }

        return ['reply' => $reply, 'offer_light' => $c->mood <= 2 && ! $this->isLight($student), 'crisis' => $crisis] + $this->summary($student);
    }

    /** What the wellbeing screen shows: today's check-in, the last 14 days and one gentle pattern. */
    public function summary(Student $student): array
    {
        $from = self::today()->subDays(13);
        $rows = WellbeingCheckin::query()->where('student_id', $student->id)->whereDate('day', '>=', $from->toDateString())->orderBy('day')->get();
        $today = $rows->first(fn ($r) => $r->day->isSameDay(self::today()));

        return [
            'today' => $today ? ['mood' => $today->mood, 'energy' => $today->energy, 'sleep' => $today->sleep, 'note' => $today->note] : null,
            'days' => collect(range(13, 0))->map(function ($back) use ($rows) {
                $d = self::today()->subDays($back);
                $r = $rows->first(fn ($x) => $x->day->isSameDay($d));

                return ['date' => $d->toDateString(), 'mood' => $r?->mood, 'energy' => $r?->energy];
            })->all(),
            'pattern' => $this->pattern($student),
            'light_today' => $this->isLight($student),
            'helplines' => self::HELPLINES,
            'tools' => self::TOOLS,
            'shared' => (bool) WellbeingCheckin::query()->where('student_id', $student->id)->where('shared', true)->exists(),
        ];
    }

    /** One gentle pattern from the student's own check-ins (only after 7 of them), never a judgement. */
    public function pattern(Student $student): ?string
    {
        $rows = WellbeingCheckin::query()->where('student_id', $student->id)->whereDate('day', '>=', self::today()->subDays(41)->toDateString())->get();
        if ($rows->count() < 7) {
            return null;
        }
        $slept = $rows->whereNotNull('sleep');
        $good = $slept->filter(fn ($r) => $r->sleep >= 7);
        $short = $slept->filter(fn ($r) => $r->sleep < 7);
        if ($good->count() >= 3 && $short->count() >= 3 && $good->avg('mood') - $short->avg('mood') >= 0.7) {
            return __('wellbeing.pattern_sleep');
        }
        $studied = $this->faculty->studyDays([$student->id], self::today()->subDays(41)->startOfDay());
        $days = PlanTask::query()->where('student_id', $student->id)->where('status', 'done')->where('done_at', '>=', self::today()->subDays(41))
            ->get(['done_at'])->map(fn ($t) => $t->done_at->timezone('Asia/Kolkata')->toDateString())->unique();
        $on = $rows->filter(fn ($r) => $days->contains($r->day->toDateString()));
        $off = $rows->reject(fn ($r) => $days->contains($r->day->toDateString()));
        if (($studied[$student->id] ?? 0) >= 3 && $on->count() >= 3 && $off->count() >= 2 && $on->avg('mood') - $off->avg('mood') >= 0.7) {
            return __('wellbeing.pattern_study');
        }

        return __('wellbeing.pattern_none');
    }

    public function isLight(Student $student, ?CarbonImmutable $day = null): bool
    {
        return DB::table('wellbeing_light_days')->where('student_id', $student->id)->whereDate('day', ($day ?? self::today())->toDateString())->exists();
    }

    /** A lighter day: one short session today; the rest of today's plan moves to the next days. */
    public function lighten(Student $student, string $reason = 'asked'): array
    {
        $day = self::today();
        if (! $this->isLight($student, $day)) {
            DB::table('wellbeing_light_days')->insert(['student_id' => $student->id, 'day' => $day->toDateString(), 'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]);
            $this->planner->lighten($student, $day, self::LIGHT_MINUTES);
        }

        return $this->planner->day($student, $day);
    }

    /** Sends (once) a warm message from Gargi. */
    public function encourage(Student $student, string $kind, string $key, string $text, bool $push = true): ?Encouragement
    {
        if (Encouragement::query()->where('student_id', $student->id)->where('kind', $kind)->where('key', $key)->exists()) {
            return null;
        }
        $e = Encouragement::query()->create(['student_id' => $student->id, 'kind' => $kind, 'key' => $key, 'text' => $text]);
        if ($push) {
            $e->update(['pushed' => $this->push->toStudent($student, __('wellbeing.from_gargi'), $text, ['encouragement_id' => $e->id], 'tips')]);
        }

        return $e;
    }

    /**
     * Daily (and on Today): a day that went down (studied the day before, not yesterday), a week
     * that went down (3+ fewer study days than the week before), or coming back after a quiet spell.
     */
    public function evaluate(Student $student, ?CarbonImmutable $today = null): ?Encouragement
    {
        $today ??= self::today();
        $name = trim(strtok((string) $student->name, ' ') ?: '');
        $d = fn (int $from, int $to) => (int) ($this->faculty->studyDays([$student->id], $today->subDays($from)->startOfDay(), $today->subDays($to)->endOfDay())[$student->id] ?? 0);
        $todayDays = $d(0, 0);
        $yesterday = $d(1, 1);
        $before = $d(2, 2);
        $thisWeek = $d(7, 1);
        $lastWeek = $d(14, 8);
        $quiet = $d(4, 1) === 0;

        if ($todayDays && $quiet && $d(30, 5) > 0) {
            return $this->encourage($student, 'came_back', $today->toDateString(), __('wellbeing.came_back', ['name' => $name ?: __('wellbeing.friend')]), push: false);
        }
        if ($lastWeek >= 4 && $lastWeek - $thisWeek >= 3) {
            return $this->encourage($student, 'week_down', $today->startOfWeek()->toDateString(), __('wellbeing.week_down', ['name' => $name ?: __('wellbeing.friend')]));
        }
        if ($before && ! $yesterday && ! $todayDays) {
            return $this->encourage($student, 'day_down', $today->toDateString(), __('wellbeing.day_down', ['name' => $name ?: __('wellbeing.friend')]), push: false);
        }

        return null;
    }

    /** The latest unseen message, for Today. */
    public function latest(Student $student): ?array
    {
        $e = Encouragement::query()->where('student_id', $student->id)->whereNull('seen_at')->where('created_at', '>=', now()->subDays(2))->latest('id')->first();

        return $e ? ['id' => $e->id, 'kind' => $e->kind, 'text' => $e->text, 'offer_light' => in_array($e->kind, ['day_down', 'week_down', 'low_checkin'], true) && ! $this->isLight($student)] : null;
    }
}
