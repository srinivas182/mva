<?php

namespace App\Services\Messaging;

use App\Models\AppSetting;
use App\Models\Consent;
use App\Models\LessonProgress;
use App\Models\ParentContact;
use App\Models\ParentMessage;
use App\Models\PlanTask;
use App\Models\PracticeAttempt;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Services\Billing\Access;
use App\Services\Billing\Billing;
use App\Services\Learning\Planner;
use App\Services\Learning\Tests;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The parent WhatsApp bot, v1 (Sprint 7D). Parents who gave consent get a Sunday summary of
 * effort — days studied, the weekly test, chapters getting stronger, what comes next — and can
 * reply PLAN, HELP, STOP or START. Never wellbeing or counselling, never rank, no pressure; test
 * marks only when the student switches sharing on. Parents' own words are never stored.
 */
class ParentBot
{
    public const DEFAULTS = ['on' => true, 'day' => 0, 'hour' => 18];

    public function __construct(private readonly Messenger $messenger, private readonly Tests $tests, private readonly Planner $planner) {}

    public static function settings(): array
    {
        return array_merge(self::DEFAULTS, (array) AppSetting::get('parents.weekly', []));
    }

    /** Parents with consent today, kept in step with the consent records. */
    public function syncContacts(): Collection
    {
        $granted = Consent::query()->where('given_by', 'parent')->where('status', 'granted')->whereNotNull('parent_phone')->get();
        foreach ($granted as $c) {
            ParentContact::query()->updateOrCreate(['student_id' => $c->student_id, 'phone' => $c->parent_phone], ['name' => $c->parent_name]);
        }

        return ParentContact::query()->with('student.profile')->get()->filter(fn (ParentContact $p) => $this->consented($p));
    }

    public function consented(ParentContact $p): bool
    {
        return Consent::query()->where('student_id', $p->student_id)->where('given_by', 'parent')->where('status', 'granted')->where('parent_phone', $p->phone)->exists()
            && $p->student && $p->student->status !== 'blocked';
    }

    /** What the Sunday summary says. @return array{parent:string, student:string, days:string, tests:string, stronger:string, next:string, raw:array} */
    public function weekly(ParentContact $contact, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $student = $contact->student;
        $since = $now->subDays(7);
        $first = trim(strtok((string) $student->name, ' ') ?: 'your child');

        $days = collect()
            ->merge(PlanTask::query()->where('student_id', $student->id)->where('status', 'done')->where('done_at', '>=', $since->utc())->pluck('done_at'))
            ->merge(PracticeAttempt::query()->where('student_id', $student->id)->where('created_at', '>=', $since->utc())->pluck('created_at'))
            ->merge(LessonProgress::query()->where('student_id', $student->id)->where('updated_at', '>=', $since->utc())->pluck('updated_at'))
            ->merge(TestAttempt::query()->where('student_id', $student->id)->whereNotNull('submitted_at')->where('submitted_at', '>=', $since->utc())->pluck('submitted_at'))
            ->filter()->map(fn ($t) => CarbonImmutable::parse($t)->timezone('Asia/Kolkata')->toDateString())->unique()->count();
        $minutes = (int) PlanTask::query()->where('student_id', $student->id)->where('status', 'done')->where('done_at', '>=', $since->utc())->sum('minutes');
        $time = $minutes >= 60 ? __('parents.hours', ['h' => intdiv($minutes, 60), 'm' => $minutes % 60]) : __('parents.minutes', ['m' => $minutes]);

        $week = $this->tests->parentWeek($student);
        $test = TestAttempt::query()->where('student_id', $student->id)->where('kind', 'weekly')->where('status', 'submitted')->where('submitted_at', '>=', $since->utc())->latest('submitted_at')->first();
        $tests = ! $week['weekly_test_done'] ? __('parents.test_not_yet')
            : ($student->profile?->share_marks && $test ? __('parents.test_done_marks', ['score' => $test->score, 'max' => $test->max_score, 'name' => $first]) : __('parents.test_done'));

        $upcoming = collect($this->planner->upcoming($student, 7, $now->addDay()->startOfDay()))->flatMap(fn ($d) => $d['tasks'])
            ->whereIn('kind', ['lesson', 'practice'])->pluck('title')->map(fn ($t) => preg_replace('/^(Learn|Practise|Revise): /', '', (string) $t))->unique()->take(3)->values();

        $raw = ['days' => $days, 'minutes' => $minutes, 'weekly_test_done' => $week['weekly_test_done'], 'marks_shared' => (bool) $student->profile?->share_marks,
            'stronger' => $week['chapters_strong'], 'next' => $upcoming->all()];

        return [
            'parent' => $contact->name ?: __('parents.parent'),
            'student' => $first,
            'days' => $days > 0 ? __('parents.days', ['days' => $days, 'time' => $time]) : __('parents.days_none'),
            'tests' => $tests,
            'stronger' => $week['chapters_strong'] ? implode(', ', array_slice($week['chapters_strong'], 0, 3)) : __('parents.stronger_none'),
            'next' => $upcoming->isNotEmpty() ? $upcoming->join(', ') : __('parents.next_none'),
            'raw' => $raw,
        ];
    }

    /** Sends this week's summaries when it is time (HQ sets the day and hour). Returns how many went out. */
    public function sendWeekly(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $s = self::settings();
        if (! $s['on'] || $now->dayOfWeek !== (int) $s['day'] || $now->hour < (int) $s['hour']) {
            return 0;
        }
        $week = $now->format('o-\WW');
        $sent = 0;
        foreach ($this->syncContacts() as $contact) {
            if ($contact->stopped_at || $contact->last_week === $week) {
                continue;
            }
            $w = $this->weekly($contact, $now);
            $status = $this->messenger->whatsappTemplate($contact->phone, 'parent_weekly_template', 'mva_parent_weekly',
                [$w['parent'], $w['student'], $w['days'], $w['tests'], $w['stronger'], $w['next']], 'parent_weekly');
            $contact->update(['last_week' => $week]);
            ParentMessage::query()->create(['parent_contact_id' => $contact->id, 'direction' => 'out', 'kind' => 'weekly', 'data' => $w['raw'], 'status' => $status]);
            $sent += $status === 'failed' ? 0 : 1;
        }

        return $sent;
    }

    /** A message from a parent: only the reply word is used and kept. Returns the reply sent. */
    public function inbound(string $phone, string $text): string
    {
        $contacts = ParentContact::query()->with('student.profile')->where('phone', $phone)->get()->filter(fn (ParentContact $p) => $this->consented($p))->values();
        if ($contacts->isEmpty()) {
            $this->messenger->whatsappText($phone, __('parents.unknown'));

            return 'unknown';
        }
        $word = strtoupper((string) preg_replace('/[^A-Za-z]/', '', (string) strtok(trim($text), " \n")));
        $kind = match ($word) {
            'PLAN' => 'plan', 'PAY', 'RENEW', 'FEES' => 'pay', 'STOP', 'UNSUBSCRIBE' => 'stop', 'START', 'RESUME' => 'start', 'HELP' => 'help', default => 'other',
        };
        $names = $contacts->map(fn (ParentContact $p) => trim(strtok((string) $p->student->name, ' ') ?: 'your child'))->join(', ', ' and ');
        foreach ($contacts as $c) {
            $c->update(['last_inbound_at' => now()] + match ($kind) {
                'stop' => ['stopped_at' => now()], 'start' => ['stopped_at' => null], default => []
            });
            ParentMessage::query()->create(['parent_contact_id' => $c->id, 'direction' => 'in', 'kind' => $kind]);
        }
        $reply = match ($kind) {
            'plan' => $contacts->map(fn (ParentContact $p) => $this->planText($p))->join("\n\n"),
            'pay' => $contacts->map(fn (ParentContact $p) => $this->payText($p))->join("\n\n"),
            'stop' => __('parents.stop'),
            'start' => __('parents.start', ['names' => $names]),
            default => __('parents.help', ['names' => $names, 'contact' => AppSetting::get('parents.contact') ?: __('parents.help_contact')]),
        };
        $status = $this->messenger->whatsappText($phone, $reply);
        ParentMessage::query()->create(['parent_contact_id' => $contacts->first()->id, 'direction' => 'out', 'kind' => $kind === 'other' ? 'help' : $kind, 'status' => $status]);

        return $kind;
    }

    /** Sprint 9A: "PAY": where the plan stands and a 7-day website pay link (the app itself never sells). */
    public function payText(ParentContact $contact): string
    {
        $first = trim(strtok((string) $contact->student->name, ' ') ?: 'Your child');
        $status = app(Access::class)->status($contact->student);
        if (! $status['payments_open']) {
            return __('parents.pay_soon', ['name' => $first]);
        }
        $line = $status['state'] === 'ended'
            ? __('parents.pay_ended', ['name' => $first])
            : __('parents.pay_left', ['name' => $first, 'days' => $status['days_left']]);

        return $line."\n".__('parents.pay_link', ['link' => Billing::payLink($contact->student)]);
    }

    /** "PLAN": the next 7 days, chapter by chapter. No marks, nothing about wellbeing. */
    public function planText(ParentContact $contact): string
    {
        $first = trim(strtok((string) $contact->student->name, ' ') ?: 'Your child');
        $days = collect($this->planner->upcoming($contact->student, 7));
        $lines = $days->map(function ($d) {
            $titles = collect($d['tasks'])->pluck('title')->unique()->take(3);

            return $titles->isEmpty() ? null : CarbonImmutable::parse($d['date'])->format('D').': '.$titles->join('; ');
        })->filter()->values();
        if ($lines->isEmpty()) {
            return __('parents.plan_empty', ['name' => $first]);
        }

        return __('parents.plan_title', ['name' => $first])."\n".$lines->join("\n");
    }
}
