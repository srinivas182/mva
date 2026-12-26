<?php

namespace App\Http\Controllers\Contribute;

use App\Http\Controllers\Controller;
use App\Models\Contribution;
use App\Models\ContributionItem;
use App\Models\ContributorProfile;
use App\Models\Exam;
use App\Models\Pattern;
use App\Models\Topic;
use App\Services\Contributions\Contributing;
use App\Services\Contributions\Contributions;
use App\Services\Contributions\ContributorStats;
use App\Services\Contributions\Wanted;
use App\Support\Levels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The contributor portal (Sprint 13): the wanted board, uploads, checking each item, and the
 * contributor's own page. For MVA subject experts and partner college lecturers.
 */
class PortalController extends Controller
{
    public function index(Request $request, Wanted $wanted, ContributorStats $stats): Response
    {
        $user = $request->user();
        $examId = $request->integer('exam') ?: null;

        return Inertia::render('contribute/index', [
            'wanted' => $wanted->board(Contributing::subjects($user), $examId),
            'exams' => Exam::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'exam' => $examId,
            'units' => Contributions::units($user)->map(fn ($u) => ['id' => $u->id, 'exam_id' => $u->subject->exam_id, 'subject' => $u->subject->name, 'title' => $u->title])->values(),
            'uploads' => Contribution::query()->where('user_id', $user->id)->latest('id')->limit(30)->get()->map(fn (Contribution $c) => [
                'id' => $c->id, 'title' => $c->title, 'kind' => $c->kind, 'status' => $c->status, 'error' => $c->error, 'items' => $c->items_count,
                'at' => $c->created_at?->timezone('Asia/Kolkata')->format('d M, g:i a'),
            ]),
            'summary' => $stats->summary($user),
            'paused' => ! Contributing::canContribute($user),
            'settings' => array_intersect_key(Contributing::settings(), array_flip(['target_per_cell', 'trust_after'])),
        ]);
    }

    public function store(Request $request, Contributions $contributions): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(Contribution::KINDS)],
            'title' => ['required', 'string', 'max:160'],
            'text' => ['nullable', 'string', 'max:60000'],
            'file' => ['nullable', 'file', 'max:40960', function ($attr, $file, $fail) use ($request) {
                $ext = strtolower($file->getClientOriginalExtension());
                $allowed = match ($request->input('kind')) {
                    'questions' => ['pdf', 'docx', 'csv', 'txt', 'jpg', 'jpeg', 'png', 'webp'],
                    'notes' => ['pdf', 'docx', 'txt', 'jpg', 'jpeg', 'png', 'webp'],
                    'past_paper' => ['pdf'],
                    'model' => ['glb'],
                    default => [],
                };
                if (! in_array($ext, $allowed, true)) {
                    $fail('This kind of upload takes '.implode(', ', array_map(fn ($e) => '.'.$e, $allowed)).' files.');
                }
            }],
            'answer_key' => ['nullable', 'file', 'mimetypes:application/pdf', 'max:30720'],
            'exam_id' => [Rule::requiredIf(in_array($request->input('kind'), ['past_paper'], true)), 'nullable', 'integer', Rule::exists('exams', 'id')],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'topic_id' => ['nullable', 'integer', Rule::exists('topics', 'id')],
            'year' => [Rule::requiredIf($request->input('kind') === 'past_paper'), 'nullable', 'integer', 'between:2000,2100'],
            'session' => ['nullable', 'string', 'max:60'],
            'model_name' => [Rule::requiredIf($request->input('kind') === 'model'), 'nullable', 'string', 'max:120'],
            'subject' => ['nullable', 'string', 'max:60'],
            'made_with_ai' => ['boolean'],
            'wanted' => ['nullable', 'array'],
            'wanted.topic_id' => ['required_with:wanted', 'integer', Rule::exists('topics', 'id')],
            'wanted.pattern_id' => ['required_with:wanted', 'integer', Rule::exists('patterns', 'id')],
            'wanted.level' => ['required_with:wanted', 'integer', 'between:1,'.Levels::MAX],
        ]);
        $meta = array_filter([
            'year' => $data['year'] ?? null, 'session' => $data['session'] ?? null,
            'name' => $data['model_name'] ?? null, 'subject' => $data['subject'] ?? null, 'made_with_ai' => $request->boolean('made_with_ai') ?: null,
        ], fn ($v) => $v !== null);
        $c = $contributions->upload($request->user(), $data + ['meta' => $meta], $request->file('file'), $request->file('answer_key'));

        return to_route('contribute.show', $c)->with('success', 'Received. We are reading it now; check each item and send it.');
    }

    public function show(Request $request, Contribution $contribution): Response
    {
        abort_unless($contribution->user_id === $request->user()->id, 403);
        $contribution->load(['items.topic.unit', 'items.pattern', 'exam']);
        $unitIds = $contribution->items->pluck('topic.unit_id')->push($contribution->unit_id)->filter()->unique();
        $topics = Contributions::units($request->user(), $contribution->exam_id)->load('topics')->flatMap(fn ($u) => $u->topics->map(fn ($t) => [
            'id' => $t->id, 'unit_id' => $u->id, 'label' => $u->subject->name.' · '.$u->title.' · '.$t->title,
        ]))->values();
        $patterns = Pattern::query()->where('is_active', true)->whereIn('topic_id', Topic::query()->whereIn('unit_id', $unitIds)->pluck('id'))
            ->orderBy('name')->get(['id', 'topic_id', 'name']);

        return Inertia::render('contribute/show', [
            'contribution' => [
                'id' => $contribution->id, 'title' => $contribution->title, 'kind' => $contribution->kind, 'status' => $contribution->status,
                'error' => $contribution->error, 'source' => $contribution->source, 'declared_own' => $contribution->declared_own,
                'exam' => $contribution->exam?->name,
            ],
            'items' => $contribution->items->map(fn (ContributionItem $i) => [
                'id' => $i->id, 'position' => $i->position, 'kind' => $i->kind, 'status' => $i->status, 'topic_id' => $i->topic_id,
                'pattern_id' => $i->pattern_id, 'level' => $i->level, 'payload' => $i->payload, 'figure' => (bool) $i->figure_path,
                'hq_note' => $i->hq_note, 'problems' => Contributions::problems($i),
                'quality' => $i->quality ? array_intersect_key($i->quality, array_flip(['added', 'level_estimate', 'copy', 'clarity', 'figure', 'error'])) : null,
            ]),
            'topics' => $topics,
            'patterns' => $patterns,
        ]);
    }

    public function updateItem(Request $request, ContributionItem $item, Contributions $contributions): RedirectResponse
    {
        $data = $request->validate([
            'topic_id' => ['nullable', 'integer', Rule::exists('topics', 'id')],
            'pattern_id' => ['nullable', 'integer', Rule::exists('patterns', 'id')],
            'level' => ['nullable', 'integer', 'between:1,5'],
            'payload' => ['nullable', 'array'],
            'payload.stem' => ['sometimes', 'string', 'max:4000'],
            'payload.answer_type' => ['sometimes', Rule::in(['single', 'multiple', 'match', 'numerical', 'integer'])],
            'payload.numerical_answer' => ['sometimes', 'nullable', 'numeric'],
            'payload.tolerance' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'payload.has_figure' => ['sometimes', 'boolean'],
            'payload.own_confirmed' => ['sometimes', 'boolean'],
            'payload.options.*.is_correct' => ['sometimes', 'boolean'],
            'payload.options' => ['sometimes', 'array', 'max:6'],
            'payload.options.*.text' => ['nullable', 'string', 'max:1000'],
            'payload.options.*.why_tempting' => ['nullable', 'string', 'max:600'],
            'payload.hints' => ['sometimes', 'array', 'max:4'],
            'payload.hints.*' => ['nullable', 'string', 'max:600'],
            'payload.solution_steps' => ['sometimes', 'array', 'max:12'],
            'payload.solution_steps.*' => ['nullable', 'string', 'max:800'],
            'payload.notes_markdown' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'payload.traps' => ['sometimes', 'array', 'max:40'],
            'payload.traps.*.trap' => ['required', 'string', 'max:500'],
            'payload.traps.*.why_students_fall' => ['nullable', 'string', 'max:500'],
            'payload.traps.*.how_to_avoid' => ['nullable', 'string', 'max:500'],
            'payload.flashcards' => ['sometimes', 'array', 'max:60'],
            'payload.flashcards.*.front' => ['required', 'string', 'max:500'],
            'payload.flashcards.*.back' => ['required', 'string', 'max:500'],
            'figure' => ['nullable', 'image', 'max:4096'],
        ]);
        $contributions->update($item, $request->user(), $data, $request->file('figure'));

        return back()->with('success', 'Saved.');
    }

    public function removeItem(Request $request, ContributionItem $item, Contributions $contributions): RedirectResponse
    {
        $contributions->remove($item, $request->user());

        return back()->with('success', 'Removed.');
    }

    public function submit(Request $request, Contribution $contribution, Contributions $contributions): RedirectResponse
    {
        $n = $contributions->submit($contribution, $request->user(), $request->boolean('declared_own'));

        return back()->with('success', "Sent {$n} item".($n === 1 ? '' : 's').'. Each one gets a quality report; you will see the result here.');
    }

    public function me(Request $request, ContributorStats $stats): Response
    {
        $profile = ContributorProfile::for($request->user());

        return Inertia::render('contribute/me', [
            'summary' => $stats->summary($request->user()),
            'questions' => $stats->questions($request->user()),
            'profile' => ['credit_name' => $profile->credit_name, 'public_credit' => $profile->public_credit],
        ]);
    }

    public function profile(Request $request): RedirectResponse
    {
        $data = $request->validate(['credit_name' => ['required', 'string', 'max:120'], 'public_credit' => ['boolean']]);
        ContributorProfile::for($request->user())->update(['credit_name' => trim($data['credit_name']), 'public_credit' => $request->boolean('public_credit')]);

        return back()->with('success', 'Saved.');
    }
}
