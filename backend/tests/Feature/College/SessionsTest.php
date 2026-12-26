<?php

namespace Tests\Feature\College;

use App\Models\CollegeSession;
use App\Models\SessionDoubt;
use App\Services\College\Sessions;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 23B: college sessions by the college's own staff, doubts sent before, live doubts on the lecturer's own link. */
class SessionsTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
    }

    private function plan(array $d)
    {
        return $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/sessions", $d + ['title' => 'Ray optics clinic', 'starts_at' => '2026-12-15 16:00', 'minutes' => 45]);
    }

    public function test_a_common_session_reaches_the_batch_and_doubts_sent_before_are_answered_and_kept(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->join($asha);
        $this->join($ravi);
        $this->plan(['kind' => 'common', 'place' => 'Room 12'])->assertSessionHasNoErrors();
        $s = CollegeSession::query()->sole();
        $this->assertArrayHasKey('weak', $s->focus);

        Sanctum::actingAs($asha, ['study']);
        $list = $this->getJson('/api/v1/community/sessions')->assertOk()->json('sessions');
        $this->assertSame('Ray optics clinic', $list[0]['title']);
        $this->assertSame('Room 12', $list[0]['place']);
        $this->postJson("/api/v1/community/sessions/{$s->id}/doubts", ['text' => 'Why is v negative for a virtual image?'])->assertOk();
        $this->postJson("/api/v1/community/sessions/{$s->id}/doubts", ['text' => 'x'])->assertJsonValidationErrors('text');

        $page = $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}")->viewData('page')['props']['sessions'];
        $this->assertSame('Why is v negative for a virtual image?', $page['sessions'][0]['doubts'][0]['text']);
        $doubt = SessionDoubt::query()->sole();
        $this->actingAs($this->lecturer)->post("/faculty/session-doubts/{$doubt->id}", ['answer' => 'Sign convention: measured against the incoming light.'])->assertSessionHasNoErrors();
        Sanctum::actingAs($asha, ['study']);
        $this->assertStringContainsString('Sign convention', $this->getJson('/api/v1/community/sessions')->json('sessions.0.doubts.0.answer'));
        Sanctum::actingAs($ravi, ['study']);
        $this->assertSame([], $this->getJson('/api/v1/community/sessions')->json('sessions.0.doubts')); // only their own doubts
    }

    public function test_a_one_on_one_is_seen_only_by_that_student_and_live_doubts_need_the_lecturers_own_link(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->join($asha);
        $this->join($ravi);
        $this->plan(['kind' => 'one_on_one', 'student_id' => 999])->assertStatus(422);
        $this->plan(['kind' => 'one_on_one', 'student_id' => $ravi->id, 'title' => 'Plan check'])->assertSessionHasNoErrors();
        $this->plan(['kind' => 'live_doubts'])->assertStatus(422);
        $this->plan(['kind' => 'live_doubts', 'link' => 'https://evil.example.com/meet'])->assertStatus(422);
        $this->plan(['kind' => 'live_doubts', 'link' => 'https://meet.google.com/abc-defg-hij', 'title' => 'Live doubts'])->assertSessionHasNoErrors();

        Sanctum::actingAs($asha, ['study']);
        $this->assertSame(['Live doubts'], collect($this->getJson('/api/v1/community/sessions')->json('sessions'))->pluck('title')->all());
        Sanctum::actingAs($ravi, ['study']);
        $mine = collect($this->getJson('/api/v1/community/sessions')->json('sessions'));
        $this->assertSame(['Plan check', 'Live doubts'], $mine->pluck('title')->all());
        $this->assertNull($mine->firstWhere('title', 'Live doubts')['link']); // the link shows only from 30 minutes before
        $this->travelTo(CarbonImmutable::parse('2026-12-15 15:40', 'Asia/Kolkata'));
        $this->assertSame('https://meet.google.com/abc-defg-hij', collect($this->getJson('/api/v1/community/sessions')->json('sessions'))->firstWhere('title', 'Live doubts')['link']);
    }

    public function test_reminders_go_30_minutes_before_and_a_cancelled_session_tells_students(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $this->join($asha);
        $this->plan(['kind' => 'common'])->assertSessionHasNoErrors();
        $s = CollegeSession::query()->sole();
        $svc = app(Sessions::class);
        $this->assertSame(0, $svc->remind(CarbonImmutable::parse('2026-12-15 15:00', 'Asia/Kolkata')));
        $this->assertSame(1, $svc->remind(CarbonImmutable::parse('2026-12-15 15:35', 'Asia/Kolkata')));
        $this->assertSame(0, $svc->remind(CarbonImmutable::parse('2026-12-15 15:40', 'Asia/Kolkata')));
        $this->actingAs($this->lecturer)->post("/faculty/sessions/{$s->id}/finish", ['status' => 'cancelled'])->assertSessionHasNoErrors();
        Sanctum::actingAs($asha, ['study']);
        $this->assertSame([], $this->getJson('/api/v1/community/sessions')->json('sessions'));
    }
}
