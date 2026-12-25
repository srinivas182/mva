<?php

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\ModelAsset;
use App\Models\ModelRequest;
use App\Services\Media\ModelLibrary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** 3D model library and the CGTrader shopping list. HQ uploads; HQ and subject experts review. */
class ModelLibraryController extends Controller
{
    public const STATUSES = ['processing', 'checked', 'needs_fix', 'approved', 'rejected'];

    public function index(Request $request): Response
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(self::STATUSES)], 'subject' => ['nullable', 'string', 'max:60']]);
        $user = $request->user();
        $models = ModelAsset::query()
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['subject'] ?? null, fn ($q, $s) => $q->where('subject', $s))
            ->when(! $user->isHqAdmin(), fn ($q) => $q->whereIn('subject', $user->expert_subjects ?? ['-']))
            ->latest('id')->limit(200)->get();

        return Inertia::render('hq/models/index', [
            'filters' => $filters,
            'models' => $models->map(fn (ModelAsset $m) => $this->row($m)),
            'subjects' => ModelAsset::query()->whereNotNull('subject')->distinct()->orderBy('subject')->pluck('subject'),
            'counts' => ModelAsset::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'quota' => ['used' => ModelLibrary::usedThisMonth(), 'limit' => ModelLibrary::monthlyQuota()],
            'canUpload' => Gate::allows('manage-content'),
            'requests' => Gate::allows('manage-content')
                ? ModelRequest::query()->whereNull('model_asset_id')->orderBy('name')->get(['id', 'name', 'subject'])
                : [],
        ]);
    }

    public function store(Request $request, ModelLibrary $library): RedirectResponse
    {
        Gate::authorize('manage-content');
        $data = $request->validate([
            'file' => ['required', 'file', 'max:81920', function ($attr, $file, $fail) {
                if (strtolower($file->getClientOriginalExtension()) !== 'glb') {
                    $fail('Upload the model as a .glb file (export GLB from CGTrader).');
                }
            }],
            'name' => ['nullable', 'string', 'max:120'],
            'subject' => ['nullable', 'string', 'max:60'],
            'tags' => ['nullable', 'string', 'max:300'],
            'source' => ['required', Rule::in(['cgtrader_ai', 'cgtrader_library', 'open_library', 'other'])],
            'high_risk' => ['boolean'],
            ...self::licenceRules(),
            'request_id' => ['nullable', 'integer', 'exists:model_requests,id'],
        ]);
        $modelRequest = isset($data['request_id']) ? ModelRequest::find($data['request_id']) : null;
        $asset = $library->upload($request->file('file'), $data, $request->user(), $modelRequest);

        return to_route('models.show', $asset)->with('success', 'Model uploaded. Checking and optimising it now.');
    }

    public function show(Request $request, ModelAsset $model): Response
    {
        $this->authorizeView($request, $model);
        $model->load(['request', 'reviewer:id,name']);

        return Inertia::render('hq/models/show', [
            'model' => $this->row($model) + [
                'prompt' => $model->prompt, 'tags' => $model->tags ?? [], 'parts' => $model->parts ?? [],
                'inspection' => $model->inspection, 'error' => $model->error, 'review_note' => $model->review_note,
                'reviewer' => $model->reviewer?->name, 'reviewed_at' => $model->reviewed_at?->toDateTimeString(),
                'used_in' => $model->request?->used_in ?? [], 'file_url' => route('models.file', $model),
                'previews' => collect($model->previews ?? [])->keys()->mapWithKeys(fn ($v) => [$v => route('models.preview', [$model, $v])]),
                'look_check' => $model->look_check,
            ],
            'canReview' => $request->user()->canReviewSubject((string) $model->subject),
        ]);
    }

    /** Streams the delivery GLB for the in-browser preview. */
    public function file(Request $request, ModelAsset $model): StreamedResponse
    {
        $this->authorizeView($request, $model);

        return Storage::disk('local')->response($model->deliveryPath(), "{$model->id}.glb", [
            'Content-Type' => 'model/gltf-binary', 'Cache-Control' => 'private, max-age=600',
        ]);
    }

    public function preview(Request $request, ModelAsset $model, string $view): StreamedResponse
    {
        $this->authorizeView($request, $model);
        $path = $model->previews[$view] ?? null;
        abort_unless($path, 404);

        return Storage::disk('local')->response($path, "{$view}.png", ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=3600']);
    }

    /** Sprint 16D: licence, credit and source page; NonCommercial, NoDerivatives and ShareAlike are refused. */
    private static function licenceRules(): array
    {
        return [
            'licence' => ['nullable', 'required_if:source,open_library', function ($attr, $value, $fail) {
                if (is_string($value) && preg_match('/\b(nc|nd|sa)\b|noncommercial|non-commercial|noderiv|sharealike|share-alike/i', str_replace('_', ' ', $value))) {
                    $fail('MVA cannot use NonCommercial, NoDerivatives or ShareAlike models. Choose a CC0, public domain or CC BY model instead.');
                } elseif ($value !== null && ! array_key_exists($value, ModelAsset::LICENCES)) {
                    $fail('Choose one of the licences in the list.');
                }
            }],
            'source_url' => ['nullable', 'required_if:source,open_library', 'url:https,http', 'max:500'],
            'credit' => ['nullable', 'string', 'max:200', Rule::requiredIf(fn () => in_array(request('licence'), ModelAsset::NEEDS_CREDIT, true))],
        ];
    }

    public function licence(Request $request, ModelAsset $model): RedirectResponse
    {
        abort_unless($request->user()->canReviewSubject((string) $model->subject), 403);
        $rules = self::licenceRules();
        $rules['licence'][1] = 'required';
        $data = $request->validate($rules);
        $model->update($data);
        AuditLog::record('model.licence', $model, ['licence' => $data['licence']]);

        return back()->with('success', 'Licence saved.');
    }

    public function review(Request $request, ModelAsset $model, ModelLibrary $library): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'string', 'max:2000']]);
        $library->review($model, $request->user(), $data['decision'] === 'approve', $data['note'] ?? null);

        return back()->with('success', $data['decision'] === 'approve' ? 'Model approved for lessons.' : 'Model rejected.');
    }

    public function shopping(): Response
    {
        $requests = ModelRequest::query()->with('asset:id,status')->orderBy('subject')->orderBy('name')->get();

        return Inertia::render('hq/models/shopping', [
            'requests' => $requests->map(fn (ModelRequest $r) => [
                'id' => $r->id, 'name' => $r->name, 'subject' => $r->subject, 'prompt' => $r->prompt, 'parts' => $r->parts ?? [],
                'high_risk' => $r->high_risk, 'used_in' => $r->used_in ?? [], 'status' => $r->status,
                'asset_id' => $r->model_asset_id, 'generated_at' => $r->generated_at?->toDateString(),
            ]),
            'quota' => ['used' => ModelLibrary::usedThisMonth(), 'limit' => ModelLibrary::monthlyQuota()],
        ]);
    }

    public function refresh(ModelLibrary $library): RedirectResponse
    {
        $result = $library->refreshShoppingList();

        return back()->with('success', "Shopping list updated: {$result['added']} new models, {$result['prompts']} prompts written.");
    }

    public function generated(ModelRequest $modelRequest, ModelLibrary $library): RedirectResponse
    {
        $library->markGenerated($modelRequest);

        return back()->with('success', "{$modelRequest->name} marked as generated.");
    }

    public function quota(Request $request): RedirectResponse
    {
        $limit = $request->validate(['limit' => ['required', 'integer', 'between:1,1000']])['limit'];
        AppSetting::put('cgtrader.monthly_ai_generations', $limit);

        return back()->with('success', "Monthly CGTrader AI allowance set to {$limit}.");
    }

    private function authorizeView(Request $request, ModelAsset $model): void
    {
        $user = $request->user();
        abort_unless($user->isHqAdmin() || $user->canReviewSubject((string) $model->subject), 403);
    }

    private function row(ModelAsset $m): array
    {
        return [
            'id' => $m->id, 'name' => $m->name, 'subject' => $m->subject, 'source' => $m->source, 'status' => $m->status,
            'high_risk' => $m->high_risk, 'label' => $m->label, 'licence' => $m->licence, 'credit' => $m->credit, 'source_url' => $m->source_url,
            'licence_problem' => $m->licenceProblem(), 'triangles' => $m->triangles, 'max_texture' => $m->max_texture,
            'original_bytes' => $m->original_bytes, 'optimised_bytes' => $m->optimised_bytes,
            'created_at' => $m->created_at?->toDateTimeString(),
        ];
    }
}
