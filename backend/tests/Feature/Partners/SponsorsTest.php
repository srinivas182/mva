<?php

namespace Tests\Feature\Partners;

use App\Enums\PortalRole;
use App\Models\CollegeStudent;
use App\Models\Package;
use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Seat;
use App\Models\SeatOrder;
use App\Models\Sponsorship;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Partners\Partners;
use App\Services\Partners\Sponsorships;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 11A-C: sponsors pay for every student a college confirms; they see totals and reports, never individuals. */
class SponsorsTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    private Partner $sponsor;

    private User $sponsorOwner;

    private User $hq;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege(); // a college partner ("Sri Vidya PU College") with an owner
        $this->hq = User::factory()->hqAdmin()->create();
        $people = app(Partners::class);
        $a = PartnerApplication::create(['organisation' => 'Kaveri Steel CSR Foundation', 'kind' => 'sponsor', 'contact_name' => 'Lata Rao', 'phone' => '+919845000001',
            'email' => 'csr@kaveristeel.example', 'state' => 'Karnataka', 'city' => 'Bengaluru', 'status' => 'new']);
        $this->sponsor = $people->approve($a, 8, 12, $this->hq)['partner'];
        $this->sponsorOwner = User::query()->where('email', 'csr@kaveristeel.example')->sole();
        $this->sponsorOwner->forceFill(['email_verified_at' => now()])->save();
        $people->acceptTerms($this->sponsor, $this->sponsorOwner, '127.0.0.1');
        $this->partner->update(['is_government' => true, 'seeking_sponsor' => true, 'strength' => 120]);
    }

    private function sponsorCollege(int $est = 10): Sponsorship
    {
        $this->actingAs($this->sponsorOwner)->post('/partner/sponsor', ['package_id' => Package::query()->where('slug', 'neet-12-months')->value('id'),
            'academic_year' => '2026-27', 'college_id' => $this->partner->id, 'est_students' => $est,
            'buyer' => ['name' => 'Kaveri Steel Ltd', 'state' => 'Karnataka', 'gstin' => '', 'address' => 'Bengaluru']])->assertSessionHasNoErrors();

        return Sponsorship::query()->latest('id')->firstOrFail();
    }

    private function pay(SeatOrder $o): void
    {
        $this->actingAs($this->hq)->post("/hq/seats/{$o->id}/paid", ['utr' => 'UTR123456789'])->assertSessionHasNoErrors();
    }

    public function test_sponsors_earn_no_commission_and_see_only_their_portal(): void
    {
        $this->assertEquals(0, $this->sponsor->commission_pct);
        $this->actingAs($this->sponsorOwner)->get('/partner')->assertRedirect('/partner/sponsor');
        $this->actingAs($this->sponsorOwner)->get('/partner/sponsor')->assertOk()
            ->assertInertia(fn ($p) => $p->component('partner/sponsor')->where('colleges.0.name', 'Sri Vidya PU College')->where('colleges.0.seeking', true)->etc());
        $this->actingAs($this->sponsorOwner)->get('/partner/college-students')->assertNotFound();
        $this->actingAs($this->owner)->get('/partner/sponsor')->assertNotFound();
        $this->actingAs($this->sponsorOwner)->get('/partner/terms')->assertInertia(fn ($p) => $p->where('blocks.0.title', 'Sponsor terms')->etc());
    }

    public function test_every_confirmed_student_learns_free_once_the_sponsor_pays(): void
    {
        $asha = $this->student('+919811111111', 'Asha'); // already on MVA
        $lines = "Asha Kumari, 12, 9811111111\n";
        for ($i = 2; $i <= 11; $i++) {
            $lines .= "Student {$i}, 11, 98200000".str_pad((string) $i, 2, '0', STR_PAD_LEFT)."\n";
        }
        $lines .= 'no phone here';
        $this->actingAs($this->owner)->post('/partner/college-students', ['lines' => $lines])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '11 students confirmed') && str_contains($m, 'no phone here'));

        // Requested and invoiced, not yet paid: no one is covered.
        $s = $this->sponsorCollege(10);
        $this->assertSame('invoiced', $s->status);
        $order = SeatOrder::query()->where('sponsorship_id', $s->id)->sole();
        $this->assertSame(10, $order->seats);
        $this->assertSame(0, Subscription::query()->where('source', 'sponsor')->count());
        $this->actingAs($this->sponsorOwner)->post('/partner/sponsor', ['package_id' => $s->package_id, 'academic_year' => '2026-27', 'college_id' => $this->partner->id,
            'est_students' => 10, 'buyer' => ['name' => 'X', 'state' => 'Karnataka']])->assertSessionHasErrors('college_id'); // one sponsor per college per year

        // Paid: Asha starts at once, until 30 June 2027; the places last the academic year.
        $this->pay($order);
        $this->assertSame('active', $s->fresh()->status);
        $sub = Subscription::query()->where('student_id', $asha->id)->where('source', 'sponsor')->sole();
        $this->assertSame('2027-06-30', $sub->ends_at->timezone('Asia/Kolkata')->toDateString());
        $this->assertSame('2027-06-30', $order->fresh()->expires_at->timezone('Asia/Kolkata')->toDateString());
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/billing')->assertJsonPath('access.source', 'sponsor')->assertJsonPath('access.state', 'active');

        // Listed students start when they sign in; the eleventh waits for a top-up.
        $joined = collect();
        for ($i = 2; $i <= 11; $i++) {
            $st = $this->student('+9198200000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), "Student {$i}");
            Sanctum::actingAs($st, ['study']);
            $this->getJson('/api/v1/billing')->assertOk();
            $joined->push($st);
        }
        $this->assertSame(10, Subscription::query()->where('source', 'sponsor')->count());
        $this->assertSame(1, app(Sponsorships::class)->waiting($s));
        $this->actingAs($this->sponsorOwner)->get('/partner/sponsor')->assertInertia(fn ($p) => $p->where('sponsorships.0.covered', 10)->where('sponsorships.0.waiting', 1)
            ->where('sponsorships.0.can_top_up', true)->etc());

        // Sponsored places are never in the sponsor's own seats, and their codes cannot be typed in.
        $this->actingAs($this->sponsorOwner)->get('/partner/seats')->assertInertia(fn ($p) => $p->where('counts.available', 0)->where('counts.used', 0)->etc());
        $code = Seat::query()->where('sponsorship_id', $s->id)->value('code');
        Sanctum::actingAs($this->student('+919899999999', 'Outsider'), ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => $code])->assertJsonValidationErrors('code');

        // Top-up: at least the minimum order; paying it starts the waiting student.
        $this->actingAs($this->sponsorOwner)->post("/partner/sponsor/{$s->id}/top-up")->assertSessionHasNoErrors();
        $top = SeatOrder::query()->where('sponsorship_id', $s->id)->where('status', 'awaiting_payment')->sole();
        $this->assertSame(10, $top->seats);
        $this->pay($top);
        $this->assertSame(11, Subscription::query()->where('source', 'sponsor')->count());
    }

    public function test_students_join_with_the_college_code_and_the_college_decides(): void
    {
        $s = $this->sponsorCollege(10);
        $this->pay(SeatOrder::query()->where('sponsorship_id', $s->id)->sole());
        $code = $this->actingAs($this->owner)->get('/partner/college-students')->assertOk()->viewData('page')['props']['code'];
        $this->assertMatchesRegularExpression('/^COL-[A-Z0-9]{4}-[A-Z0-9]{2}$/', $code);

        $ravi = $this->student('+919822222222', 'Ravi Teja');
        Sanctum::actingAs($ravi, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => strtolower($code)])->assertOk()->assertJsonPath('college.status', 'pending')->assertJsonPath('college.covered', false);
        $cs = CollegeStudent::query()->where('student_id', $ravi->id)->sole();
        $this->actingAs($this->owner)->post("/partner/college-students/{$cs->id}/confirm")->assertSessionHasNoErrors();
        $this->assertSame(1, Subscription::query()->where('student_id', $ravi->id)->where('source', 'sponsor')->count());

        // Removed within 30 days: the plan stops and the place goes back to the sponsor.
        $this->actingAs($this->owner)->post("/partner/college-students/{$cs->id}/remove")->assertSessionHasNoErrors();
        $this->assertSame('ended', Subscription::query()->where('student_id', $ravi->id)->where('source', 'sponsor')->value('status'));
        $this->assertSame(10, Seat::query()->where('sponsorship_id', $s->id)->where('status', 'available')->count());
        Sanctum::actingAs($ravi, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => $code])->assertJsonValidationErrors('code');

        // Another college cannot touch this college's students.
        $other = Partner::create(['name' => 'Other PU', 'kind' => 'school', 'commission_pct' => 5, 'commission_months' => 12, 'active' => true]);
        $otherOwner = app(Partners::class)->person($other, 'O', 'o@other.example', PortalRole::PartnerOwner);
        app(Partners::class)->acceptTerms($other, $otherOwner, '127.0.0.1');
        $this->actingAs($otherOwner)->post("/partner/college-students/{$cs->id}/confirm")->assertNotFound();
    }

    public function test_a_college_not_on_mva_is_linked_by_hq(): void
    {
        $this->actingAs($this->sponsorOwner)->post('/partner/sponsor', ['package_id' => Package::query()->where('slug', 'both-12-months')->value('id'),
            'academic_year' => '2026-27', 'college_id' => null, 'college_request' => 'Government PU College, Chintamani, Karnataka', 'est_students' => 80,
            'buyer' => ['name' => 'Kaveri Steel Ltd', 'state' => 'Karnataka']])->assertSessionHasNoErrors();
        $s = Sponsorship::query()->sole();
        $this->assertSame('requested', $s->status);
        $this->assertSame(0, SeatOrder::query()->count());
        $this->actingAs($this->hq)->get('/hq/sponsors')->assertInertia(fn ($p) => $p->where('sponsorships.0.request', 'Government PU College, Chintamani, Karnataka')->etc());
        $this->actingAs($this->hq)->post("/hq/sponsors/{$s->id}/link", ['college_id' => $this->partner->id])->assertSessionHasNoErrors();
        $this->assertSame('invoiced', $s->fresh()->status);
        $o = SeatOrder::query()->sole();
        $this->assertSame([80, 10.0], [$o->seats, $o->discount_pct]); // 80 places: the 25+ bulk tier
    }

    public function test_sponsors_see_totals_only_once_ten_students_have_started_and_get_reports(): void
    {
        $s = $this->sponsorCollege(12);
        $this->pay(SeatOrder::query()->where('sponsorship_id', $s->id)->sole());
        $students = collect(range(1, 9))->map(fn ($i) => $this->student('+91981111110'.$i, "Pupil Number{$i}"));
        $this->actingAs($this->owner)->post('/partner/college-students', ['lines' => $students->map(fn ($st) => "{$st->name}, 12, {$st->phone}")->implode("\n")]);
        $this->actingAs($this->sponsorOwner)->get('/partner/sponsor')->assertInertia(fn ($p) => $p->where('impact.total.students', 9)->where('impact.total.shown', false)->etc());

        $tenth = $this->student('+919811111120', 'Pupil Number10');
        $this->actingAs($this->owner)->post('/partner/college-students', ['lines' => "{$tenth->name}, 11, {$tenth->phone}"]);
        $q = Question::query()->first();
        foreach ($students->push($tenth) as $st) {
            $ps = PracticeSession::create(['student_id' => $st->id, 'unit_id' => $this->units['Physics']->id, 'size' => 10, 'seconds' => 600]);
            PracticeAttempt::create(['practice_session_id' => $ps->id, 'student_id' => $st->id, 'question_id' => $q->id, 'unit_id' => $this->units['Physics']->id,
                'level' => 1, 'correct' => true, 'answer' => 'A']);
        }
        $page = $this->actingAs($this->sponsorOwner)->get('/partner/sponsor');
        $page->assertInertia(fn ($p) => $p->where('impact.total.students', 10)->where('impact.total.shown', true)->where('impact.total.active_week', 10)
            ->where('impact.total.right_pct', 100)->etc());
        $this->assertStringNotContainsString('Pupil', json_encode($page->viewData('page')['props']));

        $this->actingAs($this->sponsorOwner)->get("/partner/sponsor/{$s->id}/report")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->sponsorOwner)->get("/partner/sponsor/{$s->id}/certificate")->assertOk()->assertHeader('content-type', 'application/pdf');
        $csv = $this->actingAs($this->sponsorOwner)->get("/partner/sponsor/{$s->id}/report.csv")->assertOk()->streamedContent();
        $this->assertStringContainsString('"Dec 2026",10,yes', $csv);
        $this->assertStringNotContainsString('Pupil', $csv);

        // Another sponsor cannot open these reports.
        $a = PartnerApplication::create(['organisation' => 'Other Trust', 'kind' => 'sponsor', 'contact_name' => 'X', 'phone' => '+919845000002',
            'email' => 'x@trust.example', 'state' => 'Karnataka', 'city' => 'Mysuru', 'status' => 'new']);
        $other = app(Partners::class)->approve($a, 0, 0, $this->hq)['partner'];
        $u = User::query()->where('email', 'x@trust.example')->sole();
        $u->forceFill(['email_verified_at' => now()])->save();
        app(Partners::class)->acceptTerms($other, $u, '127.0.0.1');
        $this->actingAs($u)->get("/partner/sponsor/{$s->id}/report")->assertNotFound();
    }

    public function test_a_sponsored_student_may_send_an_anonymous_thank_you_card(): void
    {
        $asha = $this->student('+919811111111', 'Asha Kumari');
        $this->actingAs($this->owner)->post('/partner/college-students', ['lines' => 'Asha Kumari, 12, 9811111111']);
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/college/sponsor')->assertJsonPath('sponsor', null);
        $this->postJson('/api/v1/college/sponsor/thanks', ['card' => 'grateful'])->assertNotFound(); // not sponsored yet

        $s = $this->sponsorCollege(10);
        $this->pay(SeatOrder::query()->where('sponsorship_id', $s->id)->sole());
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/college/sponsor')->assertJsonPath('sponsor.name', 'Kaveri Steel CSR Foundation')->assertJsonPath('sponsor.sent', null);
        $this->postJson('/api/v1/college/sponsor/thanks', ['card' => 'made up'])->assertNotFound();
        $this->postJson('/api/v1/college/sponsor/thanks', ['card' => 'studying'])->assertOk()->assertJsonPath('sponsor.sent', 'studying');
        $this->postJson('/api/v1/college/sponsor/thanks', ['card' => 'grateful'])->assertOk(); // changing it keeps one card

        $page = $this->actingAs($this->sponsorOwner)->get('/partner/sponsor');
        $page->assertInertia(fn ($p) => $p->where('thanks.count', 1)->where('thanks.cards.0.text', 'Thank you for believing in students like me.')->etc());
        $this->assertStringNotContainsString('Asha', json_encode($page->viewData('page')['props']));
    }
}
