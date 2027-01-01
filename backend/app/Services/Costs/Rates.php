<?php

namespace App\Services\Costs;

use App\Models\AppSetting;
use App\Services\Media\MediaSettings;

/**
 * Prices HQ uses to turn usage into rupees. Defaults were checked on 13 Dec 2026 and are
 * editable on the Unit economics page; a blank rate means "not known yet".
 *
 * - Claude API: Sonnet 5.5 $2 / $10 per million input / output tokens; Haiku 5.5 $0.10 / $0.50
 *   (prompts up to 100K tokens).
 * - WhatsApp authentication about ₹0.12–0.19 per OTP; utility about ₹0.16; DLT SMS about
 *   ₹0.17–0.25.
 * - Voice: Sarvam's published price is used until HQ enters its invoice rate (Sprint 27);
 *   Azure/Google and the render server: enter from your invoices.
 */
class Rates
{
    public const DEFAULTS = [
        'usd_inr' => 86.0,
        'ai' => [
            'claude-sonnet-5-5' => ['in' => 2.0, 'out' => 10.0],
            'claude-haiku-5-5' => ['in' => 0.10, 'out' => 0.50],
        ],
        'message' => ['whatsapp_auth' => 0.15, 'whatsapp_utility' => 0.16, 'sms' => 0.20],
        'voice_per_million_chars' => null,
        'render_per_hour' => null,
    ];

    public function all(): array
    {
        return array_replace_recursive(self::DEFAULTS, (array) AppSetting::get('rates', []));
    }

    public function save(array $rates): void
    {
        AppSetting::put('rates', $rates);
    }

    /**
     * Sprint 27: list price per million characters in rupees. Sarvam publishes rupee prices per model;
     * Azure and Google neural voices are about $16 per million characters.
     */
    public static function voiceListPrice(?string $provider, ?string $model, float $usdInr): float
    {
        if ($provider === 'sarvam') {
            return (float) (MediaSettings::SARVAM_INR_PER_MILLION[$model ?? 'bulbul:v3'] ?? 3000);
        }

        return 16 * $usdInr;
    }

    /** Rupees for one usage line, or null when the rate is not known. */
    public function rupees(string $category, string $provider, string $unit, float $quantity): ?float
    {
        $r = $this->all();

        return match ($category) {
            'ai' => isset($r['ai'][$provider]) ? $quantity / 1e6 * ($unit === 'tokens_in' ? $r['ai'][$provider]['in'] : $r['ai'][$provider]['out']) * $r['usd_inr'] : null,
            'message' => isset($r['message'][$unit]) ? $quantity * $r['message'][$unit] : null,
            'voice' => ($perMillion = $r['voice_per_million_chars'] ?? (str_starts_with($provider, 'sarvam') ? self::voiceListPrice('sarvam', substr($provider, 7) ?: null, (float) $r['usd_inr']) : null)) !== null
                ? $quantity / 1e6 * $perMillion : null,
            'render' => $r['render_per_hour'] !== null ? $quantity / 3600 * $r['render_per_hour'] : null,
            'video' => null, // priced from the provider's own bill (see VideoCosts)
            default => null,
        };
    }
}
