<?php

namespace App\Http\Controllers\Hq;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Topic;
use App\Services\AiMediaClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: exams and their curriculum tree. */
class ExamController extends Controller
{
    public const ANSWER_TYPES = ['single', 'multiple', 'match', 'numerical', 'integer'];

    public function index(AiMediaClient $ai): Response
    {
        $exams = Exam::query()->withCount(['subjects', 'pastPapers'])->orderBy('id')->get()->map(fn (Exam $e) => [
            'id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'description' => $e->description,
            'answer_types' => $e->answerTypes(), 'is_active' => $e->is_active,
            'subjects' => $e->subjects_count, 'past_papers' => $e->past_papers_count,
            'topics' => Topic::query()->whereHas('unit.subject', fn ($q) => $q->where('exam_id', $e->id))->count(),
            'questions' => $this->questionCounts($e),
        ]);

        return Inertia::render('hq/exams/index', ['exams' => $exams, 'ai' => $ai->status(), 'answerTypes' => self::ANSWER_TYPES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/', 'unique:exams,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'answer_types' => ['required', 'array', 'min:1'],
            'answer_types.*' => [Rule::in(self::ANSWER_TYPES)],
            'marks_correct' => ['nullable', 'numeric', 'between:0,100'],
            'marks_wrong' => ['nullable', 'numeric', 'between:-100,0'],
        ]);
        $exam = Exam::create([
            'code' => $data['code'], 'name' => $data['name'], 'description' => $data['description'] ?? null,
            'settings' => [
                'answer_types' => array_values($data['answer_types']),
                'marking' => ['correct' => $data['marks_correct'] ?? null, 'wrong' => $data['marks_wrong'] ?? null],
            ],
        ]);

        return to_route('hq.exams.show', $exam)->with('success', "{$exam->name} created. Upload its syllabus next.");
    }

    public function show(Exam $exam, AiMediaClient $ai): Response
    {
        $exam->load(['subjects.units.topics.group.topics.unit.subject.exam', 'syllabusImports']);
        $questionStats = Question::query()
            ->whereIn('topic_id', $exam->subjects->flatMap->units->flatMap->topics->pluck('id'))
            ->selectRaw('topic_id, status, count(*) as n')->groupBy('topic_id', 'status')->get()
            ->groupBy('topic_id');

        return Inertia::render('hq/exams/show', [
            'exam' => [
                'id' => $exam->id, 'code' => $exam->code, 'name' => $exam->name, 'answer_types' => $exam->answerTypes(),
                'settings' => $exam->settings,
            ],
            'ai' => $ai->status(),
            'imports' => $exam->syllabusImports->map(fn ($i) => [
                'id' => $i->id, 'name' => $i->original_name, 'status' => $i->status, 'error' => $i->error,
                'created_at' => $i->created_at?->toDateTimeString(), 'confirmed_at' => $i->confirmed_at?->toDateTimeString(),
            ]),
            'subjects' => $exam->subjects->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name,
                'units' => $s->units->map(fn ($u) => [
                    'id' => $u->id, 'label' => $u->label, 'title' => $u->title, 'section' => $u->section,
                    'topics' => $u->topics->map(fn (Topic $t) => [
                        'id' => $t->id, 'title' => $t->title,
                        'linked' => $t->group?->topics->where('id', '!=', $t->id)->map(fn ($o) => [
                            'id' => $o->id, 'exam' => $o->unit->subject->exam->name, 'title' => $o->title,
                        ])->values() ?? [],
                        'questions' => collect($questionStats->get($t->id, []))->mapWithKeys(fn ($r) => [
                            ($r->status instanceof ReviewStatus ? $r->status->value : $r->status) => (int) $r->n,
                        ]),
                    ]),
                ]),
            ]),
        ]);
    }

    private function questionCounts(Exam $exam): array
    {
        return Question::query()
            ->whereHas('topic.unit.subject', fn ($q) => $q->where('exam_id', $exam->id))
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')
            ->mapWithKeys(fn ($n, $s) => [$s => (int) $n])->all();
    }
}
