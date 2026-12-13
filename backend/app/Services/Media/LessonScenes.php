<?php

namespace App\Services\Media;

use App\Enums\ContentType;
use App\Models\ContentItem;
use App\Models\LessonScene;
use App\Models\ModelAsset;
use App\Models\ModelRequest;
use App\Models\User;
use App\Services\AiMediaClient;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Builds the 3D scene for each scene of a lesson script: AI first draft, HQ edits with
 * versions, then a subject expert approves. Approved scenes can be rendered to video (2C).
 */
class LessonScenes
{
    public function __construct(private readonly AiMediaClient $ai, private readonly SceneValidator $validator) {}

    /** Suggested length from the narration (≈2.4 words a second, like packages/scene-engine). */
    public static function durationFor(string $narration): float
    {
        $words = count(preg_split('/\s+/', trim($narration), -1, PREG_SPLIT_NO_EMPTY));

        return max(6.0, round($words / 2.4, 1) + 1);
    }

    public static function scriptScenes(ContentItem $script): array
    {
        abort_unless($script->type === ContentType::LessonScript, 404);

        return array_values($script->body['scenes'] ?? []);
    }

    /** Library models a scene may use: checked or approved models of the script's subject (and models without a subject). */
    public static function libraryFor(ContentItem $script): array
    {
        $subject = $script->group?->subject;

        return ModelAsset::query()->whereIn('status', ['checked', 'approved'])
            ->where(fn ($q) => $q->where('subject', $subject)->orWhereNull('subject'))
            ->orderBy('name')->get()
            ->map(fn (ModelAsset $m) => ['id' => $m->id, 'name' => $m->name, 'parts' => $m->parts ?? [], 'status' => $m->status])->all();
    }

    /** Asks the AI service for a first draft. Existing scenes are kept unless $overwrite. */
    public function draft(ContentItem $script, int $index, User $user, bool $overwrite = false): LessonScene
    {
        $scenes = self::scriptScenes($script);
        abort_unless(isset($scenes[$index]), 404);
        $existing = LessonScene::query()->where('content_item_id', $script->id)->where('scene_index', $index)->first();
        if ($existing && ! $overwrite) {
            return $existing;
        }
        if ($existing?->status === 'approved') {
            throw ValidationException::withMessages(['scene' => 'This scene is approved. Ask for changes before redrafting it.']);
        }
        $scene = $scenes[$index];
        $library = self::libraryFor($script);
        // Prefer models linked through the shopping list for the names the script asks for.
        $doc = $this->ai->sceneDraft([
            'topic' => $script->group->title,
            'subject' => $script->group->subject,
            'scene' => [
                'order' => (int) ($scene['order'] ?? $index + 1), 'narration' => (string) ($scene['narration'] ?? ''),
                'visual' => (string) ($scene['visual'] ?? ''), 'models_needed' => $this->resolvedNames($scene['models_needed'] ?? []),
                'checkpoint_question' => $scene['checkpoint_question'] ?? null,
            ],
            'duration' => self::durationFor((string) ($scene['narration'] ?? '')),
            'models' => array_map(fn ($m) => ['id' => $m['id'], 'name' => $m['name'], 'parts' => $m['parts']], $library),
        ]);
        $errors = $this->validator->validate($doc);
        if ($errors !== []) {
            throw ValidationException::withMessages(['scene' => 'The AI draft was not usable: '.implode(' ', $errors)]);
        }

        return $this->store($script, $index, $doc, $user, 'ai', $existing);
    }

    /** Uses the uploaded model's library name for shopping-list names (e.g. "Convex Lens v2"). */
    private function resolvedNames(array $names): array
    {
        return collect($names)->map(function ($name) {
            $request = ModelRequest::with('asset:id,name')->firstWhere('key', ModelRequest::keyFor((string) $name));

            return $request?->asset?->name ?? (string) $name;
        })->values()->all();
    }

    public function save(ContentItem $script, int $index, array $doc, User $user): LessonScene
    {
        abort_unless(isset(self::scriptScenes($script)[$index]), 404);
        $errors = $this->validator->validate($doc);
        if ($errors !== []) {
            throw ValidationException::withMessages(['doc' => $errors]);
        }
        $existing = LessonScene::query()->where('content_item_id', $script->id)->where('scene_index', $index)->first();

        return $this->store($script, $index, $doc, $user, 'hq', $existing);
    }

    private function store(ContentItem $script, int $index, array $doc, User $user, string $by, ?LessonScene $existing): LessonScene
    {
        return DB::transaction(function () use ($script, $index, $doc, $user, $by, $existing) {
            $scene = $existing ?? new LessonScene(['content_item_id' => $script->id, 'scene_index' => $index, 'drafted_by' => $by]);
            $scene->fill(['doc' => $doc, 'duration' => (float) $doc['duration'], 'updated_by' => $user->id]);
            if ($scene->exists) {
                $scene->version++;
            }
            // Any change to an approved or in-review scene goes back to draft.
            $scene->status = 'draft';
            $scene->save();
            $scene->recordVersion($user, $by === 'ai' ? 'AI draft' : 'Edited in scene builder');

            return $scene;
        });
    }

    public function submit(LessonScene $scene, User $user): void
    {
        if (! in_array($scene->status, ['draft', 'changes_requested'], true)) {
            throw ValidationException::withMessages(['scene' => 'Only a draft can be sent for review.']);
        }
        $scene->update(['status' => 'in_review']);
        $scene->decisions()->create(['version' => $scene->version, 'decision' => 'submitted', 'comment' => null, 'user_id' => $user->id]);
    }

    public function decide(LessonScene $scene, User $user, bool $approve, ?string $comment): void
    {
        $scene->loadMissing('script.group');
        if (! $user->canReviewSubject((string) $scene->script->group->subject)) {
            throw new AuthorizationException('You can review only your own subjects.');
        }
        if ($scene->status !== 'in_review') {
            throw ValidationException::withMessages(['scene' => 'This scene is not waiting for review.']);
        }
        if (! $approve && trim((string) $comment) === '') {
            throw ValidationException::withMessages(['comment' => 'Say what should change.']);
        }
        if ($approve) {
            $unapproved = ModelAsset::query()->whereIn('id', $scene->modelIds())->where('status', '!=', 'approved')->pluck('name');
            if ($unapproved->isNotEmpty()) {
                throw ValidationException::withMessages(['scene' => 'Approve these models first: '.$unapproved->implode(', ').'.']);
            }
        }
        DB::transaction(function () use ($scene, $user, $approve, $comment) {
            $scene->update(['status' => $approve ? 'approved' : 'changes_requested']);
            $scene->decisions()->create(['version' => $scene->version, 'decision' => $approve ? 'approved' : 'changes_requested', 'comment' => $comment, 'user_id' => $user->id]);
        });
    }
}
