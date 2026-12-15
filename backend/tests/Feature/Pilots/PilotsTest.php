<?php

namespace Tests\Feature\Pilots;

use App\Models\AppSetting;
use App\Models\Batch;
use App\Models\BatchStudent;
use App\Models\Pilot;
use App\Models\PilotFeedback;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\Pilots\Pilots;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 15C: the pilot kit: locked criteria, fixed baseline and endline checks, comparison group, feedback. */
class PilotsTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        AppSetting::put('tests.plan', ['mini_mock' => ['scale' => 0.05]]); // small checks for the small test bank
    }

    private function questionsOf(TestAttempt $a): array
    {
        return collect($a->paper['sections'])->flatMap(fn ($s) => $s['question_ids'])->sort()->values()->all();
    }

    public function test_a_pilot_runs_from_locked_criteria_to_endline_and_feedback(): void
    {
        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($this->owner)->post('/partner/batches', ['name' => '12 Science B', 'exam_choice' => 'neet', 'exam_year' => 2027])->assertSessionHasNoErrors();
        $later = Batch::query()->where('name', '12 Science B')->sole();
        $asha = $this->student('+919811111111', 'Asha');
        $this->join($asha);
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->batch = $later; // Ravi joins the later batch: the comparison group
        $this->join($ravi);
        $this->batch = Batch::query()->where('name', '12 Science A')->sole();

        $this->actingAs($hq)->post('/hq/pilots', ['name' => 'Sri Vidya NEET pilot', 'exam_id' => $this->units['Physics']->subject->exam_id])->assertRedirect();
        $pilot = Pilot::query()->sole();
        $this->assertEquals(Pilots::DEFAULT_CRITERIA, $pilot->criteria);
        $criteria = collect($pilot->criteria)->map(fn ($c) => ['key' => $c['key'], 'target' => $c['key'] === 'median_gain' ? 12 : $c['target']])->all();
        $this->put("/hq/pilots/{$pilot->id}", ['name' => $pilot->name, 'weeks' => 8, 'criteria' => $criteria,
            'groups' => [$this->batch->id => 'pilot', $later->id => 'comparison']])->assertSessionHasNoErrors();
        $this->post("/hq/pilots/{$pilot->id}/start")->assertSessionHasNoErrors();
        $pilot->refresh();
        $this->assertSame('running', $pilot->status);
        $this->assertNotNull($pilot->locked_at);
        $this->assertSame(12.0, (float) collect($pilot->criteria)->firstWhere('key', 'median_gain')['target']);
        $this->put("/hq/pilots/{$pilot->id}", ['name' => 'x', 'weeks' => 8, 'criteria' => $criteria, 'groups' => []])->assertSessionHasErrors('pilot'); // locked
        $this->assertSame(['pilot', 'comparison'], $pilot->students()->orderBy('id')->pluck('group')->all());

        // Both groups take the same starting check.
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/pilot')->assertOk()->assertJsonPath('check.kind', 'baseline')->assertJsonPath('check.state', 'due')->assertJsonPath('feedback', null);
        $a1 = TestAttempt::query()->findOrFail($this->postJson('/api/v1/pilot/check')->assertOk()->json('test.id'));
        $this->assertSame($a1->id, $this->postJson('/api/v1/pilot/check')->json('test.id')); // resumes, never a second paper
        $this->postJson("/api/v1/tests/{$a1->id}/submit", ['responses' => []])->assertOk();
        $this->getJson('/api/v1/pilot')->assertJsonPath('check.state', 'done');
        Sanctum::actingAs($ravi, ['study']);
        $r1 = TestAttempt::query()->findOrFail($this->postJson('/api/v1/pilot/check')->assertOk()->json('test.id'));
        $this->assertSame($this->questionsOf($a1), $this->questionsOf($r1));
        $this->assertSame(['pilot' => ['students' => 1, 'baseline' => 1, 'endline' => 0], 'comparison' => ['students' => 1, 'baseline' => 0, 'endline' => 0]],
            array_intersect_key(app(Pilots::class)->progress($pilot), array_flip(['pilot', 'comparison'])));

        // Between the checks: nothing open. A student who joins now is too late for this pilot.
        $this->travel(20)->days();
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/pilot')->assertJsonPath('check', null);
        $this->postJson('/api/v1/pilot/check')->assertJsonValidationErrors('check');
        $this->assertSame(0, app(Pilots::class)->syncStudents($pilot));

        // Week 8: the endline check, all new questions, same blueprint; feedback is open.
        $this->travel(36)->days();
        $state = $this->getJson('/api/v1/pilot')->assertJsonPath('check.kind', 'endline')->json();
        $this->assertNotNull($state['feedback']);
        $a2 = TestAttempt::query()->findOrFail($this->postJson('/api/v1/pilot/check')->json('test.id'));
        $this->assertSame([], array_values(array_intersect($this->questionsOf($a1), $this->questionsOf($a2))));
        $this->assertCount(count($this->questionsOf($a1)), $this->questionsOf($a2));

        $this->postJson('/api/v1/pilot/feedback', ['scores' => ['understand' => 5, 'next' => 4, 'recommend' => 5], 'comment' => 'The 3D lessons help'])->assertOk()->assertJsonPath('feedback', null);
        $this->postJson('/api/v1/pilot/feedback', ['scores' => ['understand' => 9]])->assertJsonValidationErrors('scores.understand');

        // A parent answers from the link Asha shares; a lecturer answers in the faculty portal.
        $link = $state['parent_link'];
        $this->get($link)->assertOk()->assertSee('Three quick questions about Asha');
        $this->post($link, ['scores' => ['regular' => 4, 'informed' => 5, 'recommend' => 4]])->assertOk()->assertSee('Thank you');
        $this->get(str_replace('signature=', 'signature=x', $link))->assertForbidden();
        $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}")->assertInertia(fn ($p) => $p->has('pilotFeedback', 1));
        $this->post("/faculty/pilots/{$pilot->id}/feedback", ['scores' => ['class' => 4, 'time' => 5, 'recommend' => 4]])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing(['student', 'parent', 'lecturer'], PilotFeedback::query()->pluck('role')->all());

        $this->actingAs($hq)->get("/hq/pilots/{$pilot->id}")->assertOk()->assertInertia(fn ($p) => $p->component('hq/pilots/show')->where('progress.feedback.parent', 1));
        $this->get("/hq/pilots/{$pilot->id}/report")->assertOk()->assertInertia(fn ($p) => $p->where('report.learning.pilot.baseline', 1)->where('report.learning.comparison.students', 1));
        $this->post("/hq/pilots/{$pilot->id}/end")->assertSessionHas('success');
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/pilot')->assertJsonPath('pilot', null);
    }

    public function test_a_pilot_needs_a_pilot_batch_and_enough_questions_for_two_checks(): void
    {
        $hq = User::factory()->hqAdmin()->create();
        $pilot = app(Pilots::class)->create(['name' => 'Empty', 'exam_id' => $this->units['Physics']->subject->exam_id], $hq);
        $this->actingAs($hq)->post("/hq/pilots/{$pilot->id}/start")->assertSessionHasErrors('pilot');
        app(Pilots::class)->setBatches($pilot, [$this->batch->id => 'pilot']);
        AppSetting::put('tests.plan', ['mini_mock' => ['scale' => 0.6]]); // more than half the bank each: no room for a second check
        $this->post("/hq/pilots/{$pilot->id}/start")->assertSessionHasErrors('pilot');
        $this->assertSame('draft', $pilot->fresh()->status);
        $this->actingAs($this->lecturer)->get('/hq/pilots')->assertForbidden();
        $this->assertSame(0, BatchStudent::query()->count());
    }
}
