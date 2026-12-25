<?php

namespace App\Services\Content;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\GenerationRun;
use App\Models\Topic;
use App\Services\AiMediaClient;
use Illuminate\Support\Collection;

/**
 * Sprint 18B: the topic video set (agreed 25 Dec 2026): six short chunks per topic, about 25-35 minutes in all.
 * Each chunk is a lesson script (content item) with body.chunk set; the topic pack's lesson is the concept chunk.
 */
class VideoSet
{
    /** Chunk kinds in the order students meet them, with labels and target minutes. */
    public const CHUNKS = [
        'concept' => ['label' => 'Concept', 'minutes' => '8–12 min'],
        'examiner' => ['label' => 'Examiner\'s view', 'minutes' => '3 min'],
        'solve' => ['label' => 'Solve with me', 'minutes' => '2–4 min'],
        'tricks' => ['label' => 'Tricks', 'minutes' => '2–3 min'],
        'traps' => ['label' => 'Traps', 'minutes' => '3–4 min'],
        'recap' => ['label' => '60-second recap', 'minutes' => '1 min'],
    ];

    public function __construct(private readonly AiMediaClient $ai, private readonly ContentGenerator $generator) {}

    public static function kindOf(ContentItem $item): string
    {
        return (string) ($item->body['chunk'] ?? 'concept');
    }

    public static function order(ContentItem $item): int
    {
        return array_search(self::kindOf($item), array_keys(self::CHUNKS), true) ?: 0;
    }

    /** Existing chunks of a topic (any status but rejected). */
    public function existing(Topic $topic): Collection
    {
        return ContentItem::query()->where('type', ContentType::LessonScript)->where('topic_id', $topic->id)
            ->where('status', '!=', ReviewStatus::Rejected)->get();
    }

    /**
     * Makes the chunks the topic does not have yet: examiner, one solve-with-me per active question type,
     * tricks, traps and recap (and the concept chunk if the topic pack has none). Returns how many were made.
     */
    public function generate(Topic $topic, ?GenerationRun $run = null): int
    {
        $have = $this->existing($topic);
        $has = fn (string $kind, ?int $pattern = null) => $have->contains(fn (ContentItem $i) => self::kindOf($i) === $kind
            && ($pattern === null || (int) ($i->body['pattern_id'] ?? 0) === $pattern));
        $context = $topic->aiContext();
        $examiner = ContentItem::query()->where('topic_group_id', $topic->topic_group_id)->where('type', ContentType::ExaminerCard)->latest('id')->value('body');
        $traps = ContentItem::query()->where('topic_group_id', $topic->topic_group_id)->where('type', ContentType::Traps)->latest('id')->value('body');

        $jobs = [];
        foreach (array_keys(self::CHUNKS) as $kind) {
            if ($kind === 'solve') {
                foreach ($topic->patterns()->where('is_active', true)->orderByDesc('past_frequency')->orderBy('id')->get() as $p) {
                    if (! $has('solve', $p->id)) {
                        $jobs[] = ['solve', ['pattern' => ['name' => $p->name, 'description' => (string) $p->description, 'example_stem' => (string) $p->example_stem]], $p->id];
                    }
                }
            } elseif (! $has($kind)) {
                $extra = match ($kind) {
                    'examiner' => $examiner ? ['examiner_card' => $examiner] : [],
                    'traps' => ['traps' => $traps['items'] ?? []],
                    default => [],
                };
                $jobs[] = [$kind, $extra, null];
            }
        }
        $made = 0;
        foreach ($jobs as [$kind, $extra, $patternId]) {
            $chunk = $this->ai->lessonChunk($context, $kind, $extra);
            $scenes = collect($chunk['scenes'] ?? [])->map(fn ($s) => [
                'order' => (int) ($s['order'] ?? 0), 'narration' => (string) $s['narration'], 'visual' => (string) ($s['visual'] ?? ''),
                'models_needed' => $s['models_needed'] ?? [], 'board_steps' => $s['board_steps'] ?? [],
                'checkpoint_question' => $s['checkpoint_question'] ?? null,
            ])->values()->all();
            if (! $scenes) {
                continue;
            }
            $item = ContentItem::create([
                'topic_group_id' => $topic->topic_group_id, 'topic_id' => $topic->id, 'type' => ContentType::LessonScript,
                'body' => array_filter(['chunk' => $kind, 'title' => (string) ($chunk['title'] ?? self::CHUNKS[$kind]['label']), 'pattern_id' => $patternId, 'scenes' => $scenes], fn ($v) => $v !== null),
                'status' => ReviewStatus::InReview, 'provider' => $run?->provider, 'generation_run_id' => $run?->id,
            ]);
            $item->recordVersion(null, 'Generated (video set)');
            $this->generator->checkItem($item);
            $made++;
        }
        $run?->increment('items_created', $made);

        return $made;
    }
}
