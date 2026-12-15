<?php

namespace App\Services\Exams;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\BatchStudent;
use App\Models\BatchTest;
use App\Models\Exam;
use App\Models\OmrSheet;
use App\Models\Question;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Models\User;
use App\Services\AiMediaClient;
use App\Services\College\Faculty;
use App\Services\Learning\Tests;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Paper tests with OMR answer sheets (Sprint 14B).
 *
 * A student prints the question paper and an MVA answer sheet (or a lecturer prints them for the
 * class), writes the test on paper, then photographs the sheet. The AI service reads the sheet's
 * code and every bubble; anything doubtful (two marks for one question, a faint mark) is shown
 * for a yes/no and never guessed. Confirming submits the test, and the result joins the same
 * analysis as an online test, plus the bubbling mistakes.
 */
class PaperTests
{
    public const SINGLE = ['single'];

    public function __construct(private readonly Tests $tests, private readonly AiMediaClient $ai) {}

    // ---------------------------------------------------------------- a student on their own

    public function startForStudent(Student $student, string $kind, Exam $exam, ?Unit $unit = null, bool $fresh = false): TestAttempt
    {
        $open = $fresh ? null : TestAttempt::query()->where('student_id', $student->id)->where('status', 'in_progress')->where('kind', $kind)->where('exam_id', $exam->id)
            ->where('paper->mode', 'omr')->when($unit, fn ($q) => $q->where('unit_id', $unit->id))->latest('id')->first();
        if ($open) {
            return $open;
        }
        $attempt = $this->tests->start($student, $kind, $exam, $unit, null, $fresh);
        // The student keeps time on paper; the attempt stays open for a week to photograph the sheet.
        $attempt->update(['paper' => $attempt->paper + ['mode' => 'omr'], 'deadline_at' => now()->addDays(7)]);
        OmrSheet::create(['code' => OmrSheet::newCode(), 'student_id' => $student->id, 'test_attempt_id' => $attempt->id, 'questions' => $attempt->responses()->count()]);

        return $attempt;
    }

    /** The paper and sheet links, and what still has to be done. */
    public function status(TestAttempt $a): array
    {
        $sheet = OmrSheet::query()->where('test_attempt_id', $a->id)->first();

        return [
            'id' => $a->id, 'title' => $a->title, 'status' => $a->status, 'minutes' => $a->minutes, 'marking' => $a->paper['marking'],
            'questions' => $a->responses()->count(), 'sheet' => $sheet ? ['code' => $sheet->code, 'status' => $sheet->status] : null,
            'paper_url' => \URL::temporarySignedRoute('api.paper.questions', now()->addDays(7), ['attempt' => $a->id]),
            'sheet_url' => \URL::temporarySignedRoute('api.paper.sheet', now()->addDays(7), ['attempt' => $a->id]),
            'read' => $sheet?->status === 'read' ? $this->forConfirm($sheet, $this->paperOf($a)) : null,
        ];
    }

    /** The question paper as a printable PDF (never the answers). */
    public function questionPaperPdf(string $title, array $paper, ?string $name = null): string
    {
        $ids = collect($paper['sections'])->flatMap(fn ($s) => $s['question_ids']);
        $questions = Question::query()->whereIn('id', $ids)->get()->keyBy('id');
        $n = 0;
        $sections = collect($paper['sections'])->map(fn ($s) => [
            'label' => $s['label'],
            'questions' => collect($s['question_ids'])->map(function ($id) use ($questions, &$n) {
                $q = $questions[$id];

                return ['n' => ++$n, 'stem' => $q->stem, 'answer_type' => $q->answer_type, 'options' => collect($q->options ?? [])->map(fn ($o) => ['label' => $o['label'], 'text' => $o['text']])->all()];
            })->all(),
        ])->all();

        return Pdf::loadView('exams.paper', ['title' => $title, 'name' => $name, 'minutes' => $paper['minutes'] ?? null, 'marking' => $paper['marking'], 'sections' => $sections])
            ->setPaper('a4')->output();
    }

    /** @param Collection<int, OmrSheet> $sheets */
    public function sheetsPdf(Collection $sheets, string $title): string
    {
        $sheets->loadMissing('student:id,name');

        return $this->ai->omrSheets($sheets->map(fn (OmrSheet $s) => [
            'code' => $s->code, 'title' => Str::limit($title, 80, ''), 'name' => Str::limit((string) $s->student?->name, 55, ''), 'questions' => $s->questions,
        ])->values()->all());
    }

    // ---------------------------------------------------------------- reading a photo

    /**
     * Reads a photo of a sheet. With $expected, the photo must be that sheet; with $batchTest, it is
     * matched to the student's sheet in that class test by the code in its strip.
     */
    public function read(UploadedFile $photo, ?OmrSheet $expected = null, ?BatchTest $batchTest = null): OmrSheet
    {
        $path = $photo->storeAs('omr', Str::uuid().'.'.(strtolower($photo->getClientOriginalExtension()) ?: 'jpg'), 'local');
        try {
            $r = $this->ai->omrRead($path, $expected?->questions ?? (int) ($batchTest?->paper['count'] ?? 180));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['photo' => 'The sheet could not be read right now. Try again in a minute.']);
        }
        if (! ($r['ok'] ?? false)) {
            throw ValidationException::withMessages(['photo' => $r['problem'] ?? 'The sheet could not be read. Photograph it flat, in good light.']);
        }
        $sheet = OmrSheet::query()->where('code', (int) $r['code'])->first();
        if (! $sheet || ($expected && $sheet->id !== $expected->id) || ($batchTest && $sheet->batch_test_id !== $batchTest->id)) {
            throw ValidationException::withMessages(['photo' => 'This is a different answer sheet (sheet '.$r['code'].'). Use the sheet printed for this test.']);
        }
        if ($sheet->status === 'done') {
            throw ValidationException::withMessages(['photo' => 'This sheet has already been marked.']);
        }
        $sheet->update(['status' => 'read', 'read' => array_slice($r['marks'], 0, $sheet->questions), 'photo_path' => $path, 'read_at' => now()]);

        return $sheet;
    }

    private function paperOf(TestAttempt|BatchTest $from): array
    {
        return $from->paper;
    }

    /**
     * What the student (or lecturer) confirms: each question's reading, doubts first, and the
     * questions that need a number typed (numerical answers are not bubbled).
     */
    public function forConfirm(OmrSheet $sheet, array $paper): array
    {
        $ids = collect($paper['sections'])->flatMap(fn ($s) => $s['question_ids'])->values();
        $types = Question::query()->whereIn('id', $ids)->pluck('answer_type', 'id');
        $read = collect($sheet->read ?? [])->keyBy('question');

        return $ids->map(function ($id, $i) use ($types, $read) {
            $m = $read[$i + 1] ?? ['marked' => [], 'doubt' => null];
            $numeric = in_array($types[$id] ?? 'single', ['numerical', 'integer'], true);
            $multiple = ($types[$id] ?? 'single') === 'multiple';

            return [
                'position' => $i + 1, 'answer_type' => $types[$id] ?? 'single',
                'read' => $numeric ? null : ($multiple ? $m['marked'] : ($m['doubt'] === 'two_marks' ? null : ($m['marked'][0] ?? null))),
                'marked' => $m['marked'], 'doubt' => $numeric ? 'type_number' : ($multiple && $m['doubt'] === 'two_marks' ? null : $m['doubt']),
            ];
        })->all();
    }

    /**
     * Confirms the answers and submits the test. $answers: position => "B", ["A","C"], a number or null.
     * Bubbling mistakes are kept for the analysis.
     */
    public function confirm(OmrSheet $sheet, TestAttempt $a, array $answers): TestAttempt
    {
        if ($sheet->status !== 'read') {
            throw ValidationException::withMessages(['answers' => 'Photograph the answer sheet first.']);
        }
        $rows = $a->responses()->with('question:id,answer_type,options')->orderBy('position')->get();
        $responses = $rows->map(function ($r) use ($answers) {
            $v = $answers[$r->position] ?? $answers[(string) $r->position] ?? null;
            $labels = collect($r->question->options ?? [])->pluck('label')->all();
            if (in_array($r->question->answer_type, ['numerical', 'integer'], true)) {
                $v = is_numeric($v) ? (float) $v : null;
            } elseif ($r->question->answer_type === 'multiple') {
                $v = array_values(array_intersect((array) $v, $labels)) ?: null;
            } else {
                $v = is_string($v) && in_array($v, $labels, true) ? $v : null;
            }

            return ['question_id' => $r->question_id, 'answer' => $v, 'visited' => true, 'seconds' => 0];
        })->all();
        $doubts = collect($sheet->read ?? [])->countBy(fn ($m) => $m['doubt'] ?? 'none');
        $a->update(['paper' => $a->paper + ['mode' => 'omr', 'slips' => ['two_marks' => (int) ($doubts['two_marks'] ?? 0), 'faint' => (int) ($doubts['faint'] ?? 0)]]]);
        $done = $this->tests->submit($a, $responses);
        $sheet->update(['status' => 'done', 'test_attempt_id' => $a->id]);

        return $done;
    }

    // ---------------------------------------------------------------- a class paper test

    /** One paper for the whole batch, a named answer sheet for every student in it. */
    public function createForBatch(User $faculty, Batch $batch, array $d): BatchTest
    {
        $exam = Exam::query()->findOrFail($d['exam_id']);
        $unit = $d['kind'] === 'chapter' ? Unit::query()->findOrFail($d['unit_id']) : null;
        if ($unit && ! app(Faculty::class)->units($faculty, $batch)->contains('id', $unit->id)) {
            throw ValidationException::withMessages(['unit_id' => 'Choose a chapter you teach in this batch.']);
        }
        $paper = $this->tests->sharedPaper($d['kind'], $exam, $unit);
        $students = $batch->activeStudentIds();
        if ($students === []) {
            throw ValidationException::withMessages(['kind' => 'No students have joined this batch yet.']);
        }
        $t = BatchTest::query()->create([
            'batch_id' => $batch->id, 'kind' => $d['kind'], 'mode' => 'paper', 'exam_id' => $exam->id, 'unit_id' => $unit?->id,
            'title' => ($d['title'] ?? null) ?: ($unit ? "Paper test: {$unit->title}" : ($d['kind'] === 'mock' ? "Paper full mock ({$exam->name})" : "Paper mini mock ({$exam->name})")),
            'opens_at' => now(), 'closes_at' => now()->addDays(14), 'minutes' => $paper['minutes'], 'paper' => $paper, 'created_by' => $faculty->id,
        ]);
        foreach ($students as $sid) {
            OmrSheet::create(['code' => OmrSheet::newCode(), 'student_id' => $sid, 'batch_test_id' => $t->id, 'questions' => $paper['count']]);
        }
        AuditLog::record('batch.paper_set', $t, ['sheets' => count($students)], 'user', $faculty->id);

        return $t;
    }

    /** Several photos at once: each is matched to its student's sheet by the code. @return list<array{file:string, ok:bool, name?:string, doubts?:int, problem?:string}> */
    public function scanForBatch(BatchTest $t, array $photos): array
    {
        $out = [];
        foreach ($photos as $photo) {
            try {
                $sheet = $this->read($photo, null, $t);
                $out[] = ['file' => $photo->getClientOriginalName(), 'ok' => true, 'name' => $sheet->student?->name,
                    'doubts' => collect($sheet->read)->whereNotNull('doubt')->count()];
            } catch (ValidationException $e) {
                $out[] = ['file' => $photo->getClientOriginalName(), 'ok' => false, 'problem' => collect($e->errors())->flatten()->first()];
            }
        }

        return $out;
    }

    /** The lecturer confirms a student's sheet: their attempt is created on the class paper and marked. */
    public function confirmForBatch(BatchTest $t, OmrSheet $sheet, array $answers): TestAttempt
    {
        abort_unless($sheet->batch_test_id === $t->id, 404);
        abort_unless(BatchStudent::query()->where('student_id', $sheet->student_id)->where('batch_id', $t->batch_id)->where('status', 'active')->exists(), 404);
        $student = Student::query()->findOrFail($sheet->student_id);
        $attempt = $sheet->test_attempt_id ? TestAttempt::query()->findOrFail($sheet->test_attempt_id)
            : $this->tests->startFixed($student, $t->kind, $t->exam, $t->unit, $t->paper, ['mode' => 'omr']);
        $attempt->update(['batch_test_id' => $t->id]);

        return $this->confirm($sheet, $attempt, $answers);
    }

    /** The lecturer's view of every sheet in a class paper test. */
    public function sheets(BatchTest $t): array
    {
        return OmrSheet::query()->with('student:id,name')->where('batch_test_id', $t->id)->get()
            ->sortBy(fn ($s) => [$s->status === 'read' ? 0 : ($s->status === 'printed' ? 1 : 2), $s->student?->name])->values()
            ->map(fn (OmrSheet $s) => ['id' => $s->id, 'name' => $s->student?->name, 'code' => $s->code, 'status' => $s->status,
                'confirm' => $s->status === 'read' ? $this->forConfirm($s, $t->paper) : null])->all();
    }
}
