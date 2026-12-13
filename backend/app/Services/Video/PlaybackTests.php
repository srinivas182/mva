<?php

namespace App\Services\Video;

use App\Models\AppSetting;
use App\Models\LessonVideo;
use App\Models\PlaybackSession;
use App\Models\PlaybackTest;
use App\Models\User;
use App\Models\VideoHosting;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Field test of video providers: links for testers, results, comparison and cost at scale. */
class PlaybackTests
{
    /**
     * Prices to start the cost comparison (USD, checked 13 Dec 2026; HQ can edit them).
     * Bunny: Stream encoding and player free; CDN Asia & Oceania $0.03/GB (Volume network
     * $0.005/GB); storage $0.01/GB per region; DRM $0.005 per licence when used.
     * VdoCipher: prepaid yearly bundles, e.g. Express about $699 for 5,000 GB a year
     * (≈ $0.14/GB), storage about $0.70/GB a year; 18% GST in India.
     */
    public const DEFAULT_COSTS = [
        'minutes_per_student' => 600, 'avg_kbps' => 450, 'library_gb' => 60, 'usd_inr' => 86,
        'bunny_per_gb' => 0.03, 'bunny_storage_per_gb' => 0.02, 'bunny_drm_per_play' => 0, 'plays_per_student' => 60,
        'vdocipher_per_gb' => 0.14, 'vdocipher_storage_per_gb' => 0.06,
    ];

    public const SCALES = [1000, 10000, 50000];

    public function create(array $data, User $user): PlaybackTest
    {
        $videos = LessonVideo::query()->whereIn('id', $data['video_ids'])->get();
        if ($videos->count() !== count($data['video_ids'])) {
            throw ValidationException::withMessages(['video_ids' => 'Choose built lesson videos.']);
        }
        foreach ($videos as $video) {
            if (empty($video->output['mp4'])) {
                throw ValidationException::withMessages(['video_ids' => "“{$video->title}” has not been built yet."]);
            }
        }

        return PlaybackTest::create([
            'title' => $data['title'], 'video_ids' => array_values(array_map('intval', $data['video_ids'])),
            'providers' => array_values($data['providers']), 'watch_seconds' => (int) ($data['watch_seconds'] ?? 60),
            'created_by' => $user->id,
        ]);
    }

    /** The rounds a tester plays: every lesson from every provider, in a shuffled order per tester. */
    public function rounds(PlaybackTest $test): array
    {
        $videos = LessonVideo::query()->whereIn('id', $test->video_ids)->get()->keyBy('id');
        $rounds = [];
        foreach ($test->video_ids as $id) {
            foreach ($test->providers as $provider) {
                if ($videos->has($id)) {
                    $rounds[] = ['video_id' => $id, 'provider' => $provider, 'title' => $videos[$id]->title];
                }
            }
        }

        return $rounds;
    }

    /** Whether each round's video is ready on its provider. */
    public function readiness(PlaybackTest $test): array
    {
        $hostings = VideoHosting::query()->whereIn('lesson_video_id', $test->video_ids)->with('video')->get();

        return collect($this->rounds($test))->map(function ($r) use ($hostings) {
            if ($r['provider'] === 'mva') {
                return $r + ['ready' => true, 'status' => 'ready'];
            }
            $h = $hostings->first(fn ($h) => $h->lesson_video_id === $r['video_id'] && $h->provider === $r['provider']);

            return $r + ['ready' => (bool) $h?->isCurrent(), 'status' => $h?->status ?? 'not copied'];
        })->all();
    }

    public function record(PlaybackTest $test, array $data, ?string $userAgent): PlaybackSession
    {
        return $test->sessions()->create(array_merge($data, ['user_agent' => mb_substr((string) $userAgent, 0, 300)]));
    }

    /** Comparison per provider, and per provider and network. */
    public function report(PlaybackTest $test): array
    {
        $sessions = $test->sessions()->get();

        return [
            'providers' => collect($test->providers)->mapWithKeys(fn ($p) => [$p => self::summarise($sessions->where('provider', $p))])->all(),
            'networks' => $sessions->groupBy('network')->map(
                fn (Collection $byNet) => collect($test->providers)->mapWithKeys(fn ($p) => [$p => self::summarise($byNet->where('provider', $p))])->all()
            )->all(),
            'testers' => $sessions->pluck('tester')->unique()->count(),
            'places' => $sessions->pluck('place')->filter()->unique()->values()->all(),
            'sessions' => $sessions->count(),
        ];
    }

    public static function summarise(Collection $s): array
    {
        $played = $s->where('failed', false);
        $watched = max(1, $played->sum('watched_seconds'));
        $rated = $played->whereNotNull('smooth');
        $answered = $played->whereNotNull('readable');

        return [
            'sessions' => $s->count(),
            'failed_pct' => $s->count() ? (int) round(100 * $s->where('failed', true)->count() / $s->count()) : null,
            'start_median_s' => self::percentile($played->pluck('startup_ms')->filter()->all(), 50),
            'start_p90_s' => self::percentile($played->pluck('startup_ms')->filter()->all(), 90),
            'stall_pct' => $played->count() ? round(100 * $played->sum('stall_ms') / ($watched * 1000), 1) : null,
            'stalls_per_min' => $played->count() ? round($played->sum('stalls') / ($watched / 60), 2) : null,
            'no_stall_pct' => $played->count() ? (int) round(100 * $played->where('stalls', 0)->count() / $played->count()) : null,
            'readable_pct' => $answered->count() ? (int) round(100 * $answered->where('readable', true)->count() / $answered->count()) : null,
            'smooth_avg' => $rated->count() ? round($rated->avg('smooth'), 1) : null,
            'avg_height' => $played->whereNotNull('avg_height')->count() ? (int) round($played->whereNotNull('avg_height')->avg('avg_height')) : null,
        ];
    }

    /** Percentile of millisecond values, returned in seconds. */
    private static function percentile(array $ms, int $p): ?float
    {
        if (! $ms) {
            return null;
        }
        sort($ms);
        $i = (int) ceil($p / 100 * count($ms)) - 1;

        return round($ms[max(0, $i)] / 1000, 1);
    }

    public function costInputs(): array
    {
        return array_merge(self::DEFAULT_COSTS, (array) AppSetting::get('video_test.costs', []));
    }

    /** Monthly cost in rupees for each provider at 1k / 10k / 50k students. */
    public function costs(?array $inputs = null): array
    {
        $c = $inputs ?? $this->costInputs();
        $rows = [];
        foreach (self::SCALES as $students) {
            $gb = $students * $c['minutes_per_student'] * 60 * $c['avg_kbps'] * 1000 / 8 / 1e9;
            $bunny = $gb * $c['bunny_per_gb'] + $c['library_gb'] * $c['bunny_storage_per_gb'] + $students * $c['plays_per_student'] * $c['bunny_drm_per_play'];
            $vdo = $gb * $c['vdocipher_per_gb'] + $c['library_gb'] * $c['vdocipher_storage_per_gb'];
            $rows[] = [
                'students' => $students, 'gb' => (int) round($gb),
                'bunny' => (int) round($bunny * $c['usd_inr']), 'vdocipher' => (int) round($vdo * $c['usd_inr'] * 1.18),
                'bunny_per_student' => round($bunny * $c['usd_inr'] / $students, 2), 'vdocipher_per_student' => round($vdo * $c['usd_inr'] * 1.18 / $students, 2),
            ];
        }

        return $rows;
    }

    public function decide(array $data, User $user): array
    {
        $decision = ['provider' => $data['provider'], 'reason' => $data['reason'], 'by' => $user->name, 'at' => now()->toDateTimeString()];
        AppSetting::put('video.provider_decision', $decision);
        AppSetting::put('video.provider', $data['provider']);

        return $decision;
    }
}
