<?php

namespace App\Services\Messaging;

use App\Models\AppSetting;
use App\Models\BatchQuestion;
use App\Models\PlanTask;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\Unit;
use App\Models\WhatsappState;
use App\Services\College\QuestionOfTheDay;
use App\Services\Learning\Planner;
use App\Services\Learning\Practice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Sprint 23A: students on WhatsApp. The WhatsApp practice route sends 5 questions a day at the
 * student's hour, one at a time, at their level on the depth ladder (same practice engine, same
 * skill score); a reply gets right/wrong and one short reason, then the next. A reply after the
 * question of the day answers that. STOP ends both. HQ switches the practice route on (it costs
 * a WhatsApp template a day per student); until then students cannot opt in.
 */
class StudentWhatsapp
{
    public const DAILY = 5;

    public function __construct(private readonly Messenger $messenger, private readonly Practice $practice, private readonly QuestionOfTheDay $qotd, private readonly Planner $planner) {}

    public static function practiceOn(): bool
    {
        return (bool) AppSetting::get('whatsapp.daily_on', false);
    }

    /** A message from a student's phone. Returns false when the phone is not a student on WhatsApp (the parent bot takes it). */
    public function inbound(string $phone, string $text): bool
    {
        $student = Student::query()->with('profile')->where('phone', $phone)->where('status', '!=', 'blocked')->first();
        if (! $student || ! ($student->profile?->whatsapp_ok || $student->profile?->whatsapp_practice)) {
            return false;
        }
        $state = WhatsappState::query()->firstOrCreate(['student_id' => $student->id]);
        $state->update(['last_inbound_at' => now()]);
        $word = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9.,\- ]/', '', $text)));

        if (in_array($word, ['STOP', 'UNSUBSCRIBE'], true)) {
            $student->profile->update(['whatsapp_ok' => false, 'whatsapp_practice' => false]);
            $state->update(['pending_kind' => null, 'pending_id' => null]);
            $this->messenger->whatsappText($phone, __('whatsapp_student.stopped'));

            return true;
        }
        if ($word === 'MORE' && $student->profile->whatsapp_practice && self::practiceOn()) {
            $this->startPractice($student, $state, true);

            return true;
        }

        if ($state->pending_kind === 'practice' && ($session = PracticeSession::query()->find($state->pending_id)) && $session->status === 'active') {
            $this->answerPractice($student, $state, $session, $word);

            return true;
        }
        if ($state->pending_kind === 'qotd' && ($bq = BatchQuestion::query()->with('question')->find($state->pending_id))) {
            $value = self::parse($bq->question, $word);
            if ($value === null) {
                $this->messenger->whatsappText($phone, __('whatsapp_student.not_understood'));

                return true;
            }
            try {
                $r = $this->qotd->answer($student, $bq, $value, 'whatsapp');
                $this->messenger->whatsappText($phone, $r['answered'] ? __('whatsapp_student.qotd_saved', ['time' => $bq->reveal_at]) : __('whatsapp_student.not_understood'));
            } catch (HttpException) {
                $this->messenger->whatsappText($phone, __('qotd.closed'));
            }
            $state->update(['pending_kind' => null, 'pending_id' => null]);

            return true;
        }
        $this->messenger->whatsappText($phone, __('whatsapp_student.help'));

        return true;
    }

    /** Turns a reply into an answer for the question's format, or null when it is not one. */
    public static function parse(Question $q, string $word): mixed
    {
        $word = trim($word);
        if (in_array($q->answer_type, ['numerical', 'integer'], true)) {
            $n = str_replace(',', '.', $word);

            return is_numeric($n) ? $n + 0 : null;
        }
        $labels = collect($q->options ?? [])->pluck('label')->map(fn ($l) => strtoupper((string) $l))->all();
        $picked = array_values(array_unique(array_filter(preg_split('/[\s,]+/', $word) ?: [], fn ($l) => in_array($l, $labels, true))));
        if (! $picked) {
            return null;
        }
        if ($q->answer_type === 'multiple') {
            sort($picked);

            return $picked;
        }

        return count($picked) === 1 ? $picked[0] : null;
    }

    /** Every few minutes: start today's five for students whose hour has come. */
    public function daily(?CarbonImmutable $now = null): int
    {
        if (! self::practiceOn()) {
            return 0;
        }
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $started = 0;
        Student::query()->with('profile')->where('status', '!=', 'blocked')
            ->whereHas('profile', fn ($q) => $q->where('whatsapp_practice', true)->where('whatsapp_hour', '<=', $now->hour))
            ->chunkById(200, function ($students) use ($now, &$started) {
                foreach ($students as $student) {
                    $state = WhatsappState::query()->firstOrCreate(['student_id' => $student->id]);
                    if ($state->practice_day?->toDateString() === $now->toDateString()) {
                        continue;
                    }
                    $started += $this->startPractice($student, $state, false) ? 1 : 0;
                }
            });

        return $started;
    }

    /** Starts five questions from the chapter the plan works on next (or the last one practised). */
    private function startPractice(Student $student, WhatsappState $state, bool $asked): bool
    {
        $unit = $this->unitFor($student);
        if (! $unit) {
            return false;
        }
        try {
            $session = $this->practice->start($student, 'whatsapp', $unit, null);
        } catch (\Throwable $e) {
            Log::info('WhatsApp practice not started', ['student' => $student->id, 'reason' => $e->getMessage()]);

            return false;
        }
        if ($session->wasRecentlyCreated) {
            $session->update(['size' => self::DAILY]);
        }
        $step = $this->practice->step($session->fresh());
        if (! $step) {
            return false;
        }
        $q = Question::query()->findOrFail($step['question']['id']);
        $text = __('whatsapp_student.question', ['n' => $step['progress']['asked'] + 1, 'of' => self::DAILY, 'chapter' => $unit->title])."\n".QuestionOfTheDay::asText($q);
        // The day's first message is a template (WhatsApp's rule); "MORE" inside the reply window is free text.
        if ($asked && $this->qotd->windowOpen($student)) {
            $this->messenger->whatsappText($student->phone, $text);
        } else {
            $this->messenger->whatsappTemplate($student->phone, 'student_practice_template', 'mva_daily_practice', [$unit->title, QuestionOfTheDay::asText($q)], 'student_practice');
        }
        $state->update(['pending_kind' => 'practice', 'pending_id' => $session->id, 'practice_day' => CarbonImmutable::now('Asia/Kolkata')->toDateString()]);

        return true;
    }

    /** The chapter the plan works on next, else the last one practised, else the first on the student's path. */
    private function unitFor(Student $student): ?Unit
    {
        $id = PlanTask::query()->where('student_id', $student->id)->where('status', 'planned')->whereNotNull('unit_id')
            ->whereDate('day', '>=', CarbonImmutable::now('Asia/Kolkata')->toDateString())->orderBy('day')->orderBy('position')->value('unit_id')
            ?? PracticeSession::query()->where('student_id', $student->id)->whereNotNull('unit_id')->latest('id')->value('unit_id')
            ?? $this->planner->queue($student)->first()['unit_id'] ?? null;

        return $id ? Unit::query()->find($id) : null;
    }

    private function answerPractice(Student $student, WhatsappState $state, PracticeSession $session, string $word): void
    {
        $step = $this->practice->step($session);
        if (! $step) {
            $state->update(['pending_kind' => null, 'pending_id' => null]);
            $this->messenger->whatsappText($student->phone, __('whatsapp_student.done', ['right' => $session->attempts()->where('correct', true)->count(), 'of' => self::DAILY]));

            return;
        }
        $q = Question::query()->findOrFail($step['question']['id']);
        $value = self::parse($q, $word);
        if ($value === null) {
            $this->messenger->whatsappText($student->phone, __('whatsapp_student.not_understood'));

            return;
        }
        $r = $this->practice->answer($session, ['question_id' => $q->id, 'answer' => $value, 'seconds' => 0]);
        $correct = (bool) ($r['result']['correct'] ?? false);
        $reply = ($correct ? __('whatsapp_student.right') : __('whatsapp_student.wrong', ['key' => $q->correctKey()])).' '.QuestionOfTheDay::reason($q, $value);
        $next = $this->practice->step($session->fresh());
        if ($next) {
            $nq = Question::query()->findOrFail($next['question']['id']);
            $reply .= "\n\n".__('whatsapp_student.question', ['n' => $next['progress']['asked'] + 1, 'of' => self::DAILY, 'chapter' => $session->unit?->title ?? ''])."\n".QuestionOfTheDay::asText($nq);
        } else {
            $done = $session->attempts()->where('correct', true)->count();
            $reply .= "\n\n".__('whatsapp_student.done', ['right' => $done, 'of' => self::DAILY]);
            $state->update(['pending_kind' => null, 'pending_id' => null]); // the practice engine closed the sitting
        }
        $this->messenger->whatsappText($student->phone, $reply);
    }
}
