<?php

namespace Tests\Feature\Content;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\Question;
use App\Models\User;
use App\Services\Content\ContentGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsCurriculum;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use BuildsCurriculum, FakesAiMedia, RefreshDatabase;

    private Question $physics;

    private Question $biology;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAiMedia();
        $exam = $this->examWithCurriculum();
        $generator = app(ContentGenerator::class);
        $generator->start($this->topicTitled($exam, 'Thin lens'), null, ['levels' => [2], 'per_level' => 1]);
        $generator->start($this->topicTitled($exam, 'Cell theory'), null, ['levels' => [2], 'per_level' => 1, 'include_pack' => false]);
        $this->physics = Question::whereHas('topic', fn ($q) => $q->where('title', 'like', 'Thin%'))->firstOrFail();
        $this->biology = Question::whereHas('topic', fn ($q) => $q->where('title', 'like', 'Cell%'))->firstOrFail();
    }

    public function test_expert_sees_and_reviews_only_their_subject(): void
    {
        $expert = User::factory()->expert(['Physics'])->create();
        $this->actingAs($expert)->get('/review')->assertOk()->assertInertia(fn ($page) => $page
            ->component('review/index')
            ->has('questions', 2)
            ->where('questions.0.subject', 'Physics')
            ->has('items', 8)); // the topic pack and its mind map (Sprint 28D)

        $this->get("/review/questions/{$this->physics->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->component('review/question')->where('question.subject', 'Physics'));
        $this->get("/review/questions/{$this->biology->id}")->assertForbidden();
        $this->post("/review/questions/{$this->biology->id}/decision", ['decision' => 'approved'])->assertForbidden();
    }

    public function test_approve_and_reject_are_recorded_with_the_version(): void
    {
        $expert = User::factory()->expert(['physics'])->create();
        $this->actingAs($expert)->post("/review/questions/{$this->physics->id}/decision", ['decision' => 'approved'])->assertRedirect('/review');
        $this->assertSame(ReviewStatus::Approved, $this->physics->fresh()->status);
        $decision = $this->physics->decisions()->sole();
        $this->assertSame(['approved', 1, $expert->id], [$decision->decision, $decision->version, $decision->user_id]);

        $item = ContentItem::firstWhere('type', ContentType::Notes);
        $this->post("/review/items/{$item->id}/decision", ['decision' => 'rejected'])->assertSessionHasErrors('comment');
        $this->post("/review/items/{$item->id}/decision", ['decision' => 'rejected', 'comment' => 'Wrong sign convention'])->assertRedirect();
        $this->assertSame(ReviewStatus::Rejected, $item->fresh()->status);
    }

    public function test_approving_a_flagged_question_needs_a_note(): void
    {
        $this->physics->forceFill(['flagged' => true, 'checks' => ['independent_solve' => ['passed' => false]]])->saveQuietly();
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post("/review/questions/{$this->physics->id}/decision", ['decision' => 'approved'])->assertSessionHasErrors('comment');
        $this->post("/review/questions/{$this->physics->id}/decision", ['decision' => 'approved', 'comment' => 'Checked by hand: A is right'])->assertRedirect();
        $this->assertSame(ReviewStatus::Approved, $this->physics->fresh()->status);
    }

    public function test_edit_creates_a_new_version_and_returns_to_review(): void
    {
        $this->physics->update(['status' => ReviewStatus::Approved]);
        $expert = User::factory()->expert(['Physics'])->create();
        $payload = [
            'stem' => 'Edited: an object 30 cm from a convex lens (f = 10 cm). Image distance?',
            'options' => [
                ['label' => 'A', 'text' => '15 cm', 'is_correct' => true, 'why_tempting' => null],
                ['label' => 'B', 'text' => '7.5 cm', 'is_correct' => false, 'why_tempting' => 'Sign slip'],
            ],
            'hints' => ['Use 1/v - 1/u = 1/f'], 'solution_steps' => ['1/v = 1/10 - 1/30', 'v = 15 cm'], 'level' => 3,
            'note' => 'Fixed numbers',
        ];
        $this->actingAs($expert)->put("/review/questions/{$this->physics->id}", $payload)->assertRedirect();

        $q = $this->physics->fresh();
        $this->assertSame(2, $q->version);
        $this->assertSame(3, $q->level);
        $this->assertSame(ReviewStatus::InReview, $q->status);
        $this->assertSame([2, 1], $q->versions()->pluck('version')->all());
        $this->assertSame('Fixed numbers', $q->versions()->first()->note);
        $this->assertNotNull($q->checks['checked_at']);

        $payload['options'][0]['is_correct'] = false;
        $this->put("/review/questions/{$this->physics->id}", $payload)->assertStatus(422);
    }

    public function test_item_edit_and_approve_in_one_step(): void
    {
        $item = ContentItem::firstWhere('type', ContentType::Tips);
        $this->actingAs(User::factory()->expert(['Physics'])->create())
            ->put("/review/items/{$item->id}", ['body' => ['items' => ['Always draw the ray diagram.']], 'approve' => true])->assertRedirect();
        $item->refresh();
        $this->assertSame(ReviewStatus::Approved, $item->status);
        $this->assertSame(['Always draw the ray diagram.'], $item->body['items']);
        $this->assertSame('edited_and_approved', $item->decisions()->first()->decision);
    }

    public function test_users_without_a_review_role_are_blocked(): void
    {
        $this->actingAs(User::factory()->create())->get('/review')->assertForbidden();
    }

    public function test_dashboard_shows_review_counts(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create())->get('/dashboard')->assertOk()
            ->assertInertia(fn ($page) => $page->component('dashboard')->where('stats.questions_waiting', 4)->where('canManage', true));
    }
}
