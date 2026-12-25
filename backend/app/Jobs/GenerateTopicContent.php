<?php

namespace App\Jobs;

use App\Models\GenerationRun;
use App\Services\Content\ContentGenerator;
use App\Services\Content\VideoSet;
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
        $run = $this->run;
        $topic = $run->topic;
        $run->update(['status' => 'running']);

        $generator->ensurePatterns($topic, (bool) ($run->options['refresh_patterns'] ?? false));
        if ($run->options['include_pack'] ?? true) {
            $generator->generatePack($topic, $run);
        }
        if ($run->options['video_set'] ?? false) {
            app(VideoSet::class)->generate($topic->fresh(), $run); // Sprint 18B: the six-chunk video set
        }

        $patterns = $topic->patterns()->where('is_active', true)->get();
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
