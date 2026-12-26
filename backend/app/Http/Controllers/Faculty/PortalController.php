<?php

namespace App\Http\Controllers\Faculty;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\BatchFocus;
use App\Models\BatchTest;
use App\Models\BatchTrap;
use App\Models\CollegeSession;
use App\Models\CounsellorReferral;
use App\Models\Doubt;
use App\Models\Exam;
use App\Models\OmrSheet;
use App\Models\Pilot;
use App\Models\Question;
use App\Models\SessionDoubt;
use App\Models\Student;
use App\Models\StudyAlert;
use App\Models\Unit;
use App\Services\College\Batches;
use App\Services\College\BatchTests;
use App\Services\College\Effort;
use App\Services\College\Faculty;
use App\Services\College\Mentors;
use App\Services\College\QuestionOfTheDay;
use App\Services\College\Sessions;
use App\Services\Exams\ExamDays;
use App\Services\Exams\PaperTests;
use App\Services\Learning\Doubts;
use App\Services\Outcomes\EarlyWarning;
use App\Services\Pilots\Pilots;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 10B: the faculty portal for a college's lecturers. */
class PortalController extends Controller
{
    public function __construct(private readonly Faculty $faculty, private readonly BatchTests $tests) {}

    private function teach(Request $request, Batch $batch): Batch
    {
        abort_unless(Batches::teaches($request->user(), $batch) && $batch->active, 404);

        return $batch;
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $batches = $this->faculty->batches($request->user());
        if ($batches->count() === 1) {
            return redirect()->route('faculty.batch', $batches->first());
        }

        return Inertia::render('faculty/index', ['batches' => $batches->map(fn (Batch $b) => ['id' => $b->id, 'name' => $b->name, 'students' => count($b->activeStudentIds())]),
            'pilotFeedback' => app(Pilots::class)->forLecturer($request->user())]); // Sprint 15C
    }

    public function batch(Request $request, Batch $batch): Response
    {
        $this->teach($request, $batch);
        $week = CarbonImmutable::now('Asia/Kolkata')->startOfWeek()->toDateString();

        return Inertia::render('faculty/batch', [
            'batch' => ['id' => $batch->id, 'name' => $batch->name, 'college' => $batch->partner->name],
            'others' => $this->faculty->batches($request->user())->where('id', '!=', $batch->id)->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values(),
            'home' => $this->faculty->home($request->user(), $batch),
            'units' => $this->faculty->units($request->user(), $batch)->map(fn (Unit $u) => ['id' => $u->id, 'title' => $u->title, 'subject' => $u->subject?->name, 'exam_id' => $u->subject?->exam_id]),
            'exams' => Exam::query()->whereIn('id', $this->faculty->units($request->user(), $batch)->pluck('subject.exam_id')->unique())->get(['id', 'name']),
            'focus' => ($f = BatchFocus::query()->with('unit:id,title')->where('batch_id', $batch->id)->where('week_of', $week)->latest('id')->first()) ? ['title' => $f->unit?->title, 'students' => $f->students] : null,
            'trap' => BatchTrap::query()->with('question:id,stem')->where('batch_id', $batch->id)->where('week_of', $week)->first()?->question?->stem,
            'tests' => BatchTest::query()->where('batch_id', $batch->id)->latest('id')->limit(10)->get()->map(fn (BatchTest $t) => ['id' => $t->id, 'title' => $t->title, 'mode' => $t->mode,
                'state' => $t->state(), 'opens_at' => $t->opens_at->timezone('Asia/Kolkata')->format('D d M, g:i a'), 'closes_at' => $t->closes_at->timezone('Asia/Kolkata')->format('g:i a'),
                'taken' => $t->attempts()->where('status', 'submitted')->count()]),
            'sees' => array_values(Batches::sees()),
            'examDay' => app(ExamDays::class)->forBatch($batch), // Sprint 14C: totals only
            'alerts' => app(EarlyWarning::class)->openFor($batch->activeStudentIds()), // Sprint 15B
            'pilotFeedback' => app(Pilots::class)->forLecturer($request->user()), // Sprint 15C
            'doubtsWaiting' => Doubt::query()->where('lecturer_id', $request->user()->id)->where('status', 'flagged')->count(), // Sprint 20D
            'qotd' => app(QuestionOfTheDay::class)->forLecturer($request->user(), $batch), // Sprint 23A
            'sessions' => app(Sessions::class)->forLecturer($request->user(), $batch), // Sprint 23B
            'effort' => app(Effort::class)->forLecturer($batch), // Sprint 23C: private to lecturers
            'challenge' => app(Effort::class)->challenge($batch),
        ]);
    }

    /** Sprint 23B: plan a common session, a one-on-one or a live doubt session (the lecturer's own link). */
    public function storeSession(Request $request, Batch $batch, Sessions $sessions): RedirectResponse
    {
        $this->teach($request, $batch);
        $d = $request->validate([
            'kind' => ['required', Rule::in(CollegeSession::KINDS)],
            'title' => ['required', 'string', 'max:120'],
            'starts_at' => ['required', 'date', 'after:now'],
            'minutes' => ['required', 'integer', 'between:10,180'],
            'place' => ['nullable', 'string', 'max:120'],
            'link' => ['nullable', 'url:https', 'max:255'],
            'student_id' => ['nullable', 'integer'],
        ]);
        $sessions->create($request->user(), $batch, $d);

        return back()->with('success', 'Session planned. Students are told.');
    }

    public function answerSessionDoubt(Request $request, SessionDoubt $doubt, Sessions $sessions): RedirectResponse
    {
        $d = $request->validate(['answer' => ['required', 'string', 'max:2000']]);
        $sessions->answer($request->user(), $doubt, $d['answer']);

        return back()->with('success', 'Answer sent.');
    }

    public function finishSession(Request $request, CollegeSession $session, Sessions $sessions): RedirectResponse
    {
        $d = $request->validate(['status' => ['required', Rule::in(['done', 'cancelled'])], 'notes' => ['nullable', 'string', 'max:2000']]);
        $sessions->finish($request->user(), $session, $d['status'], $d['notes'] ?? null);

        return back()->with('success', $d['status'] === 'done' ? 'Marked done.' : 'Cancelled. Students are told.');
    }

    /** Sprint 23A: set the batch's question of the day (a chosen question, or MVA's suggestion). */
    public function qotd(Request $request, Batch $batch, QuestionOfTheDay $qotd): RedirectResponse
    {
        $this->teach($request, $batch);
        $d = $request->validate([
            'question_id' => ['required', 'integer', 'exists:questions,id'],
            'day' => ['required', 'date', 'after_or_equal:today'],
            'send_at' => ['required', 'date_format:H:i'],
            'reveal_at' => ['required', 'date_format:H:i'],
        ]);
        $qotd->set($request->user(), $batch, Question::query()->with('topic')->findOrFail($d['question_id']), $d['day'], $d['send_at'], $d['reveal_at']);

        return back()->with('success', 'Question of the day set.');
    }

    /** Sprint 20D: doubts the AI teacher was unsure of, from this lecturer's own students. */
    public function doubts(Request $request, Doubts $doubts): Response
    {
        return Inertia::render('faculty/doubts', ['doubts' => $doubts->forLecturer($request->user())]);
    }

    public function answerDoubt(Request $request, Doubt $doubt, Doubts $doubts): RedirectResponse
    {
        $d = $request->validate(['answer' => ['required', 'string', 'min:5', 'max:4000']]);
        $doubts->answerAsLecturer($doubt, $request->user(), trim($d['answer']));

        return back()->with('success', 'Answer sent. Your student sees it with your name.');
    }

    /** Sprint 15C: a lecturer's three-question pilot feedback. */
    public function pilotFeedback(Request $request, Pilot $pilot, Pilots $pilots): RedirectResponse
    {
        abort_unless(collect($pilots->forLecturer($request->user()))->contains('id', $pilot->id), 404);
        $d = $request->validate(['scores' => ['required', 'array'], 'scores.*' => ['integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']]);
        $pilots->feedback($pilot, 'lecturer', 'user:'.$request->user()->id, $d['scores'], $d['comment'] ?? null);

        return back()->with('success', 'Thank you for your feedback.');
    }

    /** Sprint 15B: "I checked in" on an early warning for a student of this batch. */
    public function alertDone(Request $request, Batch $batch, StudyAlert $alert, EarlyWarning $warnings): RedirectResponse
    {
        $this->teach($request, $batch);
        abort_unless(in_array($alert->student_id, $batch->activeStudentIds(), true), 404);
        $warnings->checkedIn($alert, $request->user());

        return back()->with('success', 'Thank you for checking in.');
    }

    public function student(Request $request, Batch $batch, Student $student): Response
    {
        $this->teach($request, $batch);

        return Inertia::render('faculty/student', ['batch' => ['id' => $batch->id, 'name' => $batch->name], 'student' => ['id' => $student->id] + $this->faculty->student($request->user(), $batch, $student),
            'reasons' => CounsellorReferral::REASONS]);
    }

    public function focus(Request $request, Batch $batch): RedirectResponse
    {
        $this->teach($request, $batch);
        $d = $request->validate(['unit_id' => ['required', 'integer']]);
        $f = $this->faculty->focus($request->user(), $batch, Unit::query()->findOrFail($d['unit_id']));
        Cache::forget("faculty-home:{$request->user()->id}:{$batch->id}:".Cache::get('college.settings.v', 0));

        return back()->with('success', "Focus set: it is in {$f->students} students' plans this week as \"Your lecturer suggests\".");
    }

    public function trap(Request $request, Batch $batch): RedirectResponse
    {
        $this->teach($request, $batch);
        $d = $request->validate(['question_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:300']]);
        $this->faculty->trap($request->user(), $batch, Question::query()->findOrFail($d['question_id']), $d['note'] ?? null);

        return back()->with('success', 'Trap of the week set. Gargi brings it up in tonight\'s tip for the batch.');
    }

    public function storeTest(Request $request, Batch $batch): RedirectResponse
    {
        $this->teach($request, $batch);
        $d = $request->validate([
            'kind' => ['required', 'in:chapter,mini_mock'], 'exam_id' => ['required', 'integer'], 'unit_id' => ['required_if:kind,chapter', 'nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:120'], 'opens_at' => ['required', 'date'], 'closes_at' => ['required', 'date', 'after:opens_at'],
        ]);
        // The lecturer enters India time; it is stored in UTC.
        $d['opens_at'] = CarbonImmutable::parse($d['opens_at'], 'Asia/Kolkata')->utc();
        $d['closes_at'] = CarbonImmutable::parse($d['closes_at'], 'Asia/Kolkata')->utc();
        if ($d['closes_at']->lte(now())) {
            throw ValidationException::withMessages(['closes_at' => 'Choose a closing time that is still to come.']);
        }
        $t = $this->tests->create($request->user(), $batch, $d);

        return back()->with('success', "\"{$t->title}\" set. Students see it under Tests from now and can take it in the window.");
    }

    /** Sprint 14A: a mock in the college computer lab (students join with a code; the lecturer starts it). */
    public function storeLab(Request $request, Batch $batch): RedirectResponse
    {
        $this->teach($request, $batch);
        $d = $request->validate([
            'kind' => ['required', 'in:chapter,mini_mock,mock'], 'exam_id' => ['required', 'integer'], 'unit_id' => ['required_if:kind,chapter', 'nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:120'],
        ]);
        $t = $this->tests->createLab($request->user(), $batch, $d);

        return to_route('faculty.tests.show', [$batch, $t])->with('success', "Students open Tests → Lab test and enter {$t->lab_code}. Press Start when everyone is in.");
    }

    /** Sprint 14B: a printed paper test for the batch, one paper and a named answer sheet each. */
    public function storePaper(Request $request, Batch $batch, PaperTests $papers): RedirectResponse
    {
        $this->teach($request, $batch);
        $d = $request->validate([
            'kind' => ['required', 'in:chapter,mini_mock,mock'], 'exam_id' => ['required', 'integer'], 'unit_id' => ['required_if:kind,chapter', 'nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:120'],
        ]);
        $t = $papers->createForBatch($request->user(), $batch, $d);

        return to_route('faculty.tests.show', [$batch, $t])->with('success', 'Print the question paper and the answer sheets. After the test, photograph the sheets here.');
    }

    public function paperPdf(Request $request, Batch $batch, BatchTest $test, PaperTests $papers): HttpResponse
    {
        $this->paperTest($request, $batch, $test);

        return response($papers->questionPaperPdf($test->title, $test->paper), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="question-paper.pdf"']);
    }

    public function sheetsPdf(Request $request, Batch $batch, BatchTest $test, PaperTests $papers): HttpResponse
    {
        $this->paperTest($request, $batch, $test);
        $sheets = OmrSheet::query()->where('batch_test_id', $test->id)->where('status', '!=', 'done')->get();

        return response($papers->sheetsPdf($sheets, $test->title), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="answer-sheets.pdf"']);
    }

    public function scan(Request $request, Batch $batch, BatchTest $test, PaperTests $papers): RedirectResponse
    {
        $this->paperTest($request, $batch, $test);
        $request->validate(['photos' => ['required', 'array', 'max:80'], 'photos.*' => ['image', 'max:15360']]);
        $out = $papers->scanForBatch($test, $request->file('photos'));
        $read = collect($out)->where('ok', true)->count();

        return back()->with('success', "Read {$read} of ".count($out).' sheets. Check each one below, then confirm.')->with('scan', $out);
    }

    public function confirmSheet(Request $request, Batch $batch, BatchTest $test, OmrSheet $sheet, PaperTests $papers): RedirectResponse
    {
        $this->paperTest($request, $batch, $test);
        $d = $request->validate(['answers' => ['present', 'array']]);
        $papers->confirmForBatch($test, $sheet, $d['answers']);

        return back()->with('success', 'Marked. The student sees the result and what to fix next.');
    }

    private function paperTest(Request $request, Batch $batch, BatchTest $test): void
    {
        $this->teach($request, $batch);
        abort_unless($test->batch_id === $batch->id && $test->mode === 'paper', 404);
    }

    public function startLab(Request $request, Batch $batch, BatchTest $test): RedirectResponse
    {
        $this->teach($request, $batch);
        abort_unless($test->batch_id === $batch->id, 404);
        $this->tests->startLab($request->user(), $test);

        return back()->with('success', 'Started. Everyone finishes at the same time.');
    }

    public function results(Request $request, Batch $batch, BatchTest $test): Response
    {
        $this->teach($request, $batch);
        abort_unless($test->batch_id === $batch->id, 404);

        return Inertia::render('faculty/test', [
            'batch' => ['id' => $batch->id, 'name' => $batch->name],
            'results' => $this->tests->results($test),
            'test' => $this->tests->summary($test) + ['code' => $test->lab_code],
            'sheets' => $test->mode === 'paper' ? app(PaperTests::class)->sheets($test) : null,
            'scan' => session('scan'),
        ]);
    }

    /** Sprint 10C: "Talk to the counsellor" from a lecturer (a reason category only). */
    public function refer(Request $request, Batch $batch, Student $student): RedirectResponse
    {
        $this->teach($request, $batch);
        abort_unless(in_array($student->id, $batch->activeStudentIds(), true), 404);
        $d = $request->validate(['reason' => ['required', 'string']]);
        Mentors::refer($request->user(), $student, $d['reason'], 'lecturer');

        return back()->with('success', 'The counsellor team has been told. They reach out to the student; you will not see what is said.');
    }
}
