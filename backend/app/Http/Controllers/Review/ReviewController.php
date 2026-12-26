<?php

namespace App\Http\Controllers\Review;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\LessonVideo;
use App\Models\NcertRef;
use App\Models\Question;
use App\Models\User;
use App\Services\Content\ReviewService;
use App\Services\Media\SceneValidator;
use App\Support\Levels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Subject experts' review queue. Flagged questions (a check failed) come first. Experts see
 * only their own subjects; HQ admins see everything.
 */
class ReviewController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(['questions', 'pack'])],
            'exam' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_column(ReviewStatus::cases(), 'value'))],
            'flagged' => ['nullable', 'boolean'],
        ]);
        $status = $filters['status'] ?? null;
        $subjects = $user->isHqAdmin() ? null : array_map('mb_strtolower', $user->expert_subjects ?? []);

        $questions = Question::query()->with(['topic.unit.subject.exam', 'pattern:id,name'])
            ->when($status, fn (Builder $q) => $q->where('status', $status), fn (Builder $q) => $q->awaitingReview())
            ->when($filters['exam'] ?? null, fn (Builder $q, $exam) => $q->whereHas('topic.unit.subject', fn ($s) => $s->where('exam_id', $exam)))
            ->when($filters['flagged'] ?? null, fn (Builder $q) => $q->where('flagged', true))
            ->when($subjects !== null, fn (Builder $q) => $q->whereHas('topic.unit.subject', fn ($s) => $s->whereIn(\DB::raw('lower(name)'), $subjects ?: ['-'])))
            ->orderByDesc('flagged')->orderBy('id')->limit(100)->get();

        $items = ContentItem::query()->with(['group', 'topic.unit.subject.exam'])
            ->when($status, fn (Builder $q) => $q->where('status', $status), fn (Builder $q) => $q->awaitingReview())
            ->when($subjects !== null, fn (Builder $q) => $q->whereHas('group', fn ($g) => $g->whereIn(\DB::raw('lower(subject)'), $subjects ?: ['-'])))
            ->orderBy('id')->limit(100)->get();

        $kind = $filters['kind'] ?? null;

        return Inertia::render('review/index', [
            'filters' => $filters,
            'exams' => Exam::query()->orderBy('id')->get(['id', 'name']),
            'statuses' => collect(ReviewStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()]),
            'questions' => $kind === 'pack' ? [] : $questions->map(fn (Question $q) => [
                'id' => $q->id, 'exam' => $q->topic->unit->subject->exam->name, 'subject' => $q->topic->unit->subject->name,
                'topic' => $q->topic->title, 'pattern' => $q->pattern?->name, 'level' => $q->level, 'stem' => $q->stem,
                'status' => $q->status->value, 'flagged' => $q->flagged, 'version' => $q->version,
            ]),
            'items' => $kind === 'questions' ? [] : $items->map(fn (ContentItem $i) => [
                'id' => $i->id, 'subject' => $i->group->subject, 'topic' => $i->topic?->title ?? $i->group->title,
                'exam' => $i->topic?->unit->subject->exam->name, 'type' => $i->type->label(), 'status' => $i->status->value,
                'version' => $i->version,
            ]),
            'videos' => LessonVideo::query()->with('script.group')->where('status', 'in_review')
                ->when($subjects !== null, fn (Builder $q) => $q->whereHas('script.group', fn ($g) => $g->whereIn(\DB::raw('lower(subject)'), $subjects ?: ['-'])))
                ->latest('id')->limit(50)->get()->map(fn ($v) => [
                    'id' => $v->id, 'title' => $v->title, 'kind' => $v->kind, 'subject' => $v->script->group->subject,
                    'duration' => $v->output['duration'] ?? null, 'version' => $v->version,
                ]),
            'counts' => [
                'questions' => $questions->count(), 'items' => $items->count(),
                'flagged' => $questions->where('flagged', true)->count(),
            ],
        ]);
    }

    public function showQuestion(Request $request, Question $question, ReviewService $review): Response
    {
        $review->authorize($request->user(), $question);
        $question->load(['topic.unit.subject.exam', 'pattern', 'decisions.user:id,name', 'versions.user:id,name']);

        return Inertia::render('review/question', [
            'question' => $question->only([
                'id', 'level', 'answer_type', 'stem', 'options', 'numerical_answer', 'tolerance', 'hints', 'solution_steps',
                'concept', 'estimated_seconds', 'flagged', 'checks', 'version', 'provider', 'scene',
            ]) + [
                'status' => $question->status->value,
                // Sprint 19D: the NCERT reference (page and lines only) and the books to choose from.
                'ncert' => NcertRef::query()->where('linkable_type', Question::class)->where('linkable_id', $question->id)->whereIn('status', ['suggested', 'approved'])->latest('id')->first()?->only(['id', 'book', 'chapter', 'page', 'line_from', 'line_to', 'status', 'source']),
                'ncert_books' => collect(config('ncert.books'))->map(fn ($b, $code) => ['code' => $code, 'label' => "Class {$b['class']} {$b['title']}", 'subject' => $b['subject']])->values(),
                'exam' => $question->topic->unit->subject->exam->name, 'subject' => $question->topic->unit->subject->name,
                'unit' => $question->topic->unit->title, 'topic' => $question->topic->title,
                'pattern' => $question->pattern?->only(['name', 'description']),
            ],
            'history' => $this->history($question),
            'next' => $this->nextId(Question::class, $question->id),
        ]);
    }

    public function showItem(Request $request, ContentItem $item, ReviewService $review): Response
    {
        $review->authorize($request->user(), $item);
        $item->load(['group.topics.unit.subject.exam', 'decisions.user:id,name', 'versions.user:id,name']);

        return Inertia::render('review/item', [
            'item' => [
                'id' => $item->id, 'type' => $item->type->value, 'label' => $item->type->label(), 'body' => $item->body,
                'status' => $item->status->value, 'version' => $item->version, 'checks' => $item->checks, 'provider' => $item->provider,
                'subject' => $item->group->subject, 'topic' => $item->group->title,
                'shared_with' => $item->group->topics->map(fn ($t) => "{$t->unit->subject->exam->name} › {$t->title}")->values(),
            ],
            'history' => $this->history($item),
            'next' => $this->nextId(ContentItem::class, $item->id),
        ]);
    }

    public function decideQuestion(Request $request, Question $question, ReviewService $review): RedirectResponse
    {
        $data = $this->decision($request);
        $review->decide($request->user(), $question, ReviewStatus::from($data['decision']), $data['comment'] ?? null);

        return $this->afterDecision($request, 'review.questions.show', $this->nextId(Question::class, $question->id));
    }

    public function decideItem(Request $request, ContentItem $item, ReviewService $review): RedirectResponse
    {
        $data = $this->decision($request);
        $review->decide($request->user(), $item, ReviewStatus::from($data['decision']), $data['comment'] ?? null);

        return $this->afterDecision($request, 'review.items.show', $this->nextId(ContentItem::class, $item->id));
    }

    /** Sprint 18D: attach (or remove) a problem scene. Only model-free kinds, so it plays offline. */
    public function questionScene(Request $request, Question $question, SceneValidator $validator): RedirectResponse
    {
        $raw = $request->validate(['scene' => ['nullable', 'string', 'max:60000']])['scene'] ?? null;
        $doc = $raw ? json_decode($raw, true) : null;
        if ($raw) {
            $errors = is_array($doc) ? $validator->validate($doc) : ['The scene is not valid JSON.'];
            if (is_array($doc) && collect($doc['objects'] ?? [])->contains(fn ($o) => ($o['kind'] ?? null) === 'model')) {
                $errors[] = 'Problem scenes cannot use 3D model files; use rays, board, graph, equation or slide.';
            }
            if ($errors) {
                return back()->withErrors(['scene' => implode(' ', $errors)]);
            }
        }
        $question->update(['scene' => $doc]);
        AuditLog::record($doc ? 'question.scene_set' : 'question.scene_removed', $question, [], 'user', $request->user()->id);

        return back()->with('success', $doc ? 'Problem scene saved.' : 'Problem scene removed.');
    }

    public function updateQuestion(Request $request, Question $question, ReviewService $review): RedirectResponse
    {
        $data = $request->validate([
            'stem' => ['required', 'string', 'max:5000'],
            'options' => ['nullable', 'array', 'max:6'],
            'options.*.label' => ['required', 'string', 'max:4'],
            'options.*.text' => ['required', 'string', 'max:2000'],
            'options.*.is_correct' => ['required', 'boolean'],
            'options.*.why_tempting' => ['nullable', 'string', 'max:2000'],
            'numerical_answer' => ['nullable', 'numeric'],
            'hints' => ['required', 'array', 'min:1'],
            'hints.*' => ['required', 'string', 'max:2000'],
            'solution_steps' => ['required', 'array', 'min:1'],
            'solution_steps.*' => ['required', 'string', 'max:4000'],
            'level' => ['required', 'integer', 'between:1,'.Levels::MAX],
            'note' => ['nullable', 'string', 'max:1000'],
            'approve' => ['boolean'],
        ]);
        if (in_array($question->answer_type, ['single', 'multiple', 'match'], true)) {
            $correct = collect($data['options'] ?? [])->where('is_correct', true)->count();
            abort_if($correct === 0 || ($question->answer_type === 'single' && $correct !== 1), 422, 'Mark the correct answer.');
        }
        $review->edit($request->user(), $question, collect($data)->except(['note', 'approve'])->all(), $data['note'] ?? null, (bool) ($data['approve'] ?? false));

        return back()->with('success', 'Saved as a new version.');
    }

    public function updateItem(Request $request, ContentItem $item, ReviewService $review): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'array'],
            'note' => ['nullable', 'string', 'max:1000'],
            'approve' => ['boolean'],
        ]);
        $review->edit($request->user(), $item, ['body' => $data['body']], $data['note'] ?? null, (bool) ($data['approve'] ?? false));

        return back()->with('success', 'Saved as a new version.');
    }

    private function decision(Request $request): array
    {
        return $request->validate([
            'decision' => ['required', Rule::in([ReviewStatus::Approved->value, ReviewStatus::Rejected->value, ReviewStatus::ChangesRequested->value])],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function afterDecision(Request $request, string $route, ?int $next): RedirectResponse
    {
        if ($next && $request->boolean('go_next')) {
            return to_route($route, $next)->with('success', 'Decision saved.');
        }

        return to_route('review.index')->with('success', 'Decision saved.');
    }

    /** Next item awaiting review that this reviewer is allowed to see. */
    private function nextId(string $model, int $after, ?User $user = null): ?int
    {
        $user ??= request()->user();
        $subjects = $user?->isHqAdmin() ? null : array_map('mb_strtolower', $user?->expert_subjects ?? []);

        return $model::query()->awaitingReview()->where('id', '>', $after)
            ->when($subjects !== null && $model === Question::class, fn (Builder $q) => $q->whereHas('topic.unit.subject', fn ($s) => $s->whereIn(\DB::raw('lower(name)'), $subjects ?: ['-'])))
            ->when($subjects !== null && $model === ContentItem::class, fn (Builder $q) => $q->whereHas('group', fn ($g) => $g->whereIn(\DB::raw('lower(subject)'), $subjects ?: ['-'])))
            ->orderBy('id')->value('id');
    }

    private function history(Question|ContentItem $model): array
    {
        return [
            'decisions' => $model->decisions->map(fn ($d) => [
                'decision' => $d->decision, 'comment' => $d->comment, 'version' => $d->version, 'by' => $d->user?->name,
                'at' => $d->created_at?->toDateTimeString(),
            ]),
            'versions' => $model->versions->map(fn ($v) => [
                'version' => $v->version, 'note' => $v->note, 'by' => $v->user?->name ?? 'AI', 'at' => $v->created_at?->toDateTimeString(),
            ]),
        ];
    }
}
