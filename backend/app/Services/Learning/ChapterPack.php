<?php

namespace App\Services\Learning;

use App\Models\AuditLog;
use App\Models\ChapterMap;
use App\Models\GlossaryTerm;
use App\Models\PastQuestion;
use App\Models\Pattern;
use App\Models\PracticeAttempt;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\AiMediaClient;
use App\Services\Identity\Phone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * Sprint 19B: the chapter pack.
 * - One-page cheat sheet, compiled from the chapter's checked topic packs (formulas, the top trap, what
 *   gets asked, one tip per topic), so it never says anything the packs do not.
 * - Concept map: topics as nodes, coloured by the student's own accuracy per topic; links from AI,
 *   checked against the chapter's topics (syllabus order until a map is made).
 * - Past-paper analysis worked out from tagged past questions: per year, the most-asked question types,
 *   and how the student stands on each.
 * - Chapter recap: the topics' 60-second recaps in order. Chapter test: linked.
 */
class ChapterPack
{
    public function __construct(private readonly TopicPack $topics, private readonly LessonCatalog $lessons, private readonly AiMediaClient $ai) {}

    public function forUnit(Unit $unit, Student $student): array
    {
        $topics = $unit->topics()->orderBy('position')->get();
        $lessons = collect($this->lessons->forUnit($unit, $student));
        $test = TestAttempt::query()->where('student_id', $student->id)->where('kind', 'chapter')->where('unit_id', $unit->id)->latest('id')->first();

        return [
            'chapter' => ['id' => $unit->id, 'title' => $unit->title, 'subject' => $unit->subject?->name],
            'cheat_sheet' => $this->cheatSheet($unit, $topics) + ['pdf_url' => URL::temporarySignedRoute('units.cheatsheet.pdf', now()->addDay(), ['unit' => $unit->id, 'student' => $student->id])],
            'map' => $this->map($unit, $topics, $student),
            'past_papers' => $this->pastPapers($unit, $topics, $student),
            'recaps' => $lessons->filter(fn ($l) => $l['chunk'] === 'recap')->values()->all(),
            'ncert' => app(Ncert::class)->summary($unit),
            'glossary' => GlossaryTerm::query()->where('unit_id', $unit->id)->where('status', 'approved')->count(),
            'test' => ['last' => $test ? ['id' => $test->id, 'status' => $test->status, 'score' => $test->score, 'max' => $test->max_score] : null],
            // Sprint 28D: the chapter booklet (contents, chapter mind map, cheat sheet, every topic's notes) to read or print.
            'booklet_urls' => collect(['en', 'kn'])->mapWithKeys(fn ($l) => [$l => URL::temporarySignedRoute('units.booklet', now()->addDay(), ['unit' => $unit->id, 'student' => $student->id, 'lang' => $l])])->all(),
        ];
    }

    /** @param Collection<int, Topic> $topics */
    public function cheatSheet(Unit $unit, Collection $topics): array
    {
        $past = PastQuestion::query()->whereIn('topic_id', $topics->pluck('id'))->selectRaw('topic_id, count(*) as n')->groupBy('topic_id')->pluck('n', 'topic_id');
        $sections = $topics->map(function (Topic $t) use ($past) {
            $items = $this->topics->items($t);
            $formulas = array_slice(array_values($items->get('formulas')?->body['items'] ?? []), 0, 4);
            $trap = $items->get('traps')?->body['items'][0] ?? null;
            $asked = $items->get('examiner')?->body['what_gets_asked'][0] ?? null;
            $tip = $items->get('tips')?->body['items'][0] ?? null;
            $saver = $items->get('examiner')?->body['time_savers'][0] ?? null; // Sprint 28D

            return array_filter([
                'topic' => $t->title, 'formulas' => $formulas, 'asked' => $asked, 'tip' => $tip, 'saver' => $saver, 'past' => (int) ($past[$t->id] ?? 0) ?: null,
                'trap' => $trap ? trim(($trap['trap'] ?? '').(! empty($trap['how_to_avoid']) ? ': '.$trap['how_to_avoid'] : '')) : null,
            ], fn ($v) => $v !== null && $v !== []);
        })->filter(fn ($s) => count($s) > 1)->values();

        return ['sections' => $sections->all(), 'ready' => $sections->isNotEmpty()];
    }

    /** Topic nodes in the student's own colours, and the links between them. */
    public function map(Unit $unit, Collection $topics, Student $student): array
    {
        $stats = PracticeAttempt::query()->join('questions', 'questions.id', '=', 'practice_attempts.question_id')
            ->where('practice_attempts.student_id', $student->id)->whereIn('questions.topic_id', $topics->pluck('id'))
            ->where('practice_attempts.created_at', '>=', now()->subDays(60))
            ->selectRaw('questions.topic_id as t, count(*) as n, sum(case when practice_attempts.correct then 1 else 0 end) as r')
            ->groupBy('questions.topic_id')->get()->keyBy('t');
        $nodes = $topics->map(function (Topic $t) use ($stats) {
            $s = $stats->get($t->id);
            $n = (int) ($s->n ?? 0);
            $acc = $n ? (int) $s->r / $n : 0;
            $state = match (true) {
                $n === 0 => 'new',
                $n < 5 || $acc < 0.6 => 'building',
                $acc < 0.85 => 'good',
                default => 'strong',
            };

            return ['id' => $t->id, 'label' => $t->title, 'state' => $state, 'answered' => $n];
        })->values();
        $stored = ChapterMap::query()->where('unit_id', $unit->id)->where('status', 'approved')->first();
        $ids = $topics->pluck('id')->flip();
        $links = $stored ? collect($stored->links)->filter(fn ($l) => isset($ids[$l['source']], $ids[$l['target']]))->values()->all()
            : $topics->values()->sliding(2)->map(fn ($p) => ['source' => $p->first()->id, 'target' => $p->last()->id, 'label' => 'leads to'])->values()->all();
        $weak = $nodes->filter(fn ($n) => $n['state'] === 'building')->sortBy('answered')->first();

        return ['nodes' => $nodes->all(), 'links' => $links, 'weakest' => $weak ? $weak['id'] : null];
    }

    /** Asks the AI service for the links between topics; only links between this chapter's topics are kept. */
    public function makeMap(Unit $unit): ChapterMap
    {
        $topics = $unit->topics()->orderBy('position')->get(['id', 'title']);
        $out = $this->ai->conceptMap(['subject' => (string) $unit->subject?->name, 'chapter' => $unit->title, 'topics' => $topics->map(fn ($t) => ['id' => $t->id, 'title' => $t->title])->all()]);
        $ids = $topics->pluck('id')->flip();
        $links = collect($out['links'] ?? [])->filter(fn ($l) => isset($ids[$l['source'] ?? -1], $ids[$l['target'] ?? -1]) && $l['source'] !== $l['target'])
            ->map(fn ($l) => ['source' => (int) $l['source'], 'target' => (int) $l['target'], 'label' => mb_substr((string) ($l['label'] ?? ''), 0, 60)])
            ->unique(fn ($l) => $l['source'].'-'.$l['target'])->values()->all();
        $map = ChapterMap::query()->updateOrCreate(['unit_id' => $unit->id], ['links' => $links, 'status' => 'approved', 'provider' => $out['provider'] ?? null]);
        AuditLog::record('chapter_map.made', $map, ['links' => count($links)]);

        return $map;
    }

    /** Questions per year and the most-asked question types, with the student's own standing on each. */
    public function pastPapers(Unit $unit, Collection $topics, Student $student): array
    {
        $rows = PastQuestion::query()->join('past_papers', 'past_papers.id', '=', 'past_questions.past_paper_id')
            ->whereIn('past_questions.topic_id', $topics->pluck('id'))->get(['past_papers.year', 'past_questions.pattern_name', 'past_questions.topic_id']);
        if ($rows->isEmpty()) {
            return ['total' => 0, 'years' => [], 'types' => []];
        }
        $patterns = Pattern::query()->whereIn('topic_id', $topics->pluck('id'))->get(['id', 'name']);
        $byName = $patterns->keyBy(fn ($p) => mb_strtolower(trim($p->name)));
        $mine = PracticeAttempt::query()->join('questions', 'questions.id', '=', 'practice_attempts.question_id')
            ->where('practice_attempts.student_id', $student->id)->whereIn('questions.pattern_id', $patterns->pluck('id'))
            ->selectRaw('questions.pattern_id as p, count(*) as n, sum(case when practice_attempts.correct then 1 else 0 end) as r')
            ->groupBy('questions.pattern_id')->get()->keyBy('p');
        $types = $rows->whereNotNull('pattern_name')->groupBy(fn ($r) => trim($r->pattern_name))->map(function ($g, $name) use ($byName, $mine) {
            $p = $byName->get(mb_strtolower($name));
            $m = $p ? $mine->get($p->id) : null;
            $n = (int) ($m->n ?? 0);

            return ['name' => $name, 'asked' => $g->count(), 'years' => $g->pluck('year')->unique()->sort()->values()->all(),
                'you' => $n === 0 ? 'not_met' : ((int) $m->r / $n >= 0.8 ? 'strong' : 'practising')];
        })->sortByDesc('asked')->take(8)->values();

        return [
            'total' => $rows->count(),
            'years' => $rows->groupBy('year')->map(fn ($g, $y) => ['year' => (int) $y, 'questions' => $g->count()])->sortBy('year')->values()->all(),
            'types' => $types->all(),
        ];
    }

    public function pdfData(Unit $unit, Student $student): array
    {
        $topics = $unit->topics()->orderBy('position')->get();

        return ['chapter' => $unit->title, 'subject' => $unit->subject?->name] + $this->cheatSheet($unit, $topics)
            + ['watermark' => Phone::mask($student->phone).' · MVA'.str_pad((string) $student->id, 6, '0', STR_PAD_LEFT)];
    }
}
