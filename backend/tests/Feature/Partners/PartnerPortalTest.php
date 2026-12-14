<?php

namespace Tests\Feature\Partners;

use App\Enums\PortalRole;
use App\Models\Consent;
use App\Models\Integration;
use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\PartnerShare;
use App\Models\PlanTask;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Billing\Referrals;
use App\Services\Partners\Partners;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 9B: applying, HQ approval, the partner portal, codes, and students choosing what to share. */
class PartnerPortalTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    private array $form = [
        'organisation' => 'Sri Vidya PU College', 'kind' => 'school', 'contact_name' => 'Meena Rao', 'phone' => '9845012345',
        'email' => 'Meena@SriVidya.example', 'state' => 'Karnataka', 'city' => 'Chintamani', 'students' => 240, 'message' => 'Class 12 science, 4 sections.', 'adult' => '1',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*' => function (Request $r) {
            $this->sent[] = $r->data();

            return Http::response(['messages' => [['id' => 'wamid.X']]]);
        }]);
        Integration::create(['kind' => Integration::KIND_WHATSAPP, 'provider' => 'meta', 'is_active' => true,
            'settings' => ['phone_number_id' => '1234567', 'language' => 'en'], 'credentials' => ['api_key' => 'token', 'app_secret' => 's', 'verify_token' => 'v']]);
    }

    /** @return array{0: Partner, 1: User} an approved partner and its owner */
    private function approved(): array
    {
        $this->post('/partners/apply', $this->form)->assertRedirect();
        $hq = User::factory()->hqAdmin()->create();
        $app = PartnerApplication::query()->sole();
        $this->actingAs($hq)->post("/hq/referrals/applications/{$app->id}/approve", ['commission_pct' => 8, 'commission_months' => 12])->assertRedirect()->assertSessionHas('partner.link');
        $partner = Partner::query()->sole();

        return [$partner, User::query()->where('partner_id', $partner->id)->sole()];
    }

    private function student(string $phone, int $birthYear): Student
    {
        $s = Student::create(['phone' => $phone, 'consent_state' => 'granted', 'name' => 'Asha Kumari', 'birth_year' => $birthYear, 'birth_month' => 6]);
        StudentProfile::create([
            'student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => false, 'onboarded_at' => now(),
        ]);

        return $s;
    }

    public function test_a_school_applies_on_the_website_and_hq_approves_within_the_margin_floor(): void
    {
        $this->get('/partners')->assertOk()->assertSee('Apply to partner')->assertSee('name="organisation"', false);
        $this->post('/partners/apply', array_merge($this->form, ['adult' => null]))->assertSessionHasErrors('adult');
        $this->post('/partners/apply', array_merge($this->form, ['website' => 'http://spam.example']))->assertRedirect();
        $this->assertSame(0, PartnerApplication::query()->count(), 'the hidden field catches bots');

        $this->post('/partners/apply', $this->form)->assertRedirect()->assertSessionHas('applied');
        $this->post('/partners/apply', $this->form); // applying twice updates the same application
        $app = PartnerApplication::query()->sole();
        $this->assertSame('+919845012345', $app->phone);

        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->get('/hq/referrals')->assertInertia(fn ($p) => $p->has('applications', 1)->where('applications.0.organisation', 'Sri Vidya PU College'));
        $max = app(Referrals::class)->maxSharePct();
        $this->actingAs($hq)->post("/hq/referrals/applications/{$app->id}/approve", ['commission_pct' => $max + 1, 'commission_months' => 12])->assertSessionHasErrors('commission_pct');
        $this->actingAs($hq)->post("/hq/referrals/applications/{$app->id}/approve", ['commission_pct' => 8, 'commission_months' => 12])->assertSessionHas('partner.link');

        $partner = Partner::query()->sole();
        $owner = User::query()->where('partner_id', $partner->id)->sole();
        $this->assertSame(PortalRole::PartnerOwner, $owner->role);
        $this->assertSame('meena@srividya.example', $owner->email);
        $this->assertNotNull($partner->code);
        $this->assertSame('approved', $app->fresh()->status);
        // Partner people are not HQ's team, and cannot open HQ or review pages.
        $this->actingAs($hq)->get('/hq/team')->assertInertia(fn ($p) => $p->where('people', fn ($people) => collect($people)->pluck('email')->doesntContain($owner->email)));
        $this->actingAs($owner)->get('/hq/referrals')->assertForbidden();
        $this->actingAs($owner)->get('/review')->assertForbidden();
    }

    public function test_the_owner_accepts_the_terms_and_staff_never_see_money(): void
    {
        [$partner, $owner] = $this->approved();
        $this->actingAs($owner)->get('/dashboard')->assertRedirect('/partner');
        $this->actingAs($owner)->get('/partner')->assertRedirect('/partner/terms');
        $this->actingAs($owner)->post('/partner/terms', [])->assertSessionHasErrors('agree');
        $this->actingAs($owner)->post('/partner/terms', ['agree' => true])->assertRedirect('/partner');
        $this->assertSame(Partners::TERMS_VERSION, $partner->fresh()->terms_version);
        $this->actingAs($owner)->get('/partner')->assertOk()->assertInertia(fn ($p) => $p->component('partner/home')->whereNot('summary.money', null));

        $this->actingAs($owner)->post('/partner/team', ['name' => 'Ravi Sir', 'email' => 'ravi@srividya.example'])->assertSessionHas('partner.link');
        $staff = User::query()->where('email', 'ravi@srividya.example')->sole();
        $this->assertSame(PortalRole::PartnerStaff, $staff->role);
        $this->actingAs($staff)->get('/partner')->assertOk()->assertInertia(fn ($p) => $p->where('summary.money', null));
        $this->actingAs($staff)->get('/partner/team')->assertForbidden();
        $this->actingAs($staff)->post('/partner/terms', ['agree' => true])->assertForbidden();

        $this->actingAs($owner)->delete("/partner/team/{$staff->id}")->assertRedirect();
        $this->assertNull($staff->fresh()->role);
        $this->actingAs($staff->fresh())->get('/partner')->assertForbidden();

        $partner->update(['active' => false]); // HQ switches the partner off
        $this->actingAs($owner->fresh())->get('/partner')->assertForbidden();
    }

    public function test_the_code_link_poster_and_students_list_show_no_marks(): void
    {
        [$partner, $owner] = $this->approved();
        $partners = app(Partners::class);
        $partners->acceptTerms($partner, $owner, '127.0.0.1');
        $code = $partner->code->code;

        $this->get("/j/{$code}")->assertOk()->assertSee('Sri Vidya PU College invites you')->assertSee($code);
        $this->get('/j/NOPE1234')->assertNotFound();
        $this->actingAs($owner)->get('/partner/poster')->assertOk()->assertSee($code)->assertSee('data:image/svg+xml;base64,', false);
        $this->actingAs($owner)->get('/partner/codes')->assertInertia(fn ($p) => $p->where('code', $code)->where('link', route('join', ['code' => $code])));

        $adult = $this->student('+919811111111', 2006);
        app(Referrals::class)->apply($adult, $code);
        PlanTask::create(['student_id' => $adult->id, 'day' => now()->toDateString(), 'position' => 0, 'kind' => 'lesson', 'subject' => 'Physics',
            'title' => 'Learn: Optics', 'tracks' => ['neet'], 'minutes' => 30, 'level' => 2, 'status' => 'done', 'done_at' => now()]);

        $this->actingAs($owner)->get('/partner/students')->assertInertia(fn ($p) => $p->has('students', 1)
            ->where('students.0.phone', '••••1111')->where('students.0.started', true)->where('students.0.shared', false)->where('students.0.effort', null));

        // The student turns sharing on (an adult: no parent needed); study days appear, never marks.
        Sanctum::actingAs($adult, ['study']);
        $this->getJson('/api/v1/partner-share')->assertJsonPath('share.partner', 'Sri Vidya PU College')->assertJsonPath('share.status', 'off');
        $this->postJson('/api/v1/partner-share', ['on' => true])->assertJsonPath('share.status', 'on');
        $page = $this->actingAs($owner)->get('/partner/students');
        $page->assertInertia(fn ($p) => $p->where('students.0.effort.study_days_7', 1)->where('students.0.effort.lessons_finished', 0));
        $this->assertStringNotContainsString('score', json_encode($page->viewData('page')['props']['students']));
        $this->actingAs($owner)->get('/partner')->assertInertia(fn ($p) => $p->where('summary.joined', 1)->where('summary.sharing', 1));
    }

    public function test_an_under_18_needs_a_parent_yes_before_sharing(): void
    {
        [$partner, $owner] = $this->approved();
        app(Partners::class)->acceptTerms($partner, $owner, '127.0.0.1');
        $minor = $this->student('+919822222222', (int) now()->year - 16);
        Consent::create(['student_id' => $minor->id, 'given_by' => 'parent', 'parent_phone' => '+919833333333', 'parent_name' => 'Lakshmi', 'relation' => 'mother',
            'notice_version' => 'v1', 'purposes' => ['learning'], 'status' => 'granted', 'method' => 'whatsapp_link', 'granted_at' => now()]);
        app(Referrals::class)->apply($minor, $partner->code->code);

        Sanctum::actingAs($minor, ['study']);
        $this->postJson('/api/v1/partner-share', ['on' => true])->assertJsonPath('share.status', 'waiting_parent')->assertJsonPath('share.needs_parent', true);
        $this->assertSame('919833333333', end($this->sent)['to']);
        $this->assertSame('mva_partner_share', end($this->sent)['template']['name']);

        $share = PartnerShare::query()->sole();
        $this->get(route('partner-share.show', ['share' => $share->id]))->assertForbidden(); // unsigned
        $link = URL::temporarySignedRoute('partner-share.show', now()->addDay(), ['share' => $share->id]);
        $this->get($link)->assertOk()->assertSee('Asha wants to share study days with Sri Vidya PU College')->assertSee('never see');
        $this->post($link, ['answer' => 'yes'])->assertRedirect();
        $this->assertSame('on', $share->fresh()->status);
        $this->post($link, ['answer' => 'no'])->assertStatus(410); // answered once

        // Turning it off is the student's choice at any time.
        $this->postJson('/api/v1/partner-share', ['on' => false])->assertJsonPath('share.status', 'off');
        $this->actingAs($owner)->get('/partner/students')->assertInertia(fn ($p) => $p->where('students.0.effort', null));
    }

    public function test_a_student_without_a_partner_has_nothing_to_share(): void
    {
        $s = $this->student('+919844444444', 2006);
        Sanctum::actingAs($s, ['study']);
        $this->getJson('/api/v1/partner-share')->assertJsonPath('share', null);
        $this->postJson('/api/v1/partner-share', ['on' => true])->assertNotFound();
    }
}
