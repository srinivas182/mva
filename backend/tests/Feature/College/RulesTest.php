<?php

namespace Tests\Feature\College;

use App\Models\GroupPost;
use App\Models\MentorAssignment;
use App\Models\MentorRequest;
use App\Models\Question;
use App\Models\StudyGroup;
use App\Models\User;
use App\Services\College\Batches;
use App\Services\College\Mentors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 10F: the four rules as HQ settings, moderated friends chat, MVA mentors and the HQ guards. */
class RulesTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    private User $hq;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->hq = User::factory()->hqAdmin()->create();
    }

    private function settings(array $over = []): array
    {
        return array_replace_recursive(['hidden' => [], 'pressure' => "rank\nfail", 'caseload' => 30, 'mva_mentors' => true,
            'groups' => ['open_on' => true, 'open_max' => 50, 'friends_max' => 10, 'report_threshold' => 3, 'chat_on' => false]], $over);
    }

    public function test_hq_settings_change_what_lecturers_see_and_wellbeing_is_never_an_option(): void
    {
        $this->actingAs($this->owner)->get('/hq/college-settings')->assertForbidden();
        $this->actingAs($this->hq)->get('/hq/college-settings')->assertOk()->assertInertia(fn ($p) => $p->has('items', 5)->etc());
        $this->actingAs($this->hq)->post('/hq/college-settings', $this->settings(['hidden' => ['wellbeing']]))->assertSessionHasErrors('hidden.0');

        $asha = $this->student('+919811111111', 'Asha');
        $this->join($asha);
        $q = Question::query()->where('stem', 'Physics Q0')->sole();
        $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}")->assertInertia(fn ($p) => $p->has('home.heatmap', 1)->etc());

        $this->actingAs($this->hq)->post('/hq/college-settings', $this->settings(['hidden' => ['practice', 'weak', 'mistakes']]))->assertSessionHasNoErrors();
        $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}")->assertInertia(fn ($p) => $p->where('home.heatmap', [])->where('home.missed', [])->etc());
        $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}/students/{$asha->id}")->assertInertia(fn ($p) => $p->where('student.chapters', [])->etc());
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/college')->assertJsonPath('classes.0.sees', ['Test results, including batch tests', 'How many days you studied']);
        $this->assertNotNull($q);
    }

    public function test_pressure_words_caseload_and_group_sizes_follow_the_settings(): void
    {
        $this->actingAs($this->hq)->post('/hq/college-settings', $this->settings(['pressure' => "rank\nhopeless", 'caseload' => 5, 'groups' => ['friends_max' => 2]]))->assertSessionHasNoErrors();
        $this->assertSame(5, Mentors::caseload());

        $this->actingAs($this->owner)->post('/partner/team', ['name' => 'Usha', 'email' => 'usha@srividya.example', 'role' => 'mentor']);
        $mentor = User::query()->where('email', 'usha@srividya.example')->sole();
        $mentor->forceFill(['email_verified_at' => now()])->save();
        $asha = $this->student('+919811111111', 'Asha');
        $this->join($asha);
        $this->actingAs($this->owner)->post('/partner/mentors/share-out');
        $this->actingAs($mentor)->post("/mentor/students/{$asha->id}/send", ['kind' => 'note', 'text' => 'This is hopeless work'])->assertSessionHasErrors('text');
        $this->actingAs($mentor)->post("/mentor/students/{$asha->id}/send", ['kind' => 'note', 'text' => 'You will fail'])->assertSessionHasNoErrors(); // no longer on the list

        Sanctum::actingAs($asha, ['study']);
        $code = $this->postJson('/api/v1/groups', ['name' => 'Pair'])->json('code');
        Sanctum::actingAs($this->student('+919822222222', 'Ravi'), ['study']);
        $this->postJson('/api/v1/groups/join', ['code' => $code])->assertOk();
        Sanctum::actingAs($this->student('+919833333333', 'Kiran'), ['study']);
        $this->postJson('/api/v1/groups/join', ['code' => $code])->assertJsonValidationErrors('code');
    }

    public function test_friends_chat_is_screened_reportable_and_never_in_other_groups(): void
    {
        $this->actingAs($this->hq)->post('/hq/college-settings', $this->settings(['groups' => ['chat_on' => true]]))->assertSessionHasNoErrors();
        $asha = $this->student('+919811111111', 'Asha');
        $ravi = $this->student('+919822222222', 'Ravi');
        $kiran = $this->student('+919833333333', 'Kiran');
        $this->join($asha);
        Sanctum::actingAs($asha, ['study']);
        $college = StudyGroup::query()->where('kind', 'college')->value('id') ?? $this->getJson('/api/v1/groups')->json('mine.0.id');
        $this->postJson("/api/v1/groups/{$college}/posts", ['kind' => 'chat', 'text' => 'hello'])->assertForbidden();
        $code = $this->postJson('/api/v1/groups', ['name' => 'Chem crew'])->json('code');
        $g = StudyGroup::query()->where('code', $code)->sole();
        $this->getJson("/api/v1/groups/{$g->id}")->assertJsonPath('group.chat', true);
        foreach ([$ravi, $kiran] as $s) {
            Sanctum::actingAs($s, ['study']);
            $this->postJson('/api/v1/groups/join', ['code' => $code])->assertOk();
        }

        Sanctum::actingAs($asha, ['study']);
        $this->postJson("/api/v1/groups/{$g->id}/posts", ['kind' => 'chat', 'text' => 'call me 9845012345'])->assertJsonValidationErrors('text');
        $this->postJson("/api/v1/groups/{$g->id}/posts", ['kind' => 'chat', 'text' => 'see www.example.com'])->assertJsonValidationErrors('text');
        $this->postJson("/api/v1/groups/{$g->id}/posts", ['kind' => 'chat', 'text' => 'shut up you loser'])->assertJsonValidationErrors('text');
        $this->postJson("/api/v1/groups/{$g->id}/posts", ['kind' => 'chat', 'text' => 'Who wants to do organic tonight?'])->assertOk()
            ->assertJsonPath('posts.0.text', 'Who wants to do organic tonight?');
        $post = GroupPost::query()->sole();
        foreach ([$ravi, $kiran] as $s) {
            Sanctum::actingAs($s, ['study']);
            $this->postJson("/api/v1/groups/{$g->id}/report", ['reason' => 'unkind', 'post_id' => $post->id])->assertOk();
        }
        $this->assertNotNull($post->fresh()->hidden_at);
        $this->actingAs($this->hq)->get('/hq/groups')->assertInertia(fn ($p) => $p->where('reports.0.item', 'Who wants to do organic tonight?')->etc());

        // Switched off again: no chat anywhere.
        $this->actingAs($this->hq)->post('/hq/college-settings', $this->settings());
        Sanctum::actingAs($asha, ['study']);
        $this->postJson("/api/v1/groups/{$g->id}/posts", ['kind' => 'chat', 'text' => 'still there?'])->assertForbidden();
    }

    public function test_students_can_ask_for_an_mva_mentor_and_hq_assigns_one(): void
    {
        $asha = $this->student('+919811111111', 'Asha'); // not in any college batch
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/college/mentor')->assertJsonPath('mentor', null)->assertJsonPath('can_request', true)
            ->assertJsonPath('never', Batches::NEVER);
        $this->postJson('/api/v1/college/mentor/request')->assertOk()->assertJsonPath('requested', true);
        $this->postJson('/api/v1/college/mentor/request')->assertOk();
        $this->assertSame(1, MentorRequest::query()->count());

        $this->actingAs($this->hq)->post('/hq/mentors', ['name' => 'Divya MVA', 'email' => 'divya@mayura.example'])->assertSessionHasNoErrors()->assertSessionHas('team.link');
        $divya = User::query()->where('email', 'divya@mayura.example')->sole();
        $this->assertTrue($divya->isMentor() && $divya->can('mentor'));
        $r = MentorRequest::query()->sole();
        $this->actingAs($this->hq)->post("/hq/mentors/requests/{$r->id}", ['mentor_id' => $this->lecturer->id])->assertStatus(422); // only MVA mentors
        $this->actingAs($this->hq)->post("/hq/mentors/requests/{$r->id}", ['mentor_id' => $divya->id])->assertSessionHasNoErrors();

        $this->actingAs($divya)->get('/mentor')->assertInertia(fn ($p) => $p->where('week.count', 1)->etc());
        $this->actingAs($divya)->get("/mentor/students/{$asha->id}")->assertOk();
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/college/mentor')->assertJsonPath('mentor.from', 'Mayura Virtual Academy');

        // HQ removes the mentor: the student goes back to the queue.
        $this->actingAs($this->hq)->delete("/hq/mentors/{$divya->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, MentorAssignment::query()->whereNull('ended_at')->count());
        $this->assertSame(1, MentorRequest::query()->where('status', 'open')->count());

        // Switched off: no one can ask.
        $this->actingAs($this->hq)->post('/hq/college-settings', $this->settings(['mva_mentors' => false]));
        Sanctum::actingAs($this->student('+919822222222', 'Ravi'), ['study']);
        $this->getJson('/api/v1/college/mentor')->assertJsonPath('can_request', false);
        $this->postJson('/api/v1/college/mentor/request')->assertStatus(409);
    }

    public function test_hq_team_cannot_change_college_people(): void
    {
        $this->actingAs($this->hq)->post("/hq/team/{$this->lecturer->id}", ['name' => 'X', 'email' => $this->lecturer->email, 'role' => 'hq_admin'])->assertNotFound();
        $this->actingAs($this->hq)->delete("/hq/team/{$this->lecturer->id}")->assertNotFound();
        $this->assertSame('faculty', $this->lecturer->fresh()->role->value);
    }
}
