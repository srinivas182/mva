<?php

namespace App\Services\Media;

use App\Enums\ContentType;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\Integration;
use App\Models\LessonScene;
use App\Models\LessonVideo;
use App\Models\ModelAsset;
use App\Services\AiMediaClient;
use App\Services\Costs\Usage;
use App\Services\Learning\Teachers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Builds lesson videos and trap clips from approved material:
 *
 *   opening (presenter) → one segment per lesson scene → summary and encouragement (presenter)
 *
 * Each segment has a hash of everything that shapes it (scene file, narration, voice,
 * presenter, models). On a rebuild, segments whose hash did not change are reused, so an
 * expert's change to one scene re-renders only that scene. Narration is spoken sentence by
 * sentence, which gives exact caption timings with any voice provider.
 */
class VideoBuilder
{
    public const WIDTH = 1280;

    public const HEIGHT = 720;

    public const FPS = 30;

    private const LEAD_IN = 0.5;

    private const GAP = 0.3;

    public function __construct(private readonly AiMediaClient $ai) {}

    public static function sentences(string $text): array
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        // Sprint 24E: Kannada sentences start with Kannada letters (U+0C80–U+0CFF) and may end with "।".
        $parts = preg_split('/(?<=[.!?।])\s+(?=[A-Z0-9“"\'(\x{0C80}-\x{0CFF}])/u', $text) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn ($s) => $s !== ''));
    }

    /** Active narration voice, or the offline sample voice (timed silence) when none is connected. */
    /** The narration voice; a subject's AI teacher may have its own voice (HQ → Teachers). */
    public static function voice(?string $subject = null, string $lang = 'en'): array
    {
        $language = $lang === 'kn' ? 'kn-IN' : 'en-IN'; // Sprint 24E
        $voice = Integration::active(Integration::KIND_VOICE);
        if (! $voice) {
            return ['provider' => 'offline', 'api_key' => '', 'region' => null, 'voice' => '', 'rate' => 0.95, 'language' => $language];
        }
        $teacher = $subject !== null ? Teachers::forSubject($subject) : null;
        $name = $lang === 'kn'
            ? ($voice->settings['voice_kn'] ?? null ?: self::KANNADA_VOICES[$voice->provider] ?? '')
            : ($teacher['voice'] ?? null ?: ($voice->settings['voice'] ?? ''));

        return [
            'provider' => $voice->provider, 'api_key' => $voice->credentials['api_key'] ?? '',
            'region' => $voice->credentials['region'] ?? null, 'voice' => $name,
            'rate' => (float) ($voice->settings['rate'] ?? 0.95), 'language' => $language,
        ];
    }

    /** Sprint 24E: Kannada neural voices when HQ has not picked one. */
    public const KANNADA_VOICES = ['azure' => 'kn-IN-SapnaNeural', 'google' => 'kn-IN-Standard-A'];

    /** Sprint 24E: Kannada videos cost money per character, so they stay off until HQ switches them on. */
    public static function kannadaOn(): bool
    {
        return (bool) AppSetting::get('video.kannada_on', false);
    }

    /** About this many characters of narration are spoken per minute (for the cost shown in HQ). */
    public const CHARS_PER_MINUTE = 850;

    /** HeyGen presenter when connected and chosen; otherwise a title card with the presenter's name. */
    /**
     * HeyGen presenter when connected and chosen; otherwise a title card with the presenter's
     * name. For a subject, the presenter is that subject's AI teacher (Kanad for Physics …),
     * with the teacher's own avatar and voice when HQ set them.
     */
    public static function presenter(?string $subject = null): array
    {
        $avatar = Integration::active(Integration::KIND_AVATAR);
        $settings = $avatar?->settings ?? [];
        $teacher = $subject !== null ? Teachers::forSubject($subject) : null;
        $avatarId = $teacher['avatar_id'] ?? null ?: ($settings['avatar_id'] ?? null);
        $voiceId = $teacher['heygen_voice_id'] ?? null ?: ($settings['voice_id'] ?? null);
        $ready = $avatar && ! empty($avatar->credentials['api_key']) && ! empty($avatarId) && ! empty($voiceId);

        return [
            'name' => $teacher ? $teacher['name'] : ($settings['presenter_name'] ?? MediaSettings::DEFAULT_PRESENTER),
            'use_for' => $settings['use_for'] ?? ['opening', 'summary', 'encouragement'],
            'heygen' => $ready ? ['api_key' => $avatar->credentials['api_key'], 'avatar_id' => $avatarId, 'voice_id' => $voiceId] : null,
        ];
    }

    public static function defaultSettings(ContentItem $script): array
    {
        $topic = $script->group->title;
        $presenter = self::presenter($script->group?->subject)['name'];
        $first = strtok($presenter, ' ') ?: $presenter;
        $teacher = Teachers::forSubject($script->group?->subject);
        $who = $teacher['key'] === 'coach' ? $first : "{$first}, your AI {$teacher['subject']} teacher";

        return [
            'presenter' => true,
            'opening_line' => "Namaste! I am {$who}. In this lesson, we will understand {$topic}, step by step.",
            'closing_line' => "That is {$topic}. Remember the traps we saw, and try the practice questions next.",
            'encouragement_line' => 'Every question you try makes you stronger. You can do this!',
        ];
    }

    public function videoFor(ContentItem $script, string $lang = 'en'): LessonVideo
    {
        abort_unless($script->type === ContentType::LessonScript, 404);

        return LessonVideo::firstOrCreate(
            ['content_item_id' => $script->id, 'kind' => 'lesson', 'trap_index' => null, 'language' => $lang],
            ['title' => $script->group->title, 'settings' => self::defaultSettings($script)],
        );
    }

    /** One trap clip per trap in the topic's approved or in-review traps list. */
    public function trapClipsFor(ContentItem $script): array
    {
        $traps = ContentItem::query()->where('topic_group_id', $script->topic_group_id)->where('type', ContentType::Traps)
            ->whereIn('status', ['approved', 'in_review'])->latest('id')->first();
        $clips = [];
        foreach ($traps?->body['items'] ?? [] as $i => $trap) {
            $clips[] = LessonVideo::firstOrCreate(
                ['content_item_id' => $script->id, 'kind' => 'trap', 'trap_index' => $i],
                ['title' => 'Trap: '.mb_strimwidth((string) ($trap['trap'] ?? 'Trap'), 0, 120, '…'), 'settings' => ['trap' => $trap, 'traps_item_id' => $traps->id]],
            );
        }

        return $clips;
    }

    /** The segments a video should have now, each with the hash of its inputs. */
    public function plan(LessonVideo $video): array
    {
        $script = $video->script()->with('group')->firstOrFail();
        $lang = $video->language ?: 'en';
        $voice = self::voice($script->group?->subject, $lang);
        $presenter = self::presenter($script->group?->subject);
        $settings = $video->settings ?? [];
        $voiceKey = [$voice['provider'], $voice['voice'], $voice['rate'], $voice['language']];
        $segments = [];

        $presenterSegment = function (string $key, string $label, string $text, string $use) use ($presenter, $voiceKey, $settings) {
            $heygen = ($settings['presenter'] ?? true) && in_array($use, $presenter['use_for'], true) ? $presenter['heygen'] : null;
            $doc = $this->titleCardDoc($presenter['name'], $text);

            return [
                'key' => $key, 'type' => $heygen ? 'presenter' : 'title', 'label' => $label, 'text' => $text, 'doc' => $doc,
                'lines' => self::sentences($text), 'heygen' => $heygen,
                'hash' => sha1(json_encode([$key, $text, $heygen ? [$heygen['avatar_id'], $heygen['voice_id']] : $voiceKey, $doc])),
            ];
        };

        if ($video->kind === 'trap') {
            $trap = $settings['trap'] ?? [];
            $text = 'Watch out for this trap: '.lcfirst(rtrim((string) ($trap['trap'] ?? ''), '.')).'. Students fall for it because '
                .lcfirst(rtrim((string) ($trap['why_students_fall'] ?? ''), '.')).'. To avoid it, '.lcfirst(rtrim((string) ($trap['how_to_avoid'] ?? ''), '.')).'.';
            $doc = $this->trapDoc($trap, self::sentences($text));
            $segments[] = ['key' => 'trap', 'type' => 'scene', 'label' => $video->title, 'doc' => $doc, 'lines' => self::sentences($text), 'models' => [],
                'hash' => sha1(json_encode(['trap', $doc, $text, $voiceKey]))];

            return $segments;
        }

        // Sprint 24E: the opening and closing lines are written in English, so a Kannada video leaves them out.
        if ($lang === 'en' && ! empty($settings['opening_line'])) {
            $segments[] = $presenterSegment('opening', 'Opening', $settings['opening_line'], 'opening');
        }
        $built = LessonScene::query()->where('content_item_id', $script->id)->get()->keyBy('scene_index');
        foreach (LessonScenes::scriptScenes($script) as $i => $scene) {
            $lessonScene = $built->get($i);
            if (! $lessonScene) {
                throw new RuntimeException('Scene '.($i + 1).' is not built yet. Build every scene before making the video.');
            }
            $models = ModelAsset::query()->whereIn('id', $lessonScene->modelIds())->get(['id', 'optimised_path', 'original_path', 'updated_at']);
            $narration = (string) ($scene['narration'] ?? '');
            if ($lang === 'kn') {
                $narration = trim((string) ($scene['narration_kn'] ?? ''));
                if ($narration === '') {
                    throw new RuntimeException('Scene '.($i + 1).' has no Kannada narration yet. Draft it in HQ → Languages (Lesson narration), check it, then build.');
                }
            }
            $segments[] = [
                'key' => "scene-{$i}", 'type' => 'scene', 'label' => 'Scene '.($i + 1), 'scene_index' => $i, 'scene_status' => $lessonScene->status,
                'doc' => $lessonScene->doc, 'lines' => self::sentences($narration),
                'models' => $models->mapWithKeys(fn (ModelAsset $m) => [(string) $m->id => $m->deliveryPath()])->all(),
                'hash' => sha1(json_encode(["scene-{$i}", $lessonScene->doc, $narration, $voiceKey,
                    $models->map(fn ($m) => [$m->id, $m->deliveryPath(), $m->updated_at?->timestamp])->all()])),
            ];
        }
        $closing = trim(($settings['closing_line'] ?? '').' '.(in_array('encouragement', $presenter['use_for'], true) ? ($settings['encouragement_line'] ?? '') : ''));
        if ($lang === 'en' && $closing !== '') {
            $segments[] = $presenterSegment('closing', 'Summary and encouragement', $closing, 'summary');
        }

        return $segments;
    }

    /** Builds the video, reusing unchanged segments. Returns the updated video. */
    public function build(LessonVideo $video): LessonVideo
    {
        $plan = $this->plan($video);
        $previous = collect($video->plan ?? [])->keyBy('key');
        $voice = self::voice($video->script()->with('group')->first()?->group?->subject, $video->language ?: 'en');
        $costs = ['tts_characters' => 0, 'avatar_seconds' => 0.0, 'render_seconds' => 0.0];
        $video->update(['status' => 'building', 'error' => null, 'progress' => ['done' => 0, 'total' => count($plan) + 1, 'step' => 'Starting']]);

        $results = [];
        foreach ($plan as $n => $segment) {
            $old = $previous->get($segment['key']);
            $media = Storage::disk('media');
            if ($old && $old['hash'] === $segment['hash'] && ! empty($old['path']) && $media->exists($old['path'])) {
                $results[] = ['state' => 'reused'] + $old;
            } else {
                $video->update(['progress' => ['done' => $n, 'total' => count($plan) + 1, 'step' => "Making {$segment['label']}"]]);
                $results[] = $this->makeSegment($video, $segment, $voice, $costs) + ['state' => 'new'];
            }
        }

        $video->update(['progress' => ['done' => count($plan), 'total' => count($plan) + 1, 'step' => 'Joining and preparing all qualities']]);
        $start = 0.0;
        $cues = [];
        $final = [];
        foreach ($results as $r) {
            foreach ($r['captions'] ?? [] as $c) {
                $cues[] = ['start' => round($start + $c['start'], 3), 'end' => round($start + $c['end'], 3), 'text' => $c['text']];
            }
            $final[] = array_merge(collect($r)->except(['doc', 'heygen', 'models', 'lines'])->all(), ['start' => round($start, 3)]);
            $start += $r['duration'];
        }
        $output = $this->ai->assemble([
            'segments' => array_column($results, 'path'), 'captions' => $cues, 'out_dir' => $video->workDir().'/v'.($video->version + 1),
            'ladder' => $video->kind === 'trap' ? [240, 360, 480] : [240, 360, 480, 720], 'audio_only' => true,
        ]);

        // Content production cost (not per student): voice, presenter and rendering of this build.
        if ($voice['provider'] !== 'offline') {
            Usage::add('voice', 'production', $voice['provider'], 'characters', (float) $costs['tts_characters'], "video:{$video->id}");
        }
        Usage::add('presenter', 'production', 'heygen', 'seconds', (float) $costs['avatar_seconds'], "video:{$video->id}");
        Usage::add('render', 'production', 'mva', 'seconds', (float) $costs['render_seconds'], "video:{$video->id}");

        return DB::transaction(function () use ($video, $final, $output, $costs, $plan, $voice) {
            $changed = collect($final)->where('state', 'new')->pluck('key');
            $video->notes()->whereNull('resolved_at')->whereIn('segment_key', $changed)->update(['resolved_at' => now()]);
            $totals = $video->costs['totals'] ?? ['tts_characters' => 0, 'avatar_seconds' => 0, 'render_seconds' => 0];
            foreach ($costs as $k => $v) {
                $totals[$k] = round(($totals[$k] ?? 0) + $v, 1);
            }
            $old = $video->output;
            $video->fill([
                'status' => 'ready', 'plan' => $final, 'output' => $output, 'progress' => null, 'built_at' => now(),
                'version' => $video->version + 1, 'sample' => $voice['provider'] === 'offline',
                'costs' => ['last_build' => $costs + ['segments_made' => $changed->count(), 'segments_reused' => count($plan) - $changed->count(), 'storage_bytes' => $output['bytes']], 'totals' => $totals],
            ])->save();
            $video->recordVersion(null, 'Built: '.$changed->count().' segment(s) made, '.(count($plan) - $changed->count()).' reused');
            if ($old && ! empty($old['master'])) {
                Storage::disk('media')->deleteDirectory(dirname($old['master']));
            }

            return $video;
        });
    }

    private function makeSegment(LessonVideo $video, array $segment, array $voice, array &$costs): array
    {
        $dir = $video->workDir().'/segments/'.$segment['key'].'-'.substr($segment['hash'], 0, 12);
        if ($segment['type'] === 'presenter') {
            $clip = $this->presenterClip($segment, $dir);
            $costs['avatar_seconds'] += $clip['duration'];

            return $segment + ['path' => $clip['path'], 'duration' => $clip['duration'],
                'captions' => [['start' => 0.2, 'end' => max(0.4, $clip['duration'] - 0.2), 'text' => $segment['text']]]];
        }

        $audio = [];
        $captions = [];
        if ($segment['lines']) {
            $narration = $this->ai->narrate($voice, $segment['lines'], "{$dir}/narration");
            $costs['tts_characters'] += $narration['characters'];
            $t = self::LEAD_IN;
            foreach ($narration['lines'] as $line) {
                $audio[] = ['path' => $line['path'], 'start' => round($t, 3)];
                $captions[] = ['start' => round($t, 3), 'end' => round($t + $line['duration'], 3), 'text' => $line['text']];
                $t += $line['duration'] + self::GAP;
            }
        }
        $models = [];
        foreach ($segment['models'] ?? [] as $id => $path) {
            $models[$id] = $this->modelInMedia((int) $id, $path);
        }
        $render = $this->ai->renderScene([
            // (object) so an empty list of models is sent as {} not []
            'doc' => $segment['doc'], 'models' => (object) $models, 'audio' => $audio, 'out_path' => "{$dir}/segment.mp4",
            'width' => self::WIDTH, 'height' => self::HEIGHT, 'fps' => self::FPS,
        ]);
        $costs['render_seconds'] += $render['render_seconds'];

        return $segment + ['path' => $render['path'], 'duration' => $render['duration'], 'captions' => $captions];
    }

    /** HeyGen clip: start, wait until ready (polling), then download in the lesson format. */
    private function presenterClip(array $segment, string $dir): array
    {
        $h = $segment['heygen'];
        $started = $this->ai->avatarStart(['api_key' => $h['api_key'], 'avatar_id' => $h['avatar_id'], 'voice_id' => $h['voice_id'],
            'text' => $segment['text'], 'width' => self::WIDTH, 'height' => self::HEIGHT]);
        $wait = (int) config('services.ai_media.avatar_poll_seconds', 10);
        for ($i = 0; $i < 120; $i++) {
            $status = $this->ai->avatarStatus(['api_key' => $h['api_key'], 'video_id' => $started['video_id']]);
            if ($status['status'] === 'completed' && ! empty($status['url'])) {
                return $this->ai->fetchClip(['url' => $status['url'], 'out_path' => "{$dir}/segment.mp4", 'width' => self::WIDTH, 'height' => self::HEIGHT, 'fps' => self::FPS]);
            }
            if ($status['status'] === 'failed') {
                throw new RuntimeException('HeyGen could not make the presenter clip: '.($status['error'] ?? 'unknown error'));
            }
            if ($wait > 0) {
                sleep($wait);
            }
        }
        throw new RuntimeException('HeyGen took too long to make the presenter clip.');
    }

    /** Copies a library model into the shared media folder for the renderer. */
    private function modelInMedia(int $id, string $path): string
    {
        $target = "models/{$id}.glb";
        $local = Storage::disk('local');
        $media = Storage::disk('media');
        if (! $media->exists($target) || $media->size($target) !== $local->size($path)) {
            $media->put($target, $local->get($path));
        }

        return $target;
    }

    /** A simple card used when no presenter clip is available: the presenter's name and the line. */
    public function titleCardDoc(string $presenter, string $text): array
    {
        $words = count(preg_split('/\s+/', trim($text)) ?: []);

        return [
            'version' => 1, 'duration' => max(4, round($words / 2.4, 1) + 1.5), 'background' => '#0a2e3f', 'camera' => 'close_up',
            'objects' => [
                ['id' => 'name', 'kind' => 'text', 'text' => $presenter, 'position' => [0, 1.45, 0], 'size' => 0.9],
                ['id' => 'line', 'kind' => 'label', 'text' => $text, 'position' => [0, 0.35, 0]],
            ],
            'events' => [['t' => 0.3, 'action' => 'show', 'target' => 'line']],
        ];
    }

    /** A trap clip: heading, then the trap, why students fall for it and how to avoid it, in time with the narration. */
    public function trapDoc(array $trap, array $sentences): array
    {
        $estimate = fn (string $s) => max(1.2, count(preg_split('/\s+/', trim($s)) ?: []) / 2.4) + self::GAP;
        $t1 = self::LEAD_IN;
        $t2 = $t1 + $estimate($sentences[0] ?? '');
        $t3 = $t2 + $estimate($sentences[1] ?? '');
        $total = $t3 + $estimate($sentences[2] ?? '') + 0.6;

        return [
            'version' => 1, 'duration' => round(min(60, max(8, $total)), 1), 'background' => '#0B2F3A', 'camera' => 'close_up',
            'objects' => [
                ['id' => 'head', 'kind' => 'text', 'text' => 'Trap to avoid', 'position' => [0, 1.55, 0], 'size' => 0.8],
                ['id' => 'trap', 'kind' => 'label', 'text' => (string) ($trap['trap'] ?? ''), 'position' => [0, 1.0, 0]],
                ['id' => 'why', 'kind' => 'label', 'text' => 'Why: '.($trap['why_students_fall'] ?? ''), 'position' => [0, 0.35, 0]],
                ['id' => 'avoid', 'kind' => 'text', 'text' => 'Avoid it: '.($trap['how_to_avoid'] ?? ''), 'position' => [0, -0.3, 0], 'size' => 0.6],
            ],
            'events' => [
                ['t' => round($t1, 2), 'action' => 'show', 'target' => 'trap'],
                ['t' => round($t2, 2), 'action' => 'show', 'target' => 'why'],
                ['t' => round($t3, 2), 'action' => 'show', 'target' => 'avoid'],
            ],
        ];
    }
}
