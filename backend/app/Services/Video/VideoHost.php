<?php

namespace App\Services\Video;

use App\Models\Integration;
use App\Models\VideoHosting;

/** An outside video host. Credentials come from the HQ integration; nothing is hard-coded. */
interface VideoHost
{
    /** Checks the credentials; returns a short message or throws. */
    public function test(Integration $integration): string;

    /** Uploads the video's latest MP4 and captions; sets remote_id and status "processing". */
    public function upload(VideoHosting $hosting, Integration $integration, string $mp4Path, ?string $captionsPath): void;

    /** Asks the host how processing is going and updates the status. */
    public function refresh(VideoHosting $hosting, Integration $integration): void;

    /** Short-lived playback details for one viewer. */
    public function playback(VideoHosting $hosting, Integration $integration, int $ttl = 3600): array;
}
