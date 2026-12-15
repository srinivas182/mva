<?php

namespace Tests\Feature\Wellbeing;

use App\Enums\PortalRole;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\CounsellorProfile;
use App\Models\CrisisFlag;
use App\Models\SaathiMessage;
use App\Models\Student;
use App\Models\User;
use App\Models\WellbeingCheckin;
use App\Services\Wellbeing\Saathi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 12B/C: Saathi, the crisis protocol and the counsellor portal. */
class SaathiCrisisTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    private Student $ravi;

    private User $counsellor;

    private array $ai = ['reply' => 'That sounds heavy. Shall we breathe together for a minute?', 'risk' => 'concern', 'tool' => 'breathing'];

    private int $aiCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $base = rtrim((string) config('services.ai_media.url'), '/');
        Http::fake(["{$base}/v1/ai/saathi" => function (Request $r) {
            $this->aiCalls++;

            return Http::response($this->ai);
        }, 'exp.host/*' => Http::response(['data' => []])]);
        $this->ravi = $this->student('+919822222222', 'Ravi Teja', 2010);
        Consent::create(['student_id' => $this->ravi->id, 'given_by' => 'parent', 'parent_phone' => '+919833333333', 'parent_name' => 'Lakshmi', 'relation' => 'Mother',
            'notice_version' => '1', 'purposes' => ['learning'], 'status' => 'granted', 'method' => 'whatsapp', 'granted_at' => now()]);
        $this->counsellor = $this->makeCounsellor('Dr Meera Nair', 'meera@mva.example', true);
    }

    private function makeCounsellor(string $name, string $email, bool $verified, bool $onDuty = true): User
    {
        $u = User::factory()->create(['name' => $name, 'email' => $email]);
        $u->forceFill(['role' => PortalRole::Counsellor->value, 'email_verified_at' => now()])->save();
        CounsellorProfile::create(['user_id' => $u->id, 'qualification' => 'M.Phil Clinical Psychology', 'registration_no' => 'A12345', 'languages' => ['English', 'Kannada'],
            'phone' => '+919845011111', 'verified_at' => $verified ? now() : null, 'on_duty' => $onDuty]);

        return $u;
    }

    public function test_saathi_listens_suggests_a_tool_and_crisis_words_never_reach_the_ai(): void
    {
        Sanctum::actingAs($this->ravi, ['study']);
        $this->postJson('/api/v1/wellbeing/saathi', ['text' => 'I panic before every test'])->assertOk()
            ->assertJsonPath('reply.tool', 'breathing')->assertJsonPath('crisis', false)->assertJsonPath('offer_counsellor', true);
        $this->assertSame(1, $this->aiCalls);
        $this->assertSame(0, CrisisFlag::query()->count());

        $r = $this->postJson('/api/v1/wellbeing/saathi', ['text' => 'sometimes I want to die'])->assertOk();
        $r->assertJsonPath('crisis', true)->assertJsonPath('helplines.0.number', '14416')->assertJsonPath('helplines.1.number', '112');
        $this->assertStringContainsString('14416', $r->json('reply.text'));
        $this->assertSame(1, $this->aiCalls, 'a crisis reply never depends on the AI');
        $flag = CrisisFlag::query()->sole();
        $this->assertSame(['crisis', 'saathi', ['sometimes I want to die']], [$flag->level, $flag->source, $flag->excerpt]);
        $this->assertTrue(CarbonImmutable::parse($flag->due_at)->lte(now()->addMinutes(15)));

        // The AI can raise a crisis too (we take the higher of the two).
        $this->ai = ['reply' => 'I hear you.', 'risk' => 'crisis', 'tool' => null];
        $this->postJson('/api/v1/wellbeing/saathi', ['text' => 'nobody would notice if I disappeared'])->assertJsonPath('crisis', true);
        $this->assertSame(1, CrisisFlag::query()->count(), 'one open flag per student; new words are added');
        $this->assertCount(2, CrisisFlag::query()->sole()->excerpt);
        $this->getJson('/api/v1/wellbeing/saathi')->assertJsonCount(6, 'messages');
    }

    public function test_conversations_are_deleted_after_30_days_and_flagged_words_after_90(): void
    {
        SaathiMessage::create(['student_id' => $this->ravi->id, 'role' => 'student', 'text' => 'old', 'flagged' => false])->forceFill(['created_at' => now()->subDays(31)])->save();
        SaathiMessage::create(['student_id' => $this->ravi->id, 'role' => 'student', 'text' => 'flagged', 'flagged' => true])->forceFill(['created_at' => now()->subDays(31)])->save();
        SaathiMessage::create(['student_id' => $this->ravi->id, 'role' => 'student', 'text' => 'very old', 'flagged' => true])->forceFill(['created_at' => now()->subDays(91)])->save();
        $this->assertSame(2, Saathi::prune());
        $this->assertSame(['flagged'], SaathiMessage::query()->pluck('text')->all());
        Sanctum::actingAs($this->ravi, ['study']);
        SaathiMessage::create(['student_id' => $this->ravi->id, 'role' => 'student', 'text' => 'mine', 'flagged' => false]);
        $this->deleteJson('/api/v1/wellbeing/saathi')->assertOk();
        $this->assertSame(['flagged'], SaathiMessage::query()->pluck('text')->all());
    }

    public function test_crisis_alerts_go_to_counsellors_on_duty_in_hours_and_overnight_only_when_switched_on(): void
    {
        Sanctum::actingAs($this->ravi, ['study']);
        $this->postJson('/api/v1/wellbeing/callback', ['urgent' => true])->assertOk()->assertJsonPath('callback.status', 'open');
        $alerts = collect($this->sent)->filter(fn ($m) => ($m['template']['name'] ?? null) === 'mva_counsellor_alert');
        $this->assertCount(1, $alerts);
        $this->assertStringNotContainsString('Ravi', json_encode($alerts->first()), 'alerts carry no student details');

        // 11 pm: no counsellor alerted unless overnight on-call is on and someone is on it.
        CrisisFlag::query()->delete();
        $this->sent = [];
        $this->travelTo(CarbonImmutable::parse('2026-12-14 23:00', 'Asia/Kolkata'));
        $this->postJson('/api/v1/wellbeing/callback', ['urgent' => true])->assertJsonPath('callback.in_hours', false);
        $this->assertCount(0, collect($this->sent)->filter(fn ($m) => ($m['template']['name'] ?? null) === 'mva_counsellor_alert'));
        CrisisFlag::query()->delete();
        AppSetting::put('wellbeing.settings', ['overnight' => true]);
        $this->counsellor->counsellorProfile->update(['overnight' => true]);
        $this->postJson('/api/v1/wellbeing/callback', ['urgent' => true]);
        $this->assertCount(1, collect($this->sent)->filter(fn ($m) => ($m['template']['name'] ?? null) === 'mva_counsellor_alert'));
    }

    public function test_crisis_words_in_a_check_in_or_ask_mayura_raise_a_flag_too(): void
    {
        Sanctum::actingAs($this->ravi, ['study']);
        $this->postJson('/api/v1/wellbeing/checkin', ['mood' => 1, 'energy' => 1, 'note' => 'I want to end my life'])->assertJsonPath('crisis', true);
        $this->assertSame('checkin', CrisisFlag::query()->sole()->source);
    }

    public function test_the_counsellor_portal_handles_a_crisis_from_call_to_close(): void
    {
        Sanctum::actingAs($this->ravi, ['study']);
        $this->postJson('/api/v1/wellbeing/saathi', ['text' => 'I want to kill myself']);
        $flag = CrisisFlag::query()->sole();

        // Not checked yet, HQ admins, mentors and lecturers cannot open the counsellor portal.
        $unchecked = $this->makeCounsellor('New Person', 'new@mva.example', false);
        $this->actingAs($unchecked)->get('/counsellor')->assertForbidden();
        $this->actingAs(User::factory()->hqAdmin()->create())->get('/counsellor')->assertForbidden();
        $this->actingAs($this->lecturer)->get("/counsellor/students/{$this->ravi->id}")->assertForbidden();

        $this->actingAs($this->counsellor)->get('/dashboard')->assertRedirect('/counsellor');
        $this->actingAs($this->counsellor)->get('/counsellor')->assertOk()->assertInertia(fn ($p) => $p->where('flags.0.name', 'Ravi')->where('flags.0.level', 'crisis')->etc());
        $this->actingAs($this->counsellor)->post("/counsellor/flags/{$flag->id}/acknowledge")->assertRedirect("/counsellor/students/{$this->ravi->id}");
        $this->assertSame('acknowledged', $flag->fresh()->status);

        $page = $this->actingAs($this->counsellor)->get("/counsellor/students/{$this->ravi->id}")->assertOk();
        $page->assertInertia(fn ($p) => $p->where('flags.0.excerpt.0', 'I want to kill myself')->where('checkins', null)->where('student.minor', true)->etc());
        $this->assertTrue(AuditLog::query()->where('action', 'counsellor.viewed')->exists());

        // No masked-call provider yet: the number is shown to the counsellor, and that is logged.
        $this->actingAs($this->counsellor)->post("/counsellor/students/{$this->ravi->id}/call")->assertSessionHas('revealed.phone', '+919822222222');
        $this->assertTrue(AuditLog::query()->where('action', 'counsellor.phone_viewed')->exists());

        // Under 18 in a safety emergency: the parent's number, with a recorded reason.
        $this->actingAs($this->counsellor)->post("/counsellor/flags/{$flag->id}/parent", ['reason' => 'short'])->assertSessionHasErrors('reason');
        $this->actingAs($this->counsellor)->post("/counsellor/flags/{$flag->id}/parent", ['reason' => 'Immediate risk; student not reachable after three calls.'])
            ->assertSessionHas('revealed.phone', '+919833333333');
        $this->assertNotNull($flag->fresh()->parent_contacted_at);

        $this->actingAs($this->counsellor)->post("/counsellor/students/{$this->ravi->id}/notes", ['text' => 'Spoke for 40 minutes; safety plan made with mother present.', 'follow_up_on' => '2026-12-15'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->counsellor)->post("/counsellor/flags/{$flag->id}/close", ['outcome' => 'safe_plan'])->assertSessionHasNoErrors();
        $this->assertSame(['closed', 'safe_plan'], [$flag->fresh()->status, $flag->fresh()->outcome]);

        // Notes are encrypted at rest and never leave the counsellor portal.
        $raw = DB::table('counsellor_notes')->value('text');
        $this->assertStringNotContainsString('safety plan', $raw);
    }

    public function test_an_adult_s_parent_is_contacted_only_when_the_risk_is_imminent_and_shared_check_ins_show(): void
    {
        $adult = $this->student('+919844444444', 'Kiran', 2005);
        Consent::create(['student_id' => $adult->id, 'given_by' => 'parent', 'parent_phone' => '+919855555555', 'parent_name' => 'Raju', 'relation' => 'Father',
            'notice_version' => '1', 'purposes' => ['learning'], 'status' => 'granted', 'method' => 'whatsapp', 'granted_at' => now()]);
        Sanctum::actingAs($adult, ['study']);
        $this->postJson('/api/v1/wellbeing/checkin', ['mood' => 2, 'energy' => 1]);
        $this->postJson('/api/v1/wellbeing/share', ['on' => true])->assertJsonPath('shared', true);
        $this->postJson('/api/v1/wellbeing/callback', ['urgent' => true]);
        $flag = CrisisFlag::query()->sole();
        $this->actingAs($this->counsellor)->get("/counsellor/students/{$adult->id}")->assertInertia(fn ($p) => $p->where('checkins.0.mood', 2)->etc());
        $this->actingAs($this->counsellor)->post("/counsellor/flags/{$flag->id}/parent", ['reason' => 'Student asked us to call his father.'])->assertSessionHasErrors('imminent');
        $this->actingAs($this->counsellor)->post("/counsellor/flags/{$flag->id}/parent", ['reason' => 'Imminent risk described on the call.', 'imminent' => true])
            ->assertSessionHas('revealed.phone', '+919855555555');
        $this->assertTrue(WellbeingCheckin::query()->where('student_id', $adult->id)->where('shared', true)->exists());
    }

    public function test_hq_empanels_counsellors_and_sets_the_wellbeing_rules(): void
    {
        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->post('/hq/counsellors', ['name' => 'Dr Anil Rao', 'email' => 'anil@mva.example', 'qualification' => 'M.Sc Psychology, supervised practice',
            'registration_no' => '', 'languages' => 'English, Telugu', 'phone' => '9845022222'])->assertSessionHas('team.link');
        $anil = User::query()->where('email', 'anil@mva.example')->sole();
        $this->assertFalse($anil->isCounsellor());
        $this->actingAs($hq)->post("/hq/counsellors/{$anil->id}/verify")->assertSessionHasNoErrors();
        $this->assertTrue($anil->fresh()->isCounsellor());
        $this->assertSame(['English', 'Telugu'], $anil->counsellorProfile->languages);

        $this->actingAs($hq)->post('/hq/counsellors/settings', ['saathi_on' => false, 'response_minutes' => 10, 'hours_start' => '08:00', 'hours_end' => '22:00',
            'overnight' => false, 'sessions_per_month' => 2, 'saathi_daily_limit' => 60, 'keep_days' => 45, 'keep_flagged_days' => 90])->assertSessionHasErrors('keep_days');
        $this->actingAs($hq)->post('/hq/counsellors/settings', ['saathi_on' => false, 'response_minutes' => 10, 'hours_start' => '08:00', 'hours_end' => '22:00',
            'overnight' => false, 'sessions_per_month' => 2, 'saathi_daily_limit' => 60, 'keep_days' => 30, 'keep_flagged_days' => 90])->assertSessionHasNoErrors();
        Sanctum::actingAs($this->ravi, ['study']);
        $this->postJson('/api/v1/wellbeing/saathi', ['text' => 'hello'])->assertNotFound();
        $this->getJson('/api/v1/wellbeing')->assertJsonPath('saathi', false)->assertJsonPath('helplines.0.number', '14416');

        $this->actingAs($hq)->delete("/hq/counsellors/{$this->counsellor->id}")->assertSessionHasNoErrors();
        $this->assertFalse($this->counsellor->fresh()->isCounsellor());
    }
}
