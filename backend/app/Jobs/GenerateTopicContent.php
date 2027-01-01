<?php

namespace App\Jobs;

use App\Models\GenerationRun;
use App\Models\StudioRun;
use App\Services\Content\ContentGenerator;
use App\Services\Content\VideoSet;
use App\Services\Costs\Usage;
use App\Services\Studio\Production;
use App\Services\Studio\StudyMaterial;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Patterns and topic pack for a topic, then one question job per pattern × level. */
class GenerateTopicContent implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public GenerationRun $run) {}

    public function handle(ContentGenerator $generator): void
    {
        $studio = isset($this->run->options['studio_run_id']) ? StudioRun::find($this->run->options['studio_run_id']) : null;
        if ($studio && ! app(Production::class)->withinBudget($studio)) {
            $this->run->update(['status' => 'completed', 'error' => 'Stopped: the run reached its budget.', 'finished_at' => now()]);

            return;
        }
        Usage::tagged($studio?->source(), fn () => $this->work($generator));
    }

    private function work(ContentGenerator $generator): void
    {
        $run = $this->run;
        $topic = $run->topic;
        $run->update(['status' => 'running']);

        $generator->ensurePatterns($topic, (bool) ($run->options['refresh_patterns'] ?? false));
        if ($run->options['include_pack'] ?? true) {
            $generator->generatePack($topic, $run);
            app(StudyMaterial::class)->ensureMindMap($topic->fresh()); // Sprint 28D: the mind map comes with the pack
        }
        if ($run->options['video_set'] ?? false) {
            app(VideoSet::class)->generate($topic->fresh(), $run); // Sprint 18B: the six-chunk video set
        }

        $patterns = ($run->options['questions'] ?? true) ? $topic->patterns()->where('is_active', true)->get() : collect();
        $levels = $run->options['levels'] ?? ContentGenerator::DEFAULT_LEVELS;
        $run->update(['jobs_total' => $patterns->count() * count($levels)]);
        if ($run->jobs_total === 0) {
            $run->update(['status' => 'completed', 'finished_at' => now()]);

            return;
        }
        foreach ($patterns as $pattern) {
            foreach ($levels as $level) {
                GenerateQuestions::dispatch($run->id, $pattern->id, (int) $level, (int) ($run->options['per_level'] ?? 2));
            }
        }
    }

    public function failed(Throwable $e): void
    {
        $this->run->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000), 'finished_at' => now()]);
    }
}
