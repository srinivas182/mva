<?php

namespace App\Services\Billing;

use App\Models\Integration;
use App\Models\Package;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Razorpay (Sprint 7C). Keys live encrypted in HQ → Integrations and are never sent to the app;
 * only the public key ID reaches the checkout page. Every payment is trusted only after its
 * signature checks out with the key secret, and the webhook only with the webhook secret.
 */
class Razorpay
{
    public const API = 'https://api.razorpay.com/v1';

    public function integration(): ?Integration
    {
        return Integration::active(Integration::KIND_PAYMENTS);
    }

    public function connected(): bool
    {
        $i = $this->integration();

        return $i !== null && ! empty($i->settings['key_id']) && ! empty($i->credentials['api_key']) && $i->last_check_ok !== false;
    }

    public function keyId(): string
    {
        return (string) ($this->integration()?->settings['key_id'] ?? '');
    }

    /** A one-time payment: an order of the package price, in paise. */
    public function createOrder(int $amountPaise, string $receipt, array $notes): array
    {
        return $this->send('post', '/orders', ['amount' => $amountPaise, 'currency' => 'INR', 'receipt' => mb_substr($receipt, 0, 40), 'notes' => $notes]);
    }

    /**
     * Sprint 9C: a payment link for a partner's seat order (no student in the checkout). Razorpay
     * emails or texts it if asked; we show it in the portal. Paid links arrive as payment_link.paid.
     */
    public function createPaymentLink(int $amountPaise, string $reference, string $description, array $customer, array $notes, string $callbackUrl): array
    {
        return $this->send('post', '/payment_links', [
            'amount' => $amountPaise, 'currency' => 'INR', 'reference_id' => mb_substr($reference, 0, 40), 'description' => mb_substr($description, 0, 2048),
            'customer' => array_filter($customer), 'notify' => ['sms' => false, 'email' => false], 'reminder_enable' => false,
            'notes' => $notes, 'callback_url' => $callbackUrl, 'callback_method' => 'get', 'expire_by' => now()->addDays(14)->timestamp,
        ]);
    }

    /** A Razorpay plan for a monthly package; made again only when HQ changes the price. */
    public function planFor(Package $package): string
    {
        if ($package->razorpay_plan_id && $package->razorpay_plan_price === $package->price_inr) {
            return $package->razorpay_plan_id;
        }
        $plan = $this->send('post', '/plans', [
            'period' => 'monthly', 'interval' => 1,
            'item' => ['name' => mb_substr($package->name, 0, 60), 'amount' => $package->price_inr * 100, 'currency' => 'INR', 'description' => 'Including 18% GST'],
            'notes' => ['package' => $package->slug],
        ]);
        $package->update(['razorpay_plan_id' => $plan['id'], 'razorpay_plan_price' => $package->price_inr]);

        return $plan['id'];
    }

    /** A monthly subscription (UPI AutoPay, card or e-mandate), up to 24 months; the student can cancel any time. */
    public function createSubscription(string $planId, array $notes, ?int $startAt = null): array
    {
        return $this->send('post', '/subscriptions', array_filter([
            'plan_id' => $planId, 'total_count' => 24, 'quantity' => 1, 'customer_notify' => 1, 'notes' => $notes, 'start_at' => $startAt,
        ], fn ($v) => $v !== null));
    }

    public function cancelSubscription(string $id, bool $atCycleEnd = true): array
    {
        return $this->send('post', "/subscriptions/{$id}/cancel", ['cancel_at_cycle_end' => $atCycleEnd ? 1 : 0]);
    }

    public function payment(string $id): array
    {
        return $this->send('get', "/payments/{$id}");
    }

    public function refund(string $paymentId, ?int $amountPaise = null, array $notes = []): array
    {
        return $this->send('post', "/payments/{$paymentId}/refund", array_filter(['amount' => $amountPaise, 'notes' => $notes ?: null]));
    }

    /** The checkout's signature: HMAC-SHA256 of "order_id|payment_id" or "payment_id|subscription_id". */
    public function checkoutSignatureValid(string $payload, string $signature): bool
    {
        $secret = (string) ($this->integration()?->credentials['api_key'] ?? '');

        return $secret !== '' && $signature !== '' && hash_equals(hash_hmac('sha256', $payload, $secret), $signature);
    }

    public function webhookSignatureValid(string $body, string $signature): bool
    {
        $secret = (string) ($this->integration()?->credentials['webhook_secret'] ?? '');

        return $secret !== '' && $signature !== '' && hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }

    /** HQ's "Test" button: reads one payment to prove the keys work. */
    public function test(Integration $i): array
    {
        $r = Http::withBasicAuth((string) ($i->settings['key_id'] ?? ''), (string) ($i->credentials['api_key'] ?? ''))->acceptJson()->timeout(15)
            ->get(self::API.'/payments', ['count' => 1]);
        if (! $r->successful()) {
            return ['ok' => false, 'message' => 'Razorpay refused the keys: '.($r->json('error.description') ?? $r->status())];
        }
        $mode = str_starts_with((string) ($i->settings['key_id'] ?? ''), 'rzp_live_') ? 'live' : 'test';
        $webhook = empty($i->credentials['webhook_secret']) ? ' Add the webhook secret too, so renewals and refunds are recorded.' : '';

        return ['ok' => true, 'message' => "Keys work ({$mode} mode).{$webhook}"];
    }

    private function http(): PendingRequest
    {
        $i = $this->integration();
        if (! $i) {
            throw new RuntimeException('Payments are not connected yet (HQ → Integrations).');
        }

        return Http::withBasicAuth((string) ($i->settings['key_id'] ?? ''), (string) ($i->credentials['api_key'] ?? ''))->acceptJson()->timeout(20);
    }

    private function send(string $method, string $path, array $data = []): array
    {
        $r = $method === 'get' ? $this->http()->get(self::API.$path, $data) : $this->http()->asJson()->post(self::API.$path, $data);
        if (! $r->successful()) {
            throw new RuntimeException('Razorpay: '.($r->json('error.description') ?? 'error '.$r->status()));
        }

        return (array) $r->json();
    }
}
