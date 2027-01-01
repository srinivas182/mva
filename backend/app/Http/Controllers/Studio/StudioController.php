<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\Studio\Studio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 28A: Content Studio pages. HQ sees every subject; a subject expert sees only their subjects. */
class StudioController extends Controller
{
    public function __construct(private readonly Studio $studio) {}

    public function index(Request $request): Response
    {
        $exam = $this->exam($request);

        return Inertia::render('studio/index', [
            'subjects' => $this->studio->overview($request->user(), $exam),
            'exams' => $this->exams(),
            'exam' => $exam,
        ]);
    }

    public function subject(Request $request, string $subject): Response
    {
        $name = $this->studio->nameFromSlug($request->user(), $subject);
        abort_if($name === null, 404);
        $exam = $this->exam($request);

        return Inertia::render('studio/subject', [
            'subject' => ['name' => $name, 'slug' => Studio::slug($name)],
            'groups' => $this->studio->subject($name, $exam),
            'exams' => $this->exams(),
            'exam' => $exam,
        ]);
    }

    public function chapter(Request $request, Unit $unit): Response
    {
        $unit->loadMissing('subject.exam');
        abort_unless($request->user()->canReviewSubject($unit->subject->name), 403);

        return Inertia::render('studio/chapter', $this->studio->chapter($unit) + [
            'assets' => Studio::ASSETS,
            'canManage' => $request->user()->can('manage-content'),
        ]);
    }

    public function topic(Request $request, Topic $topic): Response
    {
        $topic->loadMissing('unit.subject.exam');
        abort_unless($request->user()->canReviewSubject($topic->unit->subject->name), 403);

        return Inertia::render('studio/topic', $this->studio->topic($topic) + [
            'assets' => Studio::ASSETS,
            'canManage' => $request->user()->can('manage-content'),
        ]);
    }

    /** HQ sets the class when the NCERT tags cannot tell it (or tell it wrongly). */
    public function setClass(Request $request, Unit $unit): RedirectResponse
    {
        abort_unless($request->user()->can('manage-content'), 403);
        $data = $request->validate(['class_level' => ['nullable', 'integer', 'in:11,12']]);
        $unit->update(['class_level' => $data['class_level'] ?? null]);

        return back()->with('status', 'Class saved.');
    }

    private function exam(Request $request): ?string
    {
        $code = $request->query('exam');

        return is_string($code) && Exam::query()->where('code', $code)->exists() ? $code : null;
    }

    private function exams(): array
    {
        return Exam::query()->orderBy('id')->get(['code', 'name'])->map(fn (Exam $e) => ['code' => $e->code, 'name' => $e->name])->all();
    }
}
