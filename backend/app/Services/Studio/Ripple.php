<?php

namespace App\Services\Studio;

use App\Enums\ContentType;
use App\Models\ContentItem;
use App\Models\LessonScene;
use App\Models\StudioUpdate;
use App\Models\Topic;
use App\Services\Content\VideoSet;
use Illuminate\Support\Collection;

/**
 * Sprint 28B: when an asset changes, everything built from it is marked "needs update" — for example a
 * changed lesson script marks its 3D scenes and both videos. Rebuilding a video reuses every scene that
 * did not change, so only the changed parts cost money again.
 */
class Ripple
{
    /** What is built from what. */
    public const DEPENDS = [
        'script' => ['scenes', 'video_en', 'video_kn'],
        'scenes' => ['video_en', 'video_kn'],
        'notes' => ['flashcards', 'mind_map'],
        'key_formulas' => ['notes', 'flashcards', 'mind_map'],
        'traps' => ['tips', 'mind_map'],
        'examiner_card' => ['mind_map'],
        'tips' => ['mind_map'],
    ];

    public const LABELS = [
        'script' => 'the lesson script', 'scenes' => 'a 3D scene', 'notes' => 'the notes', 'key_formulas' => 'the key formulas', 'traps' => 'the traps', 'examiner_card' => 'the examiner card', 'tips' => 'the tips',
    ];

    /** Watches edits made anywhere (Studio, review pages, scene builder). */
    public static function register(): void
    {
        ContentItem::updated(function (ContentItem $item) {
            if ($item->wasChanged('body') && ($asset = self::assetOf($item))) {
                app(self::class)->changed(self::topicsOf($item), $asset);
            }
        });
        LessonScene::updated(function (LessonScene $scene) {
            if ($scene->wasChanged('doc')) {
                $script = ContentItem::query()->find($scene->content_item_id);
                if ($script && self::assetOf($script) === 'script') {
                    app(self::class)->changed(self::topicsOf($script), 'scenes');
                }
            }
        });
    }

    public static function assetOf(ContentItem $item): ?string
    {
        if ($item->type === ContentType::LessonScript) {
            return VideoSet::kindOf($item) === 'concept' ? 'script' : 'video_set';
        }

        return in_array($item->type->value, ['notes', 'key_formulas', 'flashcards', 'examiner_card', 'tips', 'traps', 'mind_map'], true) ? $item->type->value : null;
    }

    /** A topic's own item belongs to that topic; a shared item to every topic of its topic group. */
    public static function topicsOf(ContentItem $item): Collection
    {
        return $item->topic_id
            ? Topic::query()->whereKey($item->topic_id)->get()
            : Topic::query()->where('topic_group_id', $item->topic_group_id)->get();
    }

    public function changed(Collection $topics, string $asset): void
    {
        foreach ($topics as $topic) {
            foreach (self::DEPENDS[$asset] ?? [] as $dependent) {
                StudioUpdate::query()->create(['topic_id' => $topic->id, 'asset' => $dependent, 'because' => $asset]);
            }
        }
    }
}
