<?php

namespace App\Services\Learning;

use App\Models\AppSetting;
use App\Models\Exam;
use App\Models\PlanTask;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\QuestionTemplate;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TestAttempt;
use App\Models\TestResponse;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\Content\Publishing;
use App\Services\Content\Templates;
use App\Services\Exams\Marking;
use App\Support\Levels;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tests and mocks (Sprint 6).
 *
 * - Four kinds, all from one exam blueprint (no screens made for one exam): a chapter test, a
 *   weekly test of the week's chapters plus older ones due for revision, a mini mock (a quarter
 *   of the paper) and a full mock in the real pattern (NEET 45/45/90; JEE Main 20 + 5 per subject).
 * - Coverage gate: a paper is only built when the live question bank covers every part of it.
 *   Otherwise the student is told it is being prepared and HQ sees exactly what is short.
 * - Questions the student has not seen come first; levels follow a mix (mocks) or the student's
 *   level in the chapter (chapter tests); chapters and question types are spread out.
 * - Answers are saved as the student goes and on submit, so a dropped signal loses nothing. A
 *   paper submitted after its time (offline) is still marked, and noted as late.
 * - Marking is the exam's (+4 / −1). Marks are shown, compared only with the student's own past.
 *   There is no rank. Analysis is ready the moment the student submits.
 */
class Tests
{
    public const KINDS = ['chapter', 'topic', 'part', 'weekly', 'mini_mock', 'mock'];

    public const TRACK_EXAM = ['neet' => 'neet-ug', 'jee' => 'jee-main'];

    /** Sprint 21B: the exams of each path (JEE students take JEE Main and JEE Advanced). */
    public const TRACK_EXAMS = ['neet' => ['neet-ug'], 'jee' => ['jee-main', 'jee-advanced']];

    /** Sprint 17C: the student's readiness while a paper is being made (null: no shift). */
    private ?int $readiness = null;

    public function __construct(private Mistakes $mistakes) {}

    /**
     * The exam's pattern. Sprint 21B: an exam with two papers (JEE Advanced) keeps them under
     * "papers"; this returns one paper's view (Paper 1 unless asked), with "paper" and "papers" set.
     */
    public function blueprint(Exam $exam, ?int $paper = null): ?array
    {
        $raw = $this->rawBlueprint($exam);
        if (! $raw || empty($raw['papers'])) {
            return $raw;
        }
        $papers = array_map('intval', array_keys($raw['papers']));
        $p = in_array($paper, $papers, true) ? $paper : $papers[0];

        return array_merge(collect($raw)->except('papers')->all(), $raw['papers'][$p], ['paper' => $p, 'papers' => $papers]);
    }

    /** The pattern as stored (HQ's saved copy, else the config file). */
    public function rawBlueprint(Exam $exam): ?array
    {
        $saved = (array) AppSetting::get('tests.blueprints', []);

        return $saved[$exam->code] ?? config("tests.blueprints.{$exam->code}");
    }

    public function plan(): array
    {
        return array_replace_recursive(config('tests.plan'), (array) AppSetting::get('tests.plan', []));
    }

    /** The exams of the student's path(s) that have a blueprint. */
    public function exams(Student $student): Collection
    {
        $codes = collect($student->profile?->tracks() ?? [])->flatMap(fn ($t) => self::TRACK_EXAMS[$t] ?? [])->filter();

        // Sprint 25F: in the student's own order (NEET first for "both", then JEE Main, then Advanced), the same everywhere.
        return Exam::query()->whereIn('code', $codes)->get()->filter(fn (Exam $e) => $this->blueprint($e) !== null)
            ->sortBy(fn (Exam $e) => $codes->search($e->code))->values();
    }

    /** Chapters of a blueprint section: the exam's subjects with that name (or an alias). */
    /**
     * Sprint 25A: chapters per section are asked many times in one listing (and by the skill
     * score); kept for 60 seconds in this process. Chapters change only with a syllabus import.
     */
    private static array $sectionMemo = [];

    public function sectionUnits(Exam $exam, array $section): Collection
    {
        $memoKey = $exam->id.'|'.json_encode([$section['subject'], $section['aliases'] ?? [], $this->rawBlueprint($exam)['units_from'] ?? null]);
        $hit = self::$sectionMemo[$memoKey] ?? null;
        if ($hit === null || $hit[1] < microtime(true) || app()->runningUnitTests()) {
            $hit = self::$sectionMemo[$memoKey] = [$this->findSectionUnits($exam, $section), microtime(true) + 60];
        }

        return $hit[0];
    }

    private function findSectionUnits(Exam $exam, array $section): Collection
    {
        $names = collect([$section['subject'], ...($section['aliases'] ?? [])])->map(fn ($n) => mb_strtolower($n));
        // Sprint 21B: JEE Advanced draws on the JEE Main chapters (one syllabus, two exams).
        $from = $this->rawBlueprint($exam)['units_from'] ?? null;
        $examId = $from ? (Exam::query()->where('code', $from)->value('id') ?? $exam->id) : $exam->id;
        $subjects = Subject::query()->where('exam_id', $examId)->get()->filter(fn (Subject $s) => $names->contains(mb_strtolower($s->name)))->pluck('id');

        return Unit::query()->whereIn('subject_id', $subjects)->orderBy('position')->pluck('id');
    }

    /**
     * The parts of a paper: label, answer formats, how many questions and which chapters they
     * come from. Throws 409 when a kind cannot be built for this student yet.
     *
     * @return array{title: string, minutes: int, marking: array, parts: array<int, array{label: string, subject: string, types: array, count: int, units: array}>}
     */
    public function layout(?Student $student, string $kind, Exam $exam, ?Unit $unit = null, ?Topic $topic = null, ?int $paper = null): array
    {
        $bp = $this->blueprint($exam, $paper);
        $plan = $this->plan();
        $parts = [];
        if ($kind === 'mock' || $kind === 'mini_mock') {
            $scale = (float) $plan[$kind]['scale'];
            foreach ($bp['sections'] as $section) {
                $units = $this->sectionUnits($exam, $section)->all();
                foreach ($section['parts'] as $part) {
                    $count = max(1, (int) round($part['count'] * $scale));
                    if (! empty($part['passage'])) {
                        // Sprint 21B: question stems come whole (two questions per passage).
                        $per = (int) ($part['per_passage'] ?? 2);
                        $count = max($per, (int) (round($count / $per) * $per));
                    }
                    $parts[] = ['label' => $part['label'], 'subject' => $section['subject'], 'types' => $part['types'], 'count' => $count, 'units' => $units]
                        + array_filter(['marking' => $part['marking'] ?? null, 'instructions' => $part['instructions'] ?? null,
                            'passage' => $part['passage'] ?? null, 'per_passage' => $part['per_passage'] ?? null]);
                }
            }

            return [
                'title' => ($kind === 'mock' ? 'Full mock' : 'Mini mock').' · '.$bp['name'].(isset($bp['paper']) ? ' · Paper '.$bp['paper'] : ''),
                'minutes' => max(10, (int) round($bp['minutes'] * $scale)),
                'marking' => $bp['marking'],
                'parts' => $parts,
            ];
        }

        if ($kind === 'part') {
            // Sprint 19C: thirty fresh questions across the chapters of a revision pack.
            if (! $unit) {
                throw ValidationException::withMessages(['unit_id' => 'Choose a chapter of the part.']);
            }
            $revision = app(Revision::class);
            $units = $revision->units($unit)->pluck('id')->all();

            return [
                'title' => 'Part test · '.$revision->title($unit),
                'minutes' => (int) $plan['part']['minutes'],
                'marking' => $bp['marking'],
                'parts' => $this->split($this->sectionFor($exam, $unit), (int) $plan['part']['questions'], $units, $revision->title($unit)),
            ];
        }

        if ($kind === 'topic') {
            // Sprint 19A: ten fresh questions from one topic, at the student's level for the chapter.
            if (! $topic) {
                throw ValidationException::withMessages(['topic_id' => 'Choose a topic for the test.']);
            }
            $unit = $topic->unit;
            $parts = $this->split($this->sectionFor($exam, $unit), (int) $plan['topic']['questions'], [$unit->id], $topic->title);

            return [
                'title' => 'Topic test · '.$topic->title,
                'minutes' => (int) $plan['topic']['minutes'],
                'marking' => $bp['marking'],
                'parts' => array_map(fn ($p) => $p + ['topics' => [$topic->id]], $parts),
            ];
        }

        if ($kind === 'chapter') {
            if (! $unit) {
                throw ValidationException::withMessages(['unit_id' => 'Choose a chapter for the test.']);
            }
            $section = $this->sectionFor($exam, $unit);

            return [
                'title' => 'Chapter test · '.$unit->title,
                'minutes' => (int) $plan['chapter']['minutes'],
                'marking' => $bp['marking'],
                'parts' => $this->split($section, (int) $plan['chapter']['questions'], [$unit->id], $unit->title),
            ];
        }

        // Weekly: chapters worked on in the last 7 days, plus up to two older ones due for revision.
        abort_unless($student !== null, 422);
        $recent = $this->recentUnits($student, 7);
        $older = $this->recentUnits($student, 60)->diff($recent)->take(2);
        $units = $recent->concat($older)->unique()->values();
        $examUnits = collect($bp['sections'])->flatMap(fn ($s) => $this->sectionUnits($exam, $s));
        $units = $units->intersect($examUnits)->values();
        if ($units->isEmpty()) {
            throw new HttpResponseException(response()->json([
                'message' => 'Your weekly test opens after your first week of lessons and practice.',
                'code' => 'weekly_not_ready',
            ], 409));
        }
        $bySection = collect($bp['sections'])->map(fn ($s) => ['section' => $s, 'units' => $units->intersect($this->sectionUnits($exam, $s))->values()->all()])
            ->filter(fn ($x) => $x['units'] !== [])->values();
        $total = (int) $plan['weekly']['questions'];
        $weights = $bySection->map(fn ($x) => count($x['units']));
        foreach ($bySection as $i => $x) {
            $n = max(1, (int) round($total * $weights[$i] / $weights->sum()));
            array_push($parts, ...$this->split($x['section'], $n, $x['units'], $x['section']['subject']));
        }

        return ['title' => 'Weekly test · '.$bp['name'], 'minutes' => (int) $plan['weekly']['minutes'], 'marking' => $bp['marking'], 'parts' => $parts];
    }

    /** Sprint 21A: the marking rule for every question of a paper (a section's own rule, else the paper's). */
    public static function rules(array $paper): array
    {
        $out = [];
        foreach ($paper['sections'] ?? [] as $s) {
            $rule = Marking::rule($paper['marking'] ?? [], $s['marking'] ?? null);
            foreach ($s['question_ids'] as $id) {
                $out[$id] = $rule;
            }
        }

        return $out;
    }

    /** The highest possible score: every question right under its section's rule. */
    public static function maxScore(array $sections, array $marking): int
    {
        return (int) collect($sections)->sum(fn ($s) => count($s['question_ids']) * (int) Marking::rule($marking, $s['marking'] ?? null)['right']);
    }

    /** A short name for a part's answer formats ("choice", "one or more", "matching", "numerical"). */
    public static function formatName(array $types): string
    {
        return match (true) {
            in_array('multiple', $types, true) => 'one or more',
            in_array('match', $types, true) => 'matching',
            in_array('single', $types, true) => 'choice',
            default => 'numerical',
        };
    }

    /** Splits a number of questions between a section's answer formats in the exam's ratio. */
    private function split(array $section, int $count, array $units, string $label): array
    {
        $total = array_sum(array_column($section['parts'], 'count'));
        $out = [];
        $left = $count;
        foreach ($section['parts'] as $i => $part) {
            $n = $i === count($section['parts']) - 1 ? $left : (int) round($count * $part['count'] / $total);
            $left -= $n;
            if ($n > 0) {
                $out[] = ['label' => count($section['parts']) > 1 ? $label.' · '.self::formatName($part['types']) : $label,
                    'subject' => $section['subject'], 'types' => $part['types'], 'count' => $n, 'units' => $units, 'marking' => $part['marking'] ?? null];
            }
        }

        return $out;
    }

    private function sectionFor(Exam $exam, Unit $unit): array
    {
        foreach ($this->blueprint($exam)['sections'] as $section) {
            if ($this->sectionUnits($exam, $section)->contains($unit->id)) {
                return $section;
            }
        }
        throw ValidationException::withMessages(['unit_id' => 'This chapter is not part of this exam.']);
    }

    private function recentUnits(Student $student, int $days): Collection
    {
        $since = now()->subDays($days);

        return PracticeSession::query()->where('student_id', $student->id)->whereNotNull('unit_id')->where('created_at', '>=', $since)->pluck('unit_id')
            ->merge(PlanTask::query()->where('student_id', $student->id)->where('status', 'done')->where('done_at', '>=', $since)->whereNotNull('unit_id')->pluck('unit_id'))
            ->unique()->values();
    }

    /** Live questions available for each part, and whether the paper can be built. */
    public function coverage(array $layout): array
    {
        $parts = collect($layout['parts'])->map(fn ($p) => ['label' => $p['label'], 'need' => $p['count'], 'have' => empty($p['passage']) ? $this->pool($p)->count()
            : $this->pool($p)->groupBy('passage_id')->filter(fn ($g) => $g->count() >= (int) ($p['per_passage'] ?? 2))->count() * (int) ($p['per_passage'] ?? 2)]);

        return ['ready' => $parts->every(fn ($p) => $p['have'] >= $p['need']), 'parts' => $parts->all()];
    }

    private function pool(array $part): Collection
    {
        return Question::query()->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->whereIn('topics.unit_id', $part['units'])->whereIn('questions.answer_type', $part['types'])
            // Sprint 21B: passage questions only come with their passage, in a passage part.
            ->when(! empty($part['passage']), fn ($q) => $q->whereNotNull('questions.passage_id'), fn ($q) => $q->whereNull('questions.passage_id'))
            ->when(isset($part['topics']), fn ($q) => $q->whereIn('questions.topic_id', $part['topics']))
            ->tap(fn ($q) => Publishing::questions($q))
            ->get(['questions.id', 'questions.level', 'questions.pattern_id', 'questions.family_key', 'questions.passage_id', 'topics.unit_id as unit_id']);
    }

    /** Starts a test, or resumes the one in progress of the same kind. */
    public function start(Student $student, string $kind, Exam $exam, ?Unit $unit = null, ?PlanTask $task = null, bool $fresh = false, ?Topic $topic = null, ?int $paper = null): TestAttempt
    {
        $paper = in_array($kind, ['mock', 'mini_mock'], true) ? ($this->blueprint($exam, $paper)['paper'] ?? null) : null;
        if ($kind === 'topic') {
            $unit = $topic?->unit;
        }
        abort_unless($this->exams($student)->contains('id', $exam->id), 422, 'Choose this exam in your profile first.');
        $open = $fresh ? null : TestAttempt::query()->where('student_id', $student->id)->where('status', 'in_progress')->where('kind', $kind)->where('exam_id', $exam->id)
            ->when($kind === 'chapter', fn ($q) => $q->where('unit_id', $unit?->id))
            ->when($kind === 'topic', fn ($q) => $q->where('topic_id', $topic?->id))
            ->when($kind === 'part' && $unit, fn ($q) => $q->where('title', 'Part test · '.app(Revision::class)->title($unit)))
            ->when($paper, fn ($q) => $q->where('title', 'like', '% · Paper '.$paper))->latest('id')->first();
        if ($open) {
            return $open;
        }
        $layout = $this->layout($student, $kind, $exam, $unit, $topic, $paper);
        $coverage = $this->coverage($layout);
        if (! $coverage['ready']) {
            throw new HttpResponseException(response()->json([
                'message' => 'This test is being prepared by our teachers. Practise for now and try it again soon.',
                'code' => 'not_enough_questions',
                'coverage' => $coverage['parts'],
            ], 409));
        }

        // Sprint 17C: mocks start at real exam difficulty and go slightly above it as readiness grows.
        $this->readiness = in_array($kind, ['chapter', 'topic', 'part'], true) ? null : app(Skills::class)->forExam($student, $exam)['readiness'];
        $sections = [];
        $taken = [];
        foreach ($layout['parts'] as $part) {
            $ids = $this->pick($student, $part, $kind, $taken);
            $taken = [...$taken, ...$ids];
            $sections[] = ['label' => $part['label'], 'subject' => $part['subject'], 'types' => $part['types'], 'question_ids' => $ids]
                + array_filter(['marking' => $part['marking'] ?? null, 'instructions' => $part['instructions'] ?? null]);
        }
        $marking = $layout['marking'];

        return DB::transaction(function () use ($student, $kind, $exam, $unit, $task, $layout, $sections, $marking, $taken, $topic) {
            $attempt = TestAttempt::create([
                'student_id' => $student->id, 'status' => 'in_progress', 'exam_id' => $exam->id, 'kind' => $kind, 'unit_id' => $unit?->id, 'topic_id' => $topic?->id, 'plan_task_id' => $task?->id,
                'title' => $layout['title'], 'paper' => ['sections' => $sections, 'marking' => $marking], 'minutes' => $layout['minutes'],
                'started_at' => now(), 'deadline_at' => now()->addMinutes($layout['minutes']), 'max_score' => self::maxScore($sections, $marking),
            ]);
            foreach ($taken as $i => $qid) {
                TestResponse::create(['test_attempt_id' => $attempt->id, 'question_id' => $qid, 'position' => $i + 1]);
            }

            return $attempt;
        });
    }

    /**
     * Sprint 14B: one paper for a whole class (a printed paper test). The same rules as a
     * student's own paper, without a student's history.
     *
     * @return array{sections: list<array>, marking: array, minutes: int, title: string, count: int}
     */
    public function sharedPaper(string $kind, Exam $exam, ?Unit $unit = null, array $exclude = []): array
    {
        $layout = $this->layout(null, $kind, $exam, $unit);
        if (! $this->coverage($layout)['ready']) {
            throw ValidationException::withMessages(['kind' => 'There are not enough checked questions for this paper yet. Try a chapter test or a mini mock.']);
        }
        $sections = [];
        $taken = $exclude; // Sprint 15C: the endline check uses none of the baseline's questions
        foreach ($layout['parts'] as $part) {
            $ids = $this->pick(null, $part, $kind, $taken);
            $taken = [...$taken, ...$ids];
            $sections[] = ['label' => $part['label'], 'subject' => $part['subject'], 'types' => $part['types'], 'question_ids' => $ids]
                + array_filter(['marking' => $part['marking'] ?? null, 'instructions' => $part['instructions'] ?? null]);
        }

        return ['sections' => $sections, 'marking' => $layout['marking'], 'minutes' => $layout['minutes'], 'title' => $layout['title'], 'count' => count($taken) - count($exclude)];
    }

    /** Sprint 14B: a student's attempt on a paper fixed in advance (a class paper test). */
    public function startFixed(Student $student, string $kind, Exam $exam, ?Unit $unit, array $paper, array $extra = []): TestAttempt
    {
        return DB::transaction(function () use ($student, $kind, $exam, $unit, $paper, $extra) {
            $ids = collect($paper['sections'])->flatMap(fn ($s) => $s['question_ids'])->values()->all();
            $attempt = TestAttempt::create([
                'student_id' => $student->id, 'status' => 'in_progress', 'exam_id' => $exam->id, 'kind' => $kind, 'unit_id' => $unit?->id,
                'title' => $paper['title'], 'paper' => ['sections' => $paper['sections'], 'marking' => $paper['marking']] + $extra, 'minutes' => $paper['minutes'],
                'started_at' => now(), 'deadline_at' => now()->addDays(7), 'max_score' => self::maxScore($paper['sections'], $paper['marking']),
            ]);
            foreach ($ids as $i => $qid) {
                TestResponse::create(['test_attempt_id' => $attempt->id, 'question_id' => $qid, 'position' => $i + 1]);
            }

            return $attempt;
        });
    }

    /**
     * Picks questions for one part: unseen first, the level mix (mocks) or around the student's
     * level (chapter tests), spread over chapters and question types.
     */
    private function pick(?Student $student, array $part, string $kind, array $exclude): array
    {
        if (! empty($part['passage'])) {
            return $this->pickPassages($student, $part, $exclude);
        }
        $sid = $student?->id ?? 0; // no student: a shared class paper (Sprint 14B)
        $pool = $this->freshPool($student, $part, $exclude);
        $targets = $this->targetLevels($student, $part, $kind);
        // Sprint 17C: a short pool is filled with fresh template variants made on the spot (free, answers exact),
        // then with unseen questions from the subject's other chapters. A scored paper never repeats.
        if ($student && $pool->count() < count($targets)) {
            $this->fillWithVariants($part, count($targets) - $pool->count(), $targets);
            $pool = $this->freshPool($student, $part, $exclude);
            if ($pool->count() < count($targets)) {
                $neighbours = $this->neighbourUnits($part['units']);
                if ($neighbours) {
                    $pool = $pool->concat($this->freshPool($student, ['units' => $neighbours] + $part, $exclude))->unique('id')->values();
                }
                if ($pool->count() < count($targets)) {
                    Cache::put('supply.urgent_units', array_values(array_unique([...Cache::get('supply.urgent_units', []), ...$part['units']])), now()->addDay());
                }
            }
        }
        $seenInPractice = PracticeAttempt::query()->where('student_id', $sid)->where('created_at', '>=', now()->subDays(30))->pluck('question_id')->flip();
        $unitUse = [];
        $patternUse = [];
        $inPaper = [];
        $out = [];
        foreach ($targets as $level) {
            $best = $pool->reject(fn ($q) => in_array($q->id, $out, true) || ($q->family_key && isset($inPaper[$q->family_key])))
                ->sortBy(fn ($q) => ($seenInPractice->has($q->id) ? 2000 : 0)
                    + abs($q->level - $level) * 100 + ($unitUse[$q->unit_id] ?? 0) * 10 + ($patternUse[$q->pattern_id ?? 0] ?? 0) * 3 + random_int(0, 2))->first();
            if (! $best) {
                break;
            }
            $out[] = $best->id;
            if ($best->family_key) {
                $inPaper[$best->family_key] = true;
            }
            $unitUse[$best->unit_id] = ($unitUse[$best->unit_id] ?? 0) + 1;
            $patternUse[$best->pattern_id ?? 0] = ($patternUse[$best->pattern_id ?? 0] ?? 0) + 1;
        }
        // Easier first within a part, as in a well-set paper section.
        $levels = Question::query()->whereIn('id', $out)->pluck('level', 'id');

        return collect($out)->sortBy(fn ($id) => [$levels[$id], $id])->values()->all();
    }

    /**
     * Sprint 21B: a passage part takes whole passages (two questions each, in order), unseen ones first.
     */
    private function pickPassages(?Student $student, array $part, array $exclude): array
    {
        $per = (int) ($part['per_passage'] ?? 2);
        $groups = $this->freshPool($student, $part, $exclude)->groupBy('passage_id')->filter(fn ($g) => $g->count() >= $per)
            ->sortBy(fn ($g, $pid) => random_int(0, 1000))->take(intdiv((int) $part['count'], $per));

        return $groups->flatMap(fn ($g) => $g->sortBy('id')->take($per)->pluck('id'))->values()->all();
    }

    /**
     * Live questions of the part the student may meet in a scored paper: never one met in an earlier
     * test, and never one whose family (same template, or same question with new numbers) they met
     * through another question within the family window.
     */
    private function freshPool(?Student $student, array $part, array $exclude): Collection
    {
        $pool = $this->pool($part)->reject(fn ($q) => in_array($q->id, $exclude, true))->values();
        if (! $student) {
            return $pool;
        }
        $seenInTests = TestResponse::query()->join('test_attempts', 'test_attempts.id', '=', 'test_responses.test_attempt_id')
            ->where('test_attempts.student_id', $student->id)->pluck('test_responses.question_id')->flip();
        $window = now()->subDays((int) app(Practice::class)->rules()['repeat_family_days']);
        $metIds = PracticeAttempt::query()->where('student_id', $student->id)->where('created_at', '>=', $window)->pluck('question_id')
            ->merge(TestResponse::query()->join('test_attempts', 'test_attempts.id', '=', 'test_responses.test_attempt_id')
                ->where('test_attempts.student_id', $student->id)->where('test_attempts.created_at', '>=', $window)->pluck('test_responses.question_id'));
        $familiesMet = Question::query()->whereIn('id', $metIds->unique())->whereNotNull('family_key')->pluck('family_key', 'id');
        $metFamily = array_flip($familiesMet->values()->all());

        return $pool->reject(fn ($q) => $seenInTests->has($q->id)
            || ($q->family_key && isset($metFamily[$q->family_key]) && ! $familiesMet->has($q->id)))->values();
    }

    /** Fresh variants from approved templates of the part's chapters, nearest levels first. */
    private function fillWithVariants(array $part, int $need, array $targets): void
    {
        $templates = app(Templates::class);
        $wanted = array_count_values($targets);
        arsort($wanted);
        $tpls = QuestionTemplate::query()->where('status', 'approved')->whereIn('answer_type', $part['types'])
            ->whereHas('topic', fn ($t) => $t->whereIn('unit_id', $part['units']))
            ->when(isset($part['topics']), fn ($q) => $q->whereIn('topic_id', $part['topics']))->get()
            ->sortBy(fn ($t) => collect(array_keys($wanted))->map(fn ($l) => abs($l - $t->level))->min())->values();
        foreach ($tpls as $t) {
            if ($need <= 0) {
                break;
            }
            $need -= $templates->generate($t, min(10, $need));
        }
    }

    /** The other chapters of the same subject. */
    private function neighbourUnits(array $units): array
    {
        $subjects = Unit::query()->whereIn('id', $units)->pluck('subject_id');

        return Unit::query()->whereIn('subject_id', $subjects)->whereNotIn('id', $units)->pluck('id')->all();
    }

    private function targetLevels(?Student $student, array $part, string $kind): array
    {
        $n = $part['count'];
        if (in_array($kind, ['chapter', 'topic'], true)) {
            $at = (int) (PracticeSession::query()->where('student_id', $student?->id ?? 0)->where('unit_id', $part['units'][0] ?? 0)->latest('id')->value('level') ?? 2);
            $mix = [max(1, $at - 1) => 30, $at => 40, min(Levels::MAX, $at + 1) => 30];
        } else {
            $mix = $this->plan()['level_mix'];
            if ($student && $this->readiness !== null && $this->readiness > 50) {
                // Move up to 15 points of the mix from L1–L2 to L4–L5 as readiness goes from 50 to 100.
                $s = min(1, ($this->readiness - 50) / 50);
                $mix = [1 => ($mix[1] ?? 0) * (1 - $s), 2 => ($mix[2] ?? 0) - 10 * $s, 3 => $mix[3] ?? 0, 4 => ($mix[4] ?? 0) + 10 * $s, 5 => ($mix[5] ?? 0) + 5 * $s];
            }
        }
        $levels = [];
        foreach ($mix as $level => $pct) {
            $levels = [...$levels, ...array_fill(0, (int) round($n * $pct / 100), (int) $level)];
        }
        while (count($levels) < $n) {
            $levels[] = 3;
        }
        $levels = array_slice($levels, 0, $n);
        sort($levels);

        return $levels;
    }

    /** What the exam screen needs: the paper (never the answers), saved responses and time left. */
    public function paper(TestAttempt $a): array
    {
        $responses = $a->responses()->get()->keyBy('question_id');
        $questions = Question::query()->with(['pattern:id,name', 'passage:id,body'])->whereIn('id', $responses->keys())->get()->keyBy('id');
        // Sprint 24C: NEET and JEE Main papers are bilingual as NTA prints them; JEE Advanced stays English.
        $bilingual = ($a->exam?->code ?? '') !== 'jee-advanced';
        $sections = collect($a->paper['sections'])->map(fn ($s) => [
            'label' => $s['label'],
            'subject' => $s['subject'],
            // Sprint 21A/B: the section's own rule and instructions (JEE Advanced).
            'marking' => isset($s['marking']) ? Marking::rule($a->paper['marking'], $s['marking']) : null,
            'instructions' => $s['instructions'] ?? null,
            // A question removed since (a demo re-seed) is left out rather than breaking the paper.
            'questions' => collect($s['question_ids'])->filter(fn ($id) => isset($questions[$id], $responses[$id]))->map(fn ($id) => [
                'id' => $id, 'position' => $responses[$id]->position,
                'stem' => $questions[$id]->stem, 'answer_type' => $questions[$id]->answer_type,
                'options' => collect($questions[$id]->options ?? [])->map(fn ($o) => ['label' => $o['label'], 'text' => $o['text']])->values()->all(),
                'lists' => $questions[$id]->lists ?: null,
                'passage' => $questions[$id]->passage_id ? ['id' => $questions[$id]->passage_id, 'body' => $questions[$id]->passage?->body] : null,
                'demo' => $questions[$id]->source === 'demo',
                'kn' => $bilingual ? $questions[$id]->translationFor('kn') : null,
            ])->values()->all(),
        ])->all();

        return [
            'id' => $a->id, 'kind' => $a->kind, 'title' => $a->title, 'status' => $a->status, 'exam' => $a->exam?->name,
            'minutes' => $a->minutes, 'marking' => $a->paper['marking'],
            'started_at' => $a->started_at->toIso8601String(), 'deadline_at' => $a->deadline_at->toIso8601String(),
            'seconds_left' => max(0, now()->diffInSeconds($a->deadline_at, false)),
            'sections' => $sections,
            'responses' => $responses->values()->map(fn (TestResponse $r) => [
                'question_id' => $r->question_id, 'answer' => $r->answer['value'] ?? null, 'marked' => $r->marked, 'visited' => $r->visited, 'seconds' => $r->seconds,
            ])->all(),
        ];
    }

    /** Saves responses while the test is open (the app saves every few answers). */
    public function save(TestAttempt $a, array $responses): void
    {
        if ($a->status !== 'in_progress') {
            throw ValidationException::withMessages(['responses' => 'This test is already submitted.']);
        }
        $rows = $a->responses()->get()->keyBy('question_id');
        foreach ($responses as $r) {
            $row = $rows->get((int) $r['question_id']);
            if (! $row) {
                continue;
            }
            $answer = $r['answer'] ?? null;
            $blank = $answer === null || $answer === '' || $answer === [];
            $row->update([
                'answer' => $blank ? null : ['value' => $answer],
                'marked' => (bool) ($r['marked'] ?? false),
                'visited' => (bool) ($r['visited'] ?? true),
                'seconds' => min(65000, max($row->seconds, (int) ($r['seconds'] ?? 0))),
            ]);
        }
    }

    /** Submits: marks every answer, adds wrong answers to the notebook and builds the analysis. */
    public function submit(TestAttempt $a, array $responses = []): TestAttempt
    {
        if ($a->status === 'submitted') {
            return $a;
        }
        if ($responses) {
            $this->save($a, $responses);
        }
        $marking = $a->paper['marking'];
        $late = now()->gt($a->deadline_at->copy()->addMinutes((int) $this->plan()['late_grace_minutes']));

        DB::transaction(function () use ($a, $marking, $late) {
            $rows = $a->responses()->with('question.topic')->get();
            $rules = self::rules($a->paper);
            foreach ($rows as $r) {
                $value = $r->answer['value'] ?? null;
                // Sprint 21A: each section's own rule (JEE Advanced partial marking, +3/−1, +4/0 …).
                $s = Marking::score($r->question, $value, $rules[$r->question_id] ?? $marking);
                $r->update(['correct' => $s['correct'], 'partial' => $s['partial'], 'marks' => $s['marks']]);
                if ($s['correct'] === null) {
                    continue;
                }
                $correct = $s['correct'];
                if (! $correct && ! $s['partial']) {
                    $this->mistakes->recordAnswer($a->student_id, $r->question_id, $r->question->topic?->unit_id, ['value' => $value]);
                } elseif ($open = $this->mistakes->open(Student::find($a->student_id), $r->question_id)) {
                    $this->mistakes->rightAgain($open);
                }
            }
            $a->update(['status' => 'submitted', 'submitted_at' => now(), 'late' => $late, 'score' => (int) $rows->sum('marks')]);
            $analysis = $this->analyse($a->fresh());
            // The chapters to fix go straight into the next few days of the plan.
            $fix = collect($analysis['to_fix'])->filter(fn ($c) => $c['wrong'] + $c['blank'] >= 2 || ($c['questions'] > 0 && $c['right'] / $c['questions'] < 0.6))
                ->take(3)->pluck('unit_id')->all();
            $label = mb_strtolower(explode(' · ', $a->title)[0]);
            $analysis['planned'] = $fix ? app(Planner::class)->focus(Student::find($a->student_id), $fix, __('planner.from_test', ['title' => $label, 'date' => now('Asia/Kolkata')->format('j M')])) : [];
            $a->update(['analysis' => $analysis]);
            if ($a->plan_task_id && ($task = PlanTask::find($a->plan_task_id))) {
                app(Planner::class)->complete($task);
            }
        });

        return $a->fresh();
    }

    /**
     * The analysis shown the moment a test is submitted: marks and where they went, marks lost to
     * wrong answers, easy marks left behind, time sinks, by subject, chapter and question type,
     * the chapters to fix next, and the student's own trend. No rank.
     */
    public function analyse(TestAttempt $a): array
    {
        $rows = $a->responses()->with(['question.pattern:id,name', 'question.topic.unit:id,title'])->get();
        $marking = $a->paper['marking'];
        $section = [];
        foreach ($a->paper['sections'] as $s) {
            foreach ($s['question_ids'] as $id) {
                $section[$id] = $s['subject'];
            }
        }
        $rules = self::rules($a->paper);
        $format = [];
        foreach ($a->paper['sections'] as $s) {
            foreach ($s['question_ids'] as $id) {
                $format[$id] = self::formatName($s['types'] ?? ['single']);
            }
        }
        $count = fn (Collection $c) => [
            'right' => $c->filter(fn ($r) => $r->correct === true)->count(), 'wrong' => $c->filter(fn ($r) => $r->correct === false && ! $r->partial)->count(),
            'blank' => $c->filter(fn ($r) => $r->correct === null)->count(),
            'partial' => $c->filter(fn ($r) => (bool) $r->partial)->count(),
            'marks' => (int) $c->sum('marks'), 'max' => (int) $c->sum(fn ($r) => ($rules[$r->question_id] ?? Marking::rule($marking))['right']), 'seconds' => (int) $c->sum('seconds'),
        ];
        $attempted = $rows->filter(fn ($r) => $r->correct !== null);
        $chapters = $rows->groupBy(fn ($r) => $r->question->topic?->unit?->id)->map(fn (Collection $c, $id) => [
            'unit_id' => (int) $id, 'title' => $c->first()->question->topic?->unit?->title, 'questions' => $c->count(),
        ] + $count($c))->values();
        $toFix = $chapters->filter(fn ($c) => $c['wrong'] + $c['blank'] > 0)
            ->sortByDesc(fn ($c) => ($c['wrong'] + $c['blank']) / max(1, $c['questions']) * 10 + $c['wrong'])->take(5)->values();
        $slow = $rows->filter(fn ($r) => $r->seconds > max(180, 2 * $r->question->estimated_seconds) && $r->correct !== true)
            ->sortByDesc('seconds')->take(5)->map(fn ($r) => ['position' => $r->position, 'seconds' => $r->seconds, 'correct' => $r->correct])->values();
        $easyMissed = $rows->filter(fn ($r) => $r->question->level <= 2 && $r->correct !== true)->map(fn ($r) => ['position' => $r->position, 'level' => $r->question->level])->values();
        $trend = TestAttempt::query()->where('student_id', $a->student_id)->where('exam_id', $a->exam_id)->where('kind', $a->kind)->where('status', 'submitted')
            ->where('id', '<=', $a->id)->when($a->kind === 'chapter', fn ($q) => $q->where('unit_id', $a->unit_id))->when($a->kind === 'topic', fn ($q) => $q->where('topic_id', $a->topic_id))
            ->orderByDesc('id')->limit(6)->get(['id', 'score', 'max_score', 'submitted_at'])->reverse()
            ->map(fn ($t) => ['id' => $t->id, 'score' => $t->score, 'max' => $t->max_score, 'date' => $t->submitted_at?->toDateString()])->values();
        $previous = $trend->count() > 1 ? $trend[$trend->count() - 2] : null;
        $wrong = $attempted->filter(fn ($r) => $r->correct === false && ! $r->partial)->count();
        $accuracy = $attempted->count() ? round($attempted->filter(fn ($r) => $r->correct === true)->count() / $attempted->count(), 2) : 0.0;

        return [
            'totals' => $count($rows) + ['questions' => $rows->count(), 'accuracy' => $accuracy, 'score' => (int) $a->score, 'max_score' => $a->max_score],
            'marks_lost_to_wrong' => (int) abs($rows->filter(fn ($r) => $r->marks < 0)->sum('marks')),
            // Sprint 21A: marks by answer format (choice, one or more, matching, numerical) and the
            // partial-marking risk report for one-or-more questions.
            'formats' => $rows->groupBy(fn ($r) => $format[$r->question_id] ?? 'choice')->map(fn (Collection $c, $f) => ['format' => $f] + $count($c))->values()->all(),
            'risk' => $this->risk($rows),
            'subjects' => $rows->groupBy(fn ($r) => $section[$r->question_id] ?? 'Other')->map(fn (Collection $c, $s) => ['subject' => $s] + $count($c))->values()->all(),
            'chapters' => $chapters->all(),
            'types' => $rows->filter(fn ($r) => $r->question->pattern)->groupBy(fn ($r) => $r->question->pattern->name)
                ->map(fn (Collection $c, $name) => ['type' => $name] + $count($c))->sortByDesc('wrong')->values()->all(),
            'to_fix' => $toFix->all(),
            'time_sinks' => $slow->all(),
            'easy_missed' => $easyMissed->all(),
            'trend' => $trend->all(),
            'change' => $previous ? $a->score - $previous['score'] : null,
            'guessing' => $attempted->count() >= 5 && $wrong / $attempted->count() > 0.34,
            'late' => $a->late,
            // Sprint 14B: on a paper (OMR) test, bubbling mistakes the student confirmed.
            'mode' => $a->paper['mode'] ?? 'screen',
            'slips' => $a->paper['slips'] ?? null,
            // Sprint 14C: exam technique for mocks and Mayura Exam Day.
            'readiness' => in_array($a->kind, ['mock', 'mini_mock'], true) ? $this->readiness($a, $rows, $section) : null,
            'exam_day' => $a->exam_day_id !== null,
            // Sprint 21B: after Paper 1, Paper 2 comes after a break, as on the real day.
            'next_paper' => in_array($a->kind, ['mock', 'mini_mock'], true) && str_ends_with((string) $a->title, ' · Paper 1')
                ? ['paper' => 2, 'kind' => $a->kind, 'exam_id' => $a->exam_id, 'line' => __('marking.next_paper')] : null,
        ];
    }

    /**
     * Sprint 21A: the risk report for one-or-more questions: marks lost by ticking a wrong option
     * (over-ticking) and marks left by stopping short (under-ticking, partial marks).
     */
    private function risk(Collection $rows): ?array
    {
        $multi = $rows->filter(fn ($r) => $r->question->answer_type === 'multiple' && $r->correct !== null);
        if ($multi->isEmpty()) {
            return null;
        }
        $over = $multi->filter(fn ($r) => $r->correct === false && ! $r->partial);
        $under = $multi->filter(fn ($r) => (bool) $r->partial);

        return [
            'questions' => $multi->count(),
            'full' => $multi->where('correct', true)->count(),
            'over_ticked' => $over->count(), 'marks_lost' => (int) abs($over->sum('marks')),
            'under_ticked' => $under->count(), 'marks_left' => (int) $under->sum(fn ($r) => 4 - $r->marks),
            'tip' => match (true) {
                $over->count() > $under->count() => __('marking.risk.over'),
                $under->count() > 0 => __('marking.risk.under'),
                default => __('marking.risk.good'),
            },
        ];
    }

    /**
     * Sprint 14C: the readiness report. Not marks again, but how the paper was handled: time by
     * section, accuracy late in the paper against earlier, questions marked for review and left
     * without an answer, blanks and bubbling slips, each with one fix; and what went well.
     */
    private function readiness(TestAttempt $a, Collection $rows, array $section): array
    {
        $ordered = $rows->sortBy('position')->values();
        $cut = (int) floor($ordered->count() * 2 / 3);
        $acc = function (Collection $c) {
            $tried = $c->filter(fn ($r) => $r->correct !== null);

            return $tried->count() >= 3 ? (int) round(100 * $tried->where('correct', true)->count() / $tried->count()) : null;
        };
        $early = $acc($ordered->take($cut));
        $late = $acc($ordered->slice($cut));
        $total = max(1, (int) $rows->sum('seconds'));
        $time = $rows->groupBy(fn ($r) => $section[$r->question_id] ?? 'Other')->map(fn (Collection $c, $s) => [
            'subject' => $s, 'minutes' => (int) round($c->sum('seconds') / 60), 'share' => (int) round(100 * $c->sum('seconds') / $total),
            'question_share' => (int) round(100 * $c->count() / max(1, $rows->count())),
            'accuracy' => $acc($c),
        ])->values();
        $markedBlank = $rows->filter(fn ($r) => $r->marked && $r->correct === null)->count();
        $blank = $rows->filter(fn ($r) => $r->correct === null)->count();
        $slips = $a->paper['slips'] ?? null;

        $fixes = [];
        if ($early !== null && $late !== null && $early - $late >= 15) {
            $fixes[] = __('exam_day.fix_late', ['early' => $early, 'late' => $late]);
        }
        if ($markedBlank >= 3) {
            $fixes[] = __('exam_day.fix_marked', ['count' => $markedBlank]);
        }
        if (($a->paper['mode'] ?? 'screen') === 'screen' && $rows->sum('seconds') > 0) {
            $over = $time->first(fn ($t) => $t['share'] - $t['question_share'] >= 15);
            if ($over) {
                $fixes[] = __('exam_day.fix_time', ['subject' => $over['subject'], 'share' => $over['share'], 'questions' => $over['question_share']]);
            }
        }
        if ($slips && ($slips['two_marks'] + $slips['faint']) > 0) {
            $fixes[] = __('exam_day.fix_bubbles', ['count' => $slips['two_marks'] + $slips['faint']]);
        }
        $best = $time->filter(fn ($t) => $t['accuracy'] !== null)->sortByDesc('accuracy')->first();

        return [
            'accuracy_early' => $early, 'accuracy_late' => $late, 'marked_blank' => $markedBlank, 'blank' => $blank,
            'time' => $time->all(), 'fixes' => $fixes,
            'well' => $best ? __('exam_day.well', ['subject' => $best['subject'], 'accuracy' => $best['accuracy']]) : null,
        ];
    }

    /** Every question after submitting: the student's answer, the right one, the solution and "why not". */
    public function review(TestAttempt $a): array
    {
        abort_unless($a->status === 'submitted', 409, 'Submit the test first.');

        return $a->responses()->with('question.pattern:id,name')->get()->map(fn (TestResponse $r) => [
            'position' => $r->position, 'question_id' => $r->question_id, 'stem' => $r->question->stem, 'answer_type' => $r->question->answer_type,
            'kind' => $r->question->pattern?->name, 'level' => $r->question->level,
            'yours' => $r->answer['value'] ?? null, 'correct' => $r->correct, 'partial' => (bool) $r->partial, 'marks' => $r->marks, 'seconds' => $r->seconds,
        ] + Practice::feedback($r->question, (array) ($r->answer['value'] ?? [])))->all();
    }

    /** The tests screen: what can be taken for each exam, the test in progress and past results. */
    public function hub(Student $student): array
    {
        $exams = $this->exams($student)->map(function (Exam $exam) use ($student) {
            // Sprint 21B: an exam with two papers lists each paper's mini mock and full mock.
            $papers = $this->blueprint($exam)['papers'] ?? [null];
            $entries = collect($papers)->flatMap(fn ($p) => [['mini_mock', $p], ['mock', $p]])
                ->when(empty($this->rawBlueprint($exam)['units_from']), fn ($c) => $c->push(['weekly', null]));
            $kinds = $entries->map(function (array $entry) use ($student, $exam) {
                [$kind, $paper] = $entry;
                try {
                    $layout = $this->layout($student, $kind, $exam, null, null, $paper);
                } catch (HttpResponseException $e) {
                    return ['kind' => $kind, 'paper' => $paper, 'ready' => false, 'reason' => $e->getResponse()->getData(true)['code'] ?? 'not_ready'];
                }
                $coverage = $this->coverage($layout);

                return ['kind' => $kind, 'paper' => $paper, 'title' => $layout['title'], 'minutes' => $layout['minutes'], 'questions' => array_sum(array_column($layout['parts'], 'count')),
                    'ready' => $coverage['ready'], 'reason' => $coverage['ready'] ? null : 'not_enough_questions'];
            })->values()->all();

            return ['id' => $exam->id, 'code' => $exam->code, 'name' => $this->blueprint($exam)['name'], 'kinds' => $kinds];
        })->all();

        return [
            'exams' => $exams,
            'in_progress' => TestAttempt::query()->where('student_id', $student->id)->where('status', 'in_progress')->latest('id')->get()
                ->map(fn (TestAttempt $t) => ['id' => $t->id, 'kind' => $t->kind, 'title' => $t->title, 'seconds_left' => max(0, now()->diffInSeconds($t->deadline_at, false))])->all(),
            'history' => TestAttempt::query()->where('student_id', $student->id)->where('status', 'submitted')->latest('id')->limit(20)->get()
                ->map(fn (TestAttempt $t) => ['id' => $t->id, 'kind' => $t->kind, 'title' => $t->title, 'score' => $t->score, 'max' => $t->max_score, 'date' => $t->submitted_at?->toDateString(), 'change' => $t->analysis['change'] ?? null])->all(),
        ];
    }

    /**
     * HQ coverage view: for each exam, whether a mini mock and a full mock can be built from the
     * live bank (need and have per part), and for each chapter whether a chapter test can.
     */
    public function coverageReport(): array
    {
        return Exam::query()->orderBy('id')->get()->filter(fn (Exam $e) => $this->blueprint($e) !== null)->map(function (Exam $exam) {
            $paperNos = $this->blueprint($exam)['papers'] ?? [null];
            $papers = collect($paperNos)->flatMap(fn ($p) => collect(['mini_mock', 'mock'])
                ->map(fn ($kind) => ['kind' => $kind, 'paper' => $p] + $this->coverage($this->layout(null, $kind, $exam, null, null, $p))))->values()->all();
            // Sprint 21B: an exam drawing on another exam's chapters (JEE Advanced) shows its papers only.
            $chapters = collect(empty($this->rawBlueprint($exam)['units_from']) ? $this->blueprint($exam)['sections'] : [])->flatMap(fn ($section) => $this->sectionUnits($exam, $section)->map(function ($unitId) use ($exam, $section) {
                $unit = Unit::find($unitId);
                $c = $this->coverage($this->layout(null, 'chapter', $exam, $unit));

                return ['unit_id' => $unitId, 'subject' => $section['subject'], 'title' => $unit->title, 'ready' => $c['ready'],
                    'need' => array_sum(array_column($c['parts'], 'need')), 'have' => array_sum(array_map(fn ($p) => min($p['have'], $p['need']), $c['parts'])), 'parts' => $c['parts']];
            }))->values();

            return [
                'exam' => ['id' => $exam->id, 'code' => $exam->code, 'name' => $this->blueprint($exam)['name']],
                'papers' => $papers,
                'chapters' => $chapters->all(),
                'chapters_ready' => $chapters->where('ready', true)->count(),
            ];
        })->values()->all();
    }

    /**
     * The week in one line for the parent's Sunday message (sent from Sprint 7): whether the weekly
     * test was done and which chapters became strong or mastered. Never marks or rank.
     */
    public function parentWeek(Student $student): array
    {
        $since = now()->subDays(7);
        $done = TestAttempt::query()->where('student_id', $student->id)->where('kind', 'weekly')->where('status', 'submitted')->where('submitted_at', '>=', $since)->exists();
        $units = app(Planner::class)->queue($student)->pluck('unit_id')->all();
        $now = app(Mastery::class)->states($student, $units);
        $before = app(Mastery::class)->states($student, $units, [], $since);
        $better = collect($now)->filter(fn ($m, $u) => in_array($m['state'], ['strong', 'mastered'], true) && ! in_array($before[$u]['state'] ?? 'not_started', ['strong', 'mastered'], true))->keys();

        return ['weekly_test_done' => $done, 'chapters_strong' => Unit::query()->whereIn('id', $better)->pluck('title')->all()];
    }
}
