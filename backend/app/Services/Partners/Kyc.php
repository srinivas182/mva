<?php

namespace App\Services\Partners;

use App\Models\AuditLog;
use App\Models\Partner;
use App\Models\User;
use App\Services\Billing\RazorpayX;
use App\Services\Messaging\Messenger;
use App\Services\Security\SecurityEvents;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sprint 9D: partner KYC before any payout. PAN (and the name on it), GSTIN if registered, and a bank
 * account or UPI ID in the partner's name. With RazorpayX connected, a ₹1 penny drop returns the
 * name the bank holds; a close match to the PAN name verifies the partner automatically. Otherwise
 * (or on a weak match) HQ checks a cancelled cheque or bank letter. Details stay encrypted; no
 * Aadhaar is ever asked for. Changing payout details sends KYC back for checking.
 */
class Kyc
{
    public const MATCH = 80; // % similarity between the bank's name and the PAN name

    public function __construct(private readonly RazorpayX $x) {}

    public function submit(Partner $partner, array $d, ?UploadedFile $document, User $by): Partner
    {
        $partner->refresh(); // always write over what is stored now
        $payout = [
            'pan' => strtoupper($d['pan']), 'pan_name' => trim($d['pan_name']), 'gstin' => $d['gstin'] ? strtoupper($d['gstin']) : null,
            'type' => $d['type'], 'holder' => trim($d['holder']),
            'bank_account' => $d['type'] === 'bank' ? preg_replace('/\s/', '', (string) $d['bank_account']) : null,
            'ifsc' => $d['type'] === 'bank' ? strtoupper((string) $d['ifsc']) : null,
            'upi' => $d['type'] === 'upi' ? strtolower(trim((string) $d['upi'])) : null,
        ];
        // Sprint 26C: a change to where the money goes (not the first details) starts a safety wait.
        $before = (array) $partner->payout;
        $changed = $before !== [] && array_intersect_key($before, array_flip(['pan', 'bank_account', 'ifsc', 'upi'])) != array_intersect_key($payout, array_flip(['pan', 'bank_account', 'ifsc', 'upi']));
        $doc = $partner->kyc_document;
        if ($document) {
            if ($doc) {
                Storage::disk('local')->delete($doc);
            }
            $doc = $document->storeAs("kyc/{$partner->id}", Str::random(32).'.'.$document->extension(), 'local');
        }
        $partner->update([
            'payout' => $payout, 'kyc_status' => 'submitted', 'kyc_submitted_at' => now(), 'kyc_verified_at' => null, 'kyc_verified_by' => null,
            'kyc_method' => null, 'kyc_note' => null, 'kyc_name_match' => null, 'kyc_validation_id' => null, 'kyc_fund_account_id' => null, 'kyc_document' => $doc,
        ] + ($changed ? ['payout_changed_at' => now()] : []));
        if ($changed) {
            $this->tellPartner($partner, $payout, $by);
        }
        AuditLog::record('partner.kyc_submitted', $partner, ['type' => $payout['type'], 'gst_registered' => (bool) $payout['gstin']], 'user', $by->id);
        if ($this->x->connected()) {
            $this->startCheck($partner);
        }

        return $partner->fresh();
    }

    /**
     * Sprint 26C: payout details changed. The partner's owners hear about it by WhatsApp and email
     * (so a thief who changed them is noticed), HQ is alerted, and payouts wait for the hold window.
     */
    private function tellPartner(Partner $partner, array $payout, User $by): void
    {
        $hours = (int) Payouts::settings()['payout_hold_hours'];
        $where = $payout['type'] === 'upi' ? 'UPI ID ending '.mb_substr((string) $payout['upi'], -6) : 'bank account ending '.mb_substr((string) $payout['bank_account'], -4);
        app(SecurityEvents::class)->record('payout.bank_changed', 'alert', request()?->ip(), $partner->name, ['partner_id' => $partner->id, 'by' => $by->email, 'to' => $where]);
        $text = "The payout details for {$partner->name} on Mayura Virtual Academy were changed to the {$where} by {$by->name}. "
            ."For your safety, payouts wait {$hours} hours after any change. If you did not make this change, reply to this message or write to HQ straight away.";
        if ($partner->phone) {
            try {
                app(Messenger::class)->whatsappTemplate($partner->phone, 'template_payout_changed', 'mva_payout_details_changed', [$partner->name, $where, (string) $hours], 'payout_changed', 'partner');
            } catch (Throwable $e) {
                report($e);
            }
        }
        $emails = $partner->users()->whereNotNull('email')->pluck('email')->push($partner->email)->filter()->unique();
        foreach ($emails as $email) {
            try {
                Mail::raw("Hello,\n\n{$text}\n\nMayura Virtual Academy", fn ($m) => $m->to($email)->subject('Your MVA payout details were changed'));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** Starts the bank check (RazorpayX). The result arrives by webhook or when HQ presses "Check again". */
    public function startCheck(Partner $partner): void
    {
        $p = (array) $partner->payout;
        try {
            $r = $this->x->validate(
                ['type' => $p['type'], 'name' => $p['holder'], 'account' => $p['bank_account'] ?? null, 'ifsc' => $p['ifsc'] ?? null, 'upi' => $p['upi'] ?? null],
                'partner-'.$partner->id, array_filter(['name' => $p['holder'], 'email' => $partner->email, 'contact' => $partner->phone ? ltrim($partner->phone, '+') : null]),
            );
            $partner->update(['kyc_validation_id' => $r['validation_id'], 'kyc_fund_account_id' => $r['fund_account_id'], 'kyc_note' => 'Bank check started.']);
            if ($r['status'] === 'completed') {
                $this->refresh($partner->fresh());
            }
        } catch (Throwable $e) {
            report($e);
            $partner->update(['kyc_note' => 'The bank check could not start: '.mb_strimwidth($e->getMessage(), 0, 200, '…').' HQ can check the document instead.']);
        }
    }

    /** Reads the bank check's result and verifies the partner when the names match. */
    public function refresh(Partner $partner): Partner
    {
        if (! $partner->kyc_validation_id || $partner->kyc_status !== 'submitted') {
            return $partner;
        }
        $r = $this->x->validation($partner->kyc_validation_id);
        if ($r['status'] !== 'completed') {
            return $partner;
        }
        $p = (array) $partner->payout;
        if ($r['account_status'] !== 'active') {
            $partner->update(['kyc_note' => 'The bank says this account is not active. Please check the details.', 'kyc_status' => 'rejected']);

            return $partner->fresh();
        }
        $match = self::nameMatch((string) $r['registered_name'], (string) $p['pan_name']);
        $ok = $match >= self::MATCH;
        $partner->update([
            'kyc_name_match' => $match, 'kyc_method' => 'penny_drop',
            'kyc_note' => "Bank holds the name \"{$r['registered_name']}\" ({$match}% like the PAN name).".($ok ? '' : ' HQ will check the document.'),
        ] + ($ok ? ['kyc_status' => 'verified', 'kyc_verified_at' => now()] : []));
        AuditLog::record('partner.kyc_bank_check', $partner, ['match' => $match, 'verified' => $ok]);

        return $partner->fresh();
    }

    public function verify(Partner $partner, User $by, ?string $note): void
    {
        abort_unless($partner->kyc_status === 'submitted', 409);
        $partner->update(['kyc_status' => 'verified', 'kyc_verified_at' => now(), 'kyc_verified_by' => $by->id, 'kyc_method' => $partner->kyc_method ?? 'document',
            'kyc_note' => $note ?: $partner->kyc_note]);
        AuditLog::record('partner.kyc_verified', $partner, ['method' => $partner->kyc_method], 'user', $by->id);
    }

    public function reject(Partner $partner, User $by, string $note): void
    {
        abort_unless($partner->kyc_status === 'submitted', 409);
        $partner->update(['kyc_status' => 'rejected', 'kyc_note' => $note]);
        AuditLog::record('partner.kyc_rejected', $partner, [], 'user', $by->id);
    }

    /** 0–100: how alike two names are, ignoring case, titles, dots and word order. */
    public static function nameMatch(string $a, string $b): int
    {
        $norm = function (string $s): string {
            $w = preg_split('/\s+/', trim((string) preg_replace('/[^a-z ]/', ' ', strtolower($s)))) ?: [];
            $w = array_values(array_diff($w, ['mr', 'mrs', 'ms', 'dr', 'shri', 'smt', 'm/s', 'ms', '']));
            sort($w);

            return implode(' ', $w);
        };
        [$x, $y] = [$norm($a), $norm($b)];
        if ($x === '' || $y === '') {
            return 0;
        }
        similar_text($x, $y, $pct);

        return (int) round($pct);
    }

    /** What the partner sees about its own KYC (masked). */
    public static function summary(Partner $partner): array
    {
        $p = (array) $partner->payout;
        $mask = fn (?string $v, int $keep = 4) => $v ? str_repeat('•', max(0, strlen($v) - $keep)).substr($v, -$keep) : null;

        return [
            'status' => $partner->kyc_status, 'note' => $partner->kyc_note,
            'pan' => $mask($p['pan'] ?? null), 'pan_name' => $p['pan_name'] ?? null, 'gstin' => $p['gstin'] ?? null, 'type' => $p['type'] ?? null,
            'holder' => $p['holder'] ?? null, 'account' => $mask($p['bank_account'] ?? null), 'ifsc' => $p['ifsc'] ?? null, 'upi' => $p['upi'] ?? null,
            'document' => (bool) $partner->kyc_document,
            'verified_at' => $partner->kyc_verified_at?->timezone('Asia/Kolkata')->format('d M Y'),
        ];
    }
}
