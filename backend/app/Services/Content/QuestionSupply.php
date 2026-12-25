<?php

namespace App\Services\Content;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\GenerationRun;
use App\Models\Pattern;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\QuestionTemplate;
use App\Models\Student;
use App\Models\SupplyRun;
use App\Models\Topic;
use App\Support\Levels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 16C: the freshness buffer.
 *
 * A cell is one chapter × level × question type. For each cell MVA counts how many live questions an
 * active student (practised the chapter recently) has not seen yet, and takes the median. Cells below
 * the buffer are refilled every night: template variants first (free), then AI generation within the
 * daily budget HQ sets. New questions go through the usual checks and publish rule.
 */
class QuestionSupply
{
    public const DEFAULTS = [
        'enabled' => 1,
        'buffer' => 20,               // unseen live questions per active student, per cell
        'active_days' => 30,          // a student is active in a chapter if they practised it this recently
        'ai_budget_inr' => 300,       // AI spend per night (estimate)
        'inr_per_ai_question' => 1.5, // estimate per generated question (see HQ → Costs for measured spend)
        'max_cells' => 40,            // cells refilled per night
    ];

    public function rules(): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key((array) AppSetting::get('supply.rules', []), self::DEFAULTS));
    }

    /**
     * Every cell with its supply, thinnest first.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function cells(): Collection
    {
        $rules = $this->rules();
        $live = fn () => Question::query()->join('topics', 'topics.id', '=', 'questions.topic_id')->tap(fn ($q) => Publishing::questions($q));
        $published = $live()->selectRaw('topics.unit_id as u, questions.level as l, questions.pattern_id as p, count(*) as n, min(topics.id) as t')
            ->groupBy('topics.unit_id', 'questions.level', 'questions.pattern_id')->get()
            ->keyBy(fn ($r) => "{$r->u}|{$r->l}|".($r->p ?? 0));

        // Every active question type at every level is a cell, even with nothing published yet.
        $patterns = Pattern::query()->join('topics', 'topics.id', '=', 'patterns.topic_id')->where('patterns.is_active', true)
            ->get(['patterns.id', 'patterns.name', 'patterns.topic_id', 'topics.unit_id']);
        $keys = collect();
        foreach ($patterns as $p) {
            foreach (range(1, Levels::MAX) as $l) {
                $keys->put("{$p->unit_id}|{$l}|{$p->id}", ['u' => $p->unit_id, 'l' => $l, 'p' => $p->id, 'topic' => $p->topic_id, 'name' => $p->name]);
            }
        }
        foreach ($published as $k => $r) {
            // A cell without a question type is refilled through the chapter's first topic with questions.
            $keys->put($k, $keys->get($k, ['u' => $r->u, 'l' => $r->l, 'p' => $r->p, 'topic' => (int) $r->t, 'name' => null]));
        }

        $since = now()->subDays((int) $rules['active_days']);
        $active = PracticeAttempt::query()->where('created_at', '>=', $since)
            ->whereNotIn('student_id', Student::query()->where('expert_reviewer', true)->select('id'))->select('unit_id', 'student_id')->distinct()->get()
            ->groupBy('unit_id')->map(fn ($g) => $g->pluck('student_id')->all());
        $seen = $live()->join('practice_attempts', 'practice_attempts.question_id', '=', 'questions.id')
            ->whereIn('practice_attempts.student_id', $active->flatten()->unique()->values())
            ->selectRaw('practice_attempts.student_id as s, topics.unit_id as u, questions.level as l, questions.pattern_id as p, count(distinct questions.id) as n')
            ->groupBy('practice_attempts.student_id', 'topics.unit_id', 'questions.level', 'questions.pattern_id')->get()
            ->groupBy(fn ($r) => "{$r->u}|{$r->l}|".($r->p ?? 0))->map(fn ($g) => $g->pluck('n', 's'));
        $levelNow = PracticeSession::query()->where('created_at', '>=', $since)->selectRaw('unit_id, avg(level) as lv')->groupBy('unit_id')->pluck('lv', 'unit_id');
        $units = DB::table('units')->join('subjects', 'subjects.id', '=', 'units.subject_id')->join('exams', 'exams.id', '=', 'subjects.exam_id')
            ->get(['units.id', 'units.title', 'subjects.name as subject', 'exams.name as exam'])->keyBy('id');

        $buffer = (int) $rules['buffer'];
        $urgent = array_map('intval', (array) Cache::get('supply.urgent_units', []));

        return $keys->map(function ($c, $k) use ($published, $active, $seen, $levelNow, $units, $buffer) {
            $n = (int) ($published[$k]->n ?? 0);
            $students = $active[$c['u']] ?? [];
            $unseen = $students ? self::median(array_map(fn ($s) => max(0, $n - (int) (($seen[$k] ?? collect())[$s] ?? 0)), $students)) : $n;
            $next = isset($levelNow[$c['u']]) ? (int) floor((float) $levelNow[$c['u']]) + 1 : null;
            $unit = $units[$c['u']] ?? null;

            return [
                'key' => $k, 'unit_id' => $c['u'], 'level' => (int) $c['l'], 'pattern_id' => $c['p'] ?: null, 'topic_id' => $c['topic'],
                'chapter' => $unit?->title, 'subject' => $unit?->subject, 'exam' => $unit?->exam, 'pattern' => $c['name'],
                'published' => $n, 'active' => count($students), 'unseen' => $unseen, 'thin' => $unseen < $buffer,
                'deficit' => max(0, $buffer - $unseen),
                // Toughness keeps climbing: the level just above where active students are comes first.
                'next_level' => $next !== null && (int) $c['l'] >= $next && (int) $c['l'] <= $next + 1,
            ];
        })->values()->map(fn ($c) => $c + ['urgent' => in_array($c['unit_id'], $urgent, true)])
            // Sprint 17C: chapters where a scored paper ran short come first.
            ->sortBy(fn ($c) => [$c['thin'] ? 0 : 1, $c['urgent'] ? 0 : 1, -$c['active'], $c['next_level'] ? 0 : 1, -$c['deficit'], $c['unit_id'], $c['level']])->values();
    }

    private static function median(array $v): int
    {
        sort($v);
        $n = count($v);

        return $n === 0 ? 0 : (int) ($n % 2 ? $v[intdiv($n, 2)] : intdiv($v[$n / 2 - 1] + $v[$n / 2], 2));
    }

    /** The nightly refill. */
    public function refill(): SupplyRun
    {
        $rules = $this->rules();
        $cells = $this->cells();
        $thin = $cells->where('thin', true)->take((int) $rules['max_cells']);
        $budget = (float) $rules['ai_budget_inr'];
        $perQ = max(0.01, (float) $rules['inr_per_ai_question']);
        $templates = app(Templates::class);
        $generator = app(ContentGenerator::class);
        $fromTemplates = 0;
        $aiQuestions = 0;
        $spent = 0.0;
        $done = [];
        $asked = []; // one AI run per topic and level per night

        foreach ($thin as $c) {
            $need = $c['deficit'];
            $made = 0;
            $tpls = QuestionTemplate::query()->where('status', 'approved')->where('level', $c['level'])
                ->whereHas('topic', fn ($t) => $t->where('unit_id', $c['unit_id']))
                ->when($c['pattern_id'], fn ($q, $p) => $q->where('pattern_id', $p), fn ($q) => $q->whereNull('pattern_id'))->get();
            foreach ($tpls as $t) {
                if ($made >= $need) {
                    break;
                }
                $made += $templates->generate($t, min(50, $need - $made));
            }
            $fromTemplates += $made;
            $left = $need - $made;
            $ai = 0;
            $topic = $c['topic_id'] ? Topic::find($c['topic_id']) : null;
            if ($left > 0 && $topic && $rules['enabled'] && ! isset($asked["{$topic->id}|{$c['level']}"])) {
                $patterns = max(1, $topic->patterns()->where('is_active', true)->count());
                $perLevel = max(1, min(5, (int) ceil($left / $patterns)));
                $cost = $patterns * $perLevel * $perQ;
                if ($spent + $cost <= $budget) {
                    $run = $generator->start($topic, null, ['levels' => [$c['level']], 'per_level' => $perLevel, 'include_pack' => false]);
                    $run->update(['origin' => 'supply']);
                    $asked["{$topic->id}|{$c['level']}"] = true;
                    $ai = $patterns * $perLevel;
                    $aiQuestions += $ai;
                    $spent += $cost;
                }
            }
            $done[] = ['key' => $c['key'], 'chapter' => $c['chapter'], 'level' => $c['level'], 'pattern' => $c['pattern'], 'unseen' => $c['unseen'], 'templates' => $made, 'ai' => $ai];
        }

        $run = SupplyRun::create([
            'cells' => $cells->count(), 'thin_cells' => $cells->where('thin', true)->count(), 'from_templates' => $fromTemplates,
            'ai_requested' => $aiQuestions, 'estimate_inr' => round($spent, 2), 'details' => $done,
        ]);
        AuditLog::record('supply.refilled', $run, ['templates' => $fromTemplates, 'ai' => $aiQuestions]);

        return $run;
    }

    /**
     * Gargi's line when a student has worked through nearly everything in a chapter: said as a win.
     */
    public function cheerFor(Student $student, int $unitId): ?string
    {
        $answered = PracticeAttempt::query()->where('student_id', $student->id)->where('unit_id', $unitId)->distinct()->count('question_id');
        if ($answered < 30) {
            return null;
        }
        $live = Question::query()->join('topics', 'topics.id', '=', 'questions.topic_id')->where('topics.unit_id', $unitId)
            ->tap(fn ($q) => Publishing::questions($q))->count();

        return $live - $answered <= 5 ? __('practice.done.fresh_on_way') : null;
    }

    /** Recent nights, for HQ. */
    public function history(): array
    {
        $runs = SupplyRun::query()->latest('id')->take(14)->get();
        $ai = GenerationRun::query()->where('origin', 'supply')->where('created_at', '>=', now()->subDays(14))
            ->selectRaw('status, count(*) as n, sum(questions_created) as q')->groupBy('status')->get();

        return [
            'runs' => $runs->map(fn (SupplyRun $r) => [
                'at' => $r->created_at->toIso8601String(), 'cells' => $r->cells, 'thin' => $r->thin_cells,
                'templates' => $r->from_templates, 'ai' => $r->ai_requested, 'estimate_inr' => $r->estimate_inr,
            ])->all(),
            'ai_runs' => $ai->map(fn ($r) => ['status' => $r->status, 'runs' => (int) $r->n, 'questions' => (int) $r->q])->all(),
        ];
    }
}
