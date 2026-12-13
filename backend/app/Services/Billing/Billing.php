<?php

namespace App\Services\Billing;

use App\Models\AppSetting;

/** HQ's billing settings (HQ → Payments and packages), over the starting values in config/billing.php. */
class Billing
{
    public static function settings(): array
    {
        $saved = (array) AppSetting::get('billing.settings', []);

        return [
            'trial_days' => (int) ($saved['trial_days'] ?? config('billing.trial_days')),
            'enforce' => (bool) ($saved['enforce'] ?? true),
            'invoice_prefix' => (string) ($saved['invoice_prefix'] ?? config('billing.invoice_prefix')),
            'seller' => array_merge(config('billing.seller'), (array) ($saved['seller'] ?? [])),
        ];
    }

    public static function save(array $settings): void
    {
        AppSetting::put('billing.settings', array_merge((array) AppSetting::get('billing.settings', []), $settings));
    }

    /** A valid GSTIN is needed before any tax invoice can be issued, so before payments open. */
    public static function gstinReady(): bool
    {
        return (bool) preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', (string) self::settings()['seller']['gstin']);
    }
}
