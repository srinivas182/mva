<?php

namespace Tests\Feature\Exams;

use App\Models\BatchTest;
use App\Models\TestAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 14A: a mock in the college computer lab — join with a code, wait, start together, finish together. */
class LabModeTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
    }

    public function test_students_join_with_the_code_wait_and_finish_at_the_same_time(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->join($asha);
        $this->join($ravi);
        $examId = $this->units['Physics']->subject->exam_id;
        $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/lab", ['kind' => 'chapter', 'exam_id' => $examId, 'unit_id' => $this->units['Physics']->id])
            ->assertRedirect();
        $t = BatchTest::query()->sole();
        $this->assertSame(['lab', 'waiting'], [$t->mode, $t->state()]);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $t->lab_code);

        // Waiting lab tests are joined with the code, not listed.
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/college/tests')->assertJsonCount(0, 'tests');
        $this->postJson('/api/v1/college/lab', ['code' => 'ZZZZZZ'])->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/college/lab', ['code' => strtolower($t->lab_code)])->assertOk()->assertJsonPath('test.state', 'waiting')->assertJsonPath('test.joined', 1);
        $this->postJson("/api/v1/college/tests/{$t->id}/start")->assertJsonValidationErrors('test');
        Sanctum::actingAs($ravi, ['study']);
        $this->postJson('/api/v1/college/lab', ['code' => $t->lab_code])->assertJsonPath('test.joined', 2);

        // Someone outside the batch cannot join.
        Sanctum::actingAs($this->student('+919833333333', 'Outsider'), ['study']);
        $this->postJson('/api/v1/college/lab', ['code' => $t->lab_code])->assertJsonValidationErrors('code');

        $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}/tests/{$t->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('test.joined', 2)->where('test.code', $t->lab_code)->where('test.state', 'waiting')->etc());
        $this->post("/faculty/batches/{$this->batch->id}/tests/{$t->id}/start")->assertRedirect();
        $t->refresh();
        $this->assertSame('open', $t->state());
        $this->post("/faculty/batches/{$this->batch->id}/tests/{$t->id}/start")->assertSessionHasErrors('test');

        // Ravi starts at once, Asha two minutes later: the same finishing time.
        Sanctum::actingAs($ravi, ['study']);
        $this->getJson("/api/v1/college/tests/{$t->id}")->assertJsonPath('test.state', 'open');
        $first = TestAttempt::query()->findOrFail($this->postJson("/api/v1/college/tests/{$t->id}/start")->assertOk()->json('test.id'));
        $this->travel(2)->minutes();
        Sanctum::actingAs($asha, ['study']);
        $second = TestAttempt::query()->findOrFail($this->postJson("/api/v1/college/tests/{$t->id}/start")->assertOk()->json('test.id'));
        $this->assertTrue($first->deadline_at->eq($second->deadline_at));
        $this->assertTrue($first->deadline_at->eq($t->started_at->copy()->addMinutes($t->minutes)));
    }

    public function test_only_the_batchs_lecturers_run_lab_tests(): void
    {
        $examId = $this->units['Physics']->subject->exam_id;
        $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/lab", ['kind' => 'mock', 'exam_id' => $examId])->assertRedirect();
        $t = BatchTest::query()->sole();
        $this->assertStringStartsWith('Lab full mock', $t->title);
        $this->assertGreaterThan(60, $t->minutes);
        $this->actingAs($this->owner)->post("/faculty/batches/{$this->batch->id}/tests/{$t->id}/start")->assertForbidden();
    }
}
