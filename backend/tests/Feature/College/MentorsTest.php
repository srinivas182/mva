<?php

namespace Tests\Feature\College;

use App\Enums\PortalRole;
use App\Models\AppSetting;
use App\Models\BatchStudent;
use App\Models\CounsellorReferral;
use App\Models\MentorAssignment;
use App\Models\MentorMessage;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\User;
use App\Services\Partners\Partners;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 10C: mentors with caseloads, cheers, screened notes, agreed goals, check-ins and counsellor referrals. */
class MentorsTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    private User $mentor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->actingAs($this->owner)->post('/partner/team', ['name' => 'Usha Mentor', 'email' => 'usha@srividya.example', 'role' => 'mentor'])->assertSessionHasNoErrors();
        $this->mentor = User::query()->where('email', 'usha@srividya.example')->sole();
        $this->mentor->forceFill(['email_verified_at' => now()])->save();
    }

    public function test_the_college_shares_out_its_batch_students_up_to_the_caseload(): void
    {
        AppSetting::put('college.mentor_caseload', 2);
        $this->lecturer->forceFill(['is_mentor' => true])->save(); // a lecturer who is also a mentor
        foreach (['Asha' => '+919811111111', 'Ravi' => '+919822222222', 'Kiran' => '+919855555555', 'Meera' => '+919866666666', 'Arjun' => '+919877777777'] as $name => $phone) {
            $this->join($this->student($phone, $name));
        }
        $notJoined = $this->student('+919888888888', 'Not joined');

        $this->actingAs($this->owner)->post('/partner/mentors/share-out')->assertSessionHas('success', '4 students given a mentor.');
        $this->assertSame(2, MentorAssignment::query()->where('mentor_id', $this->mentor->id)->count());
        $this->assertSame(2, MentorAssignment::query()->where('mentor_id', $this->lecturer->id)->count());
        $this->actingAs($this->owner)->get('/partner/mentors')->assertInertia(fn ($p) => $p->component('partner/mentors')->has('students', 5)->has('mentors', 2)->etc());

        // Full mentors take no more; a student not in a batch cannot be given a mentor.
        $left = MentorAssignment::query()->pluck('student_id');
        $last = Student::query()->whereNotIn('id', $left)->where('id', '!=', $notJoined->id)->sole();
        $this->actingAs($this->owner)->post('/partner/mentors/assign', ['student_id' => $last->id, 'mentor_id' => $this->mentor->id])->assertSessionHasErrors('mentor_id');
        $this->actingAs($this->owner)->post('/partner/mentors/assign', ['student_id' => $notJoined->id, 'mentor_id' => $this->mentor->id])->assertNotFound();

        // Moving a student hands over: the earlier assignment ends.
        $moved = MentorAssignment::query()->where('mentor_id', $this->mentor->id)->first()->student_id;
        $this->actingAs($this->owner)->post('/partner/mentors/assign', ['student_id' => $moved, 'mentor_id' => null])->assertSessionHasNoErrors();
        $this->assertSame(1, MentorAssignment::query()->where('mentor_id', $this->mentor->id)->whereNull('ended_at')->count());
    }

    public function test_the_mentor_sees_only_their_students_who_need_attention_and_never_wellbeing(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->join($asha);
        $this->join($ravi);
        $this->actingAs($this->owner)->post('/partner/mentors/share-out');
        PracticeSession::create(['student_id' => $asha->id, 'unit_id' => $this->units['Physics']->id, 'size' => 10, 'status' => 'completed', 'completed_at' => now()]);
        PracticeAttempt::create(['practice_session_id' => PracticeSession::query()->first()->id, 'student_id' => $asha->id,
            'question_id' => Question::query()->first()->id, 'unit_id' => $this->units['Physics']->id, 'level' => 1, 'correct' => true, 'answer' => 'A']);

        $this->actingAs($this->mentor)->get('/dashboard')->assertRedirect('/mentor');
        $page = $this->actingAs($this->mentor)->get('/mentor')->assertOk();
        $page->assertInertia(fn ($p) => $p->component('mentor/index')->where('week.count', 2)->has('week.attention', 1)->where('week.attention.0.name', 'Ravi')
            ->where('week.attention.0.card', 'comeback')->where('week.fine.0.name', 'Asha')->etc());

        $this->actingAs($this->mentor)->get("/mentor/students/{$asha->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('student.chapters.0.title', 'Physics 1')->missing('student.wellbeing')->etc());

        // Someone else's student, or a student who left the batch, is not visible.
        $other = $this->student('+919899999999', 'Other');
        $this->actingAs($this->mentor)->get("/mentor/students/{$other->id}")->assertNotFound();
        Sanctum::actingAs($ravi, ['study']);
        $this->postJson('/api/v1/college/'.BatchStudent::query()->where('student_id', $ravi->id)->value('id'), ['action' => 'leave'])->assertOk();
        $this->actingAs($this->mentor)->get("/mentor/students/{$ravi->id}")->assertNotFound();
        $this->actingAs($this->lecturer)->get('/mentor')->assertForbidden(); // lecturers are not mentors unless the college says so
    }

    public function test_cheers_notes_and_goals_reach_the_student_and_pressure_words_are_held_back(): void
    {
        $asha = $this->student('+919811111111', 'Asha Kumari');
        $this->join($asha);
        $this->actingAs($this->owner)->post('/partner/mentors/share-out');
        $url = "/mentor/students/{$asha->id}/send";

        $this->actingAs($this->mentor)->post($url, ['kind' => 'cheer', 'card' => 'proud'])->assertSessionHasNoErrors();
        $this->actingAs($this->mentor)->post($url, ['kind' => 'note', 'text' => 'You will fail if you do not improve your rank'])->assertSessionHasErrors('text');
        $this->actingAs($this->mentor)->post($url, ['kind' => 'note', 'text' => 'Call me on 98450 12345'])->assertSessionHasErrors('text');
        $this->actingAs($this->mentor)->post($url, ['kind' => 'note', 'text' => 'Good work on Physics. Try 10 lens questions tomorrow.'])->assertSessionHasNoErrors();
        $this->actingAs($this->mentor)->post($url, ['kind' => 'goal', 'metric' => 'practice_sessions', 'target' => 3])->assertSessionHasNoErrors();
        $this->assertSame(3, MentorMessage::query()->count());

        Sanctum::actingAs($asha, ['study']);
        $inbox = $this->getJson('/api/v1/college/mentor')->assertOk()->assertJsonPath('mentor.name', 'Usha Mentor')->assertJsonPath('mentor.from', 'Sri Vidya PU College');
        $goal = collect($inbox->json('messages'))->firstWhere('kind', 'goal');
        $this->assertSame(['metric' => 'practice_sessions', 'label' => 'practice sessions', 'target' => 3, 'mentor_target' => 3, 'status' => 'proposed', 'done' => 0], $goal['goal']);
        $this->assertSame(3, MentorMessage::query()->whereNotNull('seen_at')->count());

        // The student changes the number; one completed session counts towards it.
        $this->postJson("/api/v1/college/mentor/goals/{$goal['id']}", ['answer' => 'change', 'target' => 2])->assertOk();
        PracticeSession::create(['student_id' => $asha->id, 'unit_id' => $this->units['Physics']->id, 'size' => 10, 'status' => 'completed', 'completed_at' => now()]);
        $again = collect($this->getJson('/api/v1/college/mentor')->json('messages'))->firstWhere('kind', 'goal');
        $this->assertSame(['changed', 2, 1], [$again['goal']['status'], $again['goal']['target'], $again['goal']['done']]);

        // Another student cannot answer it.
        Sanctum::actingAs($this->student('+919822222222', 'Ravi'), ['study']);
        $this->postJson("/api/v1/college/mentor/goals/{$goal['id']}", ['answer' => 'accept'])->assertNotFound();
        $this->getJson('/api/v1/college/mentor')->assertJsonPath('mentor', null);
    }

    public function test_checkins_pass_to_the_next_mentor_and_referrals_carry_only_the_reason(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $this->join($asha);
        $this->actingAs($this->owner)->post('/partner/mentors/share-out');
        $this->actingAs($this->mentor)->post("/mentor/students/{$asha->id}/checkin", ['text' => 'Called Tuesday; finishing Optics first.'])->assertSessionHasNoErrors();
        $this->actingAs($this->mentor)->post("/mentor/students/{$asha->id}/refer", ['reason' => 'nonsense'])->assertStatus(422);
        $this->actingAs($this->mentor)->post("/mentor/students/{$asha->id}/refer", ['reason' => 'seems_withdrawn'])->assertSessionHasNoErrors();
        $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/students/{$asha->id}/refer", ['reason' => 'exam_stress'])->assertSessionHasNoErrors();
        $this->assertSame(1, CounsellorReferral::query()->count(), 'one open referral per student');
        $r = CounsellorReferral::query()->sole();
        $this->assertSame(['seems_withdrawn', 'mentor', 'open'], [$r->reason, $r->referrer_role, $r->status]);

        // HQ sees the referral queue; the college and lecturer never see check-ins.
        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->get('/hq/counsellor-referrals')->assertOk()->assertInertia(fn ($p) => $p->where('referrals.0.reason', 'Seems withdrawn or quiet for a while')->etc());
        $this->actingAs($hq)->post("/hq/counsellor-referrals/{$r->id}", ['status' => 'picked_up'])->assertSessionHasNoErrors();
        $this->assertSame('picked_up', $r->fresh()->status);
        $this->actingAs($this->owner)->get('/hq/counsellor-referrals')->assertForbidden();
        $this->assertStringNotContainsString('Optics first', json_encode($this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}/students/{$asha->id}")->viewData('page')));

        // A new mentor sees the earlier check-ins on handover.
        $second = app(Partners::class)->person($this->partner, 'Second Mentor', 'second@srividya.example', PortalRole::Mentor);
        $second->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($this->owner)->post('/partner/mentors/assign', ['student_id' => $asha->id, 'mentor_id' => $second->id])->assertSessionHasNoErrors();
        $this->actingAs($second)->get("/mentor/students/{$asha->id}")->assertInertia(fn ($p) => $p->where('student.checkins.0.text', 'Called Tuesday; finishing Optics first.')
            ->where('student.checkins.0.by', 'Usha Mentor')->where('student.checkins.0.mine', false)->etc());
        $this->actingAs($this->mentor)->get("/mentor/students/{$asha->id}")->assertNotFound();
    }
}
