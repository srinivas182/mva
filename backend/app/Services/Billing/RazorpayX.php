<?php

namespace App\Services\Billing;

use App\Models\Integration;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sprint 9D: RazorpayX, optional. Checks a partner's bank account or UPI ID (account validation:
 * a ₹1 penny drop that returns the name the bank holds) and pays partners from MCS's RazorpayX
 * current account. Keys are entered in HQ → Integrations; nothing here works without them.
 */
class RazorpayX
{
    public const API = 'https://api.razorpay.com/v1';

    public function integration(): ?Integration
    {
        return Integration::query()->where('kind', Integration::KIND_PAYOUTS)->where('is_active', true)->first();
    }

    public function connected(): bool
    {
        $i = $this->integration();

        return $i && ! empty($i->credentials['api_key']) && ! empty($i->settings['account_number']);
    }

    /**
     * Starts a penny-drop check of a bank account or UPI ID (composite: contact + fund account + validation).
     *
     * @param  array{type: 'bank'|'upi', name: string, account?: string, ifsc?: string, upi?: string}  $to
     * @return array{validation_id: string, fund_account_id: string, status: string}
     */
    public function validate(array $to, string $reference, array $contact): array
    {
        $fund = $to['type'] === 'upi'
            ? ['account_type' => 'vpa', 'vpa' => ['address' => $to['upi']], 'contact' => $contact + ['type' => 'vendor', 'reference_id' => $reference]]
            : ['account_type' => 'bank_account', 'bank_account' => ['name' => $to['name'], 'ifsc' => $to['ifsc'], 'account_number' => $to['account']], 'contact' => $contact + ['type' => 'vendor', 'reference_id' => $reference]];
        $r = $this->send('post', '/fund_accounts/validations', [
            'source_account_number' => $this->integration()->settings['account_number'], 'validation_type' => 'pennydrop', 'reference_id' => mb_substr($reference, 0, 40),
            'fund_account' => $fund, 'notes' => ['reference' => $reference],
        ] + ($to['type'] === 'bank' ? ['amount' => 100, 'currency' => 'INR'] : []));

        return ['validation_id' => (string) ($r['id'] ?? ''), 'fund_account_id' => (string) ($r['fund_account']['id'] ?? ''), 'status' => (string) ($r['status'] ?? 'created')];
    }

    /** @return array{status: string, account_status: ?string, registered_name: ?string} */
    public function validation(string $id): array
    {
        $r = $this->send('get', '/fund_accounts/validations/'.$id);
        $res = $r['results'] ?? $r['validation_results'] ?? [];

        return ['status' => (string) ($r['status'] ?? ''), 'account_status' => $res['account_status'] ?? null, 'registered_name' => $res['registered_name'] ?? null];
    }

    /** @return array{id: string, status: string} */
    public function payout(string $fundAccountId, int $amountPaise, string $mode, string $reference, string $narration): array
    {
        $r = $this->http()->withHeaders(['X-Payout-Idempotency' => $reference])->asJson()->post(self::API.'/payouts', [
            'account_number' => $this->integration()->settings['account_number'], 'fund_account_id' => $fundAccountId, 'amount' => $amountPaise,
            'currency' => 'INR', 'mode' => $mode, 'purpose' => 'payout', 'queue_if_low_balance' => true, 'reference_id' => mb_substr($reference, 0, 40),
            'narration' => mb_substr(preg_replace('/[^A-Za-z0-9 ]/', '', $narration), 0, 30),
        ]);
        if (! $r->successful()) {
            throw new RuntimeException('RazorpayX: '.($r->json('error.description') ?? 'error '.$r->status()));
        }

        return ['id' => (string) $r->json('id'), 'status' => (string) $r->json('status')];
    }

    public function webhookSignatureValid(string $body, string $signature): bool
    {
        $secret = (string) ($this->integration()?->credentials['webhook_secret'] ?? '');

        return $secret !== '' && hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }

    public function test(Integration $i): array
    {
        $r = Http::withBasicAuth((string) ($i->settings['key_id'] ?? ''), (string) ($i->credentials['api_key'] ?? ''))->acceptJson()->timeout(15)
            ->get(self::API.'/payouts', ['account_number' => $i->settings['account_number'] ?? '', 'count' => 1]);

        return $r->successful()
            ? ['ok' => true, 'message' => 'RazorpayX keys and account number work.'.(empty($i->credentials['webhook_secret']) ? ' Add the webhook secret so payouts confirm themselves.' : '')]
            : ['ok' => false, 'message' => 'RazorpayX refused: '.($r->json('error.description') ?? $r->status())];
    }

    private function http(): PendingRequest
    {
        $i = $this->integration() ?? throw new RuntimeException('RazorpayX is not connected (HQ → Integrations).');

        return Http::withBasicAuth((string) ($i->settings['key_id'] ?? ''), (string) ($i->credentials['api_key'] ?? ''))->acceptJson()->timeout(20);
    }

    private function send(string $method, string $path, array $data = []): array
    {
        $r = $method === 'get' ? $this->http()->get(self::API.$path, $data) : $this->http()->asJson()->post(self::API.$path, $data);
        if (! $r->successful()) {
            throw new RuntimeException('RazorpayX: '.($r->json('error.description') ?? 'error '.$r->status()));
        }

        return (array) $r->json();
    }
}
