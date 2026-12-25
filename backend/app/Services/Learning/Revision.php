<?php

namespace App\Services\Learning;

use App\Models\Mistake;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Services\Identity\Phone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * Sprint 19C: the revision pack for a part of the syllabus — the chapters of one subject that share the
 * syllabus unit's section (for example "Class 11" or "Mechanics"), or the whole subject when the
 * syllabus has no sections. It gathers the cheat sheets, the student's open notebook items, the
 * most-asked question types across the part, and a part test of fresh questions from all its chapters.
 */
class Revision
{
    public function __construct(private readonly ChapterPack $chapters) {}

    /** The chapters in the same part as this one, in syllabus order. */
    public function units(Unit $unit): Collection
    {
        return Unit::query()->where('subject_id', $unit->subject_id)
            ->when($unit->section, fn ($q) => $q->where('section', $unit->section), fn ($q) => $q->whereNull('section'))
            ->orderBy('position')->get();
    }

    public function title(Unit $unit): string
    {
        return trim(($unit->subject?->name ?? '').' · '.($unit->section ?: __('packs.whole_subject')));
    }

    public function forUnit(Unit $unit, Student $student): array
    {
        $units = $this->units($unit);
        $open = Mistake::query()->where('student_id', $student->id)->where('status', 'open')->whereIn('unit_id', $units->pluck('id'))
            ->selectRaw('unit_id, count(*) as n')->groupBy('unit_id')->pluck('n', 'unit_id');
        $types = collect();
        $chapters = $units->map(function (Unit $u) use ($student, $open, &$types) {
            $topics = $u->topics()->orderBy('position')->get();
            $sheet = $this->chapters->cheatSheet($u, $topics);
            foreach ($this->chapters->pastPapers($u, $topics, $student)['types'] as $t) {
                $types->push($t + ['chapter' => $u->title]);
            }

            return ['id' => $u->id, 'title' => $u->title, 'cheat_sheet' => $sheet['ready'], 'notebook' => (int) ($open[$u->id] ?? 0)];
        })->values();
        $title = $this->title($unit);
        $test = TestAttempt::query()->where('student_id', $student->id)->where('kind', 'part')->where('title', 'Part test · '.$title)->latest('id')->first();

        return [
            'title' => $title, 'unit_id' => $unit->id,
            'chapters' => $chapters->all(),
            'notebook' => (int) $open->sum(),
            'most_asked' => $types->sortByDesc('asked')->take(8)->values()->all(),
            'pdf_url' => $chapters->contains('cheat_sheet', true) ? URL::temporarySignedRoute('units.revision.pdf', now()->addDay(), ['unit' => $unit->id, 'student' => $student->id]) : null,
            'test' => ['ready' => $this->testReady($unit), 'last' => $test ? ['id' => $test->id, 'status' => $test->status, 'score' => $test->score, 'max' => $test->max_score] : null],
        ];
    }

    /** Sprint 19E walkthrough: only offer the part test when there are enough fresh questions for it. */
    private function testReady(Unit $unit): bool
    {
        $exam = $unit->subject?->exam;
        if (! $exam) {
            return false;
        }
        try {
            $tests = app(Tests::class);

            return $tests->coverage($tests->layout(null, 'part', $exam, $unit))['ready'];
        } catch (\Throwable) {
            return false;
        }
    }

    /** All the part's cheat sheets in one PDF. */
    public function pdfData(Unit $unit, Student $student): array
    {
        return [
            'title' => $this->title($unit),
            'sheets' => $this->units($unit)->map(fn (Unit $u) => ['chapter' => $u->title] + $this->chapters->cheatSheet($u, $u->topics()->orderBy('position')->get()))
                ->filter(fn ($s) => $s['ready'])->values()->all(),
            'watermark' => Phone::mask($student->phone).' · MVA'.str_pad((string) $student->id, 6, '0', STR_PAD_LEFT),
        ];
    }
}
