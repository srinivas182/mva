<?php

namespace Tests\Feature\Admission;

use App\Models\Consent;
use App\Models\ParentContact;
use App\Models\ParentMessage;
use App\Models\PushToken;
use App\Models\Scholarship;
use App\Models\ScholarshipReminder;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Admission\Scholarships;
use Carbon\CarbonImmutable;
use Database\Seeders\ScholarshipsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 22D: the scholarship finder — matching from the student's answers, marks, deadline reminders, HQ editing. */
class ScholarshipsTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok']]])]);
        $this->seed(ScholarshipsSeeder::class);
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi Kumar']);
        StudentProfile::create([
            'student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()->subDays(10),
            'admission_profile' => ['state' => 'karnataka', 'category' => 'sc', 'rural' => 'yes', 'kannada' => 'yes', 'kk' => 'no', 'income' => 'below_2_5', 'pwd' => 'no'],
        ]);
        Sanctum::actingAs($this->student);
    }

    public function test_an_sc_neet_student_in_karnataka_sees_what_may_fit_and_what_to_check(): void
    {
        $r = $this->getJson('/api/v1/admission/scholarships')->assertOk();
        $fits = collect($r->json('fits'))->pluck('name');
        $check = collect($r->json('check'))->pluck('name');
        $this->assertSame([], $fits->all()); // every seeded scheme has something to confirm
        $this->assertContains('Post-matric scholarship and fee reimbursement (SC)', $check);
        $this->assertContains('Central Sector Scheme of Scholarships for College and University Students', $check);
        $this->assertContains('Post-matric scholarship for minority communities', $check);
        $this->assertNotContains('Post-matric scholarship and fee reimbursement (ST)', $check);
        $this->assertNotContains('Vidyasiri food and accommodation help', $check); // backward classes only
        $this->assertNotContains('AICTE Pragati scholarship for girls (technical degrees)', $check); // engineering only
        $this->assertStringContainsString('official portal', $r->json('note'));
    }

    public function test_a_scheme_with_rules_we_can_all_check_fits_and_failing_income_hides_it(): void
    {
        $s = Scholarship::create(['name' => 'Demo merit help', 'provider' => 'Demo', 'link' => 'https://ssp.karnataka.gov.in', 'who' => 'x', 'rules' => ['states' => ['karnataka'], 'income' => ['below_2_5']]]);
        $this->assertSame('Demo merit help', $this->getJson('/api/v1/admission/scholarships')->json('fits.0.name'));
        $this->student->profile->update(['admission_profile' => ['state' => 'karnataka', 'income' => 'above_10']]);
        $this->assertNotContains($s->id, collect($this->getJson('/api/v1/admission/scholarships')->json('fits'))->pluck('id'));
        // Not answered yet: shown to check, not hidden.
        $this->student->profile->update(['admission_profile' => ['state' => 'karnataka']]);
        $this->assertContains($s->id, collect($this->getJson('/api/v1/admission/scholarships')->json('check'))->pluck('id'));
    }

    public function test_deadline_reminders_go_14_and_3_days_before_until_marked(): void
    {
        $sc = Scholarship::query()->where('name', 'like', '%(SC)')->firstOrFail();
        $sc->update(['deadline' => '2027-09-30']);
        PushToken::create(['student_id' => $this->student->id, 'token' => 'ExponentPushToken[abc]', 'platform' => 'android']);
        Consent::create(['student_id' => $this->student->id, 'given_by' => 'parent', 'parent_phone' => '+919812345678', 'parent_name' => 'Lakshmi', 'relation' => 'mother',
            'notice_version' => 'v1', 'purposes' => ['learning'], 'status' => 'granted', 'method' => 'whatsapp_link', 'granted_at' => now()->subDays(10)]);
        ParentContact::create(['student_id' => $this->student->id, 'phone' => '+919812345678', 'name' => 'Lakshmi']);
        $svc = app(Scholarships::class);

        $this->assertSame(0, $svc->remind(CarbonImmutable::create(2027, 9, 10, 18, 30, 0, 'Asia/Kolkata')));
        $this->assertSame(1, $svc->remind(CarbonImmutable::create(2027, 9, 16, 18, 30, 0, 'Asia/Kolkata')));
        $this->assertSame(0, $svc->remind(CarbonImmutable::create(2027, 9, 16, 19, 30, 0, 'Asia/Kolkata')));
        $this->assertSame('kn', ParentMessage::query()->where('kind', 'scholarship')->firstOrFail()->data['locale']);

        $this->putJson("/api/v1/admission/scholarships/{$sc->id}", ['status' => 'applied'])->assertOk();
        $this->assertSame(0, $svc->remind(CarbonImmutable::create(2027, 9, 27, 18, 30, 0, 'Asia/Kolkata'))); // marked applied
        $this->assertSame(1, ScholarshipReminder::query()->count());
        $this->putJson("/api/v1/admission/scholarships/{$sc->id}", ['status' => 'lost'])->assertUnprocessable();
    }

    public function test_hq_adds_scholarships_with_official_links_and_rules(): void
    {
        $hq = User::factory()->hqAdmin()->create();
        $base = ['name' => 'State merit award', 'provider' => 'Dept of Collegiate Education', 'who' => 'Top students', 'rules' => ['states' => ['karnataka'], 'income' => ['below_2_5']], 'deadline' => '2027-10-15', 'verified' => true, 'active' => true];
        $this->actingAs($hq)->post('/hq/admission/scholarships', $base + ['link' => 'https://buddyscholar.com/x'])->assertSessionHasErrors('link');
        $this->actingAs($hq)->post('/hq/admission/scholarships', ['rules' => ['categories' => ['xyz']]] + $base + ['link' => 'https://dce.karnataka.gov.in'])->assertSessionHasErrors('rules.categories.0');
        $this->actingAs($hq)->post('/hq/admission/scholarships', $base + ['link' => 'https://dce.karnataka.gov.in'])->assertSessionHasNoErrors();
        $s = Scholarship::query()->where('name', 'State merit award')->firstOrFail();
        $this->assertSame(['states' => ['karnataka'], 'income' => ['below_2_5']], $s->rules);
        $this->actingAs($hq)->post("/hq/admission/scholarships/{$s->id}", ['active' => false] + $base + ['link' => 'https://dce.karnataka.gov.in'])->assertSessionHasNoErrors();
        Sanctum::actingAs($this->student);
        $this->assertNotContains($s->id, collect($this->getJson('/api/v1/admission/scholarships')->json('fits'))->pluck('id'));
        $this->putJson("/api/v1/admission/scholarships/{$s->id}", ['status' => 'applied'])->assertNotFound();
    }
}
