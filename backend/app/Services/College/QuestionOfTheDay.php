<?php

namespace App\Services\College;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\BatchQuestion;
use App\Models\BatchQuestionAnswer;
use App\Models\BatchStudent;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\User;
use App\Models\WhatsappState;
use App\Services\Content\Publishing;
use App\Services\Learning\DiagnosticEngine;
use App\Services\Learning\Practice;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Push;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 23A: the lecturer's question of the day. The lecturer picks (or MVA suggests, from the
 * batch's weakest chapter) one question; students answer in the app or by replying A/B/C/D on
 * WhatsApp; the answer and "why not" for each option come at the reveal time; the lecturer sees
 * how the batch answered and the tempting wrong choice. Each answer counts towards the skill score.
 */
class QuestionOfTheDay
{
    public const TYPES = ['single', 'multiple', 'numerical', 'integer'];

    public function __construct(private readonly Faculty $faculty, private readonly Push $push, private readonly Messenger $messenger) {}

    /** A suggestion: an unused, live question at exam level from the batch's most-missed (else least-mastered) chapter. */
    public function suggest(User $lecturer, Batch $batch): ?Question
    {
        $units = $this->faculty->units($lecturer, $batch)->pluck('id')->all();
        $missed = collect($this->faculty->mostMissed($batch->activeStudentIds(), $units, now()->subDays(14), 5));
        $unitOrder = Question::query()->whereIn('id', $missed->pluck('question_id'))->with('topic:id,unit_id')->get()->pluck('topic.unit_id')->filter()->unique()->values()->all();
        $used = BatchQuestion::query()->where('batch_id', $batch->id)->pluck('question_id')->all();
        foreach ([...$unitOrder, ...$units] as $unitId) {
            $q = Question::query()->join('topics', 'topics.id', '=', 'questions.topic_id')->where('topics.unit_id', $unitId)
                ->tap(fn ($q) => Publishing::questions($q))->whereIn('questions.answer_type', self::TYPES)
                ->whereNotIn('questions.id', $used)->orderByRaw('abs(questions.level - 3)')->orderBy('questions.id')->select('questions.*')->first();
            if ($q) {
                return $q;
            }
        }

        return null;
    }

    public function set(User $lecturer, Batch $batch, Question $question, string $day, string $sendAt = '07:00', string $revealAt = '19:00'): BatchQuestion
    {
        abort_unless(in_array($question->answer_type, self::TYPES, true), 422, 'Choose a single, multiple-correct or numerical question.');
        abort_unless(in_array($question->topic?->unit_id, $this->faculty->units($lecturer, $batch)->pluck('id')->all(), true), 403);
        abort_if($revealAt <= $sendAt, 422, 'The answer must come after the question.');
        $bq = BatchQuestion::query()->updateOrCreate(['batch_id' => $batch->id, 'day' => $day], [
            'question_id' => $question->id, 'created_by' => $lecturer->id, 'send_at' => $sendAt, 'reveal_at' => $revealAt, 'status' => 'scheduled',
        ]);
        AuditLog::record('batch.qotd', $bq, ['question_id' => $question->id, 'day' => $day], 'user', $lecturer->id);

        return $bq;
    }

    private function at(BatchQuestion $bq, string $hm): CarbonImmutable
    {
        return CarbonImmutable::parse($bq->day->toDateString().' '.$hm, 'Asia/Kolkata');
    }

    /** Today's questions for a student (one per active batch), once their send time has come. */
    public function forStudent(Student $student, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $batches = BatchStudent::query()->where('student_id', $student->id)->where('status', 'active')->pluck('batch_id');
        $rows = BatchQuestion::query()->with(['question', 'batch:id,name'])->whereIn('batch_id', $batches)->whereDate('day', $now->toDateString())->get()
            ->filter(fn (BatchQuestion $bq) => $now->gte($this->at($bq, $bq->send_at)));
        $answers = BatchQuestionAnswer::query()->where('student_id', $student->id)->whereIn('batch_question_id', $rows->pluck('id'))->get()->keyBy('batch_question_id');

        return $rows->map(fn (BatchQuestion $bq) => $this->payload($bq, $answers->get($bq->id), $now))->values()->all();
    }

    private function payload(BatchQuestion $bq, ?BatchQuestionAnswer $a, CarbonImmutable $now): array
    {
        $q = $bq->question;
        $revealed = $now->gte($this->at($bq, $bq->reveal_at));

        return [
            'id' => $bq->id, 'batch' => $bq->batch?->name, 'reveal_at' => $bq->reveal_at,
            'question' => Practice::questionPayload($q),
            'answered' => (bool) $a, 'your_answer' => $a?->answer['value'] ?? null, 'correct' => $revealed ? $a?->correct : null,
            'revealed' => $revealed,
            'reveal' => $revealed ? [
                'key' => $q->correctKey(),
                'options' => collect($q->options ?? [])->map(fn ($o) => ['label' => $o['label'], 'text' => $o['text'], 'correct' => (bool) ($o['is_correct'] ?? false), 'why' => $o['why_wrong'] ?? $o['rationale'] ?? null])->values()->all(),
                'solution' => $q->solution,
                'split' => $this->split($bq),
            ] : null,
        ];
    }

    /** How the batch answered: count per option (or right/wrong for numericals). */
    public function split(BatchQuestion $bq): array
    {
        $answers = BatchQuestionAnswer::query()->where('batch_question_id', $bq->id)->get();
        $counts = $answers->map(fn ($a) => is_array($a->answer['value'] ?? null) ? implode(',', $a->answer['value']) : (string) ($a->answer['value'] ?? ''))->countBy()->sortDesc();

        return ['answered' => $answers->count(), 'right' => $answers->where('correct', true)->count(), 'choices' => $counts->all()];
    }

    /** Records an answer (once). It counts towards the skill score as a practice answer for the chapter. */
    public function answer(Student $student, BatchQuestion $bq, mixed $value, string $channel = 'app', ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        abort_unless(BatchStudent::query()->where('batch_id', $bq->batch_id)->where('student_id', $student->id)->where('status', 'active')->exists(), 404);
        abort_unless($bq->day->toDateString() === $now->toDateString() && $now->gte($this->at($bq, $bq->send_at)), 409, __('qotd.closed'));
        $existing = BatchQuestionAnswer::query()->where('batch_question_id', $bq->id)->where('student_id', $student->id)->first();
        if (! $existing) {
            $q = $bq->question;
            $correct = DiagnosticEngine::isCorrect($q, $value);
            DB::transaction(function () use ($student, $bq, $q, $value, $correct, $channel) {
                BatchQuestionAnswer::query()->create(['batch_question_id' => $bq->id, 'student_id' => $student->id, 'answer' => ['value' => $value], 'correct' => $correct, 'channel' => $channel]);
                $session = PracticeSession::query()->firstOrCreate(
                    ['student_id' => $student->id, 'kind' => 'qotd', 'status' => 'active'],
                    ['size' => 1000, 'level_start' => 1, 'level' => 1, 'level_best' => 1],
                );
                PracticeAttempt::query()->create(['practice_session_id' => $session->id, 'student_id' => $student->id, 'question_id' => $q->id, 'unit_id' => $q->topic?->unit_id,
                    'level' => $q->level, 'answer' => ['value' => $value], 'correct' => $correct, 'skipped' => false, 'seconds' => 0]);
            });
        }

        return $this->payload($bq->fresh(['question', 'batch']), BatchQuestionAnswer::query()->where('batch_question_id', $bq->id)->where('student_id', $student->id)->first(), $now);
    }

    /** The lecturer's view: today's and recent questions with the batch's split and tempting choice. */
    public function forLecturer(User $lecturer, Batch $batch): array
    {
        $now = CarbonImmutable::now('Asia/Kolkata');

        return [
            'suggestion' => ($s = $this->suggest($lecturer, $batch)) ? ['id' => $s->id, 'stem' => $s->stem, 'level' => $s->level, 'chapter' => $s->topic?->unit?->title] : null,
            'recent' => BatchQuestion::query()->with('question.topic.unit:id,title')->where('batch_id', $batch->id)->orderByDesc('day')->limit(10)->get()->map(function (BatchQuestion $bq) use ($batch) {
                $split = $this->split($bq);
                $key = $bq->question->correctKey();
                $tempting = collect($split['choices'])->reject(fn ($n, $c) => $c === $key)->keys()->first();

                return [
                    'id' => $bq->id, 'day' => $bq->day->toDateString(), 'send_at' => $bq->send_at, 'reveal_at' => $bq->reveal_at, 'status' => $bq->status,
                    'stem' => $bq->question->stem, 'chapter' => $bq->question->topic?->unit?->title, 'key' => $key,
                    'students' => count($batch->activeStudentIds()), 'split' => $split, 'tempting' => $tempting,
                ];
            })->all(),
            'today' => $now->toDateString(),
        ];
    }

    /** Every few minutes: send questions whose time has come, and the answers at reveal time. */
    public function tick(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $sent = 0;
        $revealed = 0;
        foreach (BatchQuestion::query()->with(['question', 'batch'])->whereDate('day', $now->toDateString())->whereIn('status', ['scheduled', 'sent'])->get() as $bq) {
            if ($bq->status === 'scheduled' && $now->gte($this->at($bq, $bq->send_at))) {
                $sent += $this->send($bq);
                $bq->update(['status' => 'sent']);
            }
            if ($bq->status === 'sent' && $now->gte($this->at($bq, $bq->reveal_at))) {
                $revealed += $this->revealMessages($bq);
                $bq->update(['status' => 'revealed']);
            }
        }

        return ['sent' => $sent, 'revealed' => $revealed];
    }

    private function send(BatchQuestion $bq): int
    {
        $n = 0;
        foreach (Student::query()->with('profile')->whereIn('id', $bq->batch->activeStudentIds())->get() as $s) {
            if ($s->profile?->whatsapp_ok) {
                $this->messenger->whatsappTemplate($s->phone, 'student_qotd_template', 'mva_question_of_the_day',
                    [$bq->batch->name, self::asText($bq->question), $bq->reveal_at], 'student_qotd');
                WhatsappState::query()->updateOrCreate(['student_id' => $s->id], ['pending_kind' => 'qotd', 'pending_id' => $bq->id]);
            } else {
                $this->push->toStudent($s, __('qotd.push.title', ['batch' => $bq->batch->name]), mb_strimwidth((string) $bq->question->stem, 0, 120, '…'), ['screen' => 'qotd']);
            }
            $n++;
        }

        return $n;
    }

    private function revealMessages(BatchQuestion $bq): int
    {
        $n = 0;
        $key = $bq->question->correctKey();
        foreach (BatchQuestionAnswer::query()->where('batch_question_id', $bq->id)->get() as $a) {
            $s = Student::query()->with('profile')->find($a->student_id);
            $line = __($a->correct ? 'qotd.reveal.right' : 'qotd.reveal.wrong', ['key' => $key]).' '.self::reason($bq->question, $a->answer['value'] ?? null);
            if ($a->channel === 'whatsapp' && $s && $this->windowOpen($s)) {
                $this->messenger->whatsappText($s->phone, $line); // inside the free 24-hour window opened by their reply
            } elseif ($s) {
                $this->push->toStudent($s, __('qotd.push.reveal'), $line, ['screen' => 'qotd']);
            }
            $n++;
        }

        return $n;
    }

    public function windowOpen(Student $s): bool
    {
        $at = WhatsappState::query()->where('student_id', $s->id)->value('last_inbound_at');

        return $at && CarbonImmutable::parse($at)->gt(now()->subHours(23));
    }

    /** A question as WhatsApp text: the stem, options A–D, and how to reply. */
    public static function asText(Question $q): string
    {
        $lines = [trim(strip_tags((string) $q->stem))];
        foreach ($q->options ?? [] as $o) {
            $lines[] = $o['label'].') '.trim(strip_tags((string) $o['text']));
        }
        $lines[] = in_array($q->answer_type, ['numerical', 'integer'], true) ? __('qotd.reply.number') : ($q->answer_type === 'multiple' ? __('qotd.reply.multiple') : __('qotd.reply.single'));

        return mb_strimwidth(implode("\n", $lines), 0, 1000, '…');
    }

    /** One short line on why: the chosen wrong option's reason, else the right option's, else the solution's first sentence. */
    public static function reason(Question $q, mixed $value): string
    {
        $opts = collect($q->options ?? []);
        $chosen = is_string($value) ? $opts->firstWhere('label', $value) : null;
        $right = $opts->firstWhere('is_correct', true);
        $text = ($chosen && empty($chosen['is_correct']) ? ($chosen['why_wrong'] ?? $chosen['rationale'] ?? null) : null)
            ?? ($right['rationale'] ?? null) ?? strtok((string) $q->solution, '.');

        return mb_strimwidth(trim(strip_tags((string) $text)), 0, 220, '…');
    }
}
