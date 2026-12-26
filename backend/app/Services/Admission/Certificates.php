<?php

namespace App\Services\Admission;

use App\Models\AppSetting;
use App\Models\CertificateReminder;
use App\Models\ParentContact;
use App\Models\ParentMessage;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\ParentBot;
use App\Services\Messaging\Push;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sprint 22A: certificates ready early. A few answers (state, category, rural and Kannada medium
 * study, Kalyana Karnataka, income band, disability) give the student their own checklist for
 * KEA, MCC and JoSAA: what, why, which office, the form, how long offices usually take, and
 * where it stands. Reminders go monthly from Class 12 term 1 and weekly before results, to the
 * student and, with consent, to the parent on WhatsApp in Kannada. Only statuses are stored.
 */
class Certificates
{
    public function __construct(private readonly Push $push, private readonly Messenger $messenger, private readonly ParentBot $parents) {}

    /** The catalogue, with any HQ overrides (usual days, links, switched-off items). */
    public static function catalogue(): array
    {
        $items = config('certificates.items');
        foreach ((array) AppSetting::get('admission.certificates', []) as $key => $o) {
            if (isset($items[$key]) && is_array($o)) {
                $items[$key] = array_merge($items[$key], array_intersect_key($o, array_flip(['days', 'link', 'off'])));
            }
        }

        return array_filter($items, fn ($i) => empty($i['off']));
    }

    /** Which counsellings the student's exams lead to. */
    public function counsellings(Student $student): array
    {
        $tracks = $student->profile?->tracks() ?? ['neet'];
        $answers = $this->answers($student);
        $list = [];
        if (in_array('neet', $tracks, true)) {
            if (($answers['state'] ?? 'karnataka') === 'karnataka') {
                $list[] = 'kea';
            }
            $list[] = 'mcc';
        }
        if (in_array('jee', $tracks, true)) {
            $list[] = 'josaa';
        }

        return array_values(array_unique($list));
    }

    public function answers(Student $student): array
    {
        return (array) ($student->profile?->admission_profile ?? []);
    }

    public function answered(Student $student): bool
    {
        return count(array_intersect_key($this->answers($student), config('certificates.questions'))) === count(config('certificates.questions'));
    }

    public function saveAnswers(Student $student, array $answers): array
    {
        $clean = [];
        foreach (config('certificates.questions') as $q => $options) {
            if (isset($answers[$q]) && in_array($answers[$q], $options, true)) {
                $clean[$q] = $answers[$q];
            }
        }
        $profile = $student->profile()->firstOrCreate([], ['exam_choice' => 'neet']);
        $profile->update(['admission_profile' => $clean + $this->answers($student)]);

        return $this->checklist($student->fresh());
    }

    /** Does this item apply to these answers? Every condition in `when` must hold. */
    public function applies(array $item, array $a, array $counsellings): bool
    {
        $bands = config('certificates.questions.income');
        foreach ($item['when'] as $cond) {
            [$name, $arg] = array_pad(explode(':', $cond, 2), 2, null);
            $ok = match ($name) {
                'always' => true,
                'karnataka' => ($a['state'] ?? null) === 'karnataka' && in_array('kea', $counsellings, true),
                'category' => in_array($a['category'] ?? '', explode(',', (string) $arg), true),
                'rural' => ($a['rural'] ?? null) === 'yes',
                'kannada' => ($a['kannada'] ?? null) === 'yes',
                'kk' => ($a['kk'] ?? null) === 'yes',
                'pwd' => ($a['pwd'] ?? null) === 'yes',
                'central' => (bool) array_intersect(['mcc', 'josaa'], $counsellings),
                'income_below' => isset($a['income']) && array_search($a['income'], $bands, true) < array_search($arg, $bands, true),
                'ews' => ($a['category'] ?? null) === 'gm' && in_array($a['income'] ?? '', ['below_2_5', '2_5_to_8'], true),
                default => false,
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** Where the student is in the year: early (Class 11), steady, final (two months before results), after. */
    public function phase(Student $student, ?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $year = (int) ($student->profile?->exam_year ?: $now->year + 1);
        $r = config('certificates.reminders');
        $start = CarbonImmutable::create($year - 1, $r['start_month'], 1, 0, 0, 0, 'Asia/Kolkata');
        $final = CarbonImmutable::create($year, min($r['final_months']), 1, 0, 0, 0, 'Asia/Kolkata');
        $after = CarbonImmutable::create($year, $r['end_month'], 1, 0, 0, 0, 'Asia/Kolkata');

        return match (true) {
            $now->lt($start) && ! $student->profile?->isRepeater() => 'early',
            $now->lt($final) => 'steady',
            $now->lt($after) => 'final',
            default => 'after',
        };
    }

    /** The student's own checklist. */
    public function checklist(Student $student, ?CarbonImmutable $now = null): array
    {
        $a = $this->answers($student);
        $counsellings = $this->counsellings($student);
        $saved = StudentCertificate::query()->where('student_id', $student->id)->get()->keyBy('item');
        $items = [];
        foreach (self::catalogue() as $key => $item) {
            if (! $this->applies($item, $a, $counsellings)) {
                continue;
            }
            $for = array_values(array_intersect($item['for'], array_merge($counsellings, ['scholarships'])));
            if (! $for) {
                continue;
            }
            $s = $saved->get($key);
            $items[] = [
                'key' => $key,
                'name' => __("certificates.items.{$key}.name"),
                'why' => __("certificates.items.{$key}.why"),
                'office' => __("certificates.offices.{$item['office']}"),
                'form' => $item['form'] ?? null,
                'usual_days' => (int) $item['days'],
                'for' => $for,
                'link' => $item['link'] ?? null,
                'after_results' => (bool) ($item['after_results'] ?? false),
                'status' => $s?->status ?? 'not_started',
                'applied_on' => $s?->applied_on?->toDateString(),
            ];
        }
        $open = collect($items)->filter(fn ($i) => ! $i['after_results']);
        $ready = $open->whereIn('status', ['ready', 'not_needed'])->count();
        $phase = $this->phase($student, $now);
        $waiting = $open->where('status', 'not_started')->sortByDesc('usual_days')->first();

        return [
            'answered' => $this->answered($student),
            'answers' => $a,
            'questions' => collect(config('certificates.questions'))->map(fn ($opts, $q) => [
                'key' => $q, 'label' => __("certificates.questions.{$q}"),
                'options' => collect($opts)->map(fn ($o) => ['value' => $o, 'label' => __("certificates.options.{$q}.{$o}")])->values(),
            ])->values(),
            'counsellings' => $counsellings,
            'phase' => $phase,
            'phase_line' => __("certificates.phase.{$phase}"),
            'items' => $items,
            'ready' => $ready,
            'total' => $open->count(),
            'next' => $waiting ? __('certificates.next', ['name' => $waiting['name'], 'days' => $waiting['usual_days']]) : null,
            'carry' => collect(config('certificates.carry'))->map(fn ($c) => __("certificates.carry.{$c}"))->values(),
            'parent' => $this->parentContacts($student)->isNotEmpty(),
        ];
    }

    public function setStatus(Student $student, string $item, string $status): array
    {
        abort_unless(in_array($status, config('certificates.statuses'), true), 422);
        abort_unless(collect($this->checklist($student)['items'])->contains('key', $item), 404);
        StudentCertificate::query()->updateOrCreate(['student_id' => $student->id, 'item' => $item], [
            'status' => $status,
            'applied_on' => $status === 'applied' ? CarbonImmutable::now('Asia/Kolkata')->toDateString() : null,
        ]);

        return $this->checklist($student);
    }

    /** @return Collection<int, ParentContact> */
    private function parentContacts(Student $student): Collection
    {
        return ParentContact::query()->with('student.profile')->where('student_id', $student->id)->whereNull('stopped_at')->get()
            ->filter(fn (ParentContact $p) => $this->parents->consented($p))->values();
    }

    /** The parent's message, in their language (Kannada unless they chose English). */
    public function parentText(Student $student, ParentContact $contact, array $list): array
    {
        $locale = in_array($contact->language, ['kn', 'en'], true) ? $contact->language : 'kn';
        $first = trim(strtok((string) $student->name, ' ') ?: '');
        $open = collect($list['items'])->filter(fn ($i) => ! $i['after_results'] && $i['status'] !== 'ready' && $i['status'] !== 'not_needed');
        $names = $open->sortByDesc('usual_days')->map(fn ($i) => __("certificates.items.{$i['key']}.name", [], $locale))->take(5)->join(', ');

        return [
            'parent' => $contact->name ?: __('certificates.parent.default', [], $locale),
            'student' => $first,
            'progress' => __('certificates.parent.progress', ['ready' => $list['ready'], 'total' => $list['total']], $locale),
            'still' => $names ?: __('certificates.parent.all_ready', [], $locale),
            'carry' => collect(config('certificates.carry'))->map(fn ($c) => __("certificates.carry.{$c}", [], $locale))->join(', '),
            'locale' => $locale,
        ];
    }

    /** Send the list to the parent now (the student asked). Returns how many parents got it. */
    public function sendToParent(Student $student, string $period): int
    {
        $list = $this->checklist($student);
        $sent = 0;
        foreach ($this->parentContacts($student) as $contact) {
            $t = $this->parentText($student, $contact, $list);
            $status = $this->messenger->whatsappTemplate($contact->phone, "parent_certificates_template_{$t['locale']}", "mva_parent_certificates_{$t['locale']}",
                [$t['parent'], $t['student'], $t['progress'], $t['still'], $t['carry']], 'parent_certificates', 'parent');
            ParentMessage::query()->create(['parent_contact_id' => $contact->id, 'direction' => 'out', 'kind' => 'certificates',
                'data' => ['ready' => $list['ready'], 'total' => $list['total'], 'items' => collect($list['items'])->pluck('status', 'key'), 'locale' => $t['locale'], 'period' => $period], 'status' => $status]);
            $sent += $status === 'failed' ? 0 : 1;
        }

        return $sent;
    }

    /** The reminder period now, or null when no reminder is due this time of year. */
    public function period(Student $student, CarbonImmutable $now): ?string
    {
        $r = config('certificates.reminders');
        $phase = $this->phase($student, $now);
        if ($phase === 'final') {
            return $now->format('o-\WW');
        }

        return $phase === 'steady' && $now->day >= $r['day'] ? $now->format('Y-m') : null;
    }

    /** Daily: remind students (and their parents) whose certificates are not all ready. */
    public function remind(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        if ($now->hour < config('certificates.reminders.hour')) {
            return 0;
        }
        $sent = 0;
        Student::query()->with('profile')->where('status', '!=', 'blocked')
            ->whereHas('profile', fn ($q) => $q->whereIn('class_level', ['class_12', 'repeater'])->whereNotNull('onboarded_at'))
            ->chunkById(200, function ($students) use ($now, &$sent) {
                foreach ($students as $student) {
                    $period = $this->period($student, $now);
                    if (! $period) {
                        continue;
                    }
                    $list = $this->checklist($student, $now);
                    if ($list['answered'] && $list['ready'] >= $list['total']) {
                        continue;
                    }
                    $sent += $this->remindOne($student, $list, $period);
                }
            });

        return $sent;
    }

    private function remindOne(Student $student, array $list, string $period): int
    {
        $sent = 0;
        if (! CertificateReminder::query()->where(['student_id' => $student->id, 'period' => $period, 'audience' => 'student'])->exists()) {
            $body = ! $list['answered'] ? __('certificates.push.questions')
                : __('certificates.push.body', ['ready' => $list['ready'], 'total' => $list['total']]).($list['next'] ? ' '.$list['next'] : '');
            $status = $this->push->toStudent($student, __('certificates.push.title'), $body, ['screen' => 'certificates']);
            CertificateReminder::query()->create(['student_id' => $student->id, 'period' => $period, 'audience' => 'student', 'status' => $status]);
            $sent++;
        }
        if ($list['answered'] && ! CertificateReminder::query()->where(['student_id' => $student->id, 'period' => $period, 'audience' => 'parent'])->exists()) {
            $n = $this->sendToParent($student, $period);
            if ($n || $this->parentContacts($student)->isNotEmpty()) {
                CertificateReminder::query()->create(['student_id' => $student->id, 'period' => $period, 'audience' => 'parent', 'status' => $n ? 'sent' : 'failed']);
                $sent += $n;
            }
        }

        return $sent;
    }

    /** HQ: how ready each college's Class 12 students are (counts only). */
    public function readiness(): array
    {
        $rows = StudentCertificate::query()->selectRaw('item, status, count(*) as n')->groupBy('item', 'status')->get();
        $students = Student::query()->whereHas('profile', fn ($q) => $q->whereNotNull('admission_profile'))->count();

        return [
            'students_answered' => $students,
            'items' => collect(self::catalogue())->map(fn ($i, $key) => [
                'key' => $key, 'name' => __("certificates.items.{$key}.name"), 'usual_days' => (int) $i['days'], 'link' => $i['link'] ?? null,
                'counts' => collect(config('certificates.statuses'))->mapWithKeys(fn ($s) => [$s => (int) $rows->where('item', $key)->where('status', $s)->sum('n')]),
            ])->values(),
        ];
    }
}
