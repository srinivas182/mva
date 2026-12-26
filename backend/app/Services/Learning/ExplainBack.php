<?php

namespace App\Services\Learning;

use App\Models\AppSetting;
use App\Models\ExplainBack as Entry;
use App\Models\PracticeAttempt;
use App\Models\Question;
use App\Models\Student;
use App\Services\AiMediaClient;
use Throwable;

/**
 * Sprint 18C: "explain it back". After a guided solve the student says, in their own words, why the
 * answer is right; the AI checks it kindly (got it / almost / not yet) and names one missing idea.
 * Never a mark, never compared with anyone. A daily cap keeps AI cost bounded; past the cap, or if
 * the AI is down, the student still gets a warm reply and the worked steps to compare with.
 */
class ExplainBack
{
    public const VERDICTS = ['got_it', 'almost', 'not_yet', 'unchecked'];

    public function __construct(private readonly AiMediaClient $ai) {}

    public function rules(): array
    {
        return array_merge(['daily_cap' => 20, 'min_chars' => 12], (array) AppSetting::get('explain.rules', []));
    }

    public function usedToday(Student $student): int
    {
        return Entry::query()->where('student_id', $student->id)->where('created_at', '>=', now()->startOfDay())->count();
    }

    public function check(Student $student, PracticeAttempt $attempt, string $text): array
    {
        $q = Question::findOrFail($attempt->question_id);
        $rules = $this->rules();
        $verdict = 'unchecked';
        $feedback = null;
        if ($this->usedToday($student) < (int) $rules['daily_cap']) {
            try {
                $feedback = $this->ai->explainBack([
                    'stem' => $q->stem, 'answer' => $this->answerText($q), 'solution' => array_values($q->solution_steps ?? []),
                    'concept' => (string) $q->concept, 'explanation' => $text, 'language' => app()->getLocale() === 'kn' ? 'kn' : 'en',
                ]);
                $verdict = in_array($feedback['verdict'] ?? null, self::VERDICTS, true) ? $feedback['verdict'] : 'unchecked';
            } catch (Throwable $e) {
                report($e);
                $feedback = null;
            }
        }
        Entry::create([
            'student_id' => $student->id, 'question_id' => $q->id, 'practice_attempt_id' => $attempt->id,
            'text' => $text, 'verdict' => $verdict, 'feedback' => $feedback,
        ]);

        return [
            'verdict' => $verdict,
            'got' => $feedback['got'] ?? __('practice.explain.unchecked'),
            'missing' => $verdict === 'got_it' ? null : ($feedback['missing'] ?? null),
            'nudge' => $feedback['nudge'] ?? __('practice.explain.compare'),
            'cheer' => __("practice.explain.cheer_{$verdict}"),
        ];
    }

    private function answerText(Question $q): string
    {
        if (in_array($q->answer_type, ['single', 'multiple', 'match'], true)) {
            return collect($q->options ?? [])->where('is_correct', true)->map(fn ($o) => "{$o['label']}. {$o['text']}")->implode('; ');
        }

        return (string) $q->numerical_answer;
    }
}
