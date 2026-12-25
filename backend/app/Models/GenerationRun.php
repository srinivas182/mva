<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One request to generate content for a topic; tracks progress for the HQ screen. */
class GenerationRun extends Model
{
    protected $fillable = [
        'topic_id', 'status', 'provider', 'options', 'jobs_total', 'jobs_done', 'questions_created',
        'items_created', 'error', 'requested_by', 'finished_at', 'origin',
    ];

    protected function casts(): array
    {
        return ['options' => 'array', 'finished_at' => 'datetime'];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /** Marks one question job finished and closes the run when all are done. */
    public function jobFinished(int $questions = 0): void
    {
        $this->increment('jobs_done');
        if ($questions > 0) {
            $this->increment('questions_created', $questions);
        }
        $this->refresh();
        if ($this->jobs_done >= $this->jobs_total && $this->status === 'running') {
            $this->update(['status' => 'completed', 'finished_at' => now()]);
        }
    }
}
