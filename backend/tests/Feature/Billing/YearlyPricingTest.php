<?php

namespace Tests\Feature\Billing;

use App\Models\PartnerApplication;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Billing\Billing;
use App\Services\Partners\Seats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 11D: one yearly fee per course by default, the NEET + JEE bundle saving, and the sponsor page. */
class YearlyPricingTest extends TestCase
{
    use RefreshDatabase;

    private function student(string $choice): Student
    {
        $s = Student::create(['phone' => '+9198111'.random_int(10000, 99999), 'consent_state' => 'granted', 'name' => 'Asha', 'birth_year' => 2006, 'birth_month' => 1]);
        StudentProfile::create(['student_id' => $s->id, 'exam_choice' => $choice, 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()]);

        return $s;
    }

    public function test_students_see_one_yearly_plan_per_course_and_the_bundle_shows_its_saving(): void
    {
        Sanctum::actingAs($this->student('neet'), ['study']);
        $this->getJson('/api/v1/billing/packages')->assertOk()->assertJsonCount(1, 'packages')
            ->assertJsonPath('packages.0.slug', 'neet-12-months')->assertJsonPath('packages.0.saves', null);

        Sanctum::actingAs($this->student('both'), ['study']);
        $this->getJson('/api/v1/billing/packages')->assertJsonCount(1, 'packages')->assertJsonPath('packages.0.slug', 'both-12-months')
            ->assertJsonPath('packages.0.price', 7700)->assertJsonPath('packages.0.saves', 1900); // ₹4,800 + ₹4,800 = ₹9,600

        // HQ can switch the shorter plans back on.
        Billing::save(['yearly_only' => false]);
        $this->assertGreaterThan(1, count($this->getJson('/api/v1/billing/packages')->json('packages')));
    }

    public function test_hq_saves_the_setting_and_bulk_seats_follow_it(): void
    {
        $this->assertTrue(app(Seats::class)->packages()->every(fn ($p) => $p->months === 12));
        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->get('/hq/billing')->assertInertia(fn ($p) => $p->where('settings.yearly_only', true)->etc());
        $s = Billing::settings();
        $this->actingAs($hq)->post('/hq/billing/settings', ['trial_days' => $s['trial_days'], 'enforce' => $s['enforce'], 'autopay' => false, 'yearly_only' => false,
            'bank' => '', 'invoice_prefix' => $s['invoice_prefix'], 'seller' => array_merge($s['seller'], ['address' => 'Chintamani, Karnataka', 'legal_name' => 'MCSpoorthi IT Solutions Private Limited', 'state' => 'Karnataka', 'gstin' => null])])->assertSessionHasNoErrors();
        $this->assertFalse(Billing::settings()['yearly_only']);
        $this->assertTrue(app(Seats::class)->packages()->contains(fn ($p) => $p->months === 3));
    }

    public function test_the_sponsor_page_and_the_home_band_lead_sponsors_to_apply(): void
    {
        $this->get('/')->assertOk()->assertSee('Sponsor a college')->assertSee('href="/sponsors"', false);
        $this->get('/sponsors')->assertOk()->assertSee('Every student learns free')->assertSee('Apply to sponsor')
            ->assertSee('<option value="sponsor" selected', false);
        $this->get('/sponsor-terms')->assertOk()->assertSee('Sponsor terms');
        $this->post('/partners/apply', ['organisation' => 'Kaveri Steel CSR Foundation', 'kind' => 'sponsor', 'contact_name' => 'Lata Rao', 'phone' => '9845000001',
            'email' => 'csr@kaveristeel.example', 'state' => 'Karnataka', 'city' => 'Bengaluru', 'students' => 200, 'adult' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('sponsor', PartnerApplication::query()->sole()->kind);
    }
}
