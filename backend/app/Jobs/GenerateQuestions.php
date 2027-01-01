<?php

namespace App\Jobs;

use App\Models\GenerationRun;
use App\Models\Pattern;
use App\Models\StudioRun;
use App\Services\Content\ContentGenerator;
use App\Services\Costs\Usage;
use App\Services\Studio\Production;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateQuestions implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public int $runId, public int $patternId, public int $level, public int $count) {}

    public function handle(ContentGenerator $generator): void
    {
        $run = GenerationRun::findOrFail($this->runId);
        $pattern = Pattern::with('topic')->findOrFail($this->patternId);
        // Sprint 28C: a Content Studio run stops making questions once it reaches its budget.
        $studio = isset($run->options['studio_run_id']) ? StudioRun::find($run->options['studio_run_id']) : null;
        if ($studio && ! app(Production::class)->withinBudget($studio)) {
            $run->jobFinished();

            return;
        }
        $created = Usage::tagged($studio?->source(), fn () => $generator->generateQuestions($pattern, $this->level, $this->count, $run));
        $run->jobFinished($created);
    }

    public function failed(Throwable $e): void
    {
        $run = GenerationRun::find($this->runId);
        if ($run) {
            $run->update(['error' => mb_substr("L{$this->level}: ".$e->getMessage(), 0, 1000)]);
            $run->jobFinished();
        }
    }
}
