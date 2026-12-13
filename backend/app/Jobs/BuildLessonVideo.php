<?php

namespace App\Jobs;

use App\Models\LessonVideo;
use App\Services\Media\VideoBuilder;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Builds one lesson video or trap clip on the long-running media queue. */
class BuildLessonVideo implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public LessonVideo $video)
    {
        $this->onConnection(config('queue.media_connection') ?: config('queue.default'));
        $this->onQueue('media');
    }

    public function uniqueId(): string
    {
        return (string) $this->video->id;
    }

    public function handle(VideoBuilder $builder): void
    {
        $builder->build($this->video);
    }

    public function failed(Throwable $e): void
    {
        $this->video->update(['status' => 'failed', 'progress' => null, 'error' => mb_substr($e->getMessage(), 0, 1000)]);
    }
}
