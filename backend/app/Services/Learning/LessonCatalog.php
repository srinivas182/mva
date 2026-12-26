<?php

namespace App\Services\Learning;

use App\Enums\ContentType;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\LessonProgress;
use App\Models\LessonScene;
use App\Models\LessonVideo;
use App\Models\ModelAsset;
use App\Models\PlanTask;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\VideoHosting;
use App\Services\Content\Publishing;
use App\Services\Content\VideoSet;
use App\Services\Identity\Phone;
use App\Services\Media\LessonScenes;
use App\Services\Outcomes\StudyTime;
use App\Services\Video\VideoHosts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Lessons for students (Sprint 4B). Only live lesson scripts, 3D scenes and models are shown
 * (see Publishing: expert-approved, or checked automatically when the HQ switch is off). A scene
 * whose 3D scene or model is not live plays as captions on a plain card.
 */
class LessonCatalog
{
    public function __construct(private readonly VideoHosts $hosts) {}

    /** @return Collection<int, ContentItem> */
    public function approvedForUnit(Unit $unit): Collection
    {
        $topics = Topic::query()->where('unit_id', $unit->id)->orderBy('position')->pluck('id');

        return Publishing::items(ContentItem::query()->where('type', ContentType::LessonScript))
            ->whereIn('topic_id', $topics)->with(['group', 'topic.unit.subject'])->orderBy('topic_id')->orderBy('id')->get() // one query each, not one per lesson
            ->sortBy(fn (ContentItem $i) => [$topics->search($i->topic_id), VideoSet::order($i), $i->id])->values(); // Sprint 18B: topic by topic, chunks in order
    }

    public function forUnit(Unit $unit, Student $student): array
    {
        $items = $this->approvedForUnit($unit);
        $progress = LessonProgress::query()->where('student_id', $student->id)->whereIn('content_item_id', $items->pluck('id'))->get()->keyBy('content_item_id');

        return $items->map(function (ContentItem $item) use ($progress) {
            $p = $this->payload($item);

            return [
                'id' => $item->id, 'title' => $p['title'], 'minutes' => $p['minutes'], 'scenes' => count($p['scenes']),
                'chunk' => $p['chunk'], 'chunk_label' => $p['chunk_label'], 'topic' => $p['topic'],
                'download_bytes' => $p['download']['bytes'], 'has_video' => $p['video'] !== null, 'sample' => $p['sample'],
                'progress' => $this->progressOf($progress->get($item->id), count($p['scenes'])),
            ];
        })->values()->all();
    }

    /** Sprint 18B: the topic's video set, in order, so the student can move between chunks. */
    private function setOf(ContentItem $item): array
    {
        if (! $item->topic_id) {
            return [];
        }

        return Publishing::items(ContentItem::query()->where('type', ContentType::LessonScript))->where('topic_id', $item->topic_id)->get()
            ->sortBy(fn (ContentItem $i) => [VideoSet::order($i), $i->id])->values()
            ->map(fn (ContentItem $i) => [
                'id' => $i->id, 'chunk' => VideoSet::kindOf($i), 'label' => VideoSet::CHUNKS[VideoSet::kindOf($i)]['label'] ?? 'Lesson',
                'title' => (string) ($i->body['title'] ?? ''), 'scenes' => count($i->body['scenes'] ?? []),
            ])->all();
    }

    /** Sprint 18B: a board scene from lines of working, each line arriving in turn across the narration. */
    public static function boardScene(array $steps, float $duration): array
    {
        $steps = array_values(array_slice(array_filter(array_map('strval', $steps), fn ($x) => trim($x) !== ''), 0, 10));
        $gap = max(1.0, ($duration - 2) / max(1, count($steps)));
        $last = count($steps) - 1;

        return [
            'version' => 1, 'duration' => $duration, 'background' => '#0B2F3A', 'camera' => 'front',
            'objects' => [[
                'id' => 'board', 'kind' => 'board', 'position' => [0, 1.0, 0], 'width' => 4.4,
                'steps' => array_map(fn ($text, $k) => array_filter([
                    't' => round(0.8 + $k * $gap, 2), 'text' => $text,
                    'math' => (bool) preg_match('/\\\\|\\^|_/', $text) ?: null, 'highlight' => $k === $last ? true : null,
                ], fn ($v) => $v !== null), $steps, array_keys($steps)),
            ]],
            'events' => [],
        ];
    }

    /** Everything the player needs, for streaming or for a download. */
    public function payload(ContentItem $item, ?Student $student = null): array
    {
        abort_unless($item->type === ContentType::LessonScript && Publishing::isLive($item), 404);
        $docs = LessonScene::query()->where('content_item_id', $item->id)->whereIn('status', Publishing::sceneStatuses())->where('paused', false)->get()->keyBy('scene_index');
        $modelIds = [];
        $scenes = collect($item->body['scenes'] ?? [])->values()->map(function (array $s, int $i) use ($docs, &$modelIds) {
            $doc = $docs->get($i)?->doc;
            foreach ($doc['objects'] ?? [] as $o) {
                if (($o['kind'] ?? null) === 'model') {
                    $modelIds[] = (int) $o['modelId'];
                }
            }

            $duration = (float) ($docs->get($i)?->duration ?: LessonScenes::durationFor((string) ($s['narration'] ?? '')));
            // Sprint 18B: a scene with board steps and no 3D scene yet plays as a board, the steps spread across the narration.
            if (! $doc && ! empty($s['board_steps'])) {
                $doc = self::boardScene($s['board_steps'], $duration);
            }

            return [
                'index' => $i,
                'narration' => (string) ($s['narration'] ?? ''),
                // Sprint 24B: the Kannada narration, when it exists, so the lesson can switch mid-scene.
                'narration_kn' => isset($s['narration_kn']) && trim((string) $s['narration_kn']) !== '' ? (string) $s['narration_kn'] : null,
                'duration' => $duration,
                'doc' => $doc,
                'checkpoint' => $s['checkpoint_question'] ?? null,
            ];
        })->all();

        $models = ModelAsset::query()->whereIn('id', array_unique($modelIds))->whereIn('status', Publishing::modelStatuses())->where('paused', false)->get();
        $approvedIds = $models->pluck('id')->all();
        foreach ($scenes as &$scene) { // a model that is not live is never sent; the scene falls back to captions
            if ($scene['doc'] && collect($scene['doc']['objects'])->contains(fn ($o) => ($o['kind'] ?? null) === 'model' && ! in_array((int) $o['modelId'], $approvedIds, true))) {
                $scene['doc'] = null;
            }
        }
        unset($scene);

        $subject = (string) ($item->group?->subject ?? $item->topic?->unit?->subject?->name ?? '');
        $teacher = config('teachers.subjects.'.mb_strtolower($subject)) ?? config('teachers.coach');
        $modelRows = $models->map(fn (ModelAsset $m) => [
            'id' => $m->id, 'bytes' => (int) ($m->optimised_bytes ?: $m->original_bytes),
            'url' => URL::temporarySignedRoute('api.lessons.model', now()->addHours(12), ['model' => $m->id]),
            'label' => str_contains((string) $m->source, 'ai') ? 'AI-generated 3D illustration' : null,
            'credit' => $m->creditLine(), // Sprint 16D: CC BY credits shown in the lesson
        ])->values()->all();
        $json = strlen((string) json_encode($scenes));
        $seconds = array_sum(array_column($scenes, 'duration'));

        return [
            'id' => $item->id,
            'title' => (string) ($item->body['title'] ?? $item->group?->title ?? 'Lesson'),
            // Sprint 18B: which part of the topic's video set this is.
            'chunk' => VideoSet::kindOf($item), 'chunk_label' => VideoSet::CHUNKS[VideoSet::kindOf($item)]['label'] ?? 'Lesson',
            'topic' => $item->topic?->title,
            'set' => $this->setOf($item),
            'subject' => $subject,
            'unit_id' => $item->topic?->unit_id,
            'teacher' => ['name' => $teacher['name'], 'label' => "{$teacher['name']}, your AI {$subject} teacher", 'tribute' => $teacher['tribute']],
            'minutes' => max(1, (int) ceil($seconds / 60)),
            'scenes' => $scenes,
            'models' => $modelRows,
            'video' => $student ? $this->video($item, $student) : null,
            'download' => ['bytes' => $json + array_sum(array_column($modelRows, 'bytes')), 'version' => $item->version],
            'sample' => (bool) ($item->body['sample'] ?? AppSetting::get('content.sample_mode', true)),
            'watermark' => $student ? Phone::mask($student->phone).' · MVA'.str_pad((string) $student->id, 6, '0', STR_PAD_LEFT) : null,
        ];
    }

    /** The narrated video, when it is approved and ready at the chosen provider. Streams only. */
    private function video(ContentItem $item, ?Student $student = null): ?array
    {
        // Sprint 24E: the student's language first (a Kannada video when one is live), else English.
        $lang = $student ? (StudentProfile::query()->where('student_id', $student->id)->value('language') ?? 'en') : 'en';
        $video = LessonVideo::query()->where('content_item_id', $item->id)->where('kind', 'lesson')->whereIn('status', Publishing::videoStatuses())
            ->whereIn('language', array_unique([$lang, 'en']))->orderByRaw('case when language = ? then 0 else 1 end', [$lang])->first();
        if (! $video) {
            return null;
        }
        $provider = AppSetting::get('video.provider');
        $hosting = VideoHosting::query()->where('lesson_video_id', $video->id)->where('status', 'ready')
            ->when($provider, fn ($q) => $q->where('provider', $provider))->first();
        if (! $hosting) {
            return null;
        }
        try {
            return ['provider' => $hosting->provider, 'language' => $video->language] + $this->hosts->playback($hosting, 3 * 3600);
        } catch (Throwable) {
            return null; // the 3D scenes and captions still play
        }
    }

    public function progressOf(?LessonProgress $p, int $scenes): array
    {
        return [
            'scene_index' => $p?->scene_index ?? 0, 'completed' => (bool) $p?->completed_at, 'try_level' => $p?->try_level ?? 1,
            'percent' => $p ? ($p->completed_at ? 100 : (int) round(100 * min($p->scene_index, max(1, $scenes)) / max(1, $scenes))) : 0,
        ];
    }

    /** Saves progress (also from a downloaded copy). Finishing a lesson ticks off the plan's lesson task for the chapter. */
    public function record(ContentItem $item, Student $student, array $data): array
    {
        $payload = $this->payload($item);
        $p = LessonProgress::query()->firstOrNew(['student_id' => $student->id, 'content_item_id' => $item->id]);
        $clientId = $data['client_id'] ?? null;
        if ($clientId !== null && in_array($clientId, $p->client_ids ?? [], true)) {
            return $this->progressOf($p, count($payload['scenes'])); // already applied (the phone sent it again)
        }
        if ($clientId !== null) {
            $p->client_ids = array_slice([...($p->client_ids ?? []), $clientId], -50);
        }
        $p->fill([
            'scene_index' => max((int) $p->scene_index, min((int) $data['scene_index'], max(0, count($payload['scenes']) - 1))),
            'seconds' => (int) $p->seconds + (int) ($data['seconds'] ?? 0),
            'try_level' => max((int) ($p->try_level ?: 1), (int) ($data['try_level'] ?? 1)),
            'try_right' => (int) $p->try_right + (int) ($data['try_right'] ?? 0),
            'try_wrong' => (int) $p->try_wrong + (int) ($data['try_wrong'] ?? 0),
            'offline' => (bool) ($data['offline'] ?? false),
        ]);
        if (($data['completed'] ?? false) && ! $p->completed_at) {
            $p->completed_at = now();
            if ($payload['unit_id']) {
                PlanTask::query()->where('student_id', $student->id)->where('unit_id', $payload['unit_id'])->where('kind', 'lesson')
                    ->where('status', 'planned')->update(['status' => 'done', 'done_at' => now()]);
            }
        }
        $p->save();
        app(StudyTime::class)->add($student->id, 'lesson', (int) ($data['seconds'] ?? 0)); // Sprint 15B: time on task

        return $this->progressOf($p, count($payload['scenes']));
    }
}
