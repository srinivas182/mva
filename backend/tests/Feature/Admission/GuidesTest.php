<?php

namespace Tests\Feature\Admission;

use App\Models\AdmissionEvent;
use App\Models\AdmissionReminder;
use App\Models\ChoicePractice;
use App\Models\PushToken;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Admission\Guides;
use Carbon\CarbonImmutable;
use Database\Seeders\AdmissionEventsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 22B: counselling guides with official links, HQ-set dates, the calendar and the choice-filling practice. */
class GuidesTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok']]])]);
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi Kumar']);
        StudentProfile::create([
            'student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()->subDays(10),
            'admission_profile' => ['state' => 'karnataka'],
        ]);
        Sanctum::actingAs($this->student);
    }

    public function test_a_neet_student_sees_kea_and_mcc_first_and_every_step_in_order_with_official_links(): void
    {
        $r = $this->getJson('/api/v1/admission/guides')->assertOk();
        $this->assertSame(['kea', 'mcc'], $r->json('mine'));
        $this->assertSame(['kea', 'mcc', 'josaa', 'csab'], collect($r->json('guides'))->pluck('key')->all());
        $this->assertSame('https://mcc.nic.in', collect($r->json('guides'))->firstWhere('key', 'mcc')['link']);

        $kea = $this->getJson('/api/v1/admission/guides/kea')->assertOk();
        $this->assertSame(['register', 'link_roll', 'verify', 'merit', 'options', 'mock', 'round1', 'report', 'later'], collect($kea->json('steps'))->pluck('key')->all());
        $this->assertNull($kea->json('steps.2.date'));
        $this->assertStringContainsString('RD numbers', $kea->json('steps.2.what'));
        $this->assertCount(3, $kea->json('decisions'));
        $this->getJson('/api/v1/admission/guides/xyz')->assertNotFound();
    }

    public function test_last_years_dates_are_labelled_until_hq_enters_this_years(): void
    {
        $this->seed(AdmissionEventsSeeder::class);
        $josaa = $this->getJson('/api/v1/admission/guides/josaa')->assertOk();
        $report = collect($josaa->json('steps'))->firstWhere('key', 'online_report');
        $this->assertSame('Last year (2026)', $report['date']['label']);
        $this->assertFalse($report['date']['this_year']);
        $this->assertStringContainsString('₹35,000', $report['date']['note']);
        $this->assertStringContainsString('news reports', $report['date']['caution']);
        $this->assertCount(3, $josaa->json('scenarios'));
        $this->assertSame('float', $josaa->json('scenarios.0.answer'));

        AdmissionEvent::create(['guide' => 'josaa', 'step' => 'online_report', 'year' => 2027, 'starts_on' => '2027-06-20', 'ends_on' => '2027-06-25', 'verified' => true, 'source_url' => 'https://josaa.nic.in']);
        $report = collect($this->getJson('/api/v1/admission/guides/josaa')->json('steps'))->firstWhere('key', 'online_report');
        $this->assertTrue($report['date']['this_year']);
        $this->assertNull($report['date']['label']);
        $this->assertNull($report['date']['caution']);
    }

    public function test_the_calendar_shows_this_seasons_dates_for_my_counsellings_and_reminds_once(): void
    {
        $this->seed(AdmissionEventsSeeder::class); // 2026 rows must not show for a 2027 student
        $open = AdmissionEvent::create(['guide' => 'mcc', 'step' => 'register', 'year' => 2027, 'starts_on' => '2027-08-05', 'ends_on' => '2027-08-12', 'verified' => true]);
        AdmissionEvent::create(['guide' => 'josaa', 'step' => 'register', 'year' => 2027, 'starts_on' => '2027-06-02', 'ends_on' => '2027-06-11']);
        PushToken::create(['student_id' => $this->student->id, 'token' => 'ExponentPushToken[abc]', 'platform' => 'android']);

        $this->travelTo(CarbonImmutable::create(2027, 7, 1, 10, 0, 0, 'Asia/Kolkata'));
        $cal = $this->getJson('/api/v1/admission/guides')->json('calendar');
        $this->assertCount(1, $cal);
        $this->assertSame('mcc', $cal[0]['guide']);

        $svc = app(Guides::class);
        $this->assertSame(1, $svc->remind(CarbonImmutable::create(2027, 8, 4, 8, 0, 0, 'Asia/Kolkata'))); // opens tomorrow
        $this->assertSame(0, $svc->remind(CarbonImmutable::create(2027, 8, 4, 9, 0, 0, 'Asia/Kolkata')));
        $this->assertSame(0, $svc->remind(CarbonImmutable::create(2027, 8, 12, 7, 0, 0, 'Asia/Kolkata'))); // before 7:40
        $this->assertSame(1, $svc->remind(CarbonImmutable::create(2027, 8, 12, 8, 0, 0, 'Asia/Kolkata'))); // last day
        $this->assertSame(['opens', 'closes'], AdmissionReminder::query()->where('admission_event_id', $open->id)->orderBy('id')->pluck('kind')->all());
    }

    public function test_choice_filling_practice_rewards_ordering_by_what_you_want(): void
    {
        $p = $this->getJson('/api/v1/admission/practice')->assertOk();
        $this->assertCount(10, $p->json('colleges'));

        // Wish order, unaffordable ones removed: the best seat within reach (Practice College H).
        $best = $this->postJson('/api/v1/admission/practice', ['order' => ['p1', 'p2', 'p3', 'p4', 'p5', 'p6', 'p7', 'p9']])->assertOk();
        $this->assertSame('best', $best->json('result'));
        $this->assertSame('Practice College H', $best->json('got.name'));
        $this->assertStringContainsString('Practice College F, Practice College B', $best->json('out_of_reach'));

        // "Safe" choice near home first: a lower seat, and the message names the better one.
        $lower = $this->postJson('/api/v1/admission/practice', ['order' => ['p5', 'p3', 'p4']])->assertOk();
        $this->assertSame('lower', $lower->json('result'));
        $this->assertSame('Practice College H', $lower->json('better.name'));

        // A college the family cannot pay for, listed first.
        $this->assertSame('unaffordable', $this->postJson('/api/v1/admission/practice', ['order' => ['p8', 'p3']])->json('result'));
        // Only out-of-reach colleges.
        $this->assertSame('none', $this->postJson('/api/v1/admission/practice', ['order' => ['p1', 'p2', 'zz']])->json('result'));
        $this->assertSame(4, ChoicePractice::query()->count());
        $this->assertTrue($this->getJson('/api/v1/admission/practice')->json('history.best'));
    }

    public function test_hq_enters_dates_with_official_notices_only(): void
    {
        $hq = User::factory()->hqAdmin()->create();
        $base = ['guide' => 'kea', 'step' => 'options', 'year' => 2027, 'starts_on' => '2027-08-20', 'ends_on' => '2027-08-25', 'verified' => true];
        $this->actingAs($hq)->post('/hq/admission/events', $base + ['source_url' => 'https://some-coaching.com/kea'])->assertSessionHasErrors('source_url');
        $this->actingAs($hq)->post('/hq/admission/events', ['step' => 'freeze'] + $base)->assertStatus(422);
        $this->actingAs($hq)->post('/hq/admission/events', $base + ['source_url' => 'https://cetonline.karnataka.gov.in/kea/'])->assertSessionHasNoErrors();
        $e = AdmissionEvent::query()->firstOrFail();
        $this->actingAs($hq)->post("/hq/admission/events/{$e->id}", ['ends_on' => '2027-08-27'] + $base)->assertSessionHasNoErrors();
        $this->assertSame('2027-08-27', $e->fresh()->ends_on->toDateString());
        $this->actingAs($hq)->get('/hq/admission')->assertOk()->assertInertia(fn ($p) => $p->has('events', 1)->has('guides', 4));
        $this->actingAs($hq)->delete("/hq/admission/events/{$e->id}")->assertRedirect();
        $this->assertSame(0, AdmissionEvent::query()->count());
    }
}
