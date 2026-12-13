<?php

namespace App\Http\Controllers;

use App\Models\LessonVideo;
use App\Models\PlaybackTest;
use App\Models\VideoHosting;
use App\Services\Video\PlaybackTests;
use App\Services\Video\VideoHosts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * The page testers open on their own phone (no login; the long random link is the key).
 * Kept tiny so it loads on 2G; videos are what is being measured.
 */
class PlayTestController extends Controller
{
    private function open(string $code): PlaybackTest
    {
        $test = PlaybackTest::query()->where('code', $code)->firstOrFail();
        abort_unless($test->is_open, 410, 'This test has finished. Thank you!');

        return $test;
    }

    public function show(string $code, PlaybackTests $tests): View
    {
        $test = $this->open($code);

        return view('playtest', [
            'test' => $test,
            'config' => [
                'code' => $test->code, 'title' => $test->title, 'watch' => $test->watch_seconds,
                'rounds' => $tests->rounds($test), 'networks' => PlaybackTest::NETWORKS,
            ],
        ]);
    }

    /** Fresh playback details for one round (VdoCipher needs a new one-time code each time). */
    public function play(string $code, LessonVideo $video, string $provider, VideoHosts $hosts): JsonResponse
    {
        $test = $this->open($code);
        abort_unless(in_array($video->id, $test->video_ids, true) && in_array($provider, $test->providers, true), 404);
        if ($provider === 'mva') {
            return response()->json(['type' => 'hls', 'hls' => url("/t/{$code}/hls/{$video->id}/".basename((string) ($video->output['master'] ?? 'master.m3u8')))]);
        }
        $hosting = VideoHosting::query()->where('lesson_video_id', $video->id)->where('provider', $provider)->first();
        if (! $hosting?->isCurrent()) {
            return response()->json(['message' => 'This lesson is not ready on '.VideoHosting::PROVIDERS[$provider].' yet.'], 409);
        }
        try {
            return response()->json($hosts->playback($hosting, 3 * 3600));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not start this video. Skip it and continue.'], 502);
        }
    }

    /** Our own HLS files, for the baseline round. */
    public function hls(string $code, LessonVideo $video, string $path): BinaryFileResponse
    {
        $test = $this->open($code);
        abort_unless(in_array($video->id, $test->video_ids, true) && in_array('mva', $test->providers, true), 404);
        abort_unless((bool) preg_match('#^(master\.m3u8|captions\.vtt|(\d{3,4}p|audio)/(index\.m3u8|seg_\d{3,5}\.ts))$#', $path), 404);
        $dir = dirname((string) ($video->output['master'] ?? ''));
        $disk = Storage::disk('media');
        abort_unless($dir && $disk->exists("{$dir}/{$path}"), 404);
        $type = str_ends_with($path, '.m3u8') ? 'application/vnd.apple.mpegurl' : (str_ends_with($path, '.ts') ? 'video/mp2t' : 'text/vtt');

        return response()->file($disk->path("{$dir}/{$path}"), ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=3600']);
    }

    public function store(Request $request, string $code, PlaybackTests $tests): JsonResponse
    {
        $test = $this->open($code);
        $data = $request->validate([
            'lesson_video_id' => ['required', 'integer', Rule::in($test->video_ids)],
            'provider' => ['required', Rule::in($test->providers)],
            'tester' => ['required', 'string', 'max:80'],
            'place' => ['nullable', 'string', 'max:80'],
            'network' => ['required', Rule::in(array_keys(PlaybackTest::NETWORKS))],
            'phone' => ['nullable', 'string', 'max:80'],
            'connection' => ['nullable', 'array'],
            'connection.type' => ['nullable', 'string', 'max:20'],
            'connection.downlink' => ['nullable', 'numeric', 'between:0,10000'],
            'connection.rtt' => ['nullable', 'numeric', 'between:0,100000'],
            'startup_ms' => ['nullable', 'integer', 'between:0,600000'],
            'stalls' => ['required', 'integer', 'between:0,1000'],
            'stall_ms' => ['required', 'integer', 'between:0,3600000'],
            'watched_seconds' => ['required', 'integer', 'between:0,7200'],
            'avg_height' => ['nullable', 'integer', 'between:0,2160'],
            'min_height' => ['nullable', 'integer', 'between:0,2160'],
            'failed' => ['required', 'boolean'],
            'error' => ['nullable', 'string', 'max:300'],
            'readable' => ['nullable', 'boolean'],
            'smooth' => ['nullable', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);
        $data['connection'] = isset($data['connection']) ? array_intersect_key($data['connection'], array_flip(['type', 'downlink', 'rtt'])) : null;
        $tests->record($test, $data, $request->userAgent());

        return response()->json(['ok' => true]);
    }
}
