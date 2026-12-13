<?php

namespace App\Services\Learning;

use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\Doubt;
use App\Models\Student;
use App\Models\User;
use App\Services\AiMediaClient;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * "Ask Kanad" (Sprint 4C). The subject's AI teacher answers a doubt about the scene on screen;
 * every answer is labelled as AI. An answer the AI is unsure of, or one the student marks as not
 * helpful, goes to a subject expert, whose answer the student then sees. A student in distress
 * gets care, not teaching, and that message is never shown to experts or anyone else.
 */
class Doubts
{
    public const DEFAULT_DAILY_LIMIT = 30;

    public const MIN_CONFIDENCE = 0.6;

    public function __construct(private readonly AiMediaClient $ai, private readonly LessonCatalog $catalog) {}

    public function ask(Student $student, ContentItem $lesson, int $sceneIndex, string $question): Doubt
    {
        $limit = (int) AppSetting::get('doubts.daily_limit', self::DEFAULT_DAILY_LIMIT);
        $today = Doubt::query()->where('student_id', $student->id)->where('created_at', '>=', now('Asia/Kolkata')->startOfDay()->utc())->count();
        if ($today >= $limit) {
            throw ValidationException::withMessages(['question' => "You have asked {$limit} questions today. Great curiosity! Ask more tomorrow, or note it down for revision."]);
        }
        $payload = $this->catalog->payload($lesson); // approved lessons only
        $scene = $payload['scenes'][$sceneIndex] ?? $payload['scenes'][0] ?? ['narration' => '', 'doc' => null];
        $lens = collect($scene['doc']['objects'] ?? [])->first(fn ($o) => ($o['kind'] ?? null) === 'rays' && str_ends_with((string) ($o['optic'] ?? ''), '_lens'));
        $teacher = Teachers::forSubject($payload['subject']);

        try {
            $out = $this->ai->forStudent($student->id)->ask([
                'teacher' => $teacher['name'], 'subject' => $payload['subject'] ?: 'Science', 'lesson_title' => $payload['title'],
                'scene_text' => mb_substr((string) $scene['narration'], 0, 1500), 'question' => $question,
                'lens' => $lens ? ['optic' => $lens['optic'], 'focal_length_cm' => $lens['focalLength'], 'object_distance_cm' => $lens['objectDistance']] : null,
            ]);
        } catch (Throwable $e) {
            report($e); // logged for HQ; the student gets a calm message
            throw ValidationException::withMessages(['question' => "{$teacher['name']} cannot answer right now. Please try again in a minute."]);
        }

        $kind = in_array($out['kind'] ?? 'study', ['study', 'off_topic', 'upset'], true) ? $out['kind'] : 'study';
        $confidence = max(0.0, min(1.0, (float) ($out['confidence'] ?? 0)));
        [$status, $reason] = match (true) {
            $kind === 'upset' => ['private', null],
            $kind === 'study' && $confidence < self::MIN_CONFIDENCE => ['flagged', 'low_confidence'],
            default => ['answered', null],
        };

        return Doubt::query()->create([
            'student_id' => $student->id, 'content_item_id' => $lesson->id, 'scene_index' => $sceneIndex,
            'subject' => $payload['subject'] ?: 'Science', 'teacher' => $teacher['name'], 'question' => $question,
            'answer' => (string) ($out['answer'] ?? ''), 'confidence' => $confidence, 'kind' => $kind,
            'show' => $kind === 'study' && $lens && isset($out['show']['object_distance_cm']) ? ['object_distance_cm' => (float) $out['show']['object_distance_cm'], 'object' => $lens['id']] : null,
            'status' => $status, 'flag_reason' => $reason,
        ]);
    }

    /** "This helped" / "This didn't help". Not helpful sends a study doubt to a subject expert. */
    public function feedback(Doubt $doubt, bool $helpful): Doubt
    {
        $doubt->helpful = $helpful;
        if (! $helpful && $doubt->kind === 'study' && $doubt->status === 'answered') {
            $doubt->status = 'flagged';
            $doubt->flag_reason = 'unhelpful';
        }
        $doubt->save();

        return $doubt;
    }

    public function answerAsExpert(Doubt $doubt, User $expert, string $answer): Doubt
    {
        abort_if($doubt->status === 'private' || $doubt->kind !== 'study', 404);
        $doubt->update(['expert_answer' => $answer, 'expert_id' => $expert->id, 'expert_at' => now(), 'status' => 'expert_answered']);

        return $doubt;
    }
}
