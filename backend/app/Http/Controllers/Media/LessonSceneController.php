<?php

namespace App\Http\Controllers\Media;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\ContentItem;
use App\Models\LessonScene;
use App\Services\Media\LessonScenes;
use App\Services\Media\VideoBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Lessons and their 3D scenes: HQ builds (AI first draft), subject experts approve. */
class LessonSceneController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $scripts = ContentItem::query()->with(['group.topics.unit.subject.exam'])
            ->where('type', ContentType::LessonScript)->where('status', '!=', ReviewStatus::Rejected)
            ->when(! $user->isHqAdmin(), fn ($q) => $q->whereHas('group', fn ($g) => $g->whereIn('subject', $user->expert_subjects ?? ['-'])))
            ->latest('id')->limit(200)->get();
        $scenes = LessonScene::query()->whereIn('content_item_id', $scripts->pluck('id'))->get()->groupBy('content_item_id');

        return Inertia::render('hq/lessons/index', [
            'lessons' => $scripts->map(fn (ContentItem $s) => [
                'id' => $s->id, 'topic' => $s->group->title, 'subject' => $s->group->subject, 'script_status' => $s->status->value,
                'exams' => $s->group->topics->map(fn ($t) => $t->unit->subject->exam->name)->unique()->values(),
                'scenes' => count($s->body['scenes'] ?? []),
                'built' => $scenes->get($s->id, collect())->count(),
                'in_review' => $scenes->get($s->id, collect())->where('status', 'in_review')->count(),
                'approved' => $scenes->get($s->id, collect())->where('status', 'approved')->count(),
            ]),
        ]);
    }

    public function show(Request $request, ContentItem $item): Response
    {
        $this->authorizeView($request, $item);
        $scenes = LessonScene::query()->where('content_item_id', $item->id)->get()->keyBy('scene_index');

        return Inertia::render('hq/lessons/show', [
            'lesson' => ['id' => $item->id, 'topic' => $item->group->title, 'subject' => $item->group->subject, 'script_status' => $item->status->value],
            'scenes' => collect(LessonScenes::scriptScenes($item))->map(fn ($s, $i) => [
                'index' => $i, 'order' => $s['order'] ?? $i + 1, 'narration' => $s['narration'] ?? '', 'visual' => $s['visual'] ?? '',
                'models_needed' => $s['models_needed'] ?? [], 'checkpoint_question' => $s['checkpoint_question'] ?? null,
                'built' => $scenes->has($i) ? [
                    'status' => $scenes[$i]->status, 'version' => $scenes[$i]->version, 'duration' => $scenes[$i]->duration,
                    'objects' => count($scenes[$i]->doc['objects'] ?? []), 'drafted_by' => $scenes[$i]->drafted_by,
                ] : null,
            ]),
            'canEdit' => Gate::allows('manage-content'),
            'media' => LessonVideoController::summaryFor($item),
            'defaultVideoSettings' => VideoBuilder::defaultSettings($item),
        ]);
    }

    public function builder(Request $request, ContentItem $item, int $index): Response
    {
        $this->authorizeView($request, $item);
        $scenes = LessonScenes::scriptScenes($item);
        abort_unless(isset($scenes[$index]), 404);
        $scene = LessonScene::query()->with(['decisions.user:id,name', 'versions.user:id,name'])->where('content_item_id', $item->id)->where('scene_index', $index)->first();
        $script = $scenes[$index];

        return Inertia::render('hq/lessons/builder', [
            'lesson' => ['id' => $item->id, 'topic' => $item->group->title, 'subject' => $item->group->subject, 'scene_count' => count($scenes)],
            'index' => $index,
            'script' => [
                'order' => $script['order'] ?? $index + 1, 'narration' => $script['narration'] ?? '', 'visual' => $script['visual'] ?? '',
                'models_needed' => $script['models_needed'] ?? [], 'checkpoint_question' => $script['checkpoint_question'] ?? null,
                'suggested_duration' => LessonScenes::durationFor((string) ($script['narration'] ?? '')),
            ],
            'scene' => $scene ? [
                'id' => $scene->id, 'doc' => $scene->doc, 'status' => $scene->status, 'version' => $scene->version, 'drafted_by' => $scene->drafted_by,
                'decisions' => $scene->decisions->map(fn ($d) => ['decision' => $d->decision, 'comment' => $d->comment, 'by' => $d->user?->name, 'at' => $d->created_at?->toDateTimeString()]),
            ] : null,
            'library' => array_map(fn ($m) => $m + ['url' => route('models.file', $m['id'])], LessonScenes::libraryFor($item)),
            'canEdit' => Gate::allows('manage-content'),
            'canReview' => $request->user()->canReviewSubject((string) $item->group->subject),
        ]);
    }

    public function draft(Request $request, ContentItem $item, LessonScenes $service): RedirectResponse
    {
        Gate::authorize('manage-content');
        $data = $request->validate(['index' => ['nullable', 'integer', 'min:0'], 'overwrite' => ['boolean']]);
        $indexes = isset($data['index']) ? [(int) $data['index']] : array_keys(LessonScenes::scriptScenes($item));
        $made = 0;
        $failed = [];
        foreach ($indexes as $i) {
            try {
                $service->draft($item, $i, $request->user(), (bool) ($data['overwrite'] ?? false));
                $made++;
            } catch (ValidationException $e) {
                $failed[] = 'Scene '.($i + 1).': '.collect($e->errors())->flatten()->first();
            } catch (Throwable $e) {
                $failed[] = 'Scene '.($i + 1).': '.mb_substr($e->getMessage(), 0, 160);
            }
        }
        $message = "AI drafted {$made} scene(s).".($failed ? ' Not drafted — '.implode(' ', $failed) : '');

        return back()->with('success', $message);
    }

    public function save(Request $request, ContentItem $item, int $index, LessonScenes $service): RedirectResponse
    {
        Gate::authorize('manage-content');
        $doc = $request->validate(['doc' => ['required', 'array']])['doc'];
        $service->save($item, $index, $doc, $request->user());

        return back()->with('success', 'Scene saved as a new version.');
    }

    public function submit(Request $request, ContentItem $item, int $index, LessonScenes $service): RedirectResponse
    {
        Gate::authorize('manage-content');
        $service->submit($this->scene($item, $index), $request->user());

        return back()->with('success', 'Sent to the subject expert.');
    }

    public function decide(Request $request, ContentItem $item, int $index, LessonScenes $service): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,changes'], 'comment' => ['nullable', 'string', 'max:2000']]);
        $service->decide($this->scene($item, $index), $request->user(), $data['decision'] === 'approve', $data['comment'] ?? null);

        return back()->with('success', $data['decision'] === 'approve' ? 'Scene approved.' : 'Changes requested.');
    }

    private function scene(ContentItem $item, int $index): LessonScene
    {
        return LessonScene::query()->where('content_item_id', $item->id)->where('scene_index', $index)->firstOrFail();
    }

    private function authorizeView(Request $request, ContentItem $item): void
    {
        abort_unless($item->type === ContentType::LessonScript, 404);
        $item->loadMissing('group');
        abort_unless($request->user()->isHqAdmin() || $request->user()->canReviewSubject((string) $item->group->subject), 403);
    }
}
