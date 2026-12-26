<?php

namespace App\Services\Admission;

use App\Models\ParentContact;
use App\Models\ParentMessage;
use App\Models\Scholarship;
use App\Models\ScholarshipReminder;
use App\Models\Student;
use App\Models\StudentScholarship;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\ParentBot;
use App\Services\Messaging\Push;
use Carbon\CarbonImmutable;

/**
 * Sprint 22D: the scholarship finder. From the same answers as the certificates (state, category,
 * income band) and the student's exams, it lists government scholarships that may fit, and ones
 * to check (rules we cannot tell, such as marks or gender). Each has who it is for, the amount,
 * documents, deadline and the official portal. Deadline reminders go 14 and 3 days before, to the
 * student and (with consent) the parent in Kannada, until the student marks it applied or not for them.
 */
class Scholarships
{
    public const RULE_KEYS = ['states', 'categories', 'income', 'tracks', 'check'];

    public function __construct(private readonly Certificates $certificates, private readonly Push $push, private readonly Messenger $messenger, private readonly ParentBot $parents) {}

    /** fits: every rule we can check holds; check: holds so far but something we cannot tell; null: a rule fails. */
    public function match(Scholarship $s, array $answers, array $tracks): ?string
    {
        $r = (array) $s->rules;
        foreach (['states' => 'state', 'categories' => 'category', 'income' => 'income'] as $rule => $answer) {
            if (! empty($r[$rule]) && isset($answers[$answer]) && ! in_array($answers[$answer], $r[$rule], true)) {
                return null;
            }
        }
        if (! empty($r['tracks']) && ! array_intersect($r['tracks'], $tracks)) {
            return null;
        }
        $unknown = collect(['states' => 'state', 'categories' => 'category', 'income' => 'income'])->contains(fn ($a, $rule) => ! empty($r[$rule]) && ! isset($answers[$a]));

        return ! empty($r['check']) || $unknown ? 'check' : 'fits';
    }

    public function forStudent(Student $student, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $answers = $this->certificates->answers($student);
        $tracks = $student->profile?->tracks() ?? ['neet'];
        $marks = StudentScholarship::query()->where('student_id', $student->id)->pluck('status', 'scholarship_id');
        $list = Scholarship::query()->where('active', true)->orderBy('name')->get()->map(function (Scholarship $s) use ($answers, $tracks, $marks, $now) {
            $m = $this->match($s, $answers, $tracks);

            return $m ? [
                'id' => $s->id, 'name' => $s->name, 'provider' => $s->provider, 'link' => $s->link, 'who' => $s->who, 'amount' => $s->amount,
                'documents' => $s->documents, 'check' => $s->rules['check'] ?? null, 'match' => $m,
                'deadline' => $s->deadline && $s->deadline->gte($now->startOfDay()) ? $s->deadline->toDateString() : null,
                'verified' => $s->verified, 'status' => $marks[$s->id] ?? null,
            ] : null;
        })->filter()->values();

        return [
            'answered' => $this->certificates->answered($student),
            'fits' => $list->where('match', 'fits')->values()->all(),
            'check' => $list->where('match', 'check')->values()->all(),
            'note' => __('scholarships.note'),
        ];
    }

    public function mark(Student $student, Scholarship $s, ?string $status): array
    {
        if ($status) {
            StudentScholarship::query()->updateOrCreate(['student_id' => $student->id, 'scholarship_id' => $s->id], ['status' => $status]);
        } else {
            StudentScholarship::query()->where(['student_id' => $student->id, 'scholarship_id' => $s->id])->delete();
        }

        return $this->forStudent($student);
    }

    /** Daily: 14 and 3 days before a deadline, remind students it may fit (not marked applied / not for me). */
    public function remind(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $due = Scholarship::query()->where('active', true)->whereNotNull('deadline')
            ->where(fn ($q) => $q->whereDate('deadline', $now->addDays(14)->toDateString())->orWhereDate('deadline', $now->addDays(3)->toDateString()))->get();
        if ($due->isEmpty()) {
            return 0;
        }
        $sent = 0;
        Student::query()->with('profile')->where('status', '!=', 'blocked')
            ->whereHas('profile', fn ($q) => $q->whereNotNull('admission_profile')->whereIn('class_level', ['class_12', 'repeater']))
            ->chunkById(200, function ($students) use ($due, $now, &$sent) {
                foreach ($students as $student) {
                    $answers = $this->certificates->answers($student);
                    $tracks = $student->profile->tracks();
                    $marked = StudentScholarship::query()->where('student_id', $student->id)->pluck('scholarship_id')->all();
                    foreach ($due as $s) {
                        if (in_array($s->id, $marked, true) || ! $this->match($s, $answers, $tracks)) {
                            continue;
                        }
                        $kind = $s->deadline->toDateString() === $now->addDays(14)->toDateString() ? 'd14' : 'd3';
                        $key = ['student_id' => $student->id, 'scholarship_id' => $s->id, 'kind' => $kind, 'deadline' => $s->deadline->toDateString()];
                        if (ScholarshipReminder::query()->where($key)->exists()) {
                            continue;
                        }
                        $date = $s->deadline->format('j M');
                        $status = $this->push->toStudent($student, __('scholarships.push.title'), __('scholarships.push.body', ['name' => $s->name, 'date' => $date]), ['screen' => 'scholarships']);
                        foreach (ParentContact::query()->with('student.profile')->where('student_id', $student->id)->whereNull('stopped_at')->get() as $p) {
                            if (! $this->parents->consented($p)) {
                                continue;
                            }
                            $locale = in_array($p->language, ['kn', 'en'], true) ? $p->language : 'kn';
                            $st = $this->messenger->whatsappTemplate($p->phone, "parent_scholarship_template_{$locale}", "mva_parent_scholarship_{$locale}",
                                [$p->name ?: __('certificates.parent.default', [], $locale), trim(strtok((string) $student->name, ' ') ?: ''), $s->name, $date], 'parent_scholarship', 'parent');
                            ParentMessage::query()->create(['parent_contact_id' => $p->id, 'direction' => 'out', 'kind' => 'scholarship', 'data' => ['scholarship' => $s->id, 'deadline' => $s->deadline->toDateString(), 'locale' => $locale], 'status' => $st]);
                        }
                        ScholarshipReminder::query()->create($key + ['status' => $status]);
                        $sent++;
                    }
                }
            });

        return $sent;
    }
}
