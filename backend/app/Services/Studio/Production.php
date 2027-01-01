<?php

namespace App\Services\Studio;

use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\GenerationRun;
use App\Models\Integration;
use App\Models\Question;
use App\Models\StudioRun;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\UsageEvent;
use App\Models\User;
use App\Services\Content\ContentGenerator;
use App\Services\Content\ReviewService;
use App\Services\Content\VideoSet;
use App\Services\Costs\Rates;
use App\Services\Media\VideoBuilder;
use App\Support\Levels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 28C: estimate → run with a budget cap → publish, per chapter (agreed with Srini, 1 Jan 2027).
 *
 * The estimate counts only what is still missing in each topic and prices it with HQ's rates (Unit
 * economics) or, where HQ has not entered one, the published list price. Usage made by the run's jobs is
 * tagged with the run, so "spent" is exact and the jobs stop once the budget is reached.
 */
class Production
{
    /** Tokens (in, out) per piece of work, from measured runs of the AI service. */
    public const TOKENS = [
        'pack' => [6000, 9000],       // patterns and the six topic-pack items
        'part' => [5000, 5000],       // one part of the video set
        'question' => [2500, 2000],   // one question plus its independent solve check
        'kannada' => [10000, 30000],  // Kannada narration for a topic's video set (Kannada uses more tokens)
    ];

    public const AI_MODEL = 'claude-sonnet-5-5';

    /** A topic's video set runs about 25–35 minutes (decided 25 Dec 2026). */
    public const MINUTES_PER_TOPIC = 30;

    /** Rendering time per minute of finished video, in hours (measured on the render server). */
    public const RENDER_HOURS_PER_MINUTE = 0.1;

    /** Patterns assumed for a topic that has none yet (the generator makes them first). */
    public const DEFAULT_PATTERNS = 4;

    public function __construct(private readonly Studio $studio, private readonly Rates $rates, private readonly ContentGenerator $generator, private readonly ReviewService $review) {}

    /** Prices per unit of work, in rupees. */
    public function prices(): array
    {
        $r = $this->rates->all();
        $ai = $r['ai'][self::AI_MODEL] ?? ['in' => 2.0, 'out' => 10.0];
        $tokens = fn (array $t) => ($t[0] * $ai['in'] + $t[1] * $ai['out']) / 1e6 * $r['usd_inr'];
        $voice = Integration::active(Integration::KIND_VOICE);
        $perMillion = $r['voice_per_million_chars'] ?? Rates::voiceListPrice($voice?->provider ?? 'sarvam', $voice?->settings['model'] ?? null, (float) $r['usd_inr']);

        return [
            'pack' => $tokens(self::TOKENS['pack']), 'part' => $tokens(self::TOKENS['part']), 'question' => $tokens(self::TOKENS['question']),
            'kannada_text' => $tokens(self::TOKENS['kannada']),
            'voice_minute' => VideoBuilder::CHARS_PER_MINUTE / 1e6 * $perMillion,
            'render_minute' => $r['render_per_hour'] !== null ? self::RENDER_HOURS_PER_MINUTE * $r['render_per_hour'] : null,
            'voice_name' => $voice ? ($voice->provider === 'sarvam' ? 'Sarvam '.($voice->settings['model'] ?? 'bulbul:v3') : ucfirst($voice->provider)) : 'Sarvam bulbul:v3 (list price)',
            'kannada_on' => VideoBuilder::kannadaOn(),
        ];
    }

    /** What each topic still needs and what it would cost. */
    public function estimate(Collection $topics): array
    {
        $summary = $this->studio->summaries($topics);
        $items = $this->studio->itemsFor($topics);
        $patterns = DB::table('patterns')->whereIn('topic_id', $topics->pluck('id'))->where('is_active', true)
            ->selectRaw('topic_id, count(*) as n')->groupBy('topic_id')->pluck('n', 'topic_id');
        $p = $this->prices();
        $rows = [];
        foreach ($topics as $t) {
            $s = $summary[$t->id];
            $pack = collect(['notes', 'key_formulas', 'flashcards', 'examiner_card', 'tips', 'traps'])->contains(fn ($k) => $s['assets'][$k]['state'] === 'missing');
            $kinds = collect($items[$t->id]['scripts'] ?? [])->map(fn ($c) => VideoSet::kindOf($c))->unique()->count();
            $parts = max(0, count(VideoSet::CHUNKS) - $kinds);
            [$levels, $perLevel, $questions] = $this->questionPlan($s['assets']['questions'], (int) ($patterns[$t->id] ?? self::DEFAULT_PATTERNS));
            $minutesEn = $s['assets']['video_en']['state'] === 'missing' ? self::MINUTES_PER_TOPIC : 0;
            $minutesKn = $p['kannada_on'] && $s['assets']['video_kn']['state'] === 'missing' ? self::MINUTES_PER_TOPIC : 0;
            $ai = ($pack ? $p['pack'] : 0) + $parts * $p['part'] + $questions * $p['question'] + ($minutesKn ? $p['kannada_text'] : 0);
            $voice = ($minutesEn + $minutesKn) * $p['voice_minute'];
            $render = $p['render_minute'] !== null ? ($minutesEn + $minutesKn) * $p['render_minute'] : null;
            $rows[] = [
                'topic_id' => $t->id, 'title' => $t->title, 'pack' => $pack, 'parts' => $parts, 'questions' => $questions,
                'levels' => $levels, 'per_level' => $perLevel, 'minutes_en' => $minutesEn, 'minutes_kn' => $minutesKn,
                'ai' => round($ai, 2), 'voice' => round($voice, 2), 'render' => $render === null ? null : round($render, 2),
                'text_total' => round($ai, 2), 'video_total' => round($voice + (float) $render, 2),
                'nothing' => ! $pack && $parts === 0 && $questions === 0 && $minutesEn === 0 && $minutesKn === 0,
            ];
        }

        return ['rows' => $rows, 'prices' => $p];
    }

    /**
     * Levels still short of the target, questions per pattern and level, and how many that makes.
     *
     * @return array{0: list<int>, 1: int, 2: int}
     */
    private function questionPlan(array $q, int $patterns): array
    {
        $levels = [];
        $shortest = 0;
        for ($l = 1; $l <= ($q['top'] ?? Levels::NEET_TOP); $l++) {
            $have = ($q['levels'][$l]['approved'] ?? 0) + ($q['levels'][$l]['waiting'] ?? 0);
            $short = max(0, ($q['per_level'] ?? 5) - $have);
            if ($short > 0) {
                $levels[] = $l;
                $shortest = max($shortest, $short);
            }
        }
        $perLevel = $levels ? max(1, min(5, (int) ceil($shortest / max(1, $patterns)))) : 0;

        return [$levels, $perLevel, count($levels) * $perLevel * max(1, $patterns)];
    }

    /** Starts the text work (topic packs, video-set parts, questions) for the chosen topics within a budget. */
    public function start(User $user, Unit $unit, Collection $topics, float $budget): StudioRun
    {
        $estimate = $this->estimate($topics);
        $work = collect($estimate['rows'])->filter(fn ($r) => $r['pack'] || $r['parts'] > 0 || $r['questions'] > 0);
        if ($work->isEmpty()) {
            throw ValidationException::withMessages(['topics' => 'These topics have all their text content already. Build videos from the lesson pages once the 3D scenes are approved.']);
        }
        $cost = round($work->sum('text_total'), 2);
        if ($budget < $cost) {
            throw ValidationException::withMessages(['budget' => 'The budget is below the estimate (₹'.number_format($cost, 0).'). Raise it or choose fewer topics.']);
        }
        $run = StudioRun::query()->create([
            'unit_id' => $unit->id, 'topic_ids' => $work->pluck('topic_id')->values()->all(), 'estimate' => ['text' => $cost, 'rows' => $work->values()->all()],
            'budget' => $budget, 'started_by' => $user->id,
        ]);
        $byId = $topics->keyBy('id');
        foreach ($work as $row) {
            $this->generator->start($byId[$row['topic_id']], $user, [
                'levels' => $row['levels'] ?: [1], 'per_level' => max(1, $row['per_level']), 'include_pack' => $row['pack'],
                'video_set' => $row['parts'] > 0, 'studio_run_id' => $run->id, 'questions' => $row['questions'] > 0,
            ]);
        }

        return $run;
    }

    /** Rupees the run's jobs have used so far (from usage tagged with the run). */
    public function spent(StudioRun $run): float
    {
        return round(UsageEvent::query()->where('source', $run->source())->get()
            ->sum(fn (UsageEvent $u) => (float) $this->rates->rupees($u->category, $u->provider, $u->unit, (float) $u->quantity)), 2);
    }

    public function withinBudget(StudioRun $run): bool
    {
        if ($run->status === 'stopped') {
            return false;
        }
        if ($this->spent($run) >= $run->budget) {
            $run->update(['status' => 'stopped', 'finished_at' => now()]);

            return false;
        }

        return true;
    }

    /** Runs of a chapter, newest first, with spend and progress. */
    public function runs(Unit $unit): array
    {
        return StudioRun::query()->with('starter:id,name')->where('unit_id', $unit->id)->latest('id')->limit(10)->get()->map(function (StudioRun $run) {
            $jobs = GenerationRun::query()->where('options->studio_run_id', $run->id)->get(['status', 'jobs_total', 'jobs_done', 'questions_created', 'items_created']);
            if ($run->status === 'running' && $jobs->isNotEmpty() && $jobs->every(fn ($j) => in_array($j->status, ['completed', 'failed'], true))) {
                $run->update(['status' => 'done', 'finished_at' => now()]);
            }

            return [
                'id' => $run->id, 'status' => $run->status, 'budget' => $run->budget, 'estimate' => (float) ($run->estimate['text'] ?? 0),
                'spent' => $this->spent($run), 'topics' => count($run->topic_ids), 'by' => $run->starter?->name,
                'questions' => (int) $jobs->sum('questions_created'), 'items' => (int) $jobs->sum('items_created'),
                'at' => $run->created_at?->toDateTimeString(),
            ];
        })->all();
    }

    /**
     * What "Publish chapter" would approve: topic-pack items and questions that passed every automatic check.
     * Items with failed checks, reported items and "changes requested" stay for a person to fix.
     */
    public function publishable(Collection $topics): array
    {
        $items = collect($this->studio->itemsFor($topics))->flatMap(fn ($i) => array_merge($i['scripts'] ?? [], array_values(array_intersect_key($i, array_flip(['notes', 'key_formulas', 'flashcards', 'examiner_card', 'tips', 'traps', 'mind_map'])))))
            ->unique('id')->values();
        $ready = $items->filter(fn (ContentItem $i) => $i->status === ReviewStatus::InReview && ! $i->paused && $this->checksPassed($i->checks));
        $blockedItems = $items->filter(fn (ContentItem $i) => $i->status === ReviewStatus::ChangesRequested || ($i->status === ReviewStatus::InReview && ($i->paused || ! $this->checksPassed($i->checks))));
        $questions = Question::query()->whereIn('topic_id', $topics->pluck('id'))->whereIn('status', [ReviewStatus::InReview, ReviewStatus::ChangesRequested])->get(['id', 'status', 'flagged', 'paused', 'checks']);
        $readyQ = $questions->filter(fn (Question $q) => $q->status === ReviewStatus::InReview && ! $q->flagged && ! $q->paused
            && ($q->checks['independent_solve']['passed'] ?? false) && ($q->checks['duplicate']['passed'] ?? true));

        return [
            'items' => $ready->pluck('id')->values()->all(), 'questions' => $readyQ->pluck('id')->values()->all(),
            'blocked' => $blockedItems->count() + $questions->count() - $readyQ->count(),
        ];
    }

    public function publish(User $user, Unit $unit, Collection $topics): array
    {
        $plan = $this->publishable($topics);
        DB::transaction(function () use ($user, $unit, $plan) {
            foreach (ContentItem::query()->whereIn('id', $plan['items'])->get() as $item) {
                $this->review->decide($user, $item, ReviewStatus::Approved, 'Published with the chapter in the Content Studio');
            }
            foreach (Question::query()->whereIn('id', $plan['questions'])->get() as $q) {
                $this->review->decide($user, $q, ReviewStatus::Approved, 'Published with the chapter in the Content Studio');
            }
            $unit->update(['published_at' => now(), 'published_by' => $user->id]);
        });

        return $plan;
    }

    /** Reading level is advice only and never blocks (decided 13 Dec 2026). */
    private function checksPassed(?array $checks): bool
    {
        foreach ((array) $checks as $name => $check) {
            if ($name !== 'readability' && is_array($check) && ($check['passed'] ?? true) === false) {
                return false;
            }
        }

        return true;
    }
}
