<?php

namespace App\Services\Content;

use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\LessonScene;
use App\Models\ModelAsset;
use App\Models\Question;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * What students can see (decision 13 Dec 2026, Sprint 5E).
 *
 * HQ switch "Expert approval before students see content" (content.expert_approval):
 * - Off (default): content goes live once it passes the automatic checks. Questions that failed
 *   a check (the independent solve disagreed, near-duplicate, outside the syllabus) and 3D
 *   models that failed their check still wait for HQ. Rejected content never shows.
 * - On: only expert-approved content reaches students (the original rule).
 *
 * Either way, content that students have reported enough times is paused (hidden) until HQ
 * fixes it or decides it is fine.
 */
class Publishing
{
    public const DEFAULTS = ['expert_approval' => false, 'pause_after_reports' => 3];

    public static function rules(): array
    {
        $saved = (array) AppSetting::get('content.publishing', []);

        return [
            'expert_approval' => (bool) ($saved['expert_approval'] ?? self::DEFAULTS['expert_approval']),
            'pause_after_reports' => max(1, (int) ($saved['pause_after_reports'] ?? self::DEFAULTS['pause_after_reports'])),
        ];
    }

    public static function expertApproval(): bool
    {
        return self::rules()['expert_approval'];
    }

    /** Questions students may see. Pass the table name when the query joins other tables. */
    public static function questions(Builder $q, string $table = 'questions'): Builder
    {
        $q->where("{$table}.paused", false);
        if (self::expertApproval()) {
            return $q->where("{$table}.status", ReviewStatus::Approved);
        }

        return $q->where(fn ($w) => $w->where("{$table}.status", ReviewStatus::Approved)
            ->orWhere(fn ($x) => $x->where("{$table}.status", ReviewStatus::InReview)->where("{$table}.flagged", false)));
    }

    /** Topic-pack items (lessons, flashcards, traps, examiner cards …) students may see. */
    public static function items(Builder $q, string $table = 'content_items'): Builder
    {
        return $q->where("{$table}.paused", false)->whereIn("{$table}.status", self::itemStatuses());
    }

    public static function itemStatuses(): array
    {
        return self::expertApproval() ? [ReviewStatus::Approved->value] : [ReviewStatus::Approved->value, ReviewStatus::InReview->value];
    }

    /** Lesson scenes: approved, or (switch off) sent for review after passing the scene check. */
    public static function sceneStatuses(): array
    {
        return self::expertApproval() ? ['approved'] : ['approved', 'in_review'];
    }

    /** 3D models: approved, or (switch off) passed the automatic model check. */
    public static function modelStatuses(): array
    {
        return self::expertApproval() ? ['approved'] : ['approved', 'checked'];
    }

    /** Lesson videos: approved, or (switch off) built and waiting for review. */
    public static function videoStatuses(): array
    {
        return self::expertApproval() ? ['approved'] : ['approved', 'ready', 'in_review'];
    }

    public static function isLive(Question|ContentItem|LessonScene|ModelAsset $m): bool
    {
        if ($m->paused) {
            return false;
        }

        return match (true) {
            $m instanceof Question => $m->status === ReviewStatus::Approved || (! self::expertApproval() && $m->status === ReviewStatus::InReview && ! $m->flagged),
            $m instanceof ContentItem => in_array($m->status->value, self::itemStatuses(), true),
            $m instanceof LessonScene => in_array($m->status, self::sceneStatuses(), true),
            $m instanceof ModelAsset => in_array($m->status, self::modelStatuses(), true),
        };
    }
}
