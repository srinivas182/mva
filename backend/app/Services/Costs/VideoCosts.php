<?php

namespace App\Services\Costs;

use App\Models\AppSetting;
use App\Models\Integration;
use App\Models\Student;
use App\Models\UsageEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Video delivery cost for the HQ dashboard.
 * - Bunny (pay as you go): this month's charges and balance from its billing API, close to
 *   real time; daily bandwidth from its statistics API.
 * - VdoCipher (prepaid yearly bundle): per-video usage for each day, available the next day
 *   after about 05:30 UTC; turned into rupees at the plan's rate per GB, plus GST.
 * Both: cost per active student this month and a low-balance warning.
 */
class VideoCosts
{
    public const BUNNY_API = 'https://api.bunny.net';

    public const VDO_API = 'https://dev.vdocipher.com/api';

    public function __construct(private readonly Rates $rates) {}

    public function account(string $provider): ?Integration
    {
        return Integration::query()->where('kind', Integration::KIND_VIDEO_ACCOUNT)->where('provider', $provider)->first()
            ?? ($provider === 'vdocipher' ? Integration::query()->where('kind', Integration::KIND_VIDEO_HOST)->where('provider', 'vdocipher')->first() : null);
    }

    public function vdocipherPlan(): array
    {
        return array_merge(['bundle_gb' => null, 'price_usd' => null, 'started_on' => null], (array) AppSetting::get('vdocipher.plan', []));
    }

    public function lowBalanceInr(): int
    {
        return (int) AppSetting::get('video.low_balance_inr', 2000);
    }

    /** Checks an account key. */
    public function test(Integration $i): array
    {
        try {
            if ($i->provider === 'bunny') {
                $b = $this->bunnyBilling($i, fresh: true);

                return ['ok' => true, 'message' => 'Connected. This month so far: $'.number_format($b['month_usd'], 2).', balance $'.number_format($b['balance_usd'], 2).'.'];
            }
            $r = Http::withHeaders(['Authorization' => 'Apisecret '.($i->credentials['api_key'] ?? '')])->acceptJson()->timeout(20)->get(self::VDO_API.'/videos', ['page' => 1, 'limit' => 1]);

            return $r->successful() ? ['ok' => true, 'message' => 'Connected.'] : ['ok' => false, 'message' => "VdoCipher answered {$r->status()}."];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => mb_strimwidth($e->getMessage(), 0, 200, '…')];
        }
    }

    public function bunnyBilling(Integration $i, bool $fresh = false): array
    {
        $load = function () use ($i) {
            $r = Http::withHeaders(['AccessKey' => (string) ($i->credentials['api_key'] ?? '')])->acceptJson()->timeout(20)->get(self::BUNNY_API.'/billing');
            if (! $r->successful()) {
                throw new \RuntimeException($r->status() === 401 ? 'Bunny refused the account API key.' : "Bunny answered {$r->status()}.");
            }

            return ['month_usd' => (float) $r->json('ThisMonthCharges'), 'balance_usd' => (float) $r->json('Balance'), 'at' => now()->toDateTimeString()];
        };

        return $fresh ? $load() : Cache::remember('video-cost:bunny-billing', 900, $load);
    }

    /** Stores a day's GB delivered for each connected provider (run daily for yesterday). */
    public function syncDay(Carbon $day): array
    {
        $done = [];
        if ($bunny = $this->account('bunny')) {
            $r = Http::withHeaders(['AccessKey' => (string) ($bunny->credentials['api_key'] ?? '')])->acceptJson()->timeout(30)
                ->get(self::BUNNY_API.'/statistics', ['dateFrom' => $day->copy()->startOfDay()->toIso8601String(), 'dateTo' => $day->copy()->endOfDay()->toIso8601String()]);
            if ($r->successful()) {
                Usage::put('video', 'student', 'bunny', 'gb', round((float) $r->json('TotalBandwidthUsed') / 1e9, 4), $day->toDateString());
                $done[] = 'bunny';
            }
        }
        if ($vdo = $this->account('vdocipher')) {
            $r = Http::withHeaders(['Authorization' => 'Apisecret '.($vdo->credentials['api_key'] ?? '')])->timeout(60)
                ->post(self::VDO_API.'/account/video-usage', ['date' => $day->toDateString()]);
            if ($r->successful()) {
                Usage::put('video', 'student', 'vdocipher', 'gb', round(self::gbFromCsv($r->body()), 4), $day->toDateString());
                $done[] = 'vdocipher';
            }
        }

        return $done;
    }

    /** Adds the bandwidth column of VdoCipher's per-video CSV (bytes unless the header says MB/GB). */
    public static function gbFromCsv(string $csv): float
    {
        $rows = array_values(array_filter(array_map('str_getcsv', preg_split('/\r\n|\n|\r/', trim($csv)))));
        if (count($rows) < 2) {
            return 0.0;
        }
        $col = null;
        foreach ($rows[0] as $i => $h) {
            if (str_contains(strtolower($h), 'bandwidth')) {
                $col = $i;
                break;
            }
        }
        if ($col === null) {
            return 0.0;
        }
        $head = strtolower($rows[0][$col]);
        $div = str_contains($head, 'gb') ? 1 : (str_contains($head, 'mb') ? 1e3 : 1e9);

        return array_sum(array_map(fn ($r) => (float) ($r[$col] ?? 0), array_slice($rows, 1))) / $div;
    }

    /** The dashboard card. */
    public function summary(): array
    {
        $provider = AppSetting::get('video.provider') ?? ($this->account('bunny') ? 'bunny' : ($this->account('vdocipher') ? 'vdocipher' : null));
        $start = now()->startOfMonth();
        $active = Student::query()->where('last_seen_at', '>=', $start)->count();
        $gbMonth = (float) UsageEvent::query()->where('category', 'video')->where('provider', $provider)->where('day', '>=', $start->toDateString())->sum('quantity');
        $usdInr = $this->rates->all()['usd_inr'];
        $out = ['provider' => $provider, 'active_students' => $active, 'gb_month' => round($gbMonth, 1), 'month_inr' => null, 'balance_inr' => null,
            'bundle_left_gb' => null, 'runs_out_on' => null, 'per_student_inr' => null, 'warning' => null, 'error' => null, 'updated' => null];

        try {
            if ($provider === 'bunny' && ($i = $this->account('bunny'))) {
                $b = $this->bunnyBilling($i);
                $out['month_inr'] = (int) round($b['month_usd'] * $usdInr);
                $out['balance_inr'] = (int) round($b['balance_usd'] * $usdInr);
                $out['updated'] = $b['at'];
                if ($out['balance_inr'] < $this->lowBalanceInr()) {
                    $out['warning'] = 'Bunny balance is low. Recharge so videos keep playing.';
                }
            } elseif ($provider === 'vdocipher') {
                $plan = $this->vdocipherPlan();
                if ($plan['bundle_gb'] && $plan['price_usd']) {
                    $perGb = $plan['price_usd'] / $plan['bundle_gb'] * $usdInr * 1.18;
                    $out['month_inr'] = (int) round($gbMonth * $perGb);
                    $used = $plan['started_on'] ? (float) UsageEvent::query()->where('category', 'video')->where('provider', 'vdocipher')->where('day', '>=', $plan['started_on'])->sum('quantity') : $gbMonth;
                    $out['bundle_left_gb'] = round(max(0, $plan['bundle_gb'] - $used), 1);
                    $daily = (float) UsageEvent::query()->where('category', 'video')->where('provider', 'vdocipher')->where('day', '>=', now()->subDays(14)->toDateString())->sum('quantity') / 14;
                    if ($daily > 0) {
                        $out['runs_out_on'] = now()->addDays((int) floor($out['bundle_left_gb'] / $daily))->toDateString();
                        if (now()->addDays(30)->toDateString() >= $out['runs_out_on']) {
                            $out['warning'] = 'VdoCipher bandwidth runs out within 30 days at the current rate. Top up the bundle.';
                        }
                    }
                }
                $out['updated'] = 'Updated daily, around 11:00 IST';
            }
        } catch (Throwable $e) {
            $out['error'] = mb_strimwidth($e->getMessage(), 0, 200, '…');
        }
        if ($out['month_inr'] !== null && $active > 0) {
            $out['per_student_inr'] = round($out['month_inr'] / $active, 2);
        }

        return $out;
    }
}
