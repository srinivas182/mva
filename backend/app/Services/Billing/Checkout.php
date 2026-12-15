<?php

namespace App\Services\Billing;

use App\Models\Package;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Buying a package (Sprint 7C). The app opens a short-lived checkout page on MVA's own site, which
 * loads Razorpay; no card or UPI detail ever touches MVA's servers or the app. A payment counts
 * only after its signature checks out (and again when Razorpay's webhook confirms it). Every paid
 * payment adds time after the student's current access and gets a GST invoice.
 */
class Checkout
{
    public function __construct(private readonly Razorpay $razorpay, private readonly Access $access, private readonly Invoices $invoices) {}

    /**
     * The packages for the student's exam choice: one-time plans first (no extra autopay fee), monthly
     * autopay only when HQ has switched it on.
     */
    public function packagesFor(Student $student)
    {
        $tracks = collect($student->profile?->tracks() ?? ['neet'])->sort()->values()->all();
        $autopay = Billing::settings()['autopay'];
        $yearly = Billing::settings()['yearly_only'];

        return Package::query()->where('active', true)->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (Package $p) => collect($p->exams)->sort()->values()->all() === $tracks)
            ->filter(fn (Package $p) => $autopay || $p->billing !== 'monthly')
            ->filter(fn (Package $p) => ! $yearly || ($p->billing === 'one_time' && $p->months === 12))
            ->sortBy(fn (Package $p) => $p->billing === 'monthly' ? 1 : 0)->values();
    }

    /** Starts a checkout: returns the link to open. */
    public function start(Student $student, Package $package, string $state, ?string $back = null): array
    {
        if (! $this->access->paymentsOpen()) {
            throw ValidationException::withMessages(['package' => 'Payments open soon. You can keep studying for now.']);
        }
        abort_unless($package->active && $this->packagesFor($student)->contains('id', $package->id), 404);
        if (! array_key_exists($state, config('billing.states'))) {
            throw ValidationException::withMessages(['state' => 'Choose your state.']);
        }
        if ($package->billing === 'monthly' && Subscription::query()->where('student_id', $student->id)->where('renews', true)->whereIn('status', ['active', 'past_due'])->exists()) {
            throw ValidationException::withMessages(['package' => 'You already have a monthly plan. Cancel it first to change plans.']);
        }
        $student->profile?->update(['state' => $state]);
        $notes = ['student_id' => (string) $student->id, 'package' => $package->slug];

        // A second tap within the hour reuses the waiting checkout instead of starting another mandate.
        $waiting = Payment::query()->where('student_id', $student->id)->where('package_id', $package->id)->where('status', 'created')
            ->where('created_at', '>=', now()->subHour())->latest('id')->first();
        if ($waiting) {
            $waiting->update(['state' => $state]);

            return ['payment_id' => $waiting->id, 'url' => URL::temporarySignedRoute('pay.show', now()->addMinutes(30), ['payment' => $waiting->id, 'back' => self::safeBack($back, $waiting->id)])];
        }
        // Older unfinished monthly checkouts are abandoned (Razorpay expires them too).
        Subscription::query()->where('student_id', $student->id)->where('status', 'pending')->update(['status' => 'ended', 'renews' => false]);

        $payment = DB::transaction(function () use ($student, $package, $state, $notes) {
            $payment = Payment::query()->create([
                'student_id' => $student->id, 'package_id' => $package->id, 'amount_paise' => $package->price_inr * 100, 'status' => 'created', 'state' => $state,
            ]);
            if ($package->billing === 'monthly') {
                $sub = $this->razorpay->createSubscription($this->razorpay->planFor($package), $notes + ['payment_id' => (string) $payment->id]);
                $local = Subscription::query()->create([
                    'student_id' => $student->id, 'package_id' => $package->id, 'source' => 'payment', 'status' => 'pending', 'renews' => true,
                    'razorpay_subscription_id' => $sub['id'],
                ]);
                $payment->update(['subscription_id' => $local->id]);
            } else {
                $order = $this->razorpay->createOrder($payment->amount_paise, 'mva-'.$payment->id, $notes + ['payment_id' => (string) $payment->id]);
                $payment->update(['razorpay_order_id' => $order['id']]);
            }

            return $payment;
        });

        $back = self::safeBack($back, $payment->id);

        return ['payment_id' => $payment->id, 'url' => URL::temporarySignedRoute('pay.show', now()->addMinutes(30), ['payment' => $payment->id, 'back' => $back])];
    }

    /** Where the checkout page returns: the app (mayura://) or an allowed web address, never anywhere else. */
    public static function safeBack(?string $back, int $paymentId): string
    {
        $allowed = array_filter(array_map('trim', explode(',', (string) config('billing.web_return_origins'))));
        $ok = $back !== null && (str_starts_with($back, 'mayura://') || $back === route('pay.done')
            || collect($allowed)->contains(fn ($o) => $back === $o || str_starts_with($back, rtrim($o, '/').'/')));
        $base = $ok ? $back : 'mayura://plans';

        return $base.(str_contains($base, '?') ? '&' : '?').'paid='.$paymentId;
    }

    /** What the checkout page needs: the public key and the order or subscription. */
    public function page(Payment $payment): array
    {
        $package = $payment->package;
        $seller = Billing::settings()['seller'];

        return [
            'key' => $this->razorpay->keyId(), 'amount' => $payment->amount_paise, 'currency' => 'INR',
            'order_id' => $payment->razorpay_order_id, 'subscription_id' => $payment->subscription?->razorpay_subscription_id,
            'name' => $seller['trade_name'] ?: 'Mayura Virtual Academy', 'description' => $package?->name.' · including GST',
            'prefill' => ['name' => $payment->student->name, 'contact' => $payment->student->phone],
            'confirm' => URL::temporarySignedRoute('pay.confirm', now()->addMinutes(45), ['payment' => $payment->id]),
            'package' => $package?->name, 'price' => $package?->price_inr, 'monthly' => $package?->billing === 'monthly', 'paid' => $payment->status === 'paid',
        ];
    }

    /** The checkout's success handler; trusted only with a valid signature. */
    public function confirm(Payment $payment, array $data): Payment
    {
        if ($payment->status === 'paid') {
            return $payment;
        }
        $paymentId = (string) ($data['razorpay_payment_id'] ?? '');
        $signature = (string) ($data['razorpay_signature'] ?? '');
        $payload = $payment->razorpay_order_id
            ? $payment->razorpay_order_id.'|'.$paymentId
            : $paymentId.'|'.($payment->subscription?->razorpay_subscription_id ?? '');
        if ($paymentId === '' || ! $this->razorpay->checkoutSignatureValid($payload, $signature)) {
            throw ValidationException::withMessages(['payment' => 'We could not confirm this payment. If money was taken, it will show here within a few minutes, or it is refunded automatically.']);
        }
        $method = null;
        try {
            $method = $this->razorpay->payment($paymentId)['method'] ?? null;
        } catch (\Throwable $e) {
            report($e); // the signature already proves the payment; the method is only for HQ's list
        }

        return $this->markPaid($payment, $paymentId, $method);
    }

    /** Records a paid payment once (by Razorpay's payment id), adds the time and issues the invoice. */
    public function markPaid(Payment $payment, string $razorpayPaymentId, ?string $method = null): Payment
    {
        return DB::transaction(function () use ($payment, $razorpayPaymentId, $method) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'paid') {
                return $payment;
            }
            $payment->update(['status' => 'paid', 'razorpay_payment_id' => $razorpayPaymentId, 'method' => $method, 'paid_at' => now()]);
            $package = $payment->package;
            $monthly = $package?->billing === 'monthly';
            $this->access->extend($payment->student, 'payment', $package?->id, $monthly ? 1 : (int) ($package?->months ?? 1), 0, $monthly ? $payment->subscription : null);
            $this->invoices->issue($payment);
            app(Referrals::class)->onPaid($payment->fresh());

            return $payment->fresh();
        });
    }
}
