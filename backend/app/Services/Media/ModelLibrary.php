<?php

namespace App\Services\Media;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Jobs\ProcessModelAsset;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\ModelAsset;
use App\Models\ModelRequest;
use App\Models\User;
use App\Services\AiMediaClient;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The 3D model library: shopping list from lesson scripts with CGTrader prompts, monthly
 * generation quota, uploads with automatic checks and optimisation, and approval.
 */
class ModelLibrary
{
    public const DEFAULT_MONTHLY_QUOTA = 100;

    public function __construct(private readonly AiMediaClient $ai) {}

    public static function monthlyQuota(): int
    {
        return (int) AppSetting::get('cgtrader.monthly_ai_generations', self::DEFAULT_MONTHLY_QUOTA);
    }

    /** CGTrader AI generations used this calendar month (requests marked generated + direct AI uploads). */
    public static function usedThisMonth(): int
    {
        $start = now()->startOfMonth();
        $marked = ModelRequest::query()->where('generated_at', '>=', $start)->count();
        $direct = ModelAsset::query()->where('source', 'cgtrader_ai')->where('created_at', '>=', $start)->whereDoesntHave('request')->count();

        return $marked + $direct;
    }

    /**
     * Collects every "3D model needed" from lesson scripts that are not rejected, merges
     * duplicates across topics and exams, and writes CGTrader prompts for new lines.
     *
     * @return array{added: int, prompts: int}
     */
    public function refreshShoppingList(): array
    {
        $needs = [];
        $scripts = ContentItem::query()->with('group')->where('type', ContentType::LessonScript)
            ->where('status', '!=', ReviewStatus::Rejected)->get();
        foreach ($scripts as $script) {
            foreach ($script->body['scenes'] ?? [] as $scene) {
                foreach ($scene['models_needed'] ?? [] as $name) {
                    $key = ModelRequest::keyFor((string) $name);
                    if ($key === '') {
                        continue;
                    }
                    $needs[$key] ??= ['name' => trim((string) $name), 'subject' => $script->group->subject, 'used_in' => []];
                    $where = $script->group->title;
                    if (! in_array($where, $needs[$key]['used_in'], true) && count($needs[$key]['used_in']) < 12) {
                        $needs[$key]['used_in'][] = $where;
                    }
                }
            }
        }

        $added = 0;
        foreach ($needs as $key => $need) {
            $request = ModelRequest::firstOrNew(['key' => $key]);
            if (! $request->exists) {
                $request->fill(['name' => $need['name'], 'subject' => $need['subject'], 'status' => 'needed']);
                $added++;
            }
            $request->used_in = $need['used_in'];
            $request->save();
        }

        return ['added' => $added, 'prompts' => $this->writePrompts()];
    }

    /** Asks the AI service for prompts for every line that has none yet, in batches. */
    public function writePrompts(): int
    {
        $written = 0;
        ModelRequest::query()->whereNull('prompt')->orderBy('id')->chunk(20, function ($batch) use (&$written) {
            $result = $this->ai->modelPrompts($batch->map(fn (ModelRequest $r) => [
                'name' => $r->name, 'subject' => (string) $r->subject, 'used_in' => array_slice($r->used_in ?? [], 0, 3),
            ])->values()->all());
            foreach ($batch->values() as $i => $request) {
                $p = $result['prompts'][$i] ?? null;
                if (! $p) {
                    continue;
                }
                $request->update([
                    'prompt' => $p['prompt'], 'parts' => $p['parts'] ?? [], 'high_risk' => (bool) ($p['high_risk'] ?? false),
                    'status' => $request->status === 'needed' ? 'prompt_ready' : $request->status,
                ]);
                $written++;
            }
        });

        return $written;
    }

    public function markGenerated(ModelRequest $request): void
    {
        if ($request->generated_at) {
            return;
        }
        if (self::usedThisMonth() >= self::monthlyQuota()) {
            throw ValidationException::withMessages(['quota' => 'This month\'s CGTrader AI generations are used up.']);
        }
        $request->update(['generated_at' => now(), 'status' => in_array($request->status, ['needed', 'prompt_ready'], true) ? 'generated' : $request->status]);
    }

    public function upload(UploadedFile $file, array $data, User $user, ?ModelRequest $request = null): ModelAsset
    {
        $asset = DB::transaction(function () use ($file, $data, $user, $request) {
            $subject = $data['subject'] ?? $request?->subject;
            $asset = ModelAsset::create([
                'name' => $data['name'] ?? $request?->name ?? Str::beforeLast($file->getClientOriginalName(), '.'),
                'subject' => $subject,
                'tags' => array_values(array_filter(array_map('trim', explode(',', (string) ($data['tags'] ?? ''))))),
                'source' => $data['source'] ?? 'cgtrader_ai',
                'prompt' => $request?->prompt,
                'original_path' => $file->storeAs('models/originals', Str::uuid().'.glb', 'local'),
                'original_bytes' => $file->getSize(),
                'status' => 'processing',
                'high_risk' => (bool) ($data['high_risk'] ?? $request?->high_risk ?? false),
                'uploaded_by' => $user->id,
                'source_url' => $data['source_url'] ?? null,
                'licence' => $data['licence'] ?? (str_starts_with((string) ($data['source'] ?? 'cgtrader_ai'), 'cgtrader') ? 'purchased' : null),
                'credit' => $data['credit'] ?? null,
            ]);
            if ($request) {
                $request->update([
                    'model_asset_id' => $asset->id, 'status' => 'uploaded',
                    'generated_at' => $request->generated_at ?? ($asset->source === 'cgtrader_ai' ? now() : null),
                ]);
            }

            return $asset;
        });
        ProcessModelAsset::dispatch($asset);

        return $asset;
    }

    /**
     * Approve or reject. Anatomy and other high-risk models need a subject expert of that
     * subject; other models can be approved by HQ or the subject's expert.
     */
    public function review(ModelAsset $asset, User $user, bool $approve, ?string $note): void
    {
        if (! $asset->isReviewable() || $asset->status === 'processing') {
            throw ValidationException::withMessages(['model' => 'The model is still being checked.']);
        }
        $subject = (string) $asset->subject;
        if ($asset->high_risk ? ! ($user->isSubjectExpert() && $user->canReviewSubject($subject)) : ! $user->canReviewSubject($subject)) {
            throw new AuthorizationException($asset->high_risk
                ? 'This model needs a quick look from a subject expert in '.($subject ?: 'its subject').'.'
                : 'You can review only your own subjects.');
        }
        if ($approve && $asset->status === 'needs_fix') {
            throw ValidationException::withMessages(['model' => 'The model is over the phone budget. Upload a lighter version first.']);
        }
        if ($approve && ($problem = $asset->licenceProblem())) {
            throw ValidationException::withMessages(['licence' => $problem]);
        }
        if (! $approve && trim((string) $note) === '') {
            throw ValidationException::withMessages(['note' => 'Say what is wrong so the prompt can be improved.']);
        }
        DB::transaction(function () use ($asset, $user, $approve, $note) {
            $asset->update([
                'status' => $approve ? 'approved' : 'rejected', 'review_note' => $note,
                'reviewed_by' => $user->id, 'reviewed_at' => now(),
            ]);
            $asset->request?->update(['status' => $approve ? 'approved' : 'generated']);
        });
    }
}
