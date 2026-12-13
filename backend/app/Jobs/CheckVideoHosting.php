<?php

namespace App\Jobs;

use App\Models\VideoHosting;
use App\Services\Video\VideoHosts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Polls the host every 30 seconds until the copy is ready or failed (up to 2 hours). */
class CheckVideoHosting implements ShouldQueue
{
    use Queueable;

    public const MAX_CHECKS = 240;

    public function __construct(public int $hostingId, public int $check = 1) {}

    public function handle(VideoHosts $hosts): void
    {
        $hosting = VideoHosting::find($this->hostingId);
        if (! $hosting) {
            return;
        }
        if (! $hosts->refresh($hosting)) {
            if ($this->check < self::MAX_CHECKS) {
                self::dispatch($this->hostingId, $this->check + 1)->delay(now()->addSeconds(30));
            } else {
                $hosting->update(['status' => 'failed', 'error' => 'The host was still processing after 2 hours.']);
            }
        }
    }
}
