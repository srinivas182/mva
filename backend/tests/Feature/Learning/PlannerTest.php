<?php

namespace Tests\Feature\Learning;

use App\Models\Diagnostic;
use App\Models\Exam;
use App\Models\PlanTask;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Learning\Planner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlannerTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    /** @var array<string, Unit> */
    private array $units = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'Asia/Kolkata'));
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi']);
        Sanctum::actingAs($this->student, ['study']);
    }

    private function profile(string $choice, int $minutes = 60): void
    {
        StudentProfile::create([
            'student_id' => $this->student->id, 'exam_choice' => $choice, 'class_level' => 'class_12', 'exam_year' => 2027,
            'daily_minutes' => $minutes, 'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00',
            'notifications_ok' => true, 'onboarded_at' => now(),
        ]);
    }

    /** NEET: Physics (Optics, Mechanics, Waves) and Biology (Cell, Genetics). JEE: Physics (Optics, Electrostatics) and Maths (Calculus). */
    private function syllabus(): void
    {
        $tree = [
            'neet-ug' => ['Physics' => ['Optics', 'Mechanics', 'Waves'], 'Biology' => ['Cell', 'Genetics']],
            'jee-main' => ['Physics' => ['Ray Optics', 'Electrostatics'], 'Mathematics' => ['Calculus']],
        ];
        foreach ($tree as $code => $subjects) {
            $exam = Exam::create(['code' => $code, 'name' => strtoupper($code)]);
            $pos = 1;
            foreach ($subjects as $name => $titles) {
                $subject = Subject::create(['exam_id' => $exam->id, 'name' => $name, 'position' => $pos++]);
                foreach ($titles as $i => $title) {
                    $this->units["{$code}:{$title}"] = Unit::create(['subject_id' => $subject->id, 'label' => 'Unit '.($i + 1), 'title' => $title, 'position' => $i]);
                }
            }
        }
        // The same chapter written slightly differently in the two syllabuses is still one chapter.
        $this->units['jee-main:Ray Optics']->update(['title' => 'Optics']);
    }

    private function map(string $track, array $states): void
    {
        $exam = Exam::where('code', $track === 'neet' ? 'neet-ug' : 'jee-main')->first();
        $subjects = [];
        foreach ($states as $key => $state) {
            $unit = $this->units[$key];
            $subjects[$unit->subject->name]['subject'] = $unit->subject->name;
            $subjects[$unit->subject->name]['units'][] = ['unit_id' => $unit->id, 'title' => $unit->title, 'state' => $state];
        }
        Diagnostic::create([
            'student_id' => $this->student->id, 'track' => $track, 'exam_id' => $exam->id, 'status' => 'completed', 'plan' => [],
            'result' => ['subjects' => array_values($subjects)], 'completed_at' => now(),
        ]);
    }

    public function test_first_plan_starts_with_close_chapters_interleaves_subjects_and_respects_daily_time(): void
    {
        $this->syllabus();
        $this->profile('neet', 60);
        $this->map('neet', ['neet-ug:Optics' => 'strong', 'neet-ug:Mechanics' => 'new', 'neet-ug:Waves' => 'building', 'neet-ug:Cell' => 'building', 'neet-ug:Genetics' => 'new']);

        $today = $this->getJson('/api/v1/plan/today')->assertOk()->assertJson(['date' => '2026-12-14', 'note' => null])->json();

        // Day 1: Waves (Physics, building) at level 2, then the Cell lesson (Biology, building) fills the hour.
        $this->assertSame(['lesson:Waves', 'practice:Waves', 'lesson:Cell'], collect($today['tasks'])->map(fn ($t) => $t['kind'].':'.$t['title'])->all());
        $this->assertSame(2, $today['tasks'][1]['level']);
        $this->assertSame(44, $today['minutes']['planned']);
        $this->assertStringContainsString('Today: Waves', $today['focus']);

        $week = collect($this->getJson('/api/v1/plan/week')->assertOk()->json('days'));
        $order = $week->flatMap(fn ($d) => collect($d['tasks'])->where('kind', 'practice')->pluck('title'))->values()->all();
        $this->assertSame(['Waves', 'Cell', 'Mechanics', 'Genetics', 'Optics'], $order); // building first, subjects take turns, strong last

        // Strong chapter: practice only, starting at level 3. New chapter starts at level 1.
        $tasks = PlanTask::all();
        $this->assertFalse($tasks->contains(fn ($t) => $t->title === 'Optics' && $t->kind === 'lesson'));
        $this->assertSame(3, $tasks->firstWhere(fn ($t) => $t->title === 'Optics' && $t->kind === 'practice')->level);
        $this->assertSame(1, $tasks->firstWhere(fn ($t) => $t->title === 'Mechanics' && $t->kind === 'practice')->level);

        // Revision comes back 3 days after practice.
        $practice = $tasks->firstWhere(fn ($t) => $t->title === 'Waves' && $t->kind === 'practice');
        $revise = $tasks->firstWhere(fn ($t) => $t->title === 'Waves' && $t->kind === 'revise');
        $this->assertSame($practice->day->addDays(3)->toDateString(), $revise->day->toDateString());

        // No day holds more than the student's 60 minutes when the plan is built.
        $this->assertTrue($tasks->groupBy(fn ($t) => $t->day->toDateString())->every(fn ($d) => $d->sum('minutes') <= 60));

        // Learn tab: every chapter by subject in syllabus order, with its state and no scores.
        $subjects = $this->getJson('/api/v1/plan/chapters')->assertOk()->json('subjects');
        $this->assertSame(['Physics', 'Biology'], array_column($subjects, 'subject'));
        $this->assertSame(['Optics' => 'strong', 'Mechanics' => 'new', 'Waves' => 'building'], collect($subjects[0]['chapters'])->pluck('state', 'title')->all());
        $this->assertArrayNotHasKey('score', $subjects[0]['chapters'][0]);

        // Opening the app again does not duplicate anything.
        $this->getJson('/api/v1/plan/today')->assertOk();
        $this->assertSame($tasks->count(), PlanTask::count());
    }

    public function test_neet_and_jee_share_a_physics_chapter_once(): void
    {
        $this->syllabus();
        $this->profile('both', 120);
        $this->map('neet', ['neet-ug:Optics' => 'building']);
        $this->map('jee', ['jee-main:Ray Optics' => 'new']);

        $this->getJson('/api/v1/plan/today')->assertOk();
        $optics = PlanTask::where('title', 'Optics')->where('kind', 'practice')->get();
        $this->assertCount(1, $optics);
        $this->assertSame(['neet', 'jee'], $optics->first()->tracks);
        $this->assertSame(2, $optics->first()->level); // the stronger state of the two maps wins: building
        $this->assertTrue(PlanTask::where('title', 'Calculus')->exists());
        $this->assertTrue(PlanTask::where('title', 'Genetics')->exists());
    }

    public function test_missed_days_are_spread_over_the_next_three_days_with_a_kind_note(): void
    {
        $this->syllabus();
        $this->profile('neet', 60);
        $this->map('neet', ['neet-ug:Waves' => 'building', 'neet-ug:Cell' => 'building']);
        $this->getJson('/api/v1/plan/today')->assertOk();
        $first = PlanTask::whereDate('day', '2026-12-14')->get();
        $second = PlanTask::whereDate('day', '2026-12-15')->get();
        $missed = $first->count() + $second->count();

        // The student is away for two days.
        $this->travelTo(CarbonImmutable::parse('2026-12-16 07:00', 'Asia/Kolkata'));
        $today = $this->getJson('/api/v1/plan/today')->assertOk()->json();

        $this->assertStringContainsString("spread {$missed} tasks", $today['note']);
        $this->assertStringNotContainsString('fail', strtolower($today['note']));
        $this->assertSame(0, PlanTask::whereDate('day', '<', '2026-12-16')->where('status', 'planned')->count());
        $moved = PlanTask::whereNotNull('moved_from')->get();
        $this->assertCount($missed, $moved);
        $this->assertTrue($moved->every(fn ($t) => $t->day->toDateString() >= '2026-12-16'));
        $this->assertSame('2026-12-14', $moved->firstWhere('id', $first->first()->id)->moved_from->toDateString());
        // No day is pushed over 125% of the student's daily time by moved work.
        $this->assertTrue(PlanTask::get()->groupBy(fn ($t) => $t->day->toDateString())->every(fn ($d) => $d->sum('minutes') <= 75));
        $this->assertNotEmpty(collect($today['tasks'])->whereNotNull('moved_from'));

        // The next day there is nothing more to move, so no note.
        $this->travelTo(CarbonImmutable::parse('2026-12-17 07:00', 'Asia/Kolkata'));
        PlanTask::whereDate('day', '2026-12-16')->update(['status' => 'done', 'done_at' => now()]);
        $this->assertNull($this->getJson('/api/v1/plan/today')->json('note'));
    }

    public function test_marking_tasks_done_cheers_and_only_your_own_tasks(): void
    {
        $this->syllabus();
        $this->profile('neet', 60);
        $this->map('neet', ['neet-ug:Waves' => 'building']);
        $tasks = collect($this->getJson('/api/v1/plan/today')->json('tasks'));

        $after = null;
        foreach ($tasks as $t) {
            $after = $this->postJson("/api/v1/plan/tasks/{$t['id']}/done")->assertOk()->json();
        }
        $this->assertSame($after['minutes']['planned'], $after['minutes']['done']);
        $this->assertStringContainsString('real progress', $after['note']);
        $this->assertSame($after['minutes']['done'], collect($after['week'])->last()['done']);

        $other = Student::create(['phone' => '+919876500000', 'consent_state' => 'granted']);
        Sanctum::actingAs($other, ['study']);
        $this->postJson("/api/v1/plan/tasks/{$tasks->first()['id']}/done")->assertNotFound();
    }

    public function test_plan_needs_consent_and_works_before_any_check(): void
    {
        $this->student->update(['consent_state' => 'parent_pending']);
        $this->getJson('/api/v1/plan/today')->assertForbidden();
        $this->student->update(['consent_state' => 'granted']);

        // Teachers have not approved a check yet: the plan still starts, in syllabus order.
        $this->syllabus();
        $this->profile('neet', 60);
        $today = $this->getJson('/api/v1/plan/today')->assertOk()->json();
        $this->assertSame('Optics', $today['tasks'][0]['title']);
        $this->assertSame(1, PlanTask::where('kind', 'practice')->where('title', 'Optics')->value('level'));
    }

    public function test_hq_sets_planner_rules(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->get('/hq/planner')->assertOk()->assertInertia(fn ($p) => $p->component('hq/planner/index')->where('rules.spread_days', 3));
        $rules = ['spread_days' => 9, 'max_overload_pct' => 125, 'horizon_days' => 14, 'lesson_minutes' => 12, 'practice_minutes' => 20, 'revise_minutes' => 10, 'revise_after_days' => 3];
        $this->actingAs($admin)->post('/hq/planner', $rules)->assertSessionHasErrors('spread_days');
        $this->actingAs($admin)->post('/hq/planner', ['spread_days' => 2] + $rules)->assertSessionHasNoErrors();
        $this->assertSame(2, app(Planner::class)->rules()['spread_days']);

        $this->actingAs(User::factory()->create())->get('/hq/planner')->assertForbidden();
    }
}
