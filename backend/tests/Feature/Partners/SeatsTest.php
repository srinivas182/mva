<?php

namespace Tests\Feature\Partners;

use App\Enums\PortalRole;
use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Partner;
use App\Models\Seat;
use App\Models\SeatOrder;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Billing\Access;
use App\Services\Billing\Billing;
use App\Services\Billing\Referrals;
use App\Services\Partners\Partners;
use App\Services\Partners\Seats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 9C: partners buy seats at a partner price, get a B2B invoice, and give seats to students. */
class SeatsTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK = 'webhook_secret_test';

    private Partner $partner;

    private User $owner;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake([
            'api.razorpay.com/v1/payment_links' => Http::response(['id' => 'plink_T1', 'short_url' => 'https://rzp.io/i/T1']),
            'graph.facebook.com/*' => function (Request $r) {
                $this->sent[] = $r->data();

                return Http::response(['messages' => [['id' => 'wamid.X']]]);
            },
        ]);
        Integration::create(['kind' => Integration::KIND_PAYMENTS, 'provider' => 'razorpay', 'is_active' => true, 'last_check_ok' => true,
            'settings' => ['key_id' => 'rzp_test_ABCDEF123'], 'credentials' => ['api_key' => 'secret', 'webhook_secret' => self::WEBHOOK]]);
        Integration::create(['kind' => Integration::KIND_WHATSAPP, 'provider' => 'meta', 'is_active' => true,
            'settings' => ['phone_number_id' => '1234567', 'language' => 'en'], 'credentials' => ['api_key' => 'token', 'app_secret' => 's', 'verify_token' => 'v']]);
        Billing::save(['bank' => "MCSpoorthi IT Solutions Pvt Ltd\nA/c 1234567890, IFSC HDFC0000001", 'seller' => ['legal_name' => 'MCSpoorthi IT Solutions Private Limited',
            'trade_name' => 'Mayura Consultancy Services', 'address' => 'Chintamani, Karnataka', 'gstin' => '29ABCDE1234F1Z5', 'state' => 'Karnataka', 'email' => '']]);

        $this->partner = Partner::create(['name' => 'Sri Vidya PU College', 'kind' => 'school', 'phone' => '+919845012345', 'email' => 'office@srividya.example',
            'state' => 'Karnataka', 'commission_pct' => 8, 'commission_months' => 12, 'active' => true]);
        $this->owner = app(Partners::class)->person($this->partner, 'Meena Rao', 'meena@srividya.example', PortalRole::PartnerOwner);
        app(Partners::class)->acceptTerms($this->partner, $this->owner, '127.0.0.1');
    }

    private function twelveMonths(): Package
    {
        return Package::query()->where('slug', 'neet-12-months')->sole();
    }

    private function student(string $phone): Student
    {
        $s = Student::create(['phone' => $phone, 'consent_state' => 'granted', 'name' => 'Asha Kumari']);
        StudentProfile::create(['student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => false, 'onboarded_at' => now()]);

        return $s;
    }

    private function order(int $seats = 30, string $method = 'bank', array $buyer = []): SeatOrder
    {
        $this->actingAs($this->owner)->post('/partner/seats/orders', [
            'package_id' => $this->twelveMonths()->id, 'seats' => $seats, 'method' => $method,
            'buyer' => $buyer + ['name' => 'Sri Vidya Educational Trust', 'address' => 'MG Road, Chintamani', 'state' => 'Karnataka', 'gstin' => '29AAATS1234K1Z2'],
        ])->assertSessionHasNoErrors();

        return SeatOrder::query()->latest('id')->firstOrFail();
    }

    public function test_the_partner_price_follows_the_tiers_and_never_passes_the_margin_floor(): void
    {
        $seats = app(Seats::class);
        $pkg = $this->twelveMonths(); // ₹4,800
        $this->assertSame(0.0, $seats->quote($pkg, 10)['discount_pct']);
        $q = $seats->quote($pkg, 30);
        $this->assertSame(10.0, $q['discount_pct']);
        $this->assertSame(4320, $q['per_seat_inr']);
        $this->assertSame(15.0, $seats->quote($pkg, 100)['discount_pct']);
        $max = app(Referrals::class)->maxSharePct();
        $this->assertSame(min(20.0, $max), $seats->quote($pkg, 600)['discount_pct']);

        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->post('/hq/seats/settings', ['tiers' => [[25, $max + 5]], 'min_seats' => 10, 'expiry_months' => 12, 'takeback_days' => 30])->assertSessionHasErrors('tiers.0.1');

        // Monthly autopay plans cannot be bought as seats; orders below the minimum are refused.
        $this->actingAs($this->owner)->get('/partner/seats')->assertInertia(fn ($p) => $p->where('packages', fn ($k) => collect($k)->pluck('name')->doesntContain('NEET · monthly')));
        $this->actingAs($this->owner)->post('/partner/seats/orders', ['package_id' => $pkg->id, 'seats' => 5, 'method' => 'bank',
            'buyer' => ['name' => 'X', 'address' => 'Y', 'state' => 'Karnataka']])->assertSessionHasErrors('seats');
        $this->actingAs($this->owner)->post('/partner/seats/orders', ['package_id' => $pkg->id, 'seats' => 30, 'method' => 'bank',
            'buyer' => ['name' => 'X', 'address' => 'Y', 'state' => 'Tamil Nadu', 'gstin' => '29AAATS1234K1Z2']])->assertSessionHasErrors('gstin');
    }

    public function test_bank_transfer_order_gets_a_proforma_then_seats_and_a_b2b_invoice_when_hq_confirms(): void
    {
        $order = $this->order();
        $this->assertSame(129600 * 100, $order->amount_paise); // 30 × ₹4,320
        $this->actingAs($this->owner)->get("/partner/seats/orders/{$order->id}/proforma")->assertOk()->assertSee('Proforma invoice')->assertSee('A/c 1234567890')->assertSee('SEATS '.$order->id);

        $staff = app(Partners::class)->person($this->partner, 'Ravi', 'ravi@srividya.example', PortalRole::PartnerStaff);
        $this->actingAs($staff)->get('/partner/seats')->assertInertia(fn ($p) => $p->where('orders', null)->where('packages', null));
        $this->actingAs($staff)->get("/partner/seats/orders/{$order->id}/proforma")->assertForbidden();

        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->post("/hq/seats/{$order->id}/paid", ['utr' => 'HDFCN52026121400001'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertSame(30, Seat::query()->where('seat_order_id', $order->id)->where('status', 'available')->count());
        $this->assertTrue($order->expires_at->between(now()->addMonths(12)->subDay(), now()->addMonths(12)->addDay()));

        $invoice = Invoice::query()->where('seat_order_id', $order->id)->sole();
        $this->assertSame('29AAATS1234K1Z2', $invoice->buyer['gstin']);
        $this->assertSame(129600 * 100, $invoice->total_paise);
        $this->assertGreaterThan(0, $invoice->cgst_paise); // same state: CGST + SGST
        $this->assertNull($invoice->student_id);
        $this->actingAs($this->owner)->get("/partner/seats/orders/{$order->id}/invoice.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($hq)->post("/hq/seats/{$order->id}/paid", ['utr' => 'AGAIN123']); // twice: nothing new
        $this->assertSame(30, Seat::query()->count());
        $this->assertSame(1, Invoice::query()->where('seat_order_id', $order->id)->count());
    }

    public function test_online_order_is_paid_through_the_payment_link_webhook(): void
    {
        $this->actingAs($this->owner)->post('/partner/seats/orders', [
            'package_id' => $this->twelveMonths()->id, 'seats' => 25, 'method' => 'razorpay',
            'buyer' => ['name' => 'Sri Vidya Educational Trust', 'address' => 'MG Road', 'state' => 'Tamil Nadu'],
        ])->assertRedirect('https://rzp.io/i/T1');
        $order = SeatOrder::query()->sole();
        $event = ['event' => 'payment_link.paid', 'payload' => [
            'payment_link' => ['entity' => ['id' => 'plink_T1', 'amount_paid' => $order->amount_paise]],
            'payment' => ['entity' => ['id' => 'pay_SEAT1', 'amount' => $order->amount_paise, 'method' => 'upi']],
        ]];
        $body = json_encode($event);
        $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, self::WEBHOOK)], $body)
            ->assertJsonPath('result', 'seats_paid');
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(25, Seat::query()->count());
        $this->assertGreaterThan(0, Invoice::query()->where('seat_order_id', $order->id)->sole()->igst_paise); // other state: IGST
    }

    public function test_seats_go_to_numbers_or_print_and_each_student_uses_one(): void
    {
        $order = $this->order();
        app(Seats::class)->markPaid($order, 'UTR123456');

        // Given by number: the student gets a WhatsApp invite with the code.
        $this->actingAs($this->owner)->post('/partner/seats/assign', ['lines' => "9811111111, Asha 12B\nnot-a-number\n9811111111"])->assertSessionHasNoErrors();
        $seat = Seat::query()->where('phone', '+919811111111')->sole();
        $this->assertSame('assigned', $seat->status);
        $this->assertSame('mva_seat_invite', end($this->sent)['template']['name']);
        $this->assertStringContainsString($seat->code, json_encode(end($this->sent)));
        $this->get('/s/'.$seat->code)->assertOk()->assertSee('has given you a seat')->assertSee('Nothing to pay')->assertDontSee('Asha 12B');

        // Another number cannot use it; the right student can, once; the plan starts today.
        $other = $this->student('+919822222222');
        Sanctum::actingAs($other, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => strtolower($seat->code)])->assertJsonValidationErrors('code');
        $asha = $this->student('+919811111111');
        Sanctum::actingAs($asha, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => str_replace('-', ' ', $seat->code)])->assertOk()->assertJsonPath('redeemed.from', 'Sri Vidya PU College');
        $this->assertSame('used', $seat->fresh()->status);
        $this->assertTrue(app(Access::class)->until($asha)->greaterThan(now()->addMonths(11)));
        $this->postJson('/api/v1/billing/redeem', ['code' => $seat->code])->assertJsonValidationErrors('code');

        // Printed codes work for anyone, one seat per student.
        $page = $this->actingAs($this->owner)->post('/partner/seats/print', ['count' => 2])->assertOk()->assertSee('SEAT-');
        $printed = Seat::query()->whereNotNull('printed_at')->pluck('code');
        $this->assertCount(2, $printed);
        Sanctum::actingAs($other, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => $printed[0]])->assertOk();
        $this->postJson('/api/v1/billing/redeem', ['code' => $printed[1]])->assertJsonValidationErrors('code'); // one seat per student

        // The partner sees seat students; no commission is earned on its own seats.
        $this->actingAs($this->owner)->get('/partner/students')->assertInertia(fn ($p) => $p->has('students', 2)->where('students.0.seat', true));
        $this->assertSame(0, $this->partner->ledger()->count());
        $this->assertSame(['available' => 27, 'printed' => 1, 'assigned' => 0, 'used' => 2, 'expired' => 0], app(Seats::class)->counts($this->partner));
    }

    public function test_unused_seats_can_be_taken_back_early_or_late_and_lapse_after_a_year(): void
    {
        $order = $this->order();
        app(Seats::class)->markPaid($order, 'UTR123456');
        $this->actingAs($this->owner)->post('/partner/seats/assign', ['lines' => "9811111111\n9833333333"]);
        [$a, $b] = Seat::query()->where('status', 'assigned')->orderBy('id')->get()->all();

        $this->actingAs($this->owner)->post("/partner/seats/{$a->id}/take-back")->assertSessionHasNoErrors(); // within a day: a typo
        $this->assertSame('available', $a->fresh()->status);
        $this->travel(5)->days();
        $this->actingAs($this->owner)->post("/partner/seats/{$b->id}/take-back")->assertSessionHasErrors('seat');
        $this->travel(26)->days();
        $this->actingAs($this->owner)->post("/partner/seats/{$b->id}/take-back")->assertSessionHasNoErrors();

        // Another partner cannot touch these seats.
        $other = Partner::create(['name' => 'Other', 'kind' => 'teacher', 'commission_pct' => 5, 'commission_months' => 12, 'active' => true]);
        $otherOwner = app(Partners::class)->person($other, 'O', 'o@other.example', PortalRole::PartnerOwner);
        app(Partners::class)->acceptTerms($other, $otherOwner, null);
        $this->actingAs($otherOwner)->post("/partner/seats/{$b->id}/take-back")->assertNotFound();
        $this->actingAs($otherOwner)->get("/partner/seats/orders/{$order->id}/proforma")->assertNotFound();

        $this->travel(12)->months();
        $this->assertSame(30, app(Seats::class)->expire());
        $s = $this->student('+919844444444');
        Sanctum::actingAs($s, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => Seat::query()->first()->code])->assertJsonValidationErrors('code');
    }
}
