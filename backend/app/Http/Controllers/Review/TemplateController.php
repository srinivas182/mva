<?php

namespace App\Http\Controllers\Review;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Question;
use App\Models\QuestionTemplate;
use App\Services\Content\ReviewService;
use App\Services\Content\Templates;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sprint 16A: Templates. Experts and HQ turn a checked question into a parametric template,
 * check the variables and formulas, look at ten variants and approve it once.
 */
class TemplateController extends Controller
{
    /** Experts work only on templates in their own subjects; HQ sees all. */
    private function guard(Request $request, QuestionTemplate $t): void
    {
        $t->loadMissing('topic.unit.subject');
        if (! $request->user()->canReviewSubject((string) $t->topic?->unit?->subject?->name)) {
            throw new AuthorizationException('You can work only on your own subjects.');
        }
    }

    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $user = $request->user();
        $subjects = $user->isHqAdmin() ? null : array_map('mb_strtolower', $user->expert_subjects ?? []);
        $rows = QuestionTemplate::query()->with(['topic.unit.subject.exam', 'pattern:id,name'])->withCount('questions')
            ->when($subjects !== null, fn (Builder $q) => $q->whereHas('topic.unit.subject', fn ($s) => $s->whereIn(\DB::raw('lower(name)'), $subjects ?: ['-'])))
            ->when(in_array($status, ['draft', 'approved', 'retired'], true), fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(30)->withQueryString();

        return Inertia::render('review/templates/index', [
            'templates' => $rows->through(fn (QuestionTemplate $t) => [
                'id' => $t->id, 'status' => $t->status, 'level' => $t->level, 'answer_type' => $t->answer_type, 'origin' => $t->origin,
                'stem' => mb_substr((string) ($t->body['stem'] ?? ''), 0, 160), 'variants' => $t->questions_count,
                'where' => trim(($t->topic?->unit?->subject?->exam?->name ?? '').' · '.($t->topic?->unit?->subject?->name ?? '').' · '.($t->topic?->name ?? ''), ' ·'),
                'pattern' => $t->pattern?->name,
            ]),
            'status' => $status,
        ]);
    }

    public function fromQuestion(Request $request, Question $question, Templates $templates, ReviewService $review): RedirectResponse
    {
        $review->authorize($request->user(), $question);
        $t = $templates->fromQuestion($question, $request->user());

        return redirect("/review/templates/{$t->id}")->with('success', 'A draft template was proposed. Check every variable and formula, then look at the variants.');
    }

    public function show(Request $request, QuestionTemplate $template, Templates $templates): Response
    {
        $this->guard($request, $template);
        $template->load(['topic.unit.subject.exam', 'pattern:id,name', 'source:id,stem']);

        return Inertia::render('review/templates/show', [
            'template' => [
                'id' => $template->id, 'status' => $template->status, 'level' => $template->level, 'answer_type' => $template->answer_type,
                'origin' => $template->origin, 'body' => $template->body, 'approved_at' => $template->approved_at?->toIso8601String(),
                'where' => trim(($template->topic?->unit?->subject?->exam?->name ?? '').' · '.($template->topic?->unit?->subject?->name ?? '').' · '.($template->topic?->name ?? ''), ' ·'),
                'pattern' => $template->pattern?->name, 'source' => $template->source ? ['id' => $template->source->id, 'stem' => $template->source->stem] : null,
                'variants' => $template->questions()->count(),
            ],
            'problems' => $templates->problems($template),
            'preview' => $templates->preview($template),
        ]);
    }

    public function update(Request $request, QuestionTemplate $template): RedirectResponse
    {
        $this->guard($request, $template);
        abort_if($template->status === 'retired', 409);
        $d = $request->validate([
            'body' => ['required', 'array'],
            'body.stem' => ['required', 'string', 'max:3000'],
            'body.variables' => ['required', 'array', 'min:1', 'max:12'],
            'body.variables.*.name' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z_][A-Za-z0-9_]*$/'],
            'body.variables.*.min' => ['nullable', 'numeric'],
            'body.variables.*.max' => ['nullable', 'numeric'],
            'body.variables.*.step' => ['nullable', 'numeric', 'gt:0'],
            'body.variables.*.decimals' => ['nullable', 'integer', 'between:0,6'],
            'body.variables.*.choices' => ['nullable', 'array', 'max:30'],
            'body.derived' => ['nullable', 'array', 'max:12'],
            'body.derived.*.name' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z_][A-Za-z0-9_]*$/'],
            'body.derived.*.expr' => ['required', 'string', 'max:300'],
            'body.constraints' => ['nullable', 'array', 'max:12'],
            'body.constraints.*' => ['string', 'max:300'],
            'body.answer.expr' => ['required', 'string', 'max:300'],
            'body.answer.decimals' => ['nullable', 'integer', 'between:0,6'],
            'body.answer.unit' => ['nullable', 'string', 'max:30'],
            'body.distractors' => ['nullable', 'array', 'max:3'],
            'body.distractors.*.expr' => ['required', 'string', 'max:300'],
            'body.distractors.*.why_tempting' => ['required', 'string', 'max:500'],
            'body.hints' => ['nullable', 'array', 'max:4'],
            'body.hints.*' => ['string', 'max:500'],
            'body.solution' => ['nullable', 'array', 'max:12'],
            'body.solution.*' => ['string', 'max:800'],
            'body.tolerance' => ['nullable', 'numeric', 'gt:0'],
        ]);
        $keep = collect($template->body)->only(['concept', 'estimated_seconds'])->all();
        // Editing an approved template sends it back to draft: variants already made stay as they are.
        $template->update(['body' => $d['body'] + $keep + ['offline' => false], 'status' => 'draft', 'approved_by' => null, 'approved_at' => null]);
        AuditLog::record('template.edited', $template, []);

        return back()->with('success', 'Saved. Check the variants, then approve.');
    }

    public function preview(Request $request, QuestionTemplate $template, Templates $templates): JsonResponse
    {
        $this->guard($request, $template);

        return response()->json(['problems' => $templates->problems($template), 'preview' => $templates->preview($template)]);
    }

    public function approve(Request $request, QuestionTemplate $template, Templates $templates): RedirectResponse
    {
        $this->guard($request, $template);
        $templates->approve($template, $request->user());

        return back()->with('success', 'Approved. Its variants go to students after the duplicate check.');
    }

    public function generate(Request $request, QuestionTemplate $template, Templates $templates): RedirectResponse
    {
        $this->guard($request, $template);
        $d = $request->validate(['count' => ['required', 'integer', 'between:1,50']]);
        abort_unless($template->status === 'approved', 409, 'Approve the template first.');
        $n = $templates->generate($template, (int) $d['count']);
        AuditLog::record('template.generated', $template, ['made' => $n]);

        return back()->with('success', "{$n} new variants made.");
    }

    public function retire(Request $request, QuestionTemplate $template): RedirectResponse
    {
        $this->guard($request, $template);
        $template->update(['status' => 'retired']);
        AuditLog::record('template.retired', $template, []);

        return back()->with('success', 'Retired: no more variants will be made. Variants already made stay unless you pause them.');
    }
}
