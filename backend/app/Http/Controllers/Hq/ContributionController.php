<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Jobs\AssessContributionItem;
use App\Models\AuditLog;
use App\Models\ContributionItem;
use App\Models\ContributorProfile;
use App\Models\Pattern;
use App\Models\User;
use App\Services\Contributions\Contributing;
use App\Services\Contributions\ContributorStats;
use App\Services\Contributions\Production;
use App\Support\Levels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * HQ → Contributions (Sprint 13B–C): one approval screen for everything contributors send.
 * Items that fill a gap on the wanted board come first, then those that passed every check.
 * HQ and subject experts (their own subjects) decide; HQ admins also set the rules and pause
 * contributors or record honorarium payments.
 */
class ContributionController extends Controller
{
    public function index(Request $request, Production $production, ContributorStats $stats): Response
    {
        $user = $request->user();
        $status = $request->string('status')->toString() ?: 'waiting';
        $items = ContributionItem::query()->with(['user:id,name', 'topic.unit.subject', 'pattern:id,name', 'contribution:id,title,kind,exam_id,meta'])
            ->when($status === 'waiting', fn ($q) => $q->whereIn('status', ['in_review', 'live']))
            ->when($status !== 'waiting', fn ($q) => $q->where('status', $status))
            ->orderByRaw("case when status = 'live' then 0 else 1 end")->orderByDesc('fills_gap')->orderByDesc('quality_passed')->orderBy('id')
            ->limit(100)->get()
            ->filter(fn (ContributionItem $i) => $user->isHqAdmin() || (($s = $production->subjectOf($i)) !== null && $user->canReviewSubject($s)))
            ->values();

        return Inertia::render('hq/contributions/index', [
            'status' => $status,
            'items' => $items->map(fn (ContributionItem $i) => [
                'id' => $i->id, 'kind' => $i->kind, 'status' => $i->status, 'by' => $i->user?->name,
                'what' => $i->kind === 'question' ? (string) ($i->payload['stem'] ?? '') : $i->contribution->title,
                'where' => $i->topic ? $i->topic->unit->subject->name.' · '.$i->topic->unit->title.' · '.$i->topic->title : null,
                'type' => $i->pattern?->name, 'level' => $i->level, 'fills_gap' => $i->fills_gap, 'passed' => $i->quality_passed,
                'copied' => (bool) ($i->quality['copy']['likely_copied'] ?? false), 'at' => $i->updated_at?->timezone('Asia/Kolkata')->format('d M, g:i a'),
            ]),
            'canManage' => $user->isHqAdmin(),
            'settings' => $user->isHqAdmin() ? Contributing::settings() : null,
            'contributors' => $user->isHqAdmin() ? $this->contributors($stats) : [],
        ]);
    }

    private function contributors(ContributorStats $stats): array
    {
        $ids = ContributionItem::query()->distinct()->pluck('user_id');

        return User::query()->whereIn('id', $ids)->orderBy('name')->get()->map(function (User $u) use ($stats) {
            $profile = ContributorProfile::for($u);

            return ['id' => $u->id, 'name' => $u->name, 'role' => $u->role?->label(), 'credit' => $profile->credit_name, 'paused' => $profile->paused]
                + array_intersect_key($stats->summary($u), array_flip(['sent', 'approved', 'waiting', 'students', 'right_percent', 'reports_open', 'honorarium_owed', 'honorarium_paid', 'trusted']));
        })->all();
    }

    public function show(Request $request, ContributionItem $item, Production $production): Response
    {
        $production->authorize($request->user(), $item);
        $item->load(['user', 'topic.unit.subject', 'pattern', 'question', 'contribution.exam', 'decider:id,name']);

        return Inertia::render('hq/contributions/show', [
            'item' => [
                'id' => $item->id, 'kind' => $item->kind, 'status' => $item->status, 'by' => $item->user->name,
                'credit' => Production::creditName($item->user_id), 'payload' => $item->payload, 'quality' => $item->quality,
                'passed' => $item->quality_passed, 'fills_gap' => $item->fills_gap, 'level' => $item->level, 'topic_id' => $item->topic_id,
                'pattern_id' => $item->pattern_id, 'hq_note' => $item->hq_note, 'decided_by' => $item->decider?->name,
                'where' => $item->topic ? $item->topic->unit->subject->name.' · '.$item->topic->unit->title.' · '.$item->topic->title : null,
                'upload' => ['title' => $item->contribution->title, 'exam' => $item->contribution->exam?->name, 'meta' => array_diff_key($item->contribution->meta ?? [], ['text' => 1])],
                'question' => $item->question ? [
                    'id' => $item->question->id, 'stem' => $item->question->stem, 'answer_type' => $item->question->answer_type,
                    'options' => $item->question->options, 'numerical_answer' => $item->question->numerical_answer,
                    'hints' => $item->question->hints, 'solution_steps' => $item->question->solution_steps, 'level' => $item->question->level,
                    'concept' => $item->question->concept, 'status' => $item->question->status->value,
                ] : null,
                'figure_url' => $item->figure_path ? route('hq.contributions.figure', $item) : null,
                'file_url' => in_array($item->kind, ['past_paper', 'model', 'note'], true) && $item->contribution->file_path ? route('hq.contributions.file', $item) : null,
            ],
            'patterns' => $item->topic_id ? Pattern::query()->where('topic_id', $item->topic_id)->where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function decide(Request $request, ContributionItem $item, Production $production): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'send_back', 'reject'])],
            'note' => ['nullable', 'string', 'max:1000'],
            'edits' => ['nullable', 'array'],
            'edits.stem' => ['sometimes', 'string', 'max:4000'],
            'edits.options' => ['sometimes', 'array', 'max:6'],
            'edits.options.*.text' => ['required', 'string', 'max:1000'],
            'edits.options.*.is_correct' => ['boolean'],
            'edits.options.*.why_tempting' => ['nullable', 'string', 'max:600'],
            'edits.numerical_answer' => ['sometimes', 'nullable', 'numeric'],
            'edits.hints' => ['sometimes', 'array', 'max:4'],
            'edits.solution_steps' => ['sometimes', 'array', 'max:12'],
            'edits.level' => ['sometimes', 'integer', 'between:1,'.Levels::MAX],
            'edits.pattern_id' => ['sometimes', 'nullable', 'integer', Rule::exists('patterns', 'id')->where('topic_id', $item->topic_id)],
        ]);
        match ($data['decision']) {
            'approve' => $production->approve($item, $request->user(), $data['note'] ?? null, $data['edits'] ?? []),
            'send_back' => $production->sendBack($item, $request->user(), (string) ($data['note'] ?? '')),
            'reject' => $production->reject($item, $request->user(), (string) ($data['note'] ?? '')),
        };

        $message = match ($data['decision']) {
            'approve' => 'Approved. It is live for students now.',
            'send_back' => 'Sent back to the contributor with your note.',
            'reject' => 'Rejected.',
        };

        return to_route('hq.contributions.index')->with('success', $message);
    }

    public function recheck(Request $request, ContributionItem $item, Production $production): RedirectResponse
    {
        $production->authorize($request->user(), $item);
        abort_unless(in_array($item->status, ['in_review', 'live'], true), 422, 'Only items waiting for a decision can be checked again.');
        $item->update(['status' => 'checking']);
        AssessContributionItem::dispatch($item);

        return back()->with('success', 'Checking again.');
    }

    public function figure(Request $request, ContributionItem $item, Production $production): StreamedResponse
    {
        $production->authorize($request->user(), $item);
        abort_unless($item->figure_path && Storage::disk('local')->exists($item->figure_path), 404);

        return Storage::disk('local')->response($item->figure_path);
    }

    public function file(Request $request, ContributionItem $item, Production $production): StreamedResponse
    {
        $production->authorize($request->user(), $item);
        $path = $item->contribution->file_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, str($item->contribution->title)->slug().'.'.pathinfo($path, PATHINFO_EXTENSION));
    }

    public function settings(Request $request): RedirectResponse
    {
        Gate::authorize('manage-content');
        $data = $request->validate([
            'lecturers' => ['boolean'],
            'target_per_cell' => ['required', 'integer', 'between:1,50'],
            'trust_after' => ['required', 'integer', 'between:0,500'],
            'honorarium_question' => ['required', 'numeric', 'between:0,10000'],
            'honorarium_note' => ['required', 'numeric', 'between:0,10000'],
            'honorarium_past_paper' => ['required', 'numeric', 'between:0,10000'],
            'honorarium_model' => ['required', 'numeric', 'between:0,10000'],
            'signals_min_answers' => ['required', 'integer', 'between:5,1000'],
        ]);
        Contributing::save($data + ['lecturers' => $request->boolean('lecturers')]);
        AuditLog::record('contribution.settings', null, $data, 'user', $request->user()->id);

        return back()->with('success', 'Contributor rules saved.');
    }

    public function contributor(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-content');
        $data = $request->validate([
            'action' => ['required', Rule::in(['pause', 'resume', 'paid'])],
            'reason' => ['nullable', 'string', 'max:300'],
            'reference' => [Rule::requiredIf($request->input('action') === 'paid'), 'nullable', 'string', 'max:120'],
        ]);
        $profile = ContributorProfile::for($user);
        if ($data['action'] === 'paid') {
            $n = ContributionItem::query()->where('user_id', $user->id)->where('status', 'approved')->whereNull('honorarium_paid_at')->where('honorarium', '>', 0)
                ->update(['honorarium_paid_at' => now(), 'honorarium_reference' => $data['reference']]);
            AuditLog::record('contribution.honorarium_paid', $profile, ['items' => $n, 'reference' => $data['reference']], 'user', $request->user()->id);

            return back()->with('success', "Recorded the payment for {$n} item".($n === 1 ? '' : 's').'.');
        }
        $profile->update(['paused' => $data['action'] === 'pause', 'paused_reason' => $data['action'] === 'pause' ? ($data['reason'] ?? null) : null]);
        AuditLog::record('contribution.'.$data['action'], $profile, ['reason' => $data['reason'] ?? null], 'user', $request->user()->id);

        return back()->with('success', $data['action'] === 'pause' ? 'Uploads paused for '.$user->name.'.' : 'Uploads open again for '.$user->name.'.');
    }
}
