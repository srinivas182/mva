<?php

namespace Tests\Feature\Partners;

use App\Enums\PortalRole;
use App\Models\AppSetting;
use App\Models\Integration;
use App\Models\Partner;
use App\Models\PartnerLedger;
use App\Models\PayoutItem;
use App\Models\PayoutRun;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\Billing\Referrals;
use App\Services\Partners\Kyc;
use App\Services\Partners\Partners;
use App\Services\Partners\Payouts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sprint 9D: KYC, monthly payout runs with two approvals, TDS under section 393 (194H), RazorpayX. */
class PayoutsTest extends TestCase
{
    use RefreshDatabase;

    private Partner $partner;

    private User $owner;

    private array $x = [];

    private string $bankName = 'SRI VIDYA EDUCATIONAL TRUST';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::create(2027, 1, 3, 10, 0, 0, 'Asia/Kolkata'));
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake([
            'api.razorpay.com/v1/fund_accounts/validations/*' => fn () => Http::response(['id' => 'fav_1', 'status' => 'completed',
                'results' => ['account_status' => 'active', 'registered_name' => $this->bankName]]),
            'api.razorpay.com/v1/fund_accounts/validations' => function (Request $r) {
                $this->x[] = $r->data();

                return Http::response(['id' => 'fav_1', 'status' => 'created', 'fund_account' => ['id' => 'fa_1']]);
            },
            'api.razorpay.com/v1/payouts' => function (Request $r) {
                $this->x[] = $r->data();

                return Http::response(['id' => 'pout_'.count($this->x), 'status' => 'processing']);
            },
        ]);
        $this->partner = Partner::create(['name' => 'Sri Vidya PU College', 'kind' => 'school', 'phone' => '+919845012345', 'email' => 'office@srividya.example',
            'state' => 'Karnataka', 'commission_pct' => 8, 'commission_months' => 12, 'active' => true]);
        $this->owner = app(Partners::class)->person($this->partner, 'Meena Rao', 'meena@srividya.example', PortalRole::PartnerOwner);
        app(Partners::class)->acceptTerms($this->partner, $this->owner, '127.0.0.1');
    }

    private function earn(Partner $p, int $rupees): void
    {
        PartnerLedger::create(['partner_id' => $p->id, 'kind' => 'earning', 'amount_paise' => $rupees * 100, 'available_at' => now()->subDay(), 'note' => 'test']);
    }

    private function kyc(array $over = []): array
    {
        return $over + ['pan' => 'AAATS1234K', 'pan_name' => 'Sri Vidya Educational Trust', 'gstin' => '', 'type' => 'bank', 'holder' => 'Sri Vidya Educational Trust',
            'bank_account' => '50100123456789', 'ifsc' => 'HDFC0001234', 'upi' => '', 'confirm' => '1'];
    }

    private function connectX(): void
    {
        Integration::create(['kind' => Integration::KIND_PAYOUTS, 'provider' => 'razorpayx', 'is_active' => true, 'last_check_ok' => true,
            'settings' => ['key_id' => 'rzp_test_XYZ123', 'account_number' => '7878780080316316'], 'credentials' => ['api_key' => 'secret', 'webhook_secret' => 'xwh']]);
    }

    public function test_kyc_by_document_is_checked_by_hq_and_never_shown_in_full_to_the_partner(): void
    {
        $staff = app(Partners::class)->person($this->partner, 'Ravi', 'ravi@srividya.example', PortalRole::PartnerStaff);
        $this->actingAs($staff)->get('/partner/payouts')->assertForbidden();

        $this->actingAs($this->owner)->post('/partner/payouts/kyc', $this->kyc(['pan' => 'BAD']))->assertSessionHasErrors('pan');
        $this->actingAs($this->owner)->post('/partner/payouts/kyc', $this->kyc(['document' => UploadedFile::fake()->create('cheque.pdf', 200, 'application/pdf')]))->assertSessionHasNoErrors();
        $p = $this->partner->fresh();
        $this->assertSame('submitted', $p->kyc_status);
        $this->assertSame('AAATS1234K', $p->payout['pan']); // encrypted at rest
        $this->assertStringNotContainsString('AAATS1234K', (string) \DB::table('partners')->where('id', $p->id)->value('payout'));
        Storage::disk('local')->assertExists($p->kyc_document);
        $this->actingAs($this->owner)->get('/partner/payouts')->assertInertia(fn ($page) => $page->where('kyc.pan', '••••••234K')->where('kyc.account', '••••••••••6789')->where('kyc.status', 'submitted'));

        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->get('/hq/payouts')->assertInertia(fn ($page) => $page->has('kyc', 1)->where('kyc.0.kyc.pan_full', 'AAATS1234K'));
        $this->actingAs($hq)->get("/hq/payouts/partners/{$p->id}/document")->assertOk();
        $this->actingAs($this->owner)->get("/hq/payouts/partners/{$p->id}/document")->assertForbidden();
        $this->actingAs($hq)->post("/hq/payouts/partners/{$p->id}/verify", ['note' => 'Cheque matches PAN'])->assertSessionHasNoErrors();
        $this->assertSame('verified', $p->fresh()->kyc_status);

        // Changing details sends KYC back for checking.
        $this->actingAs($this->owner)->post('/partner/payouts/kyc', $this->kyc(['type' => 'upi', 'upi' => 'srividya@okhdfc']))->assertSessionHasNoErrors();
        $this->assertSame('submitted', $p->fresh()->kyc_status);
    }

    public function test_razorpayx_penny_drop_verifies_a_matching_name_and_flags_a_different_one(): void
    {
        $this->connectX();
        $this->actingAs($this->owner)->post('/partner/payouts/kyc', $this->kyc());
        $this->assertSame('pennydrop', $this->x[0]['validation_type']);
        $this->assertSame('HDFC0001234', $this->x[0]['fund_account']['bank_account']['ifsc']);
        $p = app(Kyc::class)->refresh($this->partner->fresh());
        $this->assertSame('verified', $p->kyc_status);
        $this->assertSame('fa_1', $p->kyc_fund_account_id);
        $this->assertGreaterThanOrEqual(Kyc::MATCH, $p->kyc_name_match);

        $this->bankName = 'RAMESH KUMAR';
        $this->actingAs($this->owner)->post('/partner/payouts/kyc', $this->kyc());
        $p = app(Kyc::class)->refresh($this->partner->fresh());
        $this->assertSame('submitted', $p->kyc_status); // HQ looks at it
        $this->assertStringContainsString('RAMESH KUMAR', $p->kyc_note);
        $this->assertSame(100, Kyc::nameMatch('Mr. Rao Meena', 'MEENA RAO'));
    }

    public function test_tds_starts_when_the_years_commission_passes_the_threshold_and_catches_up(): void
    {
        $this->partner->update(['payout' => ['pan' => 'AAATS1234K'], 'kyc_status' => 'verified']);
        $this->earn($this->partner, 40000);
        $r = app(Referrals::class);
        $this->assertSame(['paid' => 1500000, 'tds' => 0], $r->payout($this->partner, 1500000, 'UTR1', null)); // ₹15,000: under ₹20,000
        $this->assertSame(['paid' => 950000, 'tds' => 50000], $r->payout($this->partner, 1000000, 'UTR2', null)); // year ₹25,000: 2% of all = ₹500
        $this->assertSame(10000, app(Payouts::class)->tdsFor($this->partner, 500000)['tds']); // then 2% of each new amount

        $nopan = Partner::create(['name' => 'No PAN', 'kind' => 'teacher', 'commission_pct' => 5, 'commission_months' => 12, 'active' => true]);
        $this->assertSame(['tds' => 20000, 'pct' => 20.0], app(Payouts::class)->tdsFor($nopan, 100000));

        // A new financial year starts again from zero.
        $this->travelTo(CarbonImmutable::create(2027, 4, 2, 10, 0, 0, 'Asia/Kolkata'));
        $this->assertSame(0, app(Payouts::class)->tdsFor($this->partner, 1000000)['tds']);
    }

    public function test_the_monthly_run_holds_unverified_partners_needs_two_approvals_and_writes_the_ledger(): void
    {
        AppSetting::put('payouts.settings', ['day' => 5, 'min_inr' => 500, 'second_approver_above_inr' => 10000, 'no_pan_tds_pct' => 20, 'gst_pct' => 18]);
        $this->partner->update(['payout' => ['pan' => 'AAATS1234K', 'gstin' => '29AAATS1234K1Z2', 'type' => 'bank', 'bank_account' => '50100123456789', 'ifsc' => 'HDFC0001234'], 'kyc_status' => 'verified']);
        $this->earn($this->partner, 30000);
        $teacher = Partner::create(['name' => 'Anil Sir', 'kind' => 'teacher', 'commission_pct' => 5, 'commission_months' => 12, 'active' => true]);
        $this->earn($teacher, 2000); // no KYC yet
        $small = Partner::create(['name' => 'Tiny', 'kind' => 'teacher', 'commission_pct' => 5, 'commission_months' => 12, 'active' => true, 'kyc_status' => 'verified', 'payout' => ['pan' => 'ABCDE1234F']]);
        $this->earn($small, 300); // below the minimum

        $payouts = app(Payouts::class);
        $this->assertNull($payouts->createRun(), 'before the 5th');
        $this->travel(2)->days();
        $run = $payouts->createRun();
        $this->assertSame($run->id, $payouts->createRun()->id, 'once a month');
        $items = $run->items()->with('partner')->get()->keyBy(fn ($i) => $i->partner->name);
        $this->assertSame(['Anil Sir', 'Sri Vidya PU College'], $items->keys()->sort()->values()->all());
        $this->assertSame('held', $items['Anil Sir']->status);
        $this->assertSame('KYC not given yet.', $items['Anil Sir']->hold_reason);
        $sv = $items['Sri Vidya PU College'];
        $this->assertSame(3000000, $sv->commission_paise);
        $this->assertSame(540000, $sv->gst_paise); // 18% on top for a GST-registered partner
        $this->assertSame(60000, $sv->tds_paise); // 2% of ₹30,000 (over the threshold in one go)
        $this->assertSame(3000000 + 540000 - 60000, $sv->net_paise);

        $a = User::factory()->hqAdmin()->create();
        $b = User::factory()->hqAdmin()->create();
        $this->actingAs($a)->post("/hq/payouts/runs/{$run->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('review', $run->fresh()->status);
        $this->actingAs($a)->post("/hq/payouts/runs/{$run->id}/approve")->assertSessionHasErrors('run'); // the same person twice
        $this->actingAs($b)->post("/hq/payouts/runs/{$run->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('approved', $run->fresh()->status);

        $this->actingAs($a)->post("/hq/payouts/items/{$sv->id}", ['action' => 'paid', 'utr' => 'HDFCN52027010700001'])->assertSessionHasErrors('partner_invoice_no');
        $this->actingAs($a)->post("/hq/payouts/items/{$sv->id}", ['action' => 'paid', 'utr' => 'HDFCN52027010700001', 'invoice' => 'SV/2026-27/014'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $sv->fresh()->status);
        $this->assertSame(0, app(Referrals::class)->balance($this->partner)['available']);
        $this->assertSame(-60000, (int) PartnerLedger::query()->where('partner_id', $this->partner->id)->where('kind', 'tds')->sum('amount_paise'));
        $this->assertSame('paid', $run->fresh()->status, 'only held items left');

        $this->actingAs($this->owner)->get('/partner/payouts')->assertInertia(fn ($p) => $p->where('payouts.0.status', 'paid')->where('payouts.0.net', 34800));
        $csv = $this->actingAs($a)->get('/hq/payouts/tds/2026-Q4.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('AAATS1234K', $csv);
        $this->assertStringContainsString('393 (194H)', $csv);
        $statement = $this->actingAs($this->owner)->get('/partner/payouts/statement/2026.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('TDS deducted for you', $statement);
    }

    public function test_razorpayx_pays_and_confirms_by_webhook_and_a_hold_stops_payment(): void
    {
        $this->connectX();
        $this->partner->update(['payout' => ['pan' => 'AAATS1234K', 'type' => 'upi', 'upi' => 'srividya@okhdfc'], 'kyc_status' => 'verified', 'kyc_fund_account_id' => 'fa_9']);
        $this->earn($this->partner, 5000);
        $this->travel(2)->days();
        $payouts = app(Payouts::class);
        $run = $payouts->createRun();
        $hq = User::factory()->hqAdmin()->create();
        $payouts->approve($run, $hq);
        $this->assertSame(1, $payouts->payThroughRazorpayX($run->fresh()));
        $sent = end($this->x);
        $this->assertSame('UPI', $sent['mode']);
        $this->assertSame(500000, $sent['amount']); // ₹5,000: under the TDS threshold
        $item = PayoutItem::query()->sole();

        $body = json_encode(['event' => 'payout.processed', 'payload' => ['payout' => ['entity' => ['id' => $item->razorpayx_payout_id, 'utr' => 'UPI1234567', 'status' => 'processed']]]]);
        $this->call('POST', '/api/v1/webhooks/razorpayx', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => 'forged'], $body)->assertStatus(400);
        $this->call('POST', '/api/v1/webhooks/razorpayx', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'xwh')], $body)
            ->assertJsonPath('result', 'paid');
        $this->assertSame('paid', $item->fresh()->status);
        $this->assertSame('UPI1234567', $item->fresh()->reference);

        // A hold moves a partner's waiting items to held.
        $this->earn($this->partner, 5000);
        PayoutRun::query()->delete();
        $run2 = $payouts->createRun();
        $payouts->holdPartner($this->partner->fresh(), 'Same bank account as another partner', $hq);
        $this->assertSame('held', $run2->items()->sole()->status);
        $this->assertStringContainsString('Same bank account', $payouts->holdReason($this->partner->fresh()));
    }

    /** Sprint 26C: changing where the money goes starts a 48-hour wait, tells the partner and HQ, and is checked again at paying time. */
    public function test_changed_bank_details_wait_48_hours_and_an_approved_run_does_not_pay_the_new_account(): void
    {
        $this->connectX();
        $kyc = app(Kyc::class);
        $kyc->submit($this->partner, $this->kyc(), null, $this->owner); // first details: no wait
        $this->assertNull($this->partner->fresh()->payout_changed_at);
        $this->partner->update(['kyc_status' => 'verified', 'kyc_fund_account_id' => 'fa_9']);
        $this->earn($this->partner, 5000);
        $this->travel(2)->days();
        $payouts = app(Payouts::class);
        $run = $payouts->createRun();
        $hq = User::factory()->hqAdmin()->create(['email' => 'hq@mva.test']);
        $payouts->approve($run, $hq);

        // After HQ approved the run, someone changes the account (the bank check even passes at once).
        $this->bankName = 'SRI VIDYA EDUCATIONAL TRUST';
        $kyc->submit($this->partner->fresh(), $this->kyc(['bank_account' => '99990000111122', 'ifsc' => 'ICIC0004321']), null, $this->owner);
        $partner = $this->partner->fresh();
        $this->assertNotNull($partner->payout_changed_at);
        $this->assertTrue(SecurityEvent::where('type', 'payout.bank_changed')->where('severity', 'alert')->exists());
        $mails = collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage()->getSubject());
        $this->assertContains('Your MVA payout details were changed', $mails->all());

        $this->assertSame(0, $payouts->payThroughRazorpayX($run->fresh()));
        $item = PayoutItem::query()->sole();
        $this->assertSame('held', $item->status);
        $this->assertStringContainsString('safety wait', (string) $item->hold_reason);
        $this->assertEmpty(array_filter($this->x, fn ($x) => isset($x['mode'])), 'nothing was paid');

        $partner->update(['kyc_status' => 'verified']);
        $this->travel(47)->hours();
        $this->assertStringContainsString('safety wait', (string) $payouts->holdReason($partner->fresh()));
        $this->travel(2)->hours();
        $this->assertNull($payouts->holdReason($partner->fresh()));
    }
}
