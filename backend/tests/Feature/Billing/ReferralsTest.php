<?php

namespace Tests\Feature\Billing;

use App\Models\AppSetting;
use App\Models\Consent;
use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Partner;
use App\Models\PartnerLedger;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Billing\Billing;
use App\Services\Billing\Referrals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 8A: invites (free days, cashback or both), the margin floor, partners, ledger and payouts. */
class ReferralsTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK = 'webhook_secret_test';

    private int $orders = 0;

    private array $refunds = [];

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
            'api.razorpay.com/v1/payments/*/refund' => function (Request $r) {
                $this->refunds[] = ['url' => $r->url()] + $r->data();

                return Http::response(['id' => 'rfnd_'.count($this->refunds)]);
            },
            'api.razorpay.com/v1/payments/*' => Http::response(['method' => 'upi']),
        ]);
        Integration::create(['kind' => Integration::KIND_PAYMENTS, 'provider' => 'razorpay', 'is_active' => true, 'last_check_ok' => true,
            'settings' => ['key_id' => 'rzp_test_ABCDEF123'], 'credentials' => ['api_key' => 'secret', 'webhook_secret' => self::WEBHOOK]]);
        Billing::save(['seller' => ['legal_name' => 'MCSpoorthi IT Solutions Private Limited', 'trade_name' => 'Mayura Consultancy Services', 'address' => 'Chintamani', 'gstin' => '29ABCDE1234F1Z5', 'state' => 'Karnataka', 'email' => '']]);
    }

    private function student(string $phone, string $name): Student
    {
        $s = Student::create(['phone' => $phone, 'consent_state' => 'granted', 'name' => $name]);
        StudentProfile::create([
            'student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => false, 'onboarded_at' => now(),
        ]);

        return $s;
    }

    /** Buys the 6-month package and confirms it through the webhook. */
    private function pay(Student $s): Payment
    {
        Sanctum::actingAs($s, ['study']);
        $start = $this->postJson('/api/v1/billing/checkout', ['package_id' => Package::query()->where('slug', 'neet-6-months')->value('id'), 'state' => 'Karnataka'])->assertOk()->json();
        $payment = Payment::query()->findOrFail($start['payment_id']);
        $this->webhook(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_'.$payment->id, 'order_id' => $payment->razorpay_order_id, 'method' => 'upi']]]]);

        return $payment->fresh();
    }

    private function webhook(array $event)
    {
        $body = json_encode($event);

        return $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, self::WEBHOOK)], $body)->assertOk();
    }

    public function test_a_friend_gets_free_days_and_the_inviter_gets_days_and_cashback_after_the_refund_window(): void
    {
        $ravi = $this->student('+919876543210', 'Ravi Kumar');
        $ravisPayment = $this->pay($ravi); // Ravi has paid, so cashback has somewhere to go
        Sanctum::actingAs($ravi, ['study']);
        $invite = $this->getJson('/api/v1/billing/invite')->assertOk()->json('invite');
        $this->assertMatchesRegularExpression('/^RAVI[A-HJ-NP-Z2-9]{4}$/', $invite['code']);
        $this->postJson('/api/v1/billing/redeem', ['code' => $invite['code']])->assertUnprocessable(); // own code

        $anu = $this->student('+919876543211', 'Anu Shetty');
        Sanctum::actingAs($anu, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => strtolower($invite['code'])])->assertOk()->assertJsonPath('invited.days', 7)->assertJsonPath('invited.from', 'Ravi');
        $this->assertSame(now()->addDays(14)->toDateString(), substr($this->getJson('/api/v1/billing')->json('access.until'), 0, 10)); // 7 trial + 7 invite
        $this->postJson('/api/v1/billing/redeem', ['code' => $invite['code']])->assertUnprocessable(); // once

        $anuPays = $this->pay($anu);
        $this->assertSame('converted', Referral::query()->sole()->status);
        $this->assertSame(0, app(Referrals::class)->settle()); // refund window not over

        $this->travel(16)->days();
        $this->assertSame(1, app(Referrals::class)->settle());
        $r = Referral::query()->sole();
        $this->assertSame('rewarded', $r->status);
        $this->assertSame(30, $r->reward['days']);
        $this->assertSame(10000, $r->reward['cashback_paise']);
        $this->assertSame('pay_'.$ravisPayment->id, basename(dirname($this->refunds[0]['url'])));
        $this->assertSame(['amount' => 10000, 'notes' => ['reason' => 'referral', 'referral_id' => (string) $r->id]], array_intersect_key($this->refunds[0], array_flip(['amount', 'notes'])));
        $this->assertSame(10000, $ravisPayment->fresh()->refunded_paise);
        $note = Invoice::query()->where('kind', 'credit_note')->sole();
        $this->assertSame([10000, 'referral:'.$r->id], [$note->total_paise, $note->reference]);
        $this->assertStringStartsWith('Referral cashback', $note->description);
        $this->assertSame('paid', $ravisPayment->fresh()->status); // a cashback is not a refund of the plan

        // Razorpay tells us about our own cashback refund: nothing changes.
        $this->webhook(['event' => 'refund.processed', 'payload' => ['refund' => ['entity' => ['id' => 'rfnd_1', 'payment_id' => 'pay_'.$ravisPayment->id, 'amount' => 10000, 'notes' => ['reason' => 'referral']]]]]);
        $this->assertSame('paid', $ravisPayment->fresh()->status);
        $this->assertSame(1, Invoice::query()->where('kind', 'credit_note')->count());

        // Invoices and credit notes each keep their own series without gaps.
        $this->assertSame(['000001', '000002'], Invoice::query()->where('kind', 'invoice')->orderBy('id')->pluck('number')->map(fn ($n) => substr($n, -6))->all());
        $this->assertStringEndsWith('/000001', $note->number);

        Sanctum::actingAs($ravi, ['study']);
        $this->getJson('/api/v1/billing/invite')->assertJsonPath('invite.paid', 1)->assertJsonPath('invite.days_earned', 30)->assertJsonPath('invite.cashback_earned', 100);
        $this->assertNotNull($anuPays);
    }

    public function test_cashback_waits_until_the_inviter_has_paid_and_is_capped_by_the_margin_floor(): void
    {
        AppSetting::put('referrals.settings', ['mode' => 'cashback', 'cashback_inr' => 5000]);
        $ravi = $this->student('+919876543210', 'Ravi Kumar');
        $code = app(Referrals::class)->codeFor($ravi)->code;
        $anu = $this->student('+919876543211', 'Anu Shetty');
        app(Referrals::class)->apply($anu, $code);
        $this->pay($anu);
        $this->travel(16)->days();
        app(Referrals::class)->settle();
        $r = Referral::query()->sole();
        $this->assertSame('converted', $r->status);
        $max = (int) floor(round(270000 * 100 / 118) * app(Referrals::class)->maxSharePct() / 100);
        $this->assertSame(min(500000, $max), $r->reward['cashback_waiting']); // never more than the margin floor allows

        $this->pay($ravi);
        app(Referrals::class)->settle();
        $this->assertSame('rewarded', $r->fresh()->status);
        $this->assertSame(min(500000, $max), $r->fresh()->reward['cashback_paise']);
        $this->assertArrayNotHasKey('days', $r->fresh()->reward);
    }

    public function test_family_codes_late_codes_refunds_and_the_monthly_cap(): void
    {
        AppSetting::put('referrals.settings', ['mode' => 'days', 'monthly_cap' => 1]);
        $ravi = $this->student('+919876543210', 'Ravi Kumar');
        $code = app(Referrals::class)->codeFor($ravi)->code;
        foreach ([$ravi->id => '+919800000001'] as $sid => $parent) {
            Consent::create(['student_id' => $sid, 'given_by' => 'parent', 'parent_phone' => $parent, 'notice_version' => 'v1', 'purposes' => [], 'status' => 'granted', 'method' => 'in_app']);
        }
        $sister = $this->student('+919876543299', 'Kavya Kumar');
        Consent::create(['student_id' => $sister->id, 'given_by' => 'parent', 'parent_phone' => '+919800000001', 'notice_version' => 'v1', 'purposes' => [], 'status' => 'granted', 'method' => 'in_app']);
        Sanctum::actingAs($sister, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => $code])->assertUnprocessable(); // same parent

        $late = $this->student('+919876543298', 'Late Joiner');
        $late->forceFill(['created_at' => now()->subDays(40)])->save();
        Sanctum::actingAs($late, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => $code])->assertUnprocessable();

        [$a, $b, $c] = [$this->student('+919811111111', 'A One'), $this->student('+919822222222', 'B Two'), $this->student('+919833333333', 'C Three')];
        foreach ([$a, $b, $c] as $f) {
            app(Referrals::class)->apply($f, $code);
        }
        $pa = $this->pay($a);
        $this->pay($b);
        $this->pay($c);
        $this->actingAs(User::factory()->hqAdmin()->create())->post("/hq/billing/payments/{$pa->id}/refund")->assertSessionHas('success');
        $this->travel(16)->days();
        app(Referrals::class)->settle();
        $this->assertSame(['void', 'rewarded', 'converted'], Referral::query()->orderBy('id')->pluck('status')->all()); // refunded friend: no reward; cap: one waits
        $this->travel(1)->months();
        app(Referrals::class)->settle();
        $this->assertSame('rewarded', Referral::query()->orderByDesc('id')->first()->status);
    }

    public function test_partners_earn_within_the_margin_floor_lose_refunds_and_get_paid_with_tds(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $max = app(Referrals::class)->maxSharePct();
        $this->actingAs($admin)->post('/hq/referrals/partners', ['name' => 'Govt PU College', 'kind' => 'school', 'commission_pct' => $max + 1, 'commission_months' => 12, 'active' => true])
            ->assertSessionHasErrors('commission_pct');
        $this->actingAs($admin)->post('/hq/referrals/partners', ['name' => 'Govt PU College', 'kind' => 'school', 'commission_pct' => 10, 'commission_months' => 12, 'active' => true, 'pan' => 'ABCDE1234F', 'upi' => 'college@upi'])
            ->assertSessionHasNoErrors();
        $partner = Partner::query()->sole();
        $this->assertSame('college@upi', $partner->payout['upi']);
        $this->assertStringNotContainsString('college@upi', (string) \DB::table('partners')->value('payout')); // stored encrypted
        $code = $partner->code->code;

        $students = collect(range(1, 2))->map(fn ($i) => $this->student('+91987654330'.$i, "Student {$i}"));
        foreach ($students as $s) {
            Sanctum::actingAs($s, ['study']);
            $this->postJson('/api/v1/billing/redeem', ['code' => $code])->assertOk()->assertJsonPath('invited.from', 'Govt PU College');
        }
        $p1 = $this->pay($students[0]);
        $this->pay($students[1]);
        $earning = (int) round(round(270000 * 100 / 118) * 10 / 100);
        $this->assertSame([$earning, $earning], PartnerLedger::query()->where('kind', 'earning')->pluck('amount_paise')->all());
        $this->assertSame(['available' => 0, 'pending' => 2 * $earning], array_intersect_key(app(Referrals::class)->balance($partner), array_flip(['available', 'pending'])));

        $this->actingAs($admin)->post("/hq/billing/payments/{$p1->id}/refund");
        $this->travel(16)->days();
        $balance = app(Referrals::class)->balance($partner->fresh());
        $this->assertSame($earning, $balance['available']); // one earning reversed

        AppSetting::put('referrals.settings', ['tds_threshold_inr' => 100]);
        $this->actingAs($admin)->post("/hq/referrals/partners/{$partner->id}/payout", ['amount_inr' => $earning / 100 + 1, 'reference' => 'UTR1'])->assertSessionHasErrors('amount');
        $this->actingAs($admin)->post("/hq/referrals/partners/{$partner->id}/payout", ['amount_inr' => $earning / 100, 'reference' => 'UTR123'])->assertSessionHas('success');
        $this->assertSame(-(int) round($earning * 0.02), PartnerLedger::query()->where('kind', 'tds')->value('amount_paise'));
        $this->assertSame(0, app(Referrals::class)->balance($partner->fresh())['available']);

        $this->actingAs($admin)->get('/hq/referrals')->assertOk()->assertInertia(fn ($p) => $p->component('hq/referrals/index')->where('partners.0.students', 2)->where('partners.0.code', $code));
        $this->actingAs($admin)->get("/hq/referrals/partners/{$partner->id}/statement.csv")->assertOk();
    }
}
