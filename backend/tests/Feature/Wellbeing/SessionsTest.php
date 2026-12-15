<?php

namespace Tests\Feature\Wellbeing;

use App\Enums\PortalRole;
use App\Models\CounsellingSession;
use App\Models\CounsellorProfile;
use App\Models\PushToken;
use App\Models\Student;
use App\Models\User;
use App\Services\Wellbeing\Sessions;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 12D: booking a counsellor (phone, video or chat), two sessions a month included, reminders and kind no-shows. */
class SessionsTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    private Student $asha;

    private User $counsellor;

    private array $pushes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege(); // Monday 14 Dec 2026, 10:00 in India
        Http::fake(['exp.host/*' => function (Request $r) {
            $this->pushes[] = $r->data();

            return Http::response(['data' => []]);
        }]);
        $this->asha = $this->student('+919811111111', 'Asha');
        PushToken::create(['student_id' => $this->asha->id, 'token' => 'ExponentPushToken[abc]', 'platform' => 'android']);
        $this->counsellor = User::factory()->create(['name' => 'Dr Meera Nair']);
        $this->counsellor->forceFill(['role' => PortalRole::Counsellor->value, 'email_verified_at' => now()])->save();
        CounsellorProfile::create(['user_id' => $this->counsellor->id, 'qualification' => 'M.Phil', 'languages' => ['English', 'Kannada'], 'verified_at' => now()]);
        $this->actingAs($this->counsellor)->post('/counsellor/availability', ['blocks' => [
            ['weekday' => 1, 'start_time' => '16:00', 'end_time' => '17:30'],
            ['weekday' => 2, 'start_time' => '07:00', 'end_time' => '09:00'], // before call-back hours: only 8-9 counts
        ]])->assertSessionHasNoErrors();
        Sanctum::actingAs($this->asha, ['study']);
    }

    public function test_students_book_free_sessions_inside_call_back_hours(): void
    {
        $r = $this->getJson('/api/v1/wellbeing/counselling')->assertOk()->assertJsonPath('allowance.left', 2);
        $times = collect($r->json('slots'))->map(fn ($s) => CarbonImmutable::parse($s['starts_at'])->setTimezone('Asia/Kolkata')->format('D H:i'))->all();
        $this->assertSame(['Mon 16:00', 'Mon 16:30', 'Mon 17:00', 'Tue 08:00', 'Tue 08:30'], array_slice($times, 0, 5));
        $this->assertSame('Dr Meera Nair', $r->json('slots.0.name'));

        $slot = $r->json('slots.0');
        $this->postJson('/api/v1/wellbeing/counselling', ['starts_at' => $slot['starts_at'], 'counsellor_id' => $slot['counsellor_id'], 'mode' => 'video'])->assertOk()
            ->assertJsonPath('allowance.left', 1)->assertJsonPath('upcoming.0.mode', 'video');
        $this->assertStringStartsWith('https://meet.jit.si/mva-', CounsellingSession::query()->sole()->video_url);
        $this->postJson('/api/v1/wellbeing/counselling', ['starts_at' => $slot['starts_at'], 'counsellor_id' => $slot['counsellor_id'], 'mode' => 'phone'])
            ->assertJsonValidationErrors('starts_at'); // taken

        $second = $this->getJson('/api/v1/wellbeing/counselling')->json('slots.0');
        $this->postJson('/api/v1/wellbeing/counselling', ['starts_at' => $second['starts_at'], 'counsellor_id' => $second['counsellor_id'], 'mode' => 'chat'])->assertOk();
        $third = $this->getJson('/api/v1/wellbeing/counselling')->assertJsonPath('allowance.left', 0)->json('slots.0');
        $this->postJson('/api/v1/wellbeing/counselling', ['starts_at' => $third['starts_at'], 'counsellor_id' => $third['counsellor_id'], 'mode' => 'phone'])
            ->assertJsonValidationErrors('starts_at');

        // Reschedule and cancel.
        $s = CounsellingSession::query()->where('mode', 'chat')->sole();
        $this->postJson("/api/v1/wellbeing/counselling/{$s->id}/reschedule", ['starts_at' => $third['starts_at'], 'counsellor_id' => $third['counsellor_id']])->assertOk();
        $this->assertSame(1, $s->fresh()->reschedules);
        $this->postJson("/api/v1/wellbeing/counselling/{$s->id}/cancel")->assertOk()->assertJsonPath('allowance.left', 1);
    }

    public function test_reminders_chat_and_a_missed_session_that_does_not_count(): void
    {
        $slot = $this->getJson('/api/v1/wellbeing/counselling')->json('slots.0'); // Mon 16:00
        $this->postJson('/api/v1/wellbeing/counselling', ['starts_at' => $slot['starts_at'], 'counsellor_id' => $slot['counsellor_id'], 'mode' => 'chat'])->assertOk();
        $s = CounsellingSession::query()->sole();

        $this->assertSame(0, app(Sessions::class)->remind());
        $this->travelTo(CarbonImmutable::parse('2026-12-14 15:05', 'Asia/Kolkata'));
        $this->assertSame(1, app(Sessions::class)->remind());
        $this->assertStringContainsString('starts at 4:00 pm', $this->pushes[0][0]['body']);
        $this->assertSame(0, app(Sessions::class)->remind(), 'once');

        $this->postJson("/api/v1/wellbeing/counselling/{$s->id}/chat", ['text' => 'hi'])->assertStatus(409); // not open yet
        $this->travelTo(CarbonImmutable::parse('2026-12-14 15:57', 'Asia/Kolkata'));
        $this->postJson("/api/v1/wellbeing/counselling/{$s->id}/chat", ['text' => 'Hello, I am here'])->assertOk()->assertJsonPath('open', true);
        $this->actingAs($this->counsellor)->post("/counsellor/sessions/{$s->id}/chat", ['text' => 'Hi Asha, thank you for coming.'])->assertSessionHasNoErrors();
        Sanctum::actingAs($this->asha, ['study']);
        $this->getJson("/api/v1/wellbeing/counselling/{$s->id}/chat")->assertJsonCount(2, 'messages')->assertJsonPath('messages.1.from', 'counsellor');
        $this->actingAs($this->counsellor)->get('/counsellor')->assertInertia(fn ($p) => $p->where('sessions.0.name', 'Asha')->etc());

        // Another student cannot read it.
        Sanctum::actingAs($this->student('+919822222222', 'Ravi'), ['study']);
        $this->getJson("/api/v1/wellbeing/counselling/{$s->id}/chat")->assertNotFound();

        // Missed: a kind message, and the session does not count.
        $this->actingAs($this->counsellor)->post("/counsellor/sessions/{$s->id}", ['action' => 'missed'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('does not use up a session', collect($this->pushes)->last()[0]['body']);
        Sanctum::actingAs($this->asha, ['study']);
        $this->getJson('/api/v1/wellbeing/counselling')->assertJsonPath('allowance.left', 2)->assertJsonPath('past.0.status', 'missed');
    }
}
