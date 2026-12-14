<?php

namespace Tests\Feature\College;

use App\Models\AppSetting;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 10D: study groups (college, open, friends) without ranks or free chat, with report and block. */
class GroupsTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
    }

    private function as(Student $s): self
    {
        Sanctum::actingAs($s, ['study']);

        return $this;
    }

    public function test_a_batch_has_a_college_group_and_leaving_the_batch_leaves_it(): void
    {
        $asha = $this->student('+919811111111', 'Asha Kumari');
        $ravi = $this->student('+919822222222', 'Ravi Teja');
        $m = $this->join($asha);
        $this->join($ravi);

        $list = $this->as($asha)->getJson('/api/v1/groups')->assertOk()->assertJsonPath('mine.0.kind', 'college')->assertJsonPath('mine.0.name', '12 Science A · Sri Vidya PU College');
        $id = $list->json('mine.0.id');
        $this->as($ravi)->getJson("/api/v1/groups/{$id}")->assertOk()->assertJsonCount(2, 'members')
            ->assertJsonFragment(['name' => 'Asha'])->assertJsonMissing(['name' => 'Asha Kumari']); // first names only

        $this->as($asha)->postJson("/api/v1/college/{$m->id}", ['action' => 'leave'])->assertOk();
        $this->as($asha)->getJson('/api/v1/groups')->assertJsonPath('mine', []);
        $this->as($asha)->getJson("/api/v1/groups/{$id}")->assertNotFound();
    }

    public function test_friends_groups_use_a_code_hold_ten_and_only_allow_presets_unless_chat_is_switched_on(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $code = $this->as($asha)->postJson('/api/v1/groups', ['name' => 'Bio buddies'])->assertOk()->json('code');
        $this->assertMatchesRegularExpression('/^GRP-[A-Z0-9]{4}-[A-Z0-9]{2}$/', $code);
        $this->as($asha)->postJson('/api/v1/groups', ['name' => 'You are all useless'])->assertJsonValidationErrors('name');
        $g = StudyGroup::query()->where('code', $code)->sole();

        // Joining from the code box works too; the tenth member fills it.
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->as($ravi)->postJson('/api/v1/billing/redeem', ['code' => strtolower($code)])->assertOk()->assertJsonPath('group.name', 'Bio buddies');
        for ($i = 3; $i <= 10; $i++) {
            $this->as($this->student('+9198300000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), "Friend {$i}"))->postJson('/api/v1/groups/join', ['code' => $code])->assertOk();
        }
        $this->as($this->student('+919840000011', 'Eleventh'))->postJson('/api/v1/groups/join', ['code' => $code])->assertJsonValidationErrors('code');

        // Presets and cheers only; no chat until HQ switches it on (Sprint 10F).
        $this->as($ravi)->postJson("/api/v1/groups/{$g->id}/posts", ['kind' => 'preset', 'preset' => 'done'])->assertOk()->assertJsonPath('posts.0.text', 'Done for today!');
        $this->as($ravi)->postJson("/api/v1/groups/{$g->id}/posts", ['kind' => 'chat', 'text' => 'hi'])->assertForbidden();
        $post = GroupPost::query()->sole();
        $this->as($asha)->postJson("/api/v1/groups/{$g->id}/posts", ['kind' => 'cheer', 'post_id' => $post->id, 'preset' => 'fire'])->assertOk()
            ->assertJsonPath('posts.0.cheers', 1)->assertJsonPath('posts.0.cheered', true);

        // Share a question; studying now; the owner sets the goal; only the owner can.
        $q = Question::query()->first();
        $this->as($asha)->postJson("/api/v1/groups/{$g->id}/posts", ['kind' => 'share', 'question_id' => $q->id])->assertOk()
            ->assertJsonPath('posts.0.question.stem', $q->stem)->assertJsonMissingPath('posts.0.question.options.0.is_correct');
        $this->as($ravi)->postJson("/api/v1/groups/{$g->id}/studying", ['on' => true])->assertOk()->assertJsonPath('group.studying_now', true);
        $this->as($ravi)->postJson("/api/v1/groups/{$g->id}/goal", ['kind' => 'minutes', 'target' => 300])->assertForbidden();
        $this->as($asha)->postJson("/api/v1/groups/{$g->id}/goal", ['kind' => 'minutes', 'target' => 300])->assertOk()->assertJsonPath('goal.target', 300);

        // The owner leaves: the group passes to the next member.
        $this->as($asha)->postJson("/api/v1/groups/{$g->id}/leave")->assertOk();
        $this->assertSame($ravi->id, $g->fresh()->owner_id);
    }

    public function test_open_groups_use_nicknames_and_hq_runs_them(): void
    {
        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->post('/hq/groups', ['exam_choice' => 'neet', 'exam_year' => 2027, 'state' => 'Karnataka', 'subject' => 'Biology'])->assertSessionHasNoErrors();
        $g = StudyGroup::query()->where('kind', 'open')->sole();
        $this->assertSame('NEET 2027 · Karnataka · Biology', $g->name);

        $asha = $this->student('+919811111111', 'Asha Kumari');
        $this->as($asha)->getJson('/api/v1/groups')->assertJsonPath('open.0.name', 'NEET 2027 · Karnataka · Biology');
        $this->as($asha)->postJson('/api/v1/groups/join', ['group_id' => $g->id, 'nickname' => 'asha_k'])->assertJsonValidationErrors('nickname'); // real name
        $this->as($asha)->postJson('/api/v1/groups/join', ['group_id' => $g->id, 'nickname' => 'Call 9845012345'])->assertJsonValidationErrors('nickname');
        $this->as($asha)->postJson('/api/v1/groups/join', ['group_id' => $g->id, 'nickname' => 'NeuronNinja'])->assertOk();
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->as($ravi)->postJson('/api/v1/groups/join', ['group_id' => $g->id, 'nickname' => 'neuronninja'])->assertJsonValidationErrors('nickname');
        $this->as($ravi)->postJson('/api/v1/groups/join', ['group_id' => $g->id, 'nickname' => 'MitoMaster'])->assertOk();
        $this->as($ravi)->getJson("/api/v1/groups/{$g->id}")->assertJsonFragment(['name' => 'NeuronNinja'])->assertJsonMissing(['name' => 'Asha']);

        // HQ closes it: members no longer see it; open groups can be switched off.
        $this->actingAs($hq)->put("/hq/groups/{$g->id}", ['active' => false])->assertSessionHasNoErrors();
        $this->as($ravi)->getJson("/api/v1/groups/{$g->id}")->assertNotFound();
        AppSetting::put('groups.open_on', false);
        $this->actingAs($hq)->put("/hq/groups/{$g->id}", ['active' => true]);
        $this->as($this->student('+919855555555', 'Kiran'))->getJson('/api/v1/groups')->assertJsonPath('open', []);
    }

    public function test_the_challenge_shows_only_the_group_score(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->join($asha);
        $this->join($ravi);
        $id = $this->as($asha)->getJson('/api/v1/groups')->json('mine.0.id');

        $c = $this->as($asha)->getJson("/api/v1/groups/{$id}/challenge")->assertOk();
        $this->assertCount(10, $c->json('questions'));
        $this->assertArrayNotHasKey('is_correct', $c->json('questions.0.options.0'));
        $qs = $c->json('questions');
        foreach (array_slice($qs, 0, 4) as $q) {
            $this->postJson("/api/v1/groups/{$id}/challenge", ['question_id' => $q['id'], 'answer' => 'A'])->assertOk()->assertJsonPath('correct', true);
        }
        $this->as($ravi)->getJson("/api/v1/groups/{$id}/challenge")->assertOk();
        $this->assertSame(array_column($qs, 'id'), array_column($this->getJson("/api/v1/groups/{$id}/challenge")->json('questions'), 'id'), 'same paper for the whole group');
        $this->postJson("/api/v1/groups/{$id}/challenge", ['question_id' => $qs[0]['id'], 'answer' => 'B'])->assertOk()->assertJsonPath('correct', false);
        $this->postJson("/api/v1/groups/{$id}/challenge", ['question_id' => $qs[0]['id'], 'answer' => 'A'])->assertJsonPath('correct', false); // one answer per question

        $detail = $this->getJson("/api/v1/groups/{$id}")->assertJsonPath('challenge.pct', 80)->assertJsonPath('challenge.people', 2);
        $this->assertStringNotContainsString('"score"', $detail->getContent());
        $this->postJson("/api/v1/groups/{$id}/challenge", ['question_id' => 999999, 'answer' => 'A'])->assertNotFound();
    }

    public function test_reports_hide_items_and_members_until_hq_looks_and_blocks_hide_each_other(): void
    {
        $students = collect(['Asha', 'Ravi', 'Kiran', 'Meera'])->map(fn ($n, $i) => $this->student('+91981111111'.$i, $n));
        foreach ($students as $s) {
            $this->join($s);
        }
        [$asha, $ravi, $kiran, $meera] = $students->all();
        $id = $this->as($asha)->getJson('/api/v1/groups')->json('mine.0.id');
        $this->as($asha)->postJson("/api/v1/groups/{$id}/posts", ['kind' => 'preset', 'preset' => 'stuck'])->assertOk();
        $post = GroupPost::query()->sole();

        $this->as($ravi)->postJson("/api/v1/groups/{$id}/report", ['reason' => 'spam', 'post_id' => $post->id])->assertOk();
        $this->as($asha)->postJson("/api/v1/groups/{$id}/report", ['reason' => 'spam', 'member_id' => $asha->id])->assertNotFound(); // not yourself
        $this->assertNull($post->fresh()->hidden_at);
        $this->as($kiran)->postJson("/api/v1/groups/{$id}/report", ['reason' => 'unkind', 'post_id' => $post->id])->assertOk();
        $this->assertNotNull($post->fresh()->hidden_at, 'two members reporting hides the item');
        $this->as($meera)->getJson("/api/v1/groups/{$id}")->assertJsonCount(0, 'posts');
        $this->as($meera)->postJson("/api/v1/groups/{$id}/report", ['reason' => 'unkind', 'member_id' => $asha->id])->assertOk();
        $this->assertNotNull(GroupMember::query()->where('student_id', $asha->id)->value('hidden_at'), 'three members reporting hides the member');
        $this->as($asha)->postJson("/api/v1/groups/{$id}/posts", ['kind' => 'preset', 'preset' => 'done'])->assertJsonValidationErrors('kind');

        // HQ keeps the member and the item: both show again.
        $hq = User::factory()->hqAdmin()->create();
        $page = $this->actingAs($hq)->get('/hq/groups')->assertOk();
        $reports = $page->viewData('page')['props']['reports'];
        $this->assertCount(2, $reports);
        foreach ($reports as $r) {
            $this->actingAs($hq)->post("/hq/groups/reports/{$r['id']}", ['action' => 'keep'])->assertSessionHasNoErrors();
        }
        $this->assertNull($post->fresh()->hidden_at);
        $this->assertNull(GroupMember::query()->where('student_id', $asha->id)->value('hidden_at'));

        // Blocking hides each other's posts both ways.
        $this->as($ravi)->postJson("/api/v1/groups/{$id}/block", ['member_id' => $asha->id])->assertOk()->assertJsonCount(0, 'posts')->assertJsonMissing(['name' => 'Asha']);
        $this->as($asha)->postJson("/api/v1/groups/{$id}/posts", ['kind' => 'preset', 'preset' => 'done'])->assertOk()->assertJsonMissing(['name' => 'Ravi']);
        $this->as($kiran)->getJson("/api/v1/groups/{$id}")->assertJsonCount(2, 'posts');
    }

    public function test_a_group_cheers_a_quiet_member_and_the_challenge_steps_up_after_a_strong_week(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->join($asha);
        $this->join($ravi);
        $id = $this->as($asha)->getJson('/api/v1/groups')->json('mine.0.id');
        PracticeSession::create(['student_id' => $asha->id, 'unit_id' => $this->units['Physics']->id, 'size' => 10, 'level' => 2]);
        PracticeAttempt::create(['practice_session_id' => PracticeSession::query()->first()->id, 'student_id' => $asha->id,
            'question_id' => Question::query()->first()->id, 'unit_id' => $this->units['Physics']->id, 'level' => 1, 'correct' => true, 'answer' => 'A']);

        // Ravi has been quiet: Asha is nudged to cheer him; Ravi sees only that the group is cheering.
        $this->as($asha)->getJson("/api/v1/groups/{$id}")->assertJsonPath('cheer_for.0.name', 'Ravi');
        $this->postJson("/api/v1/groups/{$id}/posts", ['kind' => 'cheer', 'member_id' => $ravi->id])->assertOk()->assertJsonPath('cheer_for', [])->assertJsonCount(0, 'posts');
        $this->as($ravi)->getJson("/api/v1/groups/{$id}")->assertJsonPath('cheering', 1)->assertJsonPath('cheer_for', []);
        $this->getJson('/api/v1/groups')->assertJsonPath('mine.0.cheering', 1);
        $this->assertStringNotContainsString('quiet', $this->getJson("/api/v1/groups/{$id}")->getContent());

        // A strong group result this week steps next week's challenge up a level.
        $qs = $this->as($asha)->getJson("/api/v1/groups/{$id}/challenge")->json();
        foreach ($qs['questions'] as $q) {
            $this->postJson("/api/v1/groups/{$id}/challenge", ['question_id' => $q['id'], 'answer' => 'A']);
        }
        $this->travel(7)->days();
        $this->assertSame($qs['level'] + 1, $this->getJson("/api/v1/groups/{$id}/challenge")->json('level'));
    }
}
