<?php

namespace App\Services\Admission;

use App\Models\AdmissionEvent;
use App\Models\AdmissionReminder;
use App\Models\ChoicePractice;
use App\Models\Student;
use App\Services\Messaging\Push;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sprint 22B: step-by-step KEA, MCC, JoSAA and CSAB guides with official links, dates and fees
 * that HQ enters each year (last year's shown as "last year" until this year's are out), the
 * decision explainers (Freeze, Float, Slide; KEA's choices), the student's own counselling
 * calendar with reminders, and the choice-filling practice.
 */
class Guides
{
    public function __construct(private readonly Certificates $certificates, private readonly Push $push) {}

    /** The counselling season the student is heading for (their exam year). */
    public function season(Student $student): int
    {
        return (int) ($student->profile?->exam_year ?: CarbonImmutable::now('Asia/Kolkata')->year);
    }

    /** Guides for the student's exams first; the others after, so nobody is shut out. */
    public function index(Student $student): array
    {
        $mine = $this->mine($student);

        return [
            'mine' => $mine,
            'guides' => collect(config('admission.guides'))->keys()->sortBy(fn ($g) => in_array($g, $mine, true) ? 0 : 1)->values()
                ->map(fn ($g) => $this->summary($g))->all(),
            'calendar' => $this->calendar($student),
            'practice' => $this->practiceHistory($student),
        ];
    }

    public function mine(Student $student): array
    {
        $list = $this->certificates->counsellings($student);
        if (in_array('josaa', $list, true)) {
            $list[] = 'csab';
        }

        return $list;
    }

    private function summary(string $guide): array
    {
        return ['key' => $guide, 'name' => __("admission.guides.{$guide}.name"), 'short' => __("admission.guides.{$guide}.short"), 'who' => __("admission.guides.{$guide}.who"), 'link' => config("admission.guides.{$guide}.link")];
    }

    /** One guide: its steps in order, each with this year's (or last year's) date and fee note. */
    public function show(Student $student, string $guide): array
    {
        $cfg = config("admission.guides.{$guide}");
        abort_unless($cfg, 404);
        $season = $this->season($student);
        $events = $this->events($guide, $season);

        return $this->summary($guide) + [
            'check' => __('admission.check'),
            'steps' => collect($cfg['steps'])->map(function ($step) use ($guide, $events, $season) {
                $e = $events->get($step);

                return [
                    'key' => $step,
                    'title' => __("admission.guides.{$guide}.steps.{$step}.title"),
                    'what' => __("admission.guides.{$guide}.steps.{$step}.what"),
                    'docs' => trans()->has("admission.guides.{$guide}.steps.{$step}.docs") ? __("admission.guides.{$guide}.steps.{$step}.docs") : null,
                    'date' => $e ? $this->dateOf($e, $season) : null,
                ];
            })->values()->all(),
            'not_announced' => __('admission.not_announced'),
            'decisions' => collect($cfg['decisions'])->map(fn ($d) => ['key' => $d] + (array) __("admission.decisions.{$d}"))->values()->all(),
            'scenarios' => collect((array) trans()->get("admission.scenarios.{$guide}"))->filter(fn ($s) => is_array($s))->map(fn ($s, $i) => [
                'id' => "{$guide}-{$i}", 'q' => $s['q'], 'answer' => $s['answer'], 'why' => $s['why'],
                'options' => collect($s['options'])->map(fn ($o) => ['key' => $o, 'title' => __("admission.decisions.{$o}.title")])->values()->all(),
            ])->values()->all(),
        ];
    }

    /** This season's events for a guide, else last season's (labelled), keyed by step. */
    private function events(string $guide, int $season): Collection
    {
        $rows = AdmissionEvent::query()->where('guide', $guide)->whereIn('year', [$season, $season - 1])->orderByDesc('year')->orderBy('starts_on')->get();

        return $rows->groupBy('step')->map(fn ($g) => $g->first());
    }

    private function dateOf(AdmissionEvent $e, int $season): array
    {
        return [
            'id' => $e->id,
            'starts_on' => $e->starts_on->toDateString(),
            'ends_on' => $e->ends_on?->toDateString(),
            'note' => $e->note,
            'source_url' => $e->source_url,
            'this_year' => $e->year === $season,
            'label' => $e->year === $season ? null : __('admission.last_year', ['year' => $e->year]),
            'verified' => $e->verified,
            'caution' => $e->verified ? null : __('admission.unverified'),
        ];
    }

    /** The student's own counselling calendar: this season's dates for their counsellings, soonest first. */
    public function calendar(Student $student, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $season = $this->season($student);

        return AdmissionEvent::query()->whereIn('guide', $this->mine($student))->where('year', $season)
            ->where(fn ($q) => $q->whereDate('ends_on', '>=', $now->toDateString())->orWhere(fn ($q) => $q->whereNull('ends_on')->whereDate('starts_on', '>=', $now->toDateString())))
            ->orderBy('starts_on')->limit(30)->get()
            ->map(fn (AdmissionEvent $e) => [
                'guide' => $e->guide, 'guide_short' => __("admission.guides.{$e->guide}.short"),
                'step' => $e->step, 'title' => __("admission.guides.{$e->guide}.steps.{$e->step}.title"),
            ] + $this->dateOf($e, $season))->values()->all();
    }

    /** Daily: the day before a step opens and on its last day, a push to students heading for it. */
    public function remind(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $r = config('admission.reminders');
        if ($now->hour < $r['hour'] || ($now->hour === $r['hour'] && $now->minute < $r['minute'])) {
            return 0;
        }
        $tomorrow = $now->addDay()->toDateString();
        $today = $now->toDateString();
        $events = AdmissionEvent::query()->where(fn ($q) => $q->whereDate('starts_on', $tomorrow)->orWhereDate('ends_on', $today))->get();
        if ($events->isEmpty()) {
            return 0;
        }
        $sent = 0;
        Student::query()->with('profile')->where('status', '!=', 'blocked')->whereHas('profile', fn ($q) => $q->whereNotNull('onboarded_at'))
            ->chunkById(200, function ($students) use ($events, $tomorrow, $today, &$sent) {
                foreach ($students as $student) {
                    $mine = $this->mine($student);
                    $season = $this->season($student);
                    foreach ($events as $e) {
                        if ($e->year !== $season || ! in_array($e->guide, $mine, true)) {
                            continue;
                        }
                        foreach (['opens' => $e->starts_on->toDateString() === $tomorrow, 'closes' => $e->ends_on?->toDateString() === $today] as $kind => $due) {
                            if (! $due || AdmissionReminder::query()->where(['student_id' => $student->id, 'admission_event_id' => $e->id, 'kind' => $kind])->exists()) {
                                continue;
                            }
                            $body = __("admission.calendar.{$kind}", ['step' => __("admission.guides.{$e->guide}.steps.{$e->step}.title"), 'guide' => __("admission.guides.{$e->guide}.short")]);
                            $status = $this->push->toStudent($student, __('admission.calendar.title'), $body, ['screen' => 'admission', 'guide' => $e->guide], 'tips', $kind === 'closes');
                            AdmissionReminder::query()->create(['student_id' => $student->id, 'admission_event_id' => $e->id, 'kind' => $kind, 'status' => $status]);
                            $sent++;
                        }
                    }
                }
            });

        return $sent;
    }

    /** The practice round: ten practice colleges, a rank, a budget and the student's wish list. */
    public function practice(Student $student): array
    {
        $p = config('admission.practice');

        return [
            'title' => __('admission.practice.title'),
            'lead' => __('admission.practice.lead', ['rank' => number_format($p['rank']), 'budget' => self::rupees($p['budget'])]),
            'rank' => $p['rank'],
            'budget' => $p['budget'],
            'colleges' => collect($p['colleges'])->values()->map(fn ($c) => [
                'id' => $c['id'], 'name' => __('admission.practice.college', ['n' => $c['name']]),
                'type' => __("admission.practice.types.{$c['type']}"),
                'fee' => __('admission.practice.fee', ['fee' => self::rupees($c['fee'])]),
                'km' => __('admission.practice.km', ['km' => $c['km']]),
                'wish' => __('admission.practice.wish', ['n' => 11 - $c['want']]),
                'want' => $c['want'],
            ])->shuffle()->values()->all(),
            'history' => $this->practiceHistory($student),
        ];
    }

    private function practiceHistory(Student $student): array
    {
        $rows = ChoicePractice::query()->where('student_id', $student->id)->latest('id')->limit(10)->get();

        return ['tries' => $rows->count(), 'best' => $rows->contains('result', 'best'), 'last' => $rows->first()?->result];
    }

    /** Allot by the student's order and explain the result. */
    public function allot(Student $student, array $order): array
    {
        $p = config('admission.practice');
        $colleges = collect($p['colleges'])->keyBy('id');
        $names = collect($p['colleges'])->mapWithKeys(fn ($c) => [$c['id'] => __('admission.practice.college', ['n' => $c['name']])]);
        $order = array_values(array_unique(array_filter($order, fn ($id) => $colleges->has($id))));
        $reach = fn ($c) => $p['rank'] <= $c['closing'];

        $got = collect($order)->map(fn ($id) => $colleges[$id])->first($reach);
        $best = $colleges->filter($reach)->filter(fn ($c) => $c['fee'] <= $p['budget'])->sortByDesc('want')->first();
        $result = match (true) {
            ! $got => 'none',
            $got['fee'] > $p['budget'] => 'unaffordable',
            $best && $got['want'] < $best['want'] => 'lower',
            default => 'best',
        };
        $out = collect($order)->map(fn ($id) => $colleges[$id])->reject($reach)->map(fn ($c) => $names[$c['id']])->values();
        ChoicePractice::query()->create(['student_id' => $student->id, 'order' => $order, 'got' => $got['id'] ?? null, 'result' => $result]);

        return [
            'result' => $result,
            'got' => $got ? ['id' => $got['id'], 'name' => $names[$got['id']]] : null,
            'better' => $result === 'lower' ? ['id' => $best['id'], 'name' => $names[$best['id']]] : null,
            'message' => __("admission.practice.result.{$result}", ['got' => $got ? $names[$got['id']] : '', 'better' => $best ? $names[$best['id']] : '']),
            'out_of_reach' => $out->isNotEmpty() ? __('admission.practice.result.out_of_reach', ['list' => $out->join(', ')]) : null,
            'closing' => collect($order)->mapWithKeys(fn ($id) => [$id => __('admission.practice.closing', ['rank' => number_format($colleges[$id]['closing'])])]),
            'history' => $this->practiceHistory($student),
        ];
    }

    public static function rupees(int $n): string
    {
        return $n >= 100000 ? '₹'.rtrim(rtrim(number_format($n / 100000, 1), '0'), '.').' lakh' : '₹'.number_format($n);
    }
}
