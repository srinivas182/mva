<?php

namespace Tests\Feature\Partners;

use App\Enums\PortalRole;
use App\Models\Consent;
use App\Models\MisuseAlert;
use App\Models\Package;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\Seat;
use App\Models\SeatOrder;
use App\Models\Student;
use App\Models\StudentDevice;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Billing\Access;
use App\Services\Billing\Referrals;
use App\Services\Partners\Misuse;
use App\Services\Partners\Partners;
use App\Services\Partners\Payouts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Sprint 9E: misuse alerts pause money or codes, never students. */
class MisuseTest extends TestCase
{
    use RefreshDatabase;

    private Partner $partner;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->partner = Partner::create(['name' => 'Sri Vidya PU College', 'kind' => 'school', 'phone' => '+919845012345', 'state' => 'Karnataka',
            'commission_pct' => 8, 'commission_months' => 12, 'active' => true, 'kyc_status' => 'verified',
            'payout' => ['pan' => 'AAATS1234K', 'type' => 'bank', 'bank_account' => '50100123456789', 'ifsc' => 'HDFC0001234']]);
        app(Referrals::class)->codeForPartner($this->partner);
        $this->owner = app(Partners::class)->person($this->partner, 'Meena', 'meena@srividya.example', PortalRole::PartnerOwner);
        app(Partners::class)->acceptTerms($this->partner, $this->owner, null);
    }

    private function student(string $phone): Student
    {
        $s = Student::create(['phone' => $phone, 'consent_state' => 'granted', 'name' => 'Student '.substr($phone, -4)]);
        StudentProfile::create(['student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => false, 'onboarded_at' => now()]);

        return $s;
    }

    private function join(Student $s): void
    {
        Referral::create(['referral_code_id' => $this->partner->code->id, 'student_id' => $s->id, 'status' => 'joined']);
    }

    public function test_a_partner_cannot_use_its_own_code_and_a_parent_number_match_holds_earnings_automatically(): void
    {
        $own = $this->student('+919845012345'); // the partner's own number
        $this->assertThrows(fn () => app(Referrals::class)->apply($own, $this->partner->code->code), ValidationException::class);

        // A "student" whose parent number is the partner's: joined, then caught by the nightly check.
        $kid = $this->student('+919811111111');
        Consent::create(['student_id' => $kid->id, 'given_by' => 'parent', 'parent_phone' => '+919845012345', 'parent_name' => 'X', 'relation' => 'father',
            'notice_version' => 'v1', 'purposes' => ['learning'], 'status' => 'granted', 'method' => 'whatsapp_link', 'granted_at' => now()]);
        app(Referrals::class)->apply($kid, $this->partner->code->code);

        $this->assertSame(1, app(Misuse::class)->check());
        $this->assertSame(0, app(Misuse::class)->check(), 'never twice');
        $alert = MisuseAlert::query()->sole();
        $this->assertSame('self_referral', $alert->rule);
        $this->assertTrue($alert->auto_held);
        $this->assertNotNull($this->partner->fresh()->payouts_held_at);

        // The partner is told calmly; HQ sees the reason. The student keeps learning.
        $this->actingAs($this->owner)->get('/partner/payouts')->assertInertia(fn ($p) => $p->where('hold', Payouts::PARTNER_HOLD_TEXT));
        $this->actingAs($this->owner)->get('/partner')->assertInertia(fn ($p) => $p->where('summary.money.hold', Payouts::PARTNER_HOLD_TEXT));
        $this->assertTrue(app(Access::class)->allowed($kid));
    }

    public function test_one_payout_account_on_two_partners_holds_both(): void
    {
        $twin = Partner::create(['name' => 'Vidya Coaching', 'kind' => 'coaching_centre', 'commission_pct' => 8, 'commission_months' => 12, 'active' => true,
            'payout' => ['pan' => 'ABCDE1234F', 'type' => 'bank', 'bank_account' => '50100123456789', 'ifsc' => 'hdfc0001234']]);
        $this->assertSame(2, app(Misuse::class)->check());
        $this->assertNotNull($twin->fresh()->payouts_held_at);
        $this->assertNotNull($this->partner->fresh()->payouts_held_at);
        $this->assertStringContainsString('Sri Vidya PU College and Vidya Coaching', MisuseAlert::query()->first()->summary);
    }

    public function test_hq_acts_on_alerts_pauses_codes_takes_back_seats_and_must_say_why_to_dismiss(): void
    {
        // Three students from one phone; a spike; unused seats.
        $students = collect(range(1, 3))->map(fn ($i) => $this->student('+91981111111'.$i));
        foreach ($students as $s) {
            $this->join($s);
            StudentDevice::create(['student_id' => $s->id, 'device_uid' => 'install-same-phone', 'platform' => 'android', 'kind' => 'phone', 'bound_at' => now()]);
        }
        $order = SeatOrder::create(['partner_id' => $this->partner->id, 'package_id' => Package::query()->where('slug', 'neet-12-months')->value('id'), 'seats' => 10,
            'list_price_inr' => 4800, 'discount_pct' => 0, 'amount_paise' => 4800000, 'status' => 'paid', 'method' => 'bank', 'buyer' => ['name' => 'X', 'state' => 'Karnataka'],
            'paid_at' => now()->subDays(40), 'expires_at' => now()->addMonths(11)]);
        foreach (range(10, 19) as $i) {
            Seat::create(['seat_order_id' => $order->id, 'partner_id' => $this->partner->id, 'code' => "SEAT-AAAA-AA{$i}", 'status' => 'assigned',
                'phone' => '+9198000000'.$i, 'assigned_at' => now()->subDays(35)]);
        }
        app(Misuse::class)->check();
        $alerts = MisuseAlert::query()->get()->keyBy('rule');
        $this->assertSame(['shared_devices', 'unused_seats'], $alerts->keys()->sort()->values()->all());
        $this->assertFalse($alerts['shared_devices']->auto_held, 'medium alerts wait for HQ');
        $this->assertNull($this->partner->fresh()->payouts_held_at);

        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->get('/hq/misuse')->assertInertia(fn ($p) => $p->has('open', 2));
        $this->actingAs($hq)->post("/hq/misuse/{$alerts['shared_devices']->id}", ['action' => 'dismiss'])->assertSessionHasErrors('note');
        $this->actingAs($hq)->post("/hq/misuse/{$alerts['shared_devices']->id}", ['action' => 'pause_code', 'note' => 'Checking with the school'])->assertSessionHasNoErrors();
        $this->assertNotNull($this->partner->code->fresh()->paused_at);
        $newcomer = $this->student('+919899999999');
        $this->assertThrows(fn () => app(Referrals::class)->apply($newcomer, $this->partner->code->code), ValidationException::class);
        foreach ($students as $s) {
            $this->assertTrue(app(Access::class)->allowed($s), 'students who already joined are not affected');
        }

        $this->actingAs($hq)->post("/hq/misuse/{$alerts['unused_seats']->id}", ['action' => 'take_back_seats'])->assertSessionHasNoErrors();
        $this->assertSame(10, Seat::query()->where('status', 'available')->count());
        $this->actingAs($hq)->get('/hq/misuse')->assertInertia(fn ($p) => $p->has('open', 0)->has('closed', 2));
        $this->actingAs($this->owner)->get('/hq/misuse')->assertForbidden();
    }

    public function test_high_refunds_and_a_code_spike_are_flagged_for_hq(): void
    {
        foreach (range(1, 6) as $i) {
            $s = $this->student('+91982222222'.$i);
            $this->join($s);
            Payment::create(['student_id' => $s->id, 'amount_paise' => 270000, 'status' => $i <= 2 ? 'refunded' : 'paid', 'paid_at' => now()]);
        }
        foreach (range(10, 31) as $i) {
            $this->join($this->student('+9198333333'.$i));
        }
        app(Misuse::class)->check();
        $rules = MisuseAlert::query()->pluck('rule')->sort()->values()->all();
        $this->assertSame(['code_spike', 'high_refunds'], $rules);
        $this->assertStringContainsString('coupon site', MisuseAlert::query()->where('rule', 'code_spike')->sole()->summary);
    }
}
