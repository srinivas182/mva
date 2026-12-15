<?php

namespace Tests\Feature\Billing;

use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\Billing;
use App\Services\Billing\Codes;
use App\Services\Billing\Invoices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 7C: trial, locking, checkout, webhooks, GST invoices, codes and refunds. */
class BillingTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'key_secret_test';

    private const WEBHOOK = 'webhook_secret_test';

    private Student $student;

    private int $orders = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Billing::save(['yearly_only' => false]); // these tests cover the shorter plans HQ can switch back on (Sprint 11D)
        Http::fake([
            'api.razorpay.com/v1/orders' => function (Request $r) {
                $this->orders++;

                return Http::response(['id' => 'order_T'.$this->orders, 'amount' => $r['amount']]);
            },
            'api.razorpay.com/v1/plans' => Http::response(['id' => 'plan_T1']),
            'api.razorpay.com/v1/subscriptions' => Http::response(['id' => 'sub_T1', 'status' => 'created']),
            'api.razorpay.com/v1/subscriptions/*/cancel' => Http::response(['id' => 'sub_T1', 'status' => 'cancelled']),
            'api.razorpay.com/v1/payments/*/refund' => Http::response(['id' => 'rfnd_1']),
            'api.razorpay.com/v1/payments/*' => Http::response(['id' => 'pay_X', 'method' => 'upi', 'status' => 'captured']),
        ]);
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi Kumar']);
        StudentProfile::create([
            'student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => false, 'onboarded_at' => now(),
        ]);
        Sanctum::actingAs($this->student, ['study']);
    }

    private function connect(): void
    {
        Integration::create(['kind' => Integration::KIND_PAYMENTS, 'provider' => 'razorpay', 'is_active' => true, 'last_check_ok' => true,
            'settings' => ['key_id' => 'rzp_test_ABCDEF123'], 'credentials' => ['api_key' => self::SECRET, 'webhook_secret' => self::WEBHOOK]]);
        Billing::save(['seller' => ['legal_name' => 'MCSpoorthi IT Solutions Private Limited', 'trade_name' => 'Mayura Consultancy Services', 'address' => 'Chintamani, Karnataka', 'gstin' => '29ABCDE1234F1Z5', 'state' => 'Karnataka', 'email' => '']]);
    }

    private function webhook(array $event)
    {
        $body = json_encode($event);

        return $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, self::WEBHOOK)], $body);
    }

    public function test_nothing_locks_until_payments_are_open_then_the_trial_counts(): void
    {
        $this->getJson('/api/v1/billing')->assertOk()->assertJsonPath('access.state', 'trial')->assertJsonPath('access.days_left', 7)->assertJsonPath('access.payments_open', false);
        $this->travel(10)->days();
        $this->getJson('/api/v1/practice')->assertOk(); // demo: everything open without Razorpay and a GSTIN
        $this->getJson('/api/v1/billing')->assertJsonPath('access.state', 'open');

        $this->connect();
        $this->getJson('/api/v1/practice')->assertStatus(402)->assertJsonPath('code', 'plan_needed');
        $this->getJson('/api/v1/tests')->assertStatus(402);
        $this->getJson('/api/v1/plan/today')->assertOk(); // the plan, tips and billing stay open
        $this->getJson('/api/v1/billing')->assertOk()->assertJsonPath('access.state', 'ended');

        Billing::save(['enforce' => false]); // HQ's switch
        $this->getJson('/api/v1/practice')->assertOk();
    }

    public function test_a_one_time_plan_is_paid_with_a_valid_signature_only_and_gets_a_gst_invoice(): void
    {
        $this->connect();
        $packages = $this->getJson('/api/v1/billing/packages')->assertOk()->json('packages');
        $this->assertSame(['NEET · 1 month', 'NEET · 3 months', 'NEET · 6 months', 'NEET · 12 months'], array_column($packages, 'name')); // only the student's exam; autopay is off by default (9A)
        $six = Package::query()->where('slug', 'neet-6-months')->sole();

        $this->postJson('/api/v1/billing/checkout', ['package_id' => $six->id, 'state' => 'Narnia'])->assertUnprocessable();
        $start = $this->postJson('/api/v1/billing/checkout', ['package_id' => $six->id, 'state' => 'Karnataka', 'back' => 'https://evil.example/x'])->assertOk()->json();
        $this->assertStringContainsString('back=mayura', urldecode($start['url'])); // never an outside address
        $this->get($start['url'])->assertOk()->assertSee('rzp_test_ABCDEF123')->assertSee('order_T1')->assertDontSee(self::SECRET);

        $payment = Payment::query()->findOrFail($start['payment_id']);
        $confirm = URL::temporarySignedRoute('pay.confirm', now()->addMinutes(5), ['payment' => $payment->id]);
        $this->postJson($confirm, ['razorpay_payment_id' => 'pay_X', 'razorpay_signature' => 'forged'])->assertUnprocessable();
        $this->assertSame('created', $payment->fresh()->status);
        $this->postJson($confirm, ['razorpay_payment_id' => 'pay_X', 'razorpay_signature' => hash_hmac('sha256', 'order_T1|pay_X', self::SECRET)])
            ->assertOk()->assertJsonPath('status', 'paid')->assertJsonPath('invoice', 'MVA/'.Invoices::financialYear(now()).'/000001');

        $status = $this->getJson("/api/v1/billing/payments/{$payment->id}")->assertOk()->json();
        $this->assertSame('active', $status['access']['state']);
        // Six months added after the 7 free days, so no trial day is lost.
        $this->assertSame(now()->addDays(7)->addMonthsNoOverflow(6)->toDateString(), substr($status['access']['until'], 0, 10));

        $invoice = Invoice::query()->sole();
        $this->assertSame([270000, 228814, 20593, 20593, 0], [$invoice->total_paise, $invoice->taxable_paise, $invoice->cgst_paise, $invoice->sgst_paise, $invoice->igst_paise]);
        $this->assertSame('999293', $invoice->sac);
        $this->assertSame('upi', $payment->fresh()->method);

        // The webhook for the same payment changes nothing.
        $this->webhook(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_X', 'order_id' => 'order_T1', 'method' => 'upi']]]])->assertOk();
        $this->assertSame(1, Invoice::query()->count());

        $link = $this->getJson("/api/v1/billing/invoices/{$invoice->id}/link")->assertOk()->json('url');
        $pdf = $this->get($link)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get(route('invoices.pdf', $invoice))->assertForbidden(); // only through a signed link
    }

    public function test_monthly_autopay_renews_through_the_webhook_and_cancelling_keeps_the_paid_days(): void
    {
        $this->connect();
        Billing::save(['autopay' => true]);
        $monthly = Package::query()->where('slug', 'neet-monthly')->sole();
        $this->student->profile->update(['state' => 'Tamil Nadu']);
        $start = $this->postJson('/api/v1/billing/checkout', ['package_id' => $monthly->id, 'state' => 'Tamil Nadu'])->assertOk()->json();
        $this->assertSame('plan_T1', $monthly->fresh()->razorpay_plan_id);
        $this->postJson('/api/v1/billing/checkout', ['package_id' => $monthly->id, 'state' => 'Tamil Nadu'])->assertOk(); // still pending: may retry

        $charge = fn (string $id) => $this->webhook(['event' => 'subscription.charged', 'payload' => [
            'subscription' => ['entity' => ['id' => 'sub_T1']], 'payment' => ['entity' => ['id' => $id, 'amount' => 50000, 'method' => 'upi']],
        ]])->assertOk();
        $charge('pay_M1');
        $charge('pay_M1'); // delivered twice
        $this->assertSame(1, Payment::query()->where('status', 'paid')->count());
        $invoice = Invoice::query()->sole();
        $this->assertSame([42373, 0, 0, 7627], [$invoice->taxable_paise, $invoice->cgst_paise, $invoice->sgst_paise, $invoice->igst_paise]); // another state: IGST
        $this->getJson('/api/v1/billing')->assertJsonPath('access.state', 'active')->assertJsonPath('access.renews', true);

        $this->travel(32)->days();
        $charge('pay_M2');
        $this->assertSame(2, Invoice::query()->count());
        $until = Subscription::query()->where('razorpay_subscription_id', 'sub_T1')->sole()->ends_at;

        $this->postJson('/api/v1/billing/cancel')->assertOk()->assertJsonPath('access.renews', false)->assertJsonPath('access.state', 'active');
        $this->assertEquals($until, Subscription::query()->where('razorpay_subscription_id', 'sub_T1')->sole()->ends_at);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/subscriptions/sub_T1/cancel'));
    }

    public function test_a_failed_renewal_keeps_a_few_days_of_grace(): void
    {
        $this->connect();
        Billing::save(['autopay' => true]);
        $monthly = Package::query()->where('slug', 'neet-monthly')->sole();
        $this->postJson('/api/v1/billing/checkout', ['package_id' => $monthly->id, 'state' => 'Karnataka'])->assertOk();
        $this->webhook(['event' => 'subscription.charged', 'payload' => ['subscription' => ['entity' => ['id' => 'sub_T1']], 'payment' => ['entity' => ['id' => 'pay_M1', 'amount' => 50000]]]]);
        $this->webhook(['event' => 'subscription.halted', 'payload' => ['subscription' => ['entity' => ['id' => 'sub_T1']]]])->assertOk();
        $ends = Subscription::query()->where('razorpay_subscription_id', 'sub_T1')->sole()->ends_at;
        $this->travelTo($ends->copy()->addDays(2));
        $this->getJson('/api/v1/practice')->assertOk();
        $this->getJson('/api/v1/billing')->assertJsonPath('access.state', 'past_due');
        $this->travelTo($ends->copy()->addDays(4));
        $this->getJson('/api/v1/practice')->assertStatus(402);
    }

    public function test_a_forged_webhook_is_refused(): void
    {
        $this->connect();
        $body = json_encode(['event' => 'payment.captured']);
        $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => 'nope'], $body)->assertStatus(400);
    }

    public function test_codes_add_days_once_per_student_and_run_out(): void
    {
        $this->connect();
        $package = Package::query()->where('slug', 'neet-12-months')->sole();
        [$code] = app(Codes::class)->generate($package, 1, 30, 2, 'Govt PU College, Chintamani', null, null);
        $this->assertMatchesRegularExpression('/^MVA-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $code);

        $this->postJson('/api/v1/billing/redeem', ['code' => strtolower(str_replace('-', ' ', $code))])->assertOk()->assertJsonPath('redeemed.days', 30);
        $this->assertSame(now()->addDays(37)->toDateString(), substr($this->getJson('/api/v1/billing')->json('access.until'), 0, 10));
        $this->postJson('/api/v1/billing/redeem', ['code' => $code])->assertUnprocessable()->assertJsonValidationErrors('code');

        $other = Student::create(['phone' => '+919876543211', 'consent_state' => 'granted', 'name' => 'Anu']);
        $third = Student::create(['phone' => '+919876543212', 'consent_state' => 'granted', 'name' => 'Divya']);
        Sanctum::actingAs($other, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => $code])->assertOk();
        Sanctum::actingAs($third, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => $code])->assertUnprocessable();
        $this->postJson('/api/v1/billing/redeem', ['code' => 'MVA-AAAA-AAAA'])->assertUnprocessable();
    }

    public function test_hq_edits_a_package_sees_the_margin_and_refunds_with_a_credit_note(): void
    {
        $this->connect();
        $admin = User::factory()->hqAdmin()->create();
        $page = $this->actingAs($admin)->get('/hq/billing')->assertOk();
        $page->assertInertia(fn ($p) => $p->component('hq/billing/index')->where('ready.open', true)->where('ready.mode', 'test')->has('packages', 15)
            ->where('packages.0.placeholder', true)->has('packages.0.economics.margin_pct'));

        $pkg = Package::query()->where('slug', 'neet-monthly')->sole();
        $this->actingAs($admin)->post("/hq/billing/packages/{$pkg->id}", ['name' => 'NEET · monthly', 'exams' => ['neet'], 'billing' => 'monthly', 'months' => 1, 'price_inr' => 599, 'active' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame([599, false], [$pkg->fresh()->price_inr, $pkg->fresh()->placeholder]);
        $preview = $this->actingAs($admin)->postJson('/hq/billing/preview', ['price_inr' => 4800, 'months' => 12, 'billing' => 'one_time'])->assertOk()->json();
        $this->assertSame(400.0, (float) $preview['price']);
        $this->actingAs($admin)->post('/hq/billing/settings', ['trial_days' => 7, 'enforce' => true, 'autopay' => false, 'bank' => '', 'invoice_prefix' => 'MVA',
            'seller' => ['legal_name' => 'X', 'address' => 'Y', 'gstin' => '07ABCDE1234F1Z5', 'state' => 'Karnataka']])->assertSessionHasErrors('seller.gstin');

        $codes = $this->actingAs($admin)->postJson('/hq/billing/codes', ['package_id' => $pkg->id, 'count' => 3, 'days' => 30, 'max_uses' => 1, 'batch' => 'Scholarship'])->assertOk()->json('codes');
        $this->assertCount(3, $codes);

        // A paid one-time plan, then a refund from HQ.
        Sanctum::actingAs($this->student, ['study']);
        $six = Package::query()->where('slug', 'neet-6-months')->sole();
        $start = $this->postJson('/api/v1/billing/checkout', ['package_id' => $six->id, 'state' => 'Karnataka'])->json();
        $this->webhook(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_R', 'order_id' => 'order_T1', 'method' => 'card']]]])->assertOk();
        $payment = Payment::query()->findOrFail($start['payment_id']);
        $this->assertSame('paid', $payment->fresh()->status);

        $this->actingAs($admin)->post("/hq/billing/payments/{$payment->id}/refund")->assertSessionHas('success');
        $this->assertSame('refunded', $payment->fresh()->status);
        $credit = Invoice::query()->where('kind', 'credit_note')->sole();
        $this->assertStringStartsWith('MVA-CN/', $credit->number);
        $this->assertSame(now()->addDays(7)->toDateString(), substr(Sanctum::actingAs($this->student, ['study']) ? $this->getJson('/api/v1/billing')->json('access.until') : '', 0, 10));
    }

    public function test_the_financial_year_and_gst_split(): void
    {
        $this->assertSame('2026-27', Invoices::financialYear(new \DateTime('2026-04-01')));
        $this->assertSame('2025-26', Invoices::financialYear(new \DateTime('2026-03-31')));
        $this->assertSame(['taxable' => 42373, 'cgst' => 3813, 'sgst' => 3814, 'igst' => 0], Invoices::split(50000, true));
        $this->assertSame('MVA-ABCD-EFGH', Codes::normalise(' mva abcd efgh '));
    }
}
