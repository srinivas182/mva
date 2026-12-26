<?php

namespace App\Services\Costs;

use App\Models\AppSetting;
use App\Models\Integration;
use App\Models\Student;
use App\Models\UsageEvent;

/**
 * What one student costs per month, what MVA keeps from a package price, and the highest
 * partner commission that still leaves HQ's target margin. Commission is a share of net
 * revenue (after GST and refunds), never of the price the student paid.
 *
 * Each cost line uses measured usage from the last 30 days when there is enough of it
 * (at least MIN_ACTIVE active students), otherwise HQ's estimate.
 */
class UnitEconomics
{
    public const MIN_ACTIVE = 20;

    public const DEFAULTS = [
        'price_inr' => 500, 'gst_pct' => 18, 'gateway_pct' => 2, 'refunds_pct' => 2, 'target_margin_pct' => 30,
        'expected_students' => 1000, 'production_months' => 12,
        // Estimates per student per month, used until real usage is measured.
        'ai_tokens_in' => 270000, 'ai_tokens_out' => 54000,
        'whatsapp_auth' => 2, 'whatsapp_utility' => 8, 'sms' => 1,
        'video_gb' => 2.0, 'video_inr_per_gb' => 2.6,
        'servers_inr_month' => 15000, 'team_inr_month' => 0,
    ];

    public function __construct(private readonly Rates $rates) {}

    public function assumptions(): array
    {
        return array_merge(self::DEFAULTS, (array) AppSetting::get('economics.assumptions', []));
    }

    public function calculate(?array $a = null): array
    {
        $a ??= $this->assumptions();
        $r = $this->rates->all();
        $model = Integration::query()->where('kind', Integration::KIND_AI)->first()?->settings['model'] ?? 'claude-sonnet-5-5';
        $measured = $this->measured();
        $active = max(1, $measured['active']);
        $useMeasured = $measured['active'] >= self::MIN_ACTIVE;

        $aiEstimate = isset($r['ai'][$model]) ? ($a['ai_tokens_in'] / 1e6 * $r['ai'][$model]['in'] + $a['ai_tokens_out'] / 1e6 * $r['ai'][$model]['out']) * $r['usd_inr'] : 0;
        $msgEstimate = $a['whatsapp_auth'] * $r['message']['whatsapp_auth'] + $a['whatsapp_utility'] * $r['message']['whatsapp_utility'] + $a['sms'] * $r['message']['sms'];
        $videoEstimate = $a['video_gb'] * $a['video_inr_per_gb'];
        $students = max(1, (int) $a['expected_students']);
        $productionEstimate = $measured['production_year'] / ($students * max(1, (int) $a['production_months']));

        $line = fn (string $key, string $label, float $estimate, ?float $real) => [
            'key' => $key, 'label' => $label, 'estimate' => round($estimate, 2), 'measured' => $real !== null ? round($real, 2) : null,
            'value' => round($useMeasured && $real !== null ? $real : $estimate, 2), 'source' => $useMeasured && $real !== null ? 'measured' : 'estimate',
        ];
        $costs = [
            $line('ai', 'AI (doubts, tips, personalisation)', $aiEstimate, $measured['student']['ai'] / $active),
            $line('video', 'Video delivery', $videoEstimate, $measured['video_inr'] !== null ? $measured['video_inr'] / $active : null),
            $line('messages', 'WhatsApp and SMS', $msgEstimate, $measured['student']['message'] / $active),
            $line('servers', 'Servers and storage', $a['servers_inr_month'] / $students, null),
            $line('team', 'Support team', $a['team_inr_month'] / $students, null),
            $line('production', 'Content production spread over students', $productionEstimate, null),
        ];

        $price = (float) $a['price_inr'];
        $net = $price / (1 + $a['gst_pct'] / 100);
        $gst = $price - $net;
        $gateway = $price * $a['gateway_pct'] / 100;
        $refunds = $net * $a['refunds_pct'] / 100;
        $keep = $net - $refunds;
        $costTotal = array_sum(array_column($costs, 'value'));
        $margin = $keep - $gateway - $costTotal;
        $target = $net * $a['target_margin_pct'] / 100;
        $maxCommission = $keep > 0 ? max(0, ($margin - $target) / $keep) : 0;
        $at = fn (float $pct) => ['pct' => $pct, 'commission' => round($keep * $pct / 100, 2), 'left' => round($margin - $keep * $pct / 100, 2), 'left_pct' => $net > 0 ? round(100 * ($margin - $keep * $pct / 100) / $net, 1) : 0];

        return [
            'price' => round($price, 2), 'gst' => round($gst, 2), 'net' => round($net, 2), 'refunds' => round($refunds, 2),
            'gateway' => round($gateway, 2), 'costs' => $costs, 'cost_total' => round($costTotal, 2),
            'margin' => round($margin, 2), 'margin_pct' => $net > 0 ? round(100 * $margin / $net, 1) : 0,
            'target' => round($target, 2), 'max_commission_pct' => round(100 * $maxCommission, 1),
            'examples' => [$at(20.0), $at(30.0), $at(50.0)],
            'measured' => $measured + ['used' => $useMeasured, 'min_active' => self::MIN_ACTIVE], 'model' => $model,
        ];
    }

    /** Last 30 days of student running costs and the last 12 months of production costs, in rupees. */
    public function measured(): array
    {
        $since = now()->subDays(30)->toDateString();
        $student = ['ai' => 0.0, 'message' => 0.0];
        $breakdown = [];
        foreach (UsageEvent::query()->where('day', '>=', now()->subDays(365)->toDateString())->selectRaw('category, purpose, provider, unit, sum(quantity) as q, max(day) as last_day, min(day) as first_day')
            ->groupBy('category', 'purpose', 'provider', 'unit')->get() as $row) {
            // Only the last 30 days count for running costs; re-query that window per line.
            $q30 = (float) UsageEvent::query()->where(['category' => $row->category, 'purpose' => $row->purpose, 'provider' => $row->provider, 'unit' => $row->unit])
                ->where('day', '>=', $since)->sum('quantity');
            $rupees30 = $this->rates->rupees($row->category, $row->provider, $row->unit, $q30);
            $rupeesYear = $this->rates->rupees($row->category, $row->provider, $row->unit, (float) $row->q);
            if ($row->purpose === 'student' && isset($student[$row->category])) {
                $student[$row->category] += (float) $rupees30;
            }
            $breakdown[] = [
                'category' => $row->category, 'purpose' => $row->purpose, 'provider' => $row->provider, 'unit' => $row->unit,
                'quantity_30d' => round($q30, 2), 'rupees_30d' => $rupees30 !== null ? round($rupees30, 2) : null,
                'quantity_year' => round((float) $row->q, 2), 'rupees_year' => $rupeesYear !== null ? round($rupeesYear, 2) : null,
            ];
        }
        $production = array_sum(array_map(fn ($b) => $b['purpose'] === 'production' ? (float) $b['rupees_year'] : 0, $breakdown));
        $summary = app(VideoCosts::class)->summary();

        return [
            'active' => Student::query()->where('last_seen_at', '>=', now()->subDays(30))->count(),
            'student' => $student, 'production_year' => $production,
            'video_inr' => $summary['month_inr'] !== null ? (float) $summary['month_inr'] : null,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Sprint 25D: the three-year plan agreed on 25 Dec 2026 (year 1 free for target colleges, year 2
     * a minimal fee, year 3 an increase). Per year: students, cost per student per month by line,
     * the monthly bill, what fees bring in after GST, gateway and refunds, and the gap HQ funds.
     * AI is a blend: the large model for doubts and explanations, the small model for tips and
     * routine personalisation ("ai_large_share" of the tokens).
     */
    public const PLAN = [
        'ai_large_share' => 0.2,
        'ai_large' => 'claude-sonnet-5-5',
        'ai_small' => 'claude-haiku-5-5',
        'paying_share' => 0.6,
        'years' => [
            ['year' => 1, 'students' => 5000, 'price_inr' => 0, 'servers_inr_month' => 15000],
            ['year' => 2, 'students' => 20000, 'price_inr' => 99, 'servers_inr_month' => 45000],
            ['year' => 3, 'students' => 60000, 'price_inr' => 199, 'servers_inr_month' => 120000],
        ],
    ];

    public function planAssumptions(): array
    {
        return array_replace_recursive(self::PLAN, (array) AppSetting::get('economics.plan', []));
    }

    public function plan(?array $p = null): array
    {
        $p ??= $this->planAssumptions();
        $a = $this->assumptions();
        $r = $this->rates->all();
        $tokens = fn (string $model) => isset($r['ai'][$model]) ? ($a['ai_tokens_in'] / 1e6 * $r['ai'][$model]['in'] + $a['ai_tokens_out'] / 1e6 * $r['ai'][$model]['out']) * $r['usd_inr'] : 0.0;
        $ai = $p['ai_large_share'] * $tokens($p['ai_large']) + (1 - $p['ai_large_share']) * $tokens($p['ai_small']);
        $messages = $a['whatsapp_auth'] * $r['message']['whatsapp_auth'] + $a['whatsapp_utility'] * $r['message']['whatsapp_utility'] + $a['sms'] * $r['message']['sms'];
        $video = $a['video_gb'] * $a['video_inr_per_gb'];
        $production = $this->measured()['production_year'] / 12;

        $years = [];
        foreach ($p['years'] as $y) {
            $students = max(1, (int) $y['students']);
            $lines = [
                'ai' => $ai, 'video' => $video, 'messages' => $messages,
                'servers' => $y['servers_inr_month'] / $students, 'team' => $a['team_inr_month'] / $students, 'production' => $production / $students,
            ];
            $perStudent = array_sum($lines);
            $price = (float) $y['price_inr'];
            $net = $price / (1 + $a['gst_pct'] / 100);
            $perPayer = $net * (1 - $a['refunds_pct'] / 100) - $price * $a['gateway_pct'] / 100;
            $income = $price > 0 ? $perPayer * $students * $p['paying_share'] : 0.0;
            $bill = $perStudent * $students;
            $years[] = [
                'year' => (int) $y['year'], 'students' => $students, 'price_inr' => $price,
                'per_student' => array_map(fn ($v) => round($v, 2), $lines), 'per_student_total' => round($perStudent, 2),
                'month_bill' => (int) round($bill), 'month_income' => (int) round($income), 'month_gap' => (int) round($bill - $income),
                'year_gap' => (int) round(12 * ($bill - $income)),
            ];
        }

        return ['assumptions' => $p, 'years' => $years];
    }
}
