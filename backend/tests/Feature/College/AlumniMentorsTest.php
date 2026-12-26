<?php

namespace Tests\Feature\College;

use App\Enums\PortalRole;
use App\Models\AlumniProfile;
use App\Models\AlumniRequest;
use App\Models\MentorAssignment;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 23E: alumni mentors — checked by HQ, same district first, requests, and screened mentoring. */
class AlumniMentorsTest extends TestCase
{
    use RefreshDatabase;

    private User $hq;

    private Student $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok']]])]);
        $this->hq = User::factory()->hqAdmin()->create();
        $this->ravi = Student::create(['phone' => '+919822222222', 'consent_state' => 'granted', 'name' => 'Ravi Kumar']);
        StudentProfile::create(['student_id' => $this->ravi->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now(), 'state' => 'Karnataka']);
    }

    private function addAlumni(string $name, string $email, string $district, string $exam = 'neet'): User
    {
        $this->actingAs($this->hq)->post('/hq/mentors', ['name' => $name, 'email' => $email, 'alumni' => true, 'district' => $district,
            'now_studying' => 'MBBS, Mysore Medical College', 'exam' => $exam, 'exam_year' => 2025, 'story' => 'I studied in a Kannada-medium school too.'])->assertSessionHasNoErrors();

        return User::query()->where('email', $email)->sole();
    }

    public function test_students_see_only_checked_alumni_for_their_exam_with_their_district_first(): void
    {
        $kolar = $this->addAlumni('Lakshmi Devi', 'lakshmi@alumni.example', 'Kolar');
        $mysuru = $this->addAlumni('Arjun Gowda', 'arjun@alumni.example', 'Mysuru');
        $jee = $this->addAlumni('Imran Khan', 'imran@alumni.example', 'Kolar', 'jee');
        $unchecked = $this->addAlumni('New Volunteer', 'new@alumni.example', 'Kolar');
        foreach ([$kolar, $mysuru, $jee] as $u) {
            $this->actingAs($this->hq)->post("/hq/mentors/{$u->id}/alumni", ['verified' => true, 'active' => true])->assertSessionHasNoErrors();
        }

        Sanctum::actingAs($this->ravi, ['study']);
        $this->putJson('/api/v1/community/district', ['district' => 'Kolar'])->assertOk();
        $list = collect($this->getJson('/api/v1/community/alumni')->assertOk()->json('alumni'));
        $this->assertSame(['Lakshmi D.', 'Arjun G.'], $list->pluck('name')->all()); // own district first; JEE and unchecked hidden
        $this->assertTrue($list[0]['same_district']);
        $this->assertStringNotContainsString('@', json_encode($list)); // no contact details
    }

    public function test_a_request_once_accepted_starts_screened_mentoring_and_full_mentors_cannot_be_asked(): void
    {
        $a = $this->addAlumni('Lakshmi Devi', 'lakshmi@alumni.example', 'Kolar');
        $this->actingAs($this->hq)->post("/hq/mentors/{$a->id}/alumni", ['verified' => true, 'active' => true]);
        Sanctum::actingAs($this->ravi, ['study']);
        $this->postJson("/api/v1/community/alumni/{$a->id}", ['message' => 'Call me on 98450 12345'])->assertJsonValidationErrors('message');
        $this->postJson("/api/v1/community/alumni/{$a->id}", ['message' => 'How did you plan Biology revision?'])->assertOk()->assertJsonPath('pending', true);
        $this->postJson("/api/v1/community/alumni/{$a->id}")->assertStatus(409); // one at a time

        $req = AlumniRequest::query()->sole();
        $this->actingAs($a)->get('/mentor')->assertOk()->assertInertia(fn ($p) => $p->where('alumniRequests.0.message', 'How did you plan Biology revision?')->etc());
        $this->actingAs($a)->post("/mentor/alumni-requests/{$req->id}", ['accept' => true])->assertSessionHasNoErrors();
        $this->assertTrue(MentorAssignment::query()->where('mentor_id', $a->id)->where('student_id', $this->ravi->id)->whereNull('ended_at')->exists());
        $this->actingAs($a)->post("/mentor/students/{$this->ravi->id}/send", ['kind' => 'note', 'text' => 'WhatsApp me at 9845012345'])->assertSessionHasErrors();

        AlumniProfile::query()->where('user_id', $a->id)->update(['max_students' => 1]);
        $asha = Student::create(['phone' => '+919811111111', 'consent_state' => 'granted', 'name' => 'Asha']);
        StudentProfile::create(['student_id' => $asha->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()]);
        Sanctum::actingAs($asha, ['study']);
        $this->assertFalse($this->getJson('/api/v1/community/alumni')->json('alumni.0.has_room'));
        $this->postJson("/api/v1/community/alumni/{$a->id}")->assertStatus(409);
        $this->assertSame(PortalRole::Mentor, $a->fresh()->role);
    }
}
