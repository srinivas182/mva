<?php

namespace Tests\Feature\Learning;

use App\Models\Doubt;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 20D: doubts the AI teacher could not settle go to the student's own lecturer first, experts after 24 hours. */
class DoubtLecturerTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
    }

    private function doubt(Student $s, string $subject, string $kind = 'study'): Doubt
    {
        return Doubt::query()->create(['student_id' => $s->id, 'subject' => $subject, 'teacher' => 'Kanad', 'question' => 'Why is u negative?',
            'answer' => 'Kanad (AI): by the sign convention.', 'confidence' => 0.4, 'kind' => $kind, 'status' => $kind === 'upset' ? 'private' : 'flagged', 'flag_reason' => 'low_confidence']);
    }

    public function test_the_batch_lecturer_answers_first_and_experts_take_over_after_a_day(): void
    {
        $asha = $this->student('+919811111111', 'Asha Gowda');
        $this->join($asha);
        $physics = $this->doubt($asha, 'Physics');
        $chemistry = $this->doubt($asha, 'Chemistry'); // no Chemistry lecturer in the batch: experts straight away
        $upset = $this->doubt($asha, 'Physics', 'upset');
        $this->assertSame($this->lecturer->id, $physics->lecturer_id);
        $this->assertNull($chemistry->lecturer_id);
        $this->assertNull($upset->fresh()->lecturer_id); // wellbeing messages are never routed

        // The student sees where it is; experts do not see it yet.
        Sanctum::actingAs($asha, ['study']);
        $mine = collect($this->getJson('/api/v1/doubts')->assertOk()->json('doubts'))->keyBy('id');
        $this->assertSame('lecturer', $mine[$physics->id]['with']);
        $this->assertSame('expert', $mine[$chemistry->id]['with']);
        $expert = User::factory()->expert(['Physics', 'Chemistry'])->create(['name' => 'Subject Reviewer', 'email' => 'reviewer@example.test']);
        $ids = collect($this->actingAs($expert)->get('/review/doubts')->viewData('page')['props']['doubts'])->pluck('id');
        $this->assertEqualsCanonicalizing([$chemistry->id], $ids->all());

        // The lecturer sees their own student's first name, never the wellbeing message, and answers.
        $page = $this->actingAs($this->lecturer)->get('/faculty/doubts')->assertOk()->viewData('page')['props']['doubts'];
        $this->assertSame(['Asha'], array_column($page, 'student'));
        $this->assertSame(1, $this->get("/faculty/batches/{$this->batch->id}")->viewData('page')['props']['doubtsWaiting']);
        $this->post("/faculty/doubts/{$chemistry->id}/answer", ['answer' => 'Not my doubt to answer'])->assertNotFound();
        $this->post("/faculty/doubts/{$physics->id}/answer", ['answer' => 'The object is on the incoming side, so u is negative.'])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($asha, ['study']);
        $mine = collect($this->getJson('/api/v1/doubts')->json('doubts'))->keyBy('id');
        $this->assertSame(['role' => 'lecturer', 'name' => 'Prakash Physics'], $mine[$physics->id]['answered_by']);

        // A doubt nobody answered for a day reaches the experts; the lecturer can still answer it.
        $late = $this->doubt($asha, 'Physics');
        $this->travel(25)->hours();
        $ids = collect($this->actingAs($expert)->get('/review/doubts')->viewData('page')['props']['doubts'])->pluck('id');
        $this->assertContains($late->id, $ids->all());
        $this->actingAs($expert)->post("/review/doubts/{$late->id}/answer", ['answer' => 'At 2f the image is real and inverted.'])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($asha, ['study']);
        $mine = collect($this->getJson('/api/v1/doubts')->json('doubts'))->keyBy('id');
        $this->assertSame(['role' => 'expert', 'name' => null], $mine[$late->id]['answered_by']);
    }

    public function test_a_student_without_a_batch_goes_to_experts(): void
    {
        $solo = $this->student('+919833333333', 'Solo');
        $this->assertNull($this->doubt($solo, 'Physics')->lecturer_id);
    }
}
