<?php

namespace App\Services\Content;

use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\Question;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Expert review: approve, reject, request changes or edit. Every decision is recorded with the
 * version it applied to; every edit creates a new version and sends the item back for review.
 */
class ReviewService
{
    public function __construct(private readonly QuestionChecker $checker) {}

    public static function subjectOf(Question|ContentItem $item): string
    {
        if ($item instanceof Question) {
            $item->loadMissing('topic.unit.subject');

            return $item->topic->unit->subject->name;
        }
        $item->loadMissing('group');

        return $item->group->subject;
    }

    public function authorize(User $user, Question|ContentItem $item): void
    {
        if (! $user->canReviewSubject(self::subjectOf($item))) {
            throw new AuthorizationException('You can review only your own subjects.');
        }
    }

    public function decide(User $user, Question|ContentItem $item, ReviewStatus $decision, ?string $comment): void
    {
        $this->authorize($user, $item);
        if ($decision === ReviewStatus::InReview) {
            throw ValidationException::withMessages(['decision' => 'Choose approve, reject or request changes.']);
        }
        if ($decision !== ReviewStatus::Approved && trim((string) $comment) === '') {
            throw ValidationException::withMessages(['comment' => 'Say what is wrong so it can be fixed.']);
        }
        if ($decision === ReviewStatus::Approved && $item instanceof Question && $this->hasBlockingFailure($item)) {
            if (trim((string) $comment) === '') {
                throw ValidationException::withMessages(['comment' => 'An automatic check failed. Add a note confirming you verified it before approving.']);
            }
        }
        DB::transaction(function () use ($user, $item, $decision, $comment) {
            $item->update(['status' => $decision]);
            $this->record($item, $user, $decision->value, $comment);
        });
    }

    /** Saves an expert's edit as a new version; approved items go back to review unless approved in the same step. */
    public function edit(User $user, Question|ContentItem $item, array $changes, ?string $note, bool $approve = false): void
    {
        $this->authorize($user, $item);
        DB::transaction(function () use ($user, $item, $changes, $note, $approve) {
            $item->fill($changes);
            $item->version = $item->version + 1;
            $item->status = $approve ? ReviewStatus::Approved : ReviewStatus::InReview;
            $item->save();
            $item->recordVersion($user, $note ?: 'Edited by reviewer');
            $this->record($item, $user, $approve ? 'edited_and_approved' : 'edited', $note);
        });
        if ($item instanceof Question) {
            $this->checker->run($item->fresh());
        }
    }

    private function hasBlockingFailure(Question $q): bool
    {
        return ! ($q->checks['independent_solve']['passed'] ?? false) || ! ($q->checks['duplicate']['passed'] ?? true);
    }

    private function record(Model $item, User $user, string $decision, ?string $comment): void
    {
        $item->decisions()->create([
            'version' => $item->version, 'decision' => $decision, 'comment' => $comment, 'user_id' => $user->id,
        ]);
    }
}
