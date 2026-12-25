<?php

namespace App\Services\Contributions;

use App\Models\ContributionItem;
use App\Models\Pattern;
use App\Models\Question;
use App\Services\Content\Publishing;
use App\Support\Levels;
use Illuminate\Support\Collection;

/**
 * The wanted board (Sprint 13A): where the live question bank is thin, by question type
 * (pattern) and level. Each cell asks for `target_per_cell` live questions; questions already
 * sent by contributors and still being checked count towards it, so two teachers are not
 * asked for the same thing. Types seen most often in past papers come first.
 */
class Wanted
{
    /**
     * @param  list<string>|null  $subjects  only these subjects (subject experts); null = every subject
     * @return Collection<int, array{topic_id:int, pattern_id:int, level:int, exam:string, subject:string, unit:string, topic:string, type:string, description:?string, in_past_papers:bool, times_asked:int, live:int, in_progress:int, needed:int}>
     */
    public function board(?array $subjects = null, ?int $examId = null, int $limit = 60): Collection
    {
        $target = Contributing::settings()['target_per_cell'];
        $patterns = Pattern::query()->with('topic.unit.subject.exam')->where('is_active', true)
            ->whereHas('topic.unit.subject.exam', fn ($q) => $q->where('is_active', true)->when($examId, fn ($w) => $w->whereKey($examId)))
            ->when($subjects !== null, fn ($q) => $q->whereHas('topic.unit.subject', fn ($w) => $w->whereIn('name', $subjects)))
            ->orderByDesc('past_frequency')->orderBy('id')->limit(400)->get();
        if ($patterns->isEmpty()) {
            return collect();
        }
        $ids = $patterns->pluck('id');
        $live = Question::query()->whereIn('pattern_id', $ids)->tap(fn ($q) => Publishing::questions($q))
            ->selectRaw('pattern_id, level, count(*) as n')->groupBy('pattern_id', 'level')->get()
            ->mapWithKeys(fn ($r) => ["{$r->pattern_id}:{$r->level}" => (int) $r->n]);
        $busy = ContributionItem::query()->whereIn('pattern_id', $ids)->whereIn('status', ['draft', 'checking', 'in_review'])
            ->selectRaw('pattern_id, level, count(*) as n')->groupBy('pattern_id', 'level')->get()
            ->mapWithKeys(fn ($r) => ["{$r->pattern_id}:{$r->level}" => (int) $r->n]);

        $cells = collect();
        foreach ($patterns as $p) {
            foreach (range(1, Levels::MAX) as $level) {
                $have = $live["{$p->id}:{$level}"] ?? 0;
                $coming = $busy["{$p->id}:{$level}"] ?? 0;
                $needed = $target - $have - $coming;
                if ($needed <= 0) {
                    continue;
                }
                $cells->push([
                    'topic_id' => $p->topic_id, 'pattern_id' => $p->id, 'level' => $level,
                    'exam' => $p->topic->unit->subject->exam->name, 'subject' => $p->topic->unit->subject->name,
                    'unit' => $p->topic->unit->title, 'topic' => $p->topic->title,
                    'type' => $p->name, 'description' => $p->description,
                    'in_past_papers' => (bool) $p->seen_in_past_papers, 'times_asked' => (int) $p->past_frequency,
                    'live' => $have, 'in_progress' => $coming, 'needed' => $needed,
                ]);
            }
        }

        return $cells->sortBy([['times_asked', 'desc'], ['needed', 'desc'], ['level', 'asc']])->take($limit)->values();
    }

    /** Is this question type and level still short of live questions? */
    public static function isGap(?int $patternId, ?int $level): bool
    {
        if (! $patternId || ! $level) {
            return false;
        }
        $have = Question::query()->where('pattern_id', $patternId)->where('level', $level)->tap(fn ($q) => Publishing::questions($q))->count();

        return $have < Contributing::settings()['target_per_cell'];
    }
}
