<?php

namespace App\Services\Learning;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\FlashcardReview;
use App\Models\PlanTask;
use App\Models\PracticeSession;
use App\Models\Student;
use App\Models\Topic;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Flashcards with spaced repetition (Sprint 5), and the examiner card of a chapter.
 *
 * - Cards come from expert-approved flashcard sets of chapters the student has started (a lesson
 *   or practice done). New cards are due the day they unlock.
 * - Leitner boxes: "Knew it" moves a card up a box (back after 1, 3, 7, 14, then 30 days);
 *   "Not yet" sends it back to box 0 (tomorrow). No score.
 */
class Flashcards
{
    public const BOX_DAYS = [1, 1, 3, 7, 14, 30];

    public const DAILY = 20;

    /** Chapters the student has started: a lesson, practice or revision done, or practice begun. */
    public function startedUnits(Student $student): array
    {
        return PlanTask::query()->where('student_id', $student->id)->where('status', 'done')->pluck('unit_id')
            ->merge(PracticeSession::query()->where('student_id', $student->id)->whereNotNull('unit_id')->pluck('unit_id'))
            ->unique()->values()->all();
    }

    /** Approved content items of a type for chapters, through their topics and topic groups. */
    public static function items(array $unitIds, ContentType $type): Collection
    {
        if ($unitIds === []) {
            return collect();
        }
        $topics = Topic::query()->whereIn('unit_id', $unitIds)->get(['id', 'unit_id', 'topic_group_id']);

        return ContentItem::query()->where('type', $type)->where('status', ReviewStatus::Approved)
            ->where(fn ($q) => $q->whereIn('topic_id', $topics->pluck('id'))->orWhereIn('topic_group_id', $topics->pluck('topic_group_id')->filter()))
            ->orderBy('id')->get()
            ->map(function (ContentItem $item) use ($topics) {
                $item->setAttribute('unit_id', $topics->firstWhere('id', $item->topic_id)?->unit_id ?? $topics->firstWhere('topic_group_id', $item->topic_group_id)?->unit_id);

                return $item;
            });
    }

    /** Today's cards: due cards first (lowest box first), then new ones, up to the daily number. */
    public function due(Student $student, ?CarbonImmutable $today = null): array
    {
        $today ??= Planner::today();
        $items = self::items($this->startedUnits($student), ContentType::Flashcards)->keyBy('id');
        $have = FlashcardReview::query()->where('student_id', $student->id)->get()->keyBy(fn ($r) => $r->content_item_id.':'.$r->card);
        foreach ($items as $item) {
            foreach (array_keys($item->body['cards'] ?? []) as $i) {
                if (! $have->has($item->id.':'.$i)) {
                    $have->put($item->id.':'.$i, FlashcardReview::create(['student_id' => $student->id, 'content_item_id' => $item->id, 'card' => $i, 'box' => 0, 'due_on' => $today->toDateString()]));
                }
            }
        }
        $due = $have->filter(fn ($r) => $items->has($r->content_item_id) && $r->due_on->toDateString() <= $today->toDateString())
            ->sortBy(fn ($r) => [$r->box, $r->due_on->toDateString(), $r->id])->take(self::DAILY);
        $units = Unit::query()->whereIn('id', $items->pluck('unit_id')->filter())->pluck('title', 'id');

        return [
            'cards' => $due->map(function (FlashcardReview $r) use ($items, $units) {
                $item = $items[$r->content_item_id];
                $card = $item->body['cards'][$r->card] ?? ['front' => '', 'back' => ''];

                return [
                    'item_id' => $item->id, 'card' => $r->card, 'front' => $card['front'], 'back' => $card['back'], 'box' => $r->box,
                    'chapter' => $units[$item->unit_id] ?? null, 'demo' => (bool) ($item->body['sample'] ?? false),
                ];
            })->values()->all(),
            'total' => $have->filter(fn ($r) => $items->has($r->content_item_id))->count(),
            'mastered' => $have->filter(fn ($r) => $items->has($r->content_item_id) && $r->box >= 4)->count(),
        ];
    }

    public function review(Student $student, int $itemId, int $card, bool $knew, ?CarbonImmutable $today = null): FlashcardReview
    {
        $today ??= Planner::today();
        $row = FlashcardReview::query()->where('student_id', $student->id)->where('content_item_id', $itemId)->where('card', $card)->first();
        if (! $row) {
            throw ValidationException::withMessages(['card' => 'This card is not in your set yet.']);
        }
        $box = $knew ? min(count(self::BOX_DAYS) - 1, $row->box + 1) : 0;
        $row->update(['box' => $box, 'due_on' => $today->addDays(self::BOX_DAYS[$box])->toDateString(), 'reviews' => $row->reviews + 1]);

        return $row;
    }

    public function dueCount(Student $student, ?CarbonImmutable $today = null): int
    {
        $today ??= Planner::today();

        return FlashcardReview::query()->where('student_id', $student->id)->whereDate('due_on', '<=', $today->toDateString())->count();
    }
}
