<?php

namespace Tests\Feature\Exams;

use App\Models\PlanTask;
use App\Models\User;
use App\Services\Learning\Planner;
use App\Services\Learning\Tips;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 14D: the real exam date, the HQ-approved exam-day checklist and the final seven days. */
class ExamChecklistTest extends TestCase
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

    private function approveNeet(string $date = '2027-05-02', ?callable $edit = null): void
    {
        $page = $this->actingAs($this->hq)->get('/hq/exam-checklist')->assertOk();
        $neet = collect($page->viewData('page')['props']['exams'])->firstWhere('code', 'neet-ug');
        $draft = $neet['draft'];
        $this->assertStringContainsString('NTA', $draft['source']); // first draft comes from the bulletin summary
        $draft['date'] = $date;
        if ($edit) {
            $draft = $edit($draft);
        }
        $this->put('/hq/exam-checklist/neet-ug', $draft)->assertSessionHasNoErrors();
        $this->post('/hq/exam-checklist/neet-ug/approve')->assertSessionHasNoErrors();
    }

    public function test_students_see_the_checklist_only_after_hq_approves_it(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/exam-checklist')->assertOk()->assertJsonPath('date', null)->assertJsonPath('groups', []);

        // A draft without a date cannot be approved; a lecturer cannot reach the page.
        $this->actingAs($this->hq)->post('/hq/exam-checklist/neet-ug/approve')->assertSessionHasErrors('date');
        $this->actingAs($this->lecturer)->get('/hq/exam-checklist')->assertForbidden();
        $this->approveNeet();

        Sanctum::actingAs($asha, ['study']);
        $r = $this->getJson('/api/v1/exam-checklist')->assertOk()->assertJsonPath('exam.code', 'neet-ug')
            ->assertJsonPath('final_week', false)->assertJsonPath('reporting', '13:30');
        $this->assertSame(139, $r->json('days_left')); // 14 Dec 2026 → 2 May 2027
        $item = $r->json('groups.1.items.0');
        $this->assertSame('documents', $r->json('groups.1.group'));
        $this->postJson('/api/v1/exam-checklist/tick', ['exam' => 'neet-ug', 'item' => $item['id'], 'ticked' => true])->assertOk()->assertJsonPath('groups.1.items.0.ticked', true);
        $this->postJson('/api/v1/exam-checklist/tick', ['exam' => 'neet-ug', 'item' => 'documents-nope', 'ticked' => true])->assertStatus(422);
        $this->postJson('/api/v1/exam-checklist/tick', ['exam' => 'jee-main', 'item' => $item['id'], 'ticked' => true])->assertNotFound();

        // HQ edits a line: students keep the approved copy until it is approved again, then that line comes back unticked.
        $this->approveNeet(edit: function ($d) {
            $d['items']['documents'][0] = 'Printed admit card, with the photo pasted and signed.';

            return $d;
        });
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/exam-checklist')->assertJsonPath('groups.1.items.0.ticked', false)
            ->assertJsonPath('groups.1.items.0.text', 'Printed admit card, with the photo pasted and signed.');
    }

    public function test_the_last_seven_days_are_revision_only_with_gargi_alongside(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $planner = app(Planner::class);
        $start = CarbonImmutable::parse('2027-04-26', 'Asia/Kolkata');
        $planner->day($asha, $start);
        $done = PlanTask::query()->where('student_id', $asha->id)->where('kind', 'practice')->orderBy('id')->first();
        $done->update(['status' => 'done', 'done_at' => now()]);
        $this->assertTrue(PlanTask::query()->where('student_id', $asha->id)->where('kind', 'lesson')->where('status', 'planned')->where('day', '>=', '2027-04-27')->exists());

        $this->approveNeet('2027-05-02');
        $today = CarbonImmutable::parse('2027-04-27', 'Asia/Kolkata'); // five days to go
        $day = $planner->day($asha, $today);
        $this->assertSame(__('final_week.note', ['days' => 5, 'exam' => 'NEET UG']), $day['note']);

        $ahead = PlanTask::query()->where('student_id', $asha->id)->where('status', 'planned')->where('day', '>=', '2027-04-27')->get();
        $this->assertFalse($ahead->contains('kind', 'lesson')); // no new chapters
        $this->assertSame([$done->unit_id], $ahead->whereIn('kind', ['practice', 'revise', 'recap'])->pluck('unit_id')->unique()->values()->all());
        $this->assertFalse($ahead->contains(fn ($t) => $t->day->toDateString() >= '2027-05-02')); // nothing on the exam day
        $recap = $ahead->firstWhere('kind', 'recap');
        $this->assertSame($done->unit_id, $recap->unit_id);
        $this->assertSame(['2027-04-27', '2027-04-29'], $ahead->where('kind', 'test')->map(fn ($t) => $t->day->toDateString())->sort()->values()->all());
        $this->assertSame('2027-05-01', $ahead->firstWhere('kind', 'checklist')->day->toDateString());
        $planner->day($asha, $today); // runs every day without adding twice
        $this->assertSame($ahead->count(), PlanTask::query()->where('student_id', $asha->id)->where('status', 'planned')->where('day', '>=', '2027-04-27')->count());

        // A recap opens as a revision sitting.
        Sanctum::actingAs($asha, ['study']);
        $this->postJson('/api/v1/practice/sessions', ['kind' => 'revise', 'plan_task_id' => $recap->id])->assertSuccessful()->assertJsonPath('session.kind', 'revise');

        // Gargi: the final-week morning line, the eve, the exam morning and the night after.
        $tips = app(Tips::class);
        $this->assertSame(__('final_week.morning', ['days' => 5, 'exam' => 'NEET UG']), $tips->build($asha, 'morning', $today)->lines[0]);
        $this->assertContains(__('final_week.eve', ['exam' => 'NEET UG']), $tips->build($asha, 'night', CarbonImmutable::parse('2027-05-01', 'Asia/Kolkata'))->lines);
        $this->assertSame(__('final_week.exam_morning', ['exam' => 'NEET UG', 'time' => '1:30 pm']), $tips->build($asha, 'morning', CarbonImmutable::parse('2027-05-02', 'Asia/Kolkata'))->lines[0]);
        $this->assertContains(__('final_week.exam_night', ['exam' => 'NEET UG']), $tips->build($asha, 'night', CarbonImmutable::parse('2027-05-02', 'Asia/Kolkata'))->lines);
    }
}
