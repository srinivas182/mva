<?php

namespace App\Services\Video;

use App\Models\Integration;
use App\Models\VideoHosting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * VdoCipher: DRM-protected video. Upload uses an S3 form policy from VdoCipher; playback needs
 * a one-time OTP per viewer and VdoCipher's own player (iframe).
 */
class VdoCipher implements VideoHost
{
    public const API = 'https://dev.vdocipher.com/api';

    private function client(Integration $i): PendingRequest
    {
        return Http::baseUrl(self::API)
            ->withHeaders(['Authorization' => 'Apisecret '.($i->credentials['api_key'] ?? '')])
            ->acceptJson()->timeout(60);
    }

    public function test(Integration $integration): string
    {
        $r = $this->client($integration)->get('/videos', ['page' => 1, 'limit' => 1]);
        if (! $r->successful()) {
            throw new RuntimeException(in_array($r->status(), [401, 403], true) ? 'VdoCipher refused the API secret.' : "VdoCipher answered {$r->status()}.");
        }

        return 'Connected ('.($r->json('count') ?? 0).' videos).';
    }

    public function upload(VideoHosting $hosting, Integration $integration, string $mp4Path, ?string $captionsPath): void
    {
        $video = $hosting->video;
        $query = array_filter(['title' => mb_strimwidth("MVA {$video->id} v{$video->version} · {$video->title}", 0, 190, '…'), 'folderId' => $integration->settings['folder_id'] ?? null]);
        $creds = $this->client($integration)->put('/videos?'.http_build_query($query));
        $payload = $creds->json('clientPayload');
        if (! $creds->successful() || ! $payload || ! $creds->json('videoId')) {
            throw new RuntimeException("VdoCipher did not give upload details ({$creds->status()}).");
        }
        $hosting->update(['remote_id' => $creds->json('videoId'), 'status' => 'uploading']);

        // S3 form upload: policy fields first, the file must be the last part.
        $parts = [];
        foreach (['policy', 'key', 'x-amz-signature', 'x-amz-algorithm', 'x-amz-date', 'x-amz-credential'] as $field) {
            $parts[] = ['name' => $field, 'contents' => (string) ($payload[$field] ?? '')];
        }
        $parts[] = ['name' => 'success_action_status', 'contents' => '201'];
        $parts[] = ['name' => 'success_action_redirect', 'contents' => ''];
        $parts[] = ['name' => 'file', 'contents' => fopen($mp4Path, 'r'), 'filename' => 'lesson.mp4'];
        $up = Http::asMultipart()->timeout(3600)->post((string) $payload['uploadLink'], $parts);
        if (! $up->successful()) {
            throw new RuntimeException("VdoCipher upload failed ({$up->status()}).");
        }
        if ($captionsPath && is_file($captionsPath)) {
            $this->client($integration)->asMultipart()
                ->post("/videos/{$hosting->remote_id}/files?language=en", [
                    ['name' => 'file', 'contents' => fopen($captionsPath, 'r'), 'filename' => 'captions.vtt'],
                ]);
        }
        $hosting->update(['status' => 'processing']);
    }

    public function refresh(VideoHosting $hosting, Integration $integration): void
    {
        $r = $this->client($integration)->get("/videos/{$hosting->remote_id}");
        if (! $r->successful()) {
            throw new RuntimeException("VdoCipher answered {$r->status()}.");
        }
        $status = strtolower((string) $r->json('status'));
        $failed = str_contains($status, 'error') || str_contains($status, 'fail');
        $hosting->update([
            'status' => $status === 'ready' ? 'ready' : ($failed ? 'failed' : 'processing'),
            'error' => $failed ? 'VdoCipher could not process the video.' : null,
            'meta' => array_merge($hosting->meta ?? [], ['host_status' => $r->json('status'), 'length' => $r->json('length')]),
        ]);
    }

    public function playback(VideoHosting $hosting, Integration $integration, int $ttl = 3600): array
    {
        $r = $this->client($integration)->post("/videos/{$hosting->remote_id}/otp", ['ttl' => $ttl]);
        if (! $r->successful() || ! $r->json('otp')) {
            throw new RuntimeException("VdoCipher did not give a playback code ({$r->status()}).");
        }

        return ['type' => 'vdocipher', 'otp' => $r->json('otp'), 'playbackInfo' => $r->json('playbackInfo')];
    }
}
