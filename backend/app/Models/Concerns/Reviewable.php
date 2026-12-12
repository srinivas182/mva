<?php

namespace App\Models\Concerns;

use App\Enums\ReviewStatus;
use App\Models\ContentVersion;
use App\Models\ReviewDecision;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Versioning and review history shared by questions and topic-pack items.
 *
 * @property ReviewStatus $status
 * @property int $version
 */
trait Reviewable
{
    /** Fields copied into each version snapshot. */
    abstract public function snapshotFields(): array;

    public function versions(): MorphMany
    {
        return $this->morphMany(ContentVersion::class, 'versionable')->orderByDesc('version');
    }

    public function decisions(): MorphMany
    {
        return $this->morphMany(ReviewDecision::class, 'reviewable')->latest('id');
    }

    public function recordVersion(?User $user, ?string $note = null): ContentVersion
    {
        return $this->versions()->create([
            'version' => $this->version,
            'snapshot' => $this->only($this->snapshotFields()),
            'note' => $note,
            'user_id' => $user?->id,
        ]);
    }

    public function scopeAwaitingReview(Builder $query): Builder
    {
        return $query->whereIn('status', [ReviewStatus::InReview, ReviewStatus::ChangesRequested]);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', ReviewStatus::Approved);
    }
}
