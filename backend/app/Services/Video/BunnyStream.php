<?php

namespace App\Services\Video;

use App\Models\Integration;
use App\Models\VideoHosting;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Bunny Stream: one video library per environment. Upload is a direct PUT of the MP4; Bunny
 * makes its own quality ladder. Playback is plain HLS from the library's CDN host (so the
 * test page can measure it like our own HLS), signed with the CDN token key when one is set.
 */
class BunnyStream implements VideoHost
{
    public const API = 'https://video.bunnycdn.com';

    private function client(Integration $i): PendingRequest
    {
        return Http::baseUrl(self::API.'/library/'.($i->settings['library_id'] ?? ''))
            ->withHeaders(['AccessKey' => $i->credentials['api_key'] ?? ''])
            ->acceptJson()->timeout(60);
    }

    public function test(Integration $integration): string
    {
        $r = $this->client($integration)->get('/videos', ['page' => 1, 'itemsPerPage' => 1]);
        if (! $r->successful()) {
            throw new RuntimeException($r->status() === 401 ? 'Bunny refused the API key for this library.' : "Bunny answered {$r->status()}.");
        }

        return 'Connected to library '.($integration->settings['library_id'] ?? '').' ('.($r->json('totalItems') ?? 0).' videos).';
    }

    public function upload(VideoHosting $hosting, Integration $integration, string $mp4Path, ?string $captionsPath): void
    {
        $video = $hosting->video;
        $created = $this->client($integration)->post('/videos', ['title' => mb_strimwidth("MVA {$video->id} v{$video->version} · {$video->title}", 0, 190, '…')]);
        if (! $created->successful() || ! $created->json('guid')) {
            throw new RuntimeException("Bunny could not create the video ({$created->status()}).");
        }
        $guid = $created->json('guid');
        $hosting->update(['remote_id' => $guid, 'status' => 'uploading']);

        $put = $this->client($integration)->timeout(3600)
            ->withBody(Utils::streamFor(fopen($mp4Path, 'r')), 'application/octet-stream')
            ->put("/videos/{$guid}");
        if (! $put->successful()) {
            throw new RuntimeException("Bunny upload failed ({$put->status()}).");
        }
        if ($captionsPath && is_file($captionsPath)) {
            $this->client($integration)->post("/videos/{$guid}/captions/en", [
                'srclang' => 'en', 'label' => 'English', 'captionsFile' => base64_encode((string) file_get_contents($captionsPath)),
            ]);
        }
        $hosting->update(['status' => 'processing']);
    }

    public function refresh(VideoHosting $hosting, Integration $integration): void
    {
        $r = $this->client($integration)->get("/videos/{$hosting->remote_id}");
        if (! $r->successful()) {
            throw new RuntimeException("Bunny answered {$r->status()}.");
        }
        // 0 created, 1 uploaded, 2 processing, 3 transcoding, 4 finished, 5 error, 6 upload failed, 7–8 ready (JIT).
        $status = (int) $r->json('status');
        $hosting->update([
            'status' => match (true) {
                in_array($status, [4, 7, 8], true) => 'ready',
                in_array($status, [5, 6], true) => 'failed',
                default => 'processing',
            },
            'error' => in_array($status, [5, 6], true) ? 'Bunny could not process the video.' : null,
            'meta' => array_merge($hosting->meta ?? [], [
                'encode_progress' => $r->json('encodeProgress'), 'resolutions' => $r->json('availableResolutions'),
                'storage_bytes' => $r->json('storageSize'), 'length' => $r->json('length'),
            ]),
        ]);
    }

    public function playback(VideoHosting $hosting, Integration $integration, int $ttl = 3600): array
    {
        $guid = $hosting->remote_id;
        $library = $integration->settings['library_id'] ?? '';
        $expires = time() + $ttl;
        $embed = "https://iframe.mediadelivery.net/embed/{$library}/{$guid}";
        if ($key = $integration->credentials['embed_token_key'] ?? null) {
            $embed .= '?token='.hash('sha256', $key.$guid.$expires).'&expires='.$expires;
        }
        $host = $integration->settings['cdn_hostname'] ?? null;

        return [
            'type' => $host ? 'hls' : 'embed',
            'hls' => $host ? self::signedHls($host, $guid, $integration->credentials['cdn_token_key'] ?? null, $expires) : null,
            'embed' => $embed,
        ];
    }

    /** Bunny CDN token authentication for a whole folder, so every playlist and segment in it plays. */
    public static function signedHls(string $host, string $guid, ?string $key, int $expires): string
    {
        $file = "/{$guid}/playlist.m3u8";
        if (! $key) {
            return "https://{$host}{$file}";
        }
        $folder = "/{$guid}/";
        $raw = hash('sha256', $key.$folder.$expires.'token_path='.$folder, true);
        $token = rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

        return "https://{$host}/bcdn_token={$token}&expires={$expires}&token_path=".rawurlencode($folder).$file;
    }
}
