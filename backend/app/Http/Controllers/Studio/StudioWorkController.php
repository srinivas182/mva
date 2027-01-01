<?php

namespace App\Http\Controllers\Studio;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\Question;
use App\Models\StudioFeedback;
use App\Models\StudioRedraft;
use App\Models\StudioUpdate;
use App\Models\Topic;
use App\Models\User;
use App\Services\Content\ReviewService;
use App\Services\Studio\Redrafts;
use App\Services\Studio\Studio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 28B: feedback, AI redrafts, version history and each person's work queue in the Content Studio. */
class StudioWorkController extends Controller
{
    public function __construct(private readonly Redrafts $redrafts, private readonly Studio $studio) {}

    public function storeFeedback(Request $request, Topic $topic): RedirectResponse
    {
        $this->allow($request->user(), $topic);
        $data = $request->validate([
            'asset' => ['required', Rule::in(array_keys(Studio::ASSETS))],
            'text' => ['required', 'string', 'max:2000'],
            'anchor' => ['nullable', 'string', 'max:200'],
            'question_id' => ['nullable', 'integer', Rule::exists('questions', 'id')->where('topic_id', $topic->id)],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'due_on' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        if (! empty($data['assigned_to'])) {
            $assignee = User::query()->findOrFail($data['assigned_to']);
            abort_unless($assignee->canReviewSubject($topic->unit->subject->name), 422, 'That person does not work on this subject.');
        }
        StudioFeedback::query()->create([
            'topic_id' => $topic->id, 'asset' => $data['asset'], 'text' => $data['text'], 'anchor' => $data['anchor'] ?? null,
            'target_type' => ! empty($data['question_id']) ? (new Question)->getMorphClass() : null, 'target_id' => $data['question_id'] ?? null,
            'user_id' => $request->user()->id, 'assigned_to' => $data['assigned_to'] ?? null, 'due_on' => $data['due_on'] ?? null,
        ]);

        return back()->with('success', 'Feedback added.');
    }

    public function closeFeedback(Request $request, StudioFeedback $feedback): RedirectResponse
    {
        $this->allow($request->user(), $feedback->topic);
        $data = $request->validate(['status' => ['required', Rule::in(['resolved', 'dismissed'])]]);
        $feedback->update(['status' => $data['status'], 'resolved_by' => $request->user()->id, 'resolved_at' => now()]);

        return back()->with('success', $data['status'] === 'resolved' ? 'Marked as fixed.' : 'Dismissed.');
    }

    public function redraft(Request $request, Topic $topic): RedirectResponse
    {
        $this->allow($request->user(), $topic);
        $data = $request->validate(['asset' => ['required', 'string'], 'question_id' => ['nullable', 'integer']]);
        $redraft = $this->redrafts->make($request->user(), $topic, $data['asset'], $data['question_id'] ?? null);

        return redirect("/studio/redrafts/{$redraft->id}");
    }

    public function showRedraft(Request $request, StudioRedraft $redraft): Response
    {
        $redraft->loadMissing('topic.unit.subject', 'user:id,name');
        $this->allow($request->user(), $redraft->topic);
        $type = $redraft->target_type === (new ContentItem)->getMorphClass() ? ContentItem::query()->whereKey($redraft->target_id)->value('type') : 'question';

        return Inertia::render('studio/redraft', [
            'redraft' => [
                'id' => $redraft->id, 'asset' => $redraft->asset, 'asset_label' => Studio::ASSETS[$redraft->asset] ?? $redraft->asset,
                'type' => $type instanceof \BackedEnum ? $type->value : (string) $type,
                'current' => $redraft->current, 'proposed' => $redraft->proposed, 'summary' => $redraft->summary,
                'status' => $redraft->status, 'from_version' => $redraft->from_version, 'by' => $redraft->user?->name,
                'at' => $redraft->created_at?->toDateTimeString(),
            ],
            'topic' => ['id' => $redraft->topic->id, 'title' => $redraft->topic->title, 'unit' => ['id' => $redraft->topic->unit->id, 'title' => $redraft->topic->unit->title],
                'subject' => $redraft->topic->unit->subject->name, 'subject_slug' => Studio::slug($redraft->topic->unit->subject->name)],
            'changedKeys' => collect($redraft->proposed)->keys()->filter(fn ($k) => ($redraft->current[$k] ?? null) !== $redraft->proposed[$k])->values()->all(),
        ]);
    }

    public function decideRedraft(Request $request, StudioRedraft $redraft): RedirectResponse
    {
        $this->allow($request->user(), $redraft->topic);
        $data = $request->validate(['decision' => ['required', Rule::in(['accept', 'accept_approve', 'discard'])]]);
        if ($data['decision'] === 'discard') {
            $this->redrafts->discard($request->user(), $redraft);

            return redirect("/studio/topics/{$redraft->topic_id}?asset={$redraft->asset}")->with('success', 'Redraft discarded.');
        }
        $this->redrafts->accept($request->user(), $redraft, $data['decision'] === 'accept_approve');

        return redirect("/studio/topics/{$redraft->topic_id}?asset={$redraft->asset}")
            ->with('success', $data['decision'] === 'accept_approve' ? 'Saved and approved. Anything built from it is marked "needs update".' : 'Saved as a new version for review. Anything built from it is marked "needs update".');
    }

    public function revert(Request $request, ContentVersion $version): RedirectResponse
    {
        $target = $version->versionable;
        abort_unless($target instanceof ContentItem || $target instanceof Question, 404);
        app(ReviewService::class)->authorize($request->user(), $target);
        $this->redrafts->revert($request->user(), $version);

        return back()->with('success', "Version {$version->version} brought back as a new version.");
    }

    /** Staff confirm an asset is still right after what it was built from changed. */
    public function upToDate(Request $request, Topic $topic): RedirectResponse
    {
        $this->allow($request->user(), $topic);
        $data = $request->validate(['asset' => ['required', Rule::in(array_keys(Studio::ASSETS))]]);
        StudioUpdate::query()->where('topic_id', $topic->id)->where('asset', $data['asset'])->delete();

        return back()->with('success', 'Marked as up to date.');
    }

    /** "My work": feedback assigned to me, redrafts waiting, assets that need updating and items waiting for review. */
    public function myWork(Request $request): Response
    {
        $user = $request->user();
        $subjects = $this->studio->subjectNames($user);
        $topicIds = Topic::query()->whereHas('unit.subject', fn ($q) => $q->whereIn('name', $subjects))->pluck('id');
        $topicRow = fn (Topic $t) => ['id' => $t->id, 'title' => $t->title, 'chapter' => $t->unit->title, 'subject' => $t->unit->subject->name];

        $assigned = StudioFeedback::query()->with('topic.unit.subject', 'user:id,name')->where('status', 'open')
            ->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhere(fn ($w) => $w->whereNull('assigned_to')->when(! $user->isHqAdmin(), fn ($x) => $x->whereRaw('1 = 0'))))
            ->whereIn('topic_id', $topicIds)->orderByRaw('due_on is null')->orderBy('due_on')->latest('id')->limit(100)->get()
            ->map(fn (StudioFeedback $f) => ['id' => $f->id, 'topic' => $topicRow($f->topic), 'asset' => $f->asset, 'asset_label' => Studio::ASSETS[$f->asset] ?? $f->asset,
                'text' => $f->text, 'anchor' => $f->anchor, 'by' => $f->user?->name, 'due_on' => $f->due_on?->toDateString(), 'mine' => $f->assigned_to === $user->id,
                'overdue' => $f->due_on !== null && $f->due_on->isPast() && ! $f->due_on->isToday()]);

        $redrafts = StudioRedraft::query()->with('topic.unit.subject')->where('status', 'pending')->whereIn('topic_id', $topicIds)->latest('id')->limit(50)->get()
            ->map(fn (StudioRedraft $r) => ['id' => $r->id, 'topic' => $topicRow($r->topic), 'asset_label' => Studio::ASSETS[$r->asset] ?? $r->asset, 'summary' => Str::limit((string) $r->summary, 140)]);

        $marked = StudioUpdate::query()->whereIn('topic_id', $topicIds)->distinct()->pluck('topic_id');
        $topics = Topic::query()->with('unit.subject.exam')->whereIn('id', $marked)->get();
        $needs = collect($this->studio->summaries($topics))->flatMap(fn ($s, $id) => collect($s['assets'])->filter(fn ($a) => $a['state'] === 'needs_update')
            ->map(fn ($a, $key) => ['topic' => $topicRow($topics->firstWhere('id', $id)), 'asset' => $key, 'asset_label' => Studio::ASSETS[$key], 'because' => $a['because'] ?? null]))->values()->take(100);

        $waiting = [
            'questions' => Question::query()->whereIn('topic_id', $topicIds)->whereIn('status', [ReviewStatus::InReview, ReviewStatus::ChangesRequested])->count(),
            'items' => ContentItem::query()->whereIn('status', [ReviewStatus::InReview, ReviewStatus::ChangesRequested])
                ->whereHas('group', fn ($q) => $q->whereIn('subject', $subjects))->count(),
        ];

        return Inertia::render('studio/my-work', [
            'assigned' => $assigned->values()->all(), 'redrafts' => $redrafts->all(), 'needs' => $needs->all(), 'waiting' => $waiting,
            'isHq' => $user->isHqAdmin(),
        ]);
    }

    private function allow(User $user, Topic $topic): void
    {
        $topic->loadMissing('unit.subject');
        abort_unless($user->canReviewSubject($topic->unit->subject->name), 403);
    }
}
