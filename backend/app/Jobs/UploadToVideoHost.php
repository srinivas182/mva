<?php

namespace App\Jobs;

use App\Models\VideoHosting;
use App\Services\Video\VideoHosts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Copies a built lesson video to Bunny Stream or VdoCipher (media worker: large uploads). */
class UploadToVideoHost implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $hostingId)
    {
        $this->onConnection(config('queue.media_connection') ?: config('queue.default'));
        $this->onQueue('media');
    }

    public function handle(VideoHosts $hosts): void
    {
        $hosting = VideoHosting::with('video')->find($this->hostingId);
        if ($hosting && $hosting->status === 'queued') {
            $hosts->upload($hosting);
        }
    }
}
