<?php

namespace App\Services\Video;

use App\Jobs\CheckVideoHosting;
use App\Jobs\UploadToVideoHost;
use App\Models\Integration;
use App\Models\LessonVideo;
use App\Models\User;
use App\Models\VideoHosting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/** HQ connects Bunny Stream and VdoCipher, copies lesson videos to them and asks for playback. */
class VideoHosts
{
    public function driver(string $provider): VideoHost
    {
        return match ($provider) {
            'bunny' => app(BunnyStream::class),
            'vdocipher' => app(VdoCipher::class),
        };
    }

    public function integration(string $provider): ?Integration
    {
        return Integration::query()->where('kind', Integration::KIND_VIDEO_HOST)->where('provider', $provider)->first();
    }

    /** Saves a provider's keys; blank secret fields keep what is stored. */
    public function save(array $data, User $user): Integration
    {
        $integration = Integration::firstOrNew(['kind' => Integration::KIND_VIDEO_HOST, 'provider' => $data['provider']]);
        $credentials = $integration->credentials ?? [];
        foreach (['api_key', 'cdn_token_key', 'embed_token_key'] as $field) {
            if (! empty($data[$field])) {
                $credentials[$field] = $data[$field];
            }
        }
        if (empty($credentials['api_key'])) {
            throw ValidationException::withMessages(['api_key' => $data['provider'] === 'bunny' ? 'Enter the library API key.' : 'Enter the API secret.']);
        }
        $settings = $data['provider'] === 'bunny'
            ? ['library_id' => $data['library_id'] ?? null, 'cdn_hostname' => $data['cdn_hostname'] ?? null]
            : ['folder_id' => $data['folder_id'] ?? null];
        if ($data['provider'] === 'bunny' && empty($settings['library_id'])) {
            throw ValidationException::withMessages(['library_id' => 'Enter the video library ID.']);
        }
        $integration->fill(['credentials' => $credentials, 'settings' => $settings, 'is_active' => true, 'updated_by' => $user->id])->save();

        return $integration;
    }

    public function test(Integration $integration): array
    {
        try {
            $message = $this->driver($integration->provider)->test($integration);
            $integration->update(['last_checked_at' => now(), 'last_check_ok' => true, 'last_check_message' => $message]);

            return ['ok' => true, 'message' => $message];
        } catch (Throwable $e) {
            $integration->update(['last_checked_at' => now(), 'last_check_ok' => false, 'last_check_message' => mb_strimwidth($e->getMessage(), 0, 300, '…')]);

            return ['ok' => false, 'message' => $integration->last_check_message];
        }
    }

    /** Queues a copy of the video's latest build on each provider (skips hosts that already have it). */
    public function publish(LessonVideo $video, array $providers): array
    {
        if (empty($video->output['mp4']) || $video->status === 'building') {
            throw ValidationException::withMessages(['video' => 'Build the video first (or wait for the build to finish).']);
        }
        $queued = [];
        foreach ($providers as $provider) {
            if (! $this->integration($provider)) {
                throw ValidationException::withMessages(['providers' => VideoHosting::PROVIDERS[$provider].' is not connected yet.']);
            }
            $hosting = VideoHosting::firstOrNew(['lesson_video_id' => $video->id, 'provider' => $provider]);
            if ($hosting->exists && $hosting->source_version === $video->version && in_array($hosting->status, ['ready', 'processing', 'uploading', 'queued'], true)) {
                continue;
            }
            $hosting->fill(['status' => 'queued', 'source_version' => $video->version, 'error' => null, 'remote_id' => null])->save();
            UploadToVideoHost::dispatch($hosting->id);
            $queued[] = $provider;
        }

        return $queued;
    }

    /** Runs the upload (inside the media job). */
    public function upload(VideoHosting $hosting): void
    {
        $integration = $this->integration($hosting->provider) ?? throw new \RuntimeException('Provider not connected.');
        $video = $hosting->video;
        $disk = Storage::disk('media');
        $mp4 = $video->output['mp4'] ?? null;
        if (! $mp4 || ! $disk->exists($mp4)) {
            throw new \RuntimeException('The built video file is missing; rebuild the video.');
        }
        $captions = ($video->output['captions'] ?? null) ? $disk->path($video->output['captions']) : null;
        try {
            $this->driver($hosting->provider)->upload($hosting, $integration, $disk->path($mp4), $captions);
            CheckVideoHosting::dispatch($hosting->id)->delay(now()->addSeconds(30));
        } catch (Throwable $e) {
            $hosting->update(['status' => 'failed', 'error' => mb_strimwidth($e->getMessage(), 0, 500, '…')]);
        }
    }

    /** Asks the host for progress; returns true when nothing more to wait for. */
    public function refresh(VideoHosting $hosting): bool
    {
        if (! in_array($hosting->status, ['processing'], true) || ! $hosting->remote_id) {
            return true;
        }
        try {
            $this->driver($hosting->provider)->refresh($hosting, $this->integration($hosting->provider));
        } catch (Throwable $e) {
            $hosting->update(['error' => mb_strimwidth($e->getMessage(), 0, 500, '…')]);
        }

        return $hosting->status !== 'processing';
    }

    public function playback(VideoHosting $hosting, int $ttl = 3600): array
    {
        return $this->driver($hosting->provider)->playback($hosting, $this->integration($hosting->provider), $ttl);
    }

    public function describe(?Integration $i): ?array
    {
        return $i ? [
            'id' => $i->id, 'provider' => $i->provider, 'key' => $i->maskedKey(), 'settings' => $i->settings,
            'has_cdn_token' => ! empty($i->credentials['cdn_token_key']), 'has_embed_token' => ! empty($i->credentials['embed_token_key']),
            'last_checked_at' => $i->last_checked_at?->toDateTimeString(), 'last_check_ok' => $i->last_check_ok,
            'last_check_message' => $i->last_check_message,
        ] : null;
    }
}
