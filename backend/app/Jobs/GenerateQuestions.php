<?php

namespace App\Jobs;

use App\Models\GenerationRun;
use App\Models\Pattern;
use App\Services\Content\ContentGenerator;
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
        $created = $generator->generateQuestions($pattern, $this->level, $this->count, $run);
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
