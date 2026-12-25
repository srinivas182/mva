<?php

namespace Tests\Feature\Content;

use App\Enums\ReviewStatus;
use App\Models\Question;
use App\Models\QuestionTemplate;
use App\Models\User;
use App\Services\Content\ContentGenerator;
use App\Services\Content\Templates;
use App\Support\SafeMath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsCurriculum;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

class TemplatesTest extends TestCase
{
    use BuildsCurriculum, FakesAiMedia, RefreshDatabase;

    private Question $physics;

    private User $expert;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAiMedia();
        $exam = $this->examWithCurriculum();
        app(ContentGenerator::class)->start($this->topicTitled($exam, 'Thin lens'), null, ['levels' => [2], 'per_level' => 1, 'include_pack' => false]);
        $this->physics = Question::query()->where('answer_type', 'single')->firstOrFail();
        $this->expert = User::factory()->expert(['Physics'])->create();
    }

    private function draft(): QuestionTemplate
    {
        $this->actingAs($this->expert)->post("/review/questions/{$this->physics->id}/template")->assertRedirect();

        return QuestionTemplate::query()->sole();
    }

    public function test_make_a_template_drafts_one_from_a_checked_question(): void
    {
        $t = $this->draft();
        $this->assertSame(['draft', 'ai', $this->physics->id, $this->physics->topic_id], [$t->status, $t->origin, $t->source_question_id, $t->topic_id]);
        $this->assertStringContainsString('{h}', $t->body['stem']);
        $this->get("/review/templates/{$t->id}")->assertOk()->assertInertia(fn ($page) => $page
            ->component('review/templates/show')
            ->where('problems', [])
            ->has('preview', 10));
        $this->get('/review/templates')->assertOk()->assertInertia(fn ($page) => $page->component('review/templates/index')->has('templates.data', 1));
    }

    public function test_every_variant_has_a_worked_out_answer_and_tempting_wrong_options(): void
    {
        $t = $this->draft();
        foreach (app(Templates::class)->preview($t) as $v) {
            $correct = collect($v['options'])->firstWhere('is_correct', true);
            $expected = SafeMath::evaluate('sqrt(2*g*h)', $v['values']);
            $this->assertSame(Templates::format($expected, 1).' m/s', $correct['text']);
            $this->assertCount(4, $v['options']);
            $this->assertCount(4, array_unique(array_column($v['options'], 'text')));
            foreach ($v['options'] as $o) {
                $o['is_correct'] || $this->assertNotEmpty($o['why_tempting']);
            }
            $this->assertStringNotContainsString('{', $v['stem'].implode(' ', $v['solution_steps']));
        }
    }

    public function test_broken_templates_cannot_be_approved(): void
    {
        $t = $this->draft();
        $body = $t->body;
        $body['answer']['expr'] = 'sqrt(2*g*height)';
        $t->update(['body' => $body]);
        $problems = app(Templates::class)->problems($t);
        $this->assertNotEmpty($problems);
        $this->actingAs($this->expert)->post("/review/templates/{$t->id}/approve")->assertSessionHasErrors('template');
        $this->assertSame('draft', $t->fresh()->status);

        $body['answer']['expr'] = 'sqrt(2*g*h)';
        $body['distractors'][0]['expr'] = 'sqrt(2*g*h)'; // a wrong option equal to the answer
        $t->update(['body' => $body]);
        $this->assertNotEmpty(app(Templates::class)->problems($t));
    }

    public function test_approved_templates_make_unique_approved_variants(): void
    {
        $t = $this->draft();
        $this->actingAs($this->expert)->post("/review/templates/{$t->id}/generate", ['count' => 5])->assertStatus(409);
        $this->post("/review/templates/{$t->id}/approve")->assertRedirect();
        $this->assertSame('approved', $t->fresh()->status);

        $this->post("/review/templates/{$t->id}/generate", ['count' => 8])->assertRedirect();
        $this->post("/review/templates/{$t->id}/generate", ['count' => 4])->assertRedirect();
        $made = Question::query()->where('template_id', $t->id)->get();
        $this->assertGreaterThanOrEqual(8, $made->count());
        $this->assertSame($made->count(), $made->pluck('variant_key')->unique()->count());
        $this->assertSame($made->count(), $made->pluck('stem')->unique()->count());
        $made->each(function (Question $q) {
            $this->assertSame([ReviewStatus::Approved, 'template', true], [$q->status, $q->source, $q->checks['independent_solve']['computed']]);
            $this->assertSame(1, collect($q->options)->where('is_correct', true)->count());
        });
    }

    public function test_editing_sends_an_approved_template_back_to_draft(): void
    {
        $t = $this->draft();
        $this->actingAs($this->expert)->post("/review/templates/{$t->id}/approve");
        $body = $t->fresh()->body;
        $body['variables'][0]['max'] = 80;
        $this->put("/review/templates/{$t->id}", ['body' => $body])->assertRedirect();
        $this->assertSame(['draft', null], [$t->fresh()->status, $t->fresh()->approved_at]);
        $this->put("/review/templates/{$t->id}", ['body' => ['variables' => [['name' => 'bad name']]] + $body])
            ->assertSessionHasErrors();
        $this->post("/review/templates/{$t->id}/retire")->assertRedirect();
        $this->assertSame('retired', $t->fresh()->status);
    }

    public function test_experts_stay_within_their_subjects(): void
    {
        $t = $this->draft();
        $biologist = User::factory()->expert(['Biology'])->create();
        $this->actingAs($biologist)->get("/review/templates/{$t->id}")->assertForbidden();
        $this->post("/review/templates/{$t->id}/approve")->assertForbidden();
        $this->post("/review/questions/{$this->physics->id}/template")->assertForbidden();
        $this->get('/review/templates')->assertInertia(fn ($page) => $page->has('templates.data', 0));
        $this->actingAs(User::factory()->create())->get('/review/templates')->assertForbidden();
    }
}
