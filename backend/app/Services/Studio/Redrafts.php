<?php

namespace App\Services\Studio;

use App\Models\ContentItem;
use App\Models\ContentReport;
use App\Models\ContentVersion;
use App\Models\Question;
use App\Models\StudioFeedback;
use App\Models\StudioRedraft;
use App\Models\Topic;
use App\Models\User;
use App\Services\AiMediaClient;
use App\Services\Content\ReviewService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Sprint 28B: feedback → AI redraft → side-by-side compare → accept or discard.
 *
 * Accepting saves the redraft as a new version through the same ReviewService the review pages use, so the
 * item goes back to review (or is approved in the same step), the history keeps every version, and the
 * Ripple marks whatever was built from it as "needs update".
 */
class Redrafts
{
    /** Assets a redraft can change: topic-pack items, the lesson script and single questions. */
    public const ASSETS = ['script', 'notes', 'key_formulas', 'flashcards', 'examiner_card', 'tips', 'traps', 'mind_map', 'questions'];

    /** Question fields a redraft may change. */
    public const QUESTION_FIELDS = ['stem', 'options', 'numerical_answer', 'solution_steps', 'hints', 'concept'];

    public function __construct(private readonly Studio $studio, private readonly AiMediaClient $ai, private readonly ReviewService $review) {}

    /** The record a redraft of this asset would change. */
    public function target(Topic $topic, string $asset, ?int $questionId): ContentItem|Question
    {
        if (! in_array($asset, self::ASSETS, true)) {
            throw ValidationException::withMessages(['asset' => 'This part is fixed in its own editor (scene builder or video page), not by a text redraft.']);
        }
        if ($asset === 'questions') {
            $q = $questionId ? Question::query()->where('topic_id', $topic->id)->find($questionId) : null;
            if (! $q) {
                throw ValidationException::withMessages(['question_id' => 'Choose the question the feedback is about.']);
            }

            return $q;
        }
        $items = $this->studio->itemsFor(collect([$topic]))[$topic->id] ?? [];
        $item = $asset === 'script' ? ($items['concept'] ?? null) : ($items[$asset] ?? null);
        if (! $item) {
            throw ValidationException::withMessages(['asset' => 'There is nothing to redraft yet: make it first.']);
        }

        return $item;
    }

    public function make(User $user, Topic $topic, string $asset, ?int $questionId): StudioRedraft
    {
        $topic->loadMissing('unit.subject.exam');
        $target = $this->target($topic, $asset, $questionId);
        $this->review->authorize($user, $target);

        $feedback = StudioFeedback::query()->where('topic_id', $topic->id)->where('asset', $asset)->where('status', 'open')
            ->when($target instanceof Question, fn ($q) => $q->where(fn ($w) => $w->whereNull('target_id')->orWhere(fn ($x) => $x->where('target_type', $target->getMorphClass())->where('target_id', $target->id))))
            ->get();
        $reports = ContentReport::query()->where('status', 'open')->where('reportable_type', $target->getMorphClass())->where('reportable_id', $target->id)->get();
        if ($feedback->isEmpty() && $reports->isEmpty()) {
            throw ValidationException::withMessages(['feedback' => 'Add feedback first, so the redraft knows what to fix.']);
        }
        $notes = $feedback->map(fn (StudioFeedback $f) => ['text' => $f->text, 'where' => $f->anchor])
            ->concat($reports->map(fn (ContentReport $r) => ['text' => trim('A student reported: '.str_replace('_', ' ', $r->reason).($r->note ? '. '.$r->note : '')), 'where' => null]))
            ->take(20)->values()->all();
        $current = $this->current($target);

        try {
            $out = $this->ai->redraft([
                'kind' => $target instanceof Question ? 'question' : ($asset === 'script' ? 'lesson_script' : $asset),
                'subject' => $topic->unit->subject->name, 'topic' => $topic->title, 'exam' => $topic->unit->subject->exam->name,
                'current' => $current, 'feedback' => $notes,
            ]);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['feedback' => preg_replace('/^AI service \S+ failed \(\d+\): /', '', $e->getMessage())]);
        }
        $proposed = $target instanceof Question ? array_intersect_key((array) $out['body'], array_flip(self::QUESTION_FIELDS)) + $current : (array) $out['body'];

        return StudioRedraft::query()->create([
            'topic_id' => $topic->id, 'asset' => $asset, 'target_type' => $target->getMorphClass(), 'target_id' => $target->id,
            'from_version' => $target->version, 'current' => $current, 'proposed' => $proposed, 'summary' => $out['summary'] ?? null,
            'feedback_ids' => $feedback->pluck('id')->all(), 'report_ids' => $reports->pluck('id')->all(), 'user_id' => $user->id,
        ]);
    }

    /** Saves the redraft (optionally approving it) and resolves the feedback it answered. */
    public function accept(User $user, StudioRedraft $redraft, bool $approve): void
    {
        $target = $redraft->target;
        abort_if($redraft->status !== 'pending' || ! $target, 409, 'This redraft was already decided.');
        if ($target->version !== $redraft->from_version) {
            throw ValidationException::withMessages(['redraft' => 'The content changed since this redraft was made. Discard it and make a new one.']);
        }
        $changes = $target instanceof Question ? array_intersect_key($redraft->proposed, array_flip(self::QUESTION_FIELDS)) : ['body' => $redraft->proposed];
        DB::transaction(function () use ($user, $redraft, $target, $changes, $approve) {
            $this->review->edit($user, $target, $changes, 'Redraft from feedback: '.mb_substr((string) $redraft->summary, 0, 200), $approve);
            $redraft->update(['status' => 'accepted', 'decided_by' => $user->id, 'decided_at' => now()]);
            StudioFeedback::query()->whereIn('id', $redraft->feedback_ids ?? [])->where('status', 'open')
                ->update(['status' => 'resolved', 'resolved_by' => $user->id, 'resolved_at' => now()]);
            ContentReport::query()->whereIn('id', $redraft->report_ids ?? [])->where('status', 'open')
                ->update(['status' => 'fixed', 'resolved_by' => $user->id, 'resolved_at' => now()]);
        });
    }

    public function discard(User $user, StudioRedraft $redraft): void
    {
        abort_if($redraft->status !== 'pending', 409, 'This redraft was already decided.');
        $redraft->update(['status' => 'discarded', 'decided_by' => $user->id, 'decided_at' => now()]);
    }

    /** Brings back an earlier version as a new version (nothing in the history is lost). */
    public function revert(User $user, ContentVersion $version): ContentItem|Question
    {
        $target = $version->versionable;
        abort_unless($target instanceof ContentItem || $target instanceof Question, 404);
        $snapshot = (array) $version->snapshot;
        $changes = $target instanceof ContentItem ? ['body' => $snapshot['body'] ?? $target->body] : array_intersect_key($snapshot, array_flip(self::QUESTION_FIELDS));
        if ($changes === []) {
            throw ValidationException::withMessages(['version' => 'This version has nothing that can be brought back.']);
        }
        $this->review->edit($user, $target, $changes, "Brought back version {$version->version}");

        return $target->fresh();
    }

    private function current(ContentItem|Question $target): array
    {
        if ($target instanceof ContentItem) {
            return (array) $target->body;
        }

        return collect(self::QUESTION_FIELDS)->mapWithKeys(fn ($f) => [$f => $target->{$f}])->all();
    }
}
