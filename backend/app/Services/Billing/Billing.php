<?php

namespace App\Services\Billing;

use App\Models\AppSetting;
use App\Models\Student;
use Illuminate\Support\Facades\URL;

/** HQ's billing settings (HQ → Payments and packages), over the starting values in config/billing.php. */
class Billing
{
    public static function settings(): array
    {
        $saved = (array) AppSetting::get('billing.settings', []);

        return [
            'trial_days' => (int) ($saved['trial_days'] ?? config('billing.trial_days')),
            'enforce' => (bool) ($saved['enforce'] ?? true),
            // Sprint 9A: monthly autopay (Razorpay Subscriptions) costs an extra fee on every charge, so it is off by default.
            'autopay' => (bool) ($saved['autopay'] ?? false),
            // Sprint 11D: one yearly fee per course by default (NEET, JEE, or the NEET + JEE bundle); shorter plans can be switched back on.
            'yearly_only' => (bool) ($saved['yearly_only'] ?? true),
            // Sprint 9C: shown on proforma invoices for partners who pay for seats by bank transfer.
            'bank' => (string) ($saved['bank'] ?? ''),
            'invoice_prefix' => (string) ($saved['invoice_prefix'] ?? config('billing.invoice_prefix')),
            'seller' => array_merge(config('billing.seller'), (array) ($saved['seller'] ?? [])),
        ];
    }

    public static function save(array $settings): void
    {
        AppSetting::put('billing.settings', array_merge((array) AppSetting::get('billing.settings', []), $settings));
    }

    /**
     * Sprint 9A: the website link a student or parent pays from (sent by WhatsApp or SMS, never shown in
     * the phone app). Valid 7 days, no sign-in needed; it only lets someone pay for this student.
     */
    public static function payLink(Student $student, int $days = 7): string
    {
        return URL::temporarySignedRoute('pay.plans', now()->addDays($days), ['student' => $student->id]);
    }

    /** A valid GSTIN is needed before any tax invoice can be issued, so before payments open. */
    public static function gstinReady(): bool
    {
        return (bool) preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', (string) self::settings()['seller']['gstin']);
    }
}
