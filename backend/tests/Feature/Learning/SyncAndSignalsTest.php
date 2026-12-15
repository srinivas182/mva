<?php

namespace Tests\Feature\Learning;

use App\Models\ContentReport;
use App\Models\Exam;
use App\Models\ModelAsset;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Contributions\AnswerSignals;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoPracticeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 13D: offline packs take fixes, 3D reports carry the view, answer signals and fix reach. */
class SyncAndSignalsTest extends TestCase
{
    use RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'Asia/Kolkata'));
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $physics = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $this->unit = Unit::create(['subject_id' => $physics->id, 'label' => 'Unit 9', 'title' => 'Ray optics and optical instruments', 'position' => 9]);
        (new DemoPracticeSeeder)->run();
    }

    private function student(string $phone): Student
    {
        $s = Student::create(['phone' => $phone, 'consent_state' => 'granted', 'name' => 'Student']);
        StudentProfile::create([
            'student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now(),
        ]);
        Sanctum::actingAs($s, ['study']);

        return $s;
    }

    public function test_a_pack_on_the_phone_gets_fixes_loses_hidden_questions_and_gains_new_ones(): void
    {
        $this->student('+919800000001');
        $pack = $this->getJson("/api/v1/units/{$this->unit->id}/practice-pack")->assertOk()->json();
        $ids = collect($pack['questions'])->pluck('id');
        $savedAt = now()->toIso8601String();

        $this->travel(2)->hours();
        $fixed = Question::find($ids[0]);
        $fixed->update(['hints' => ['A clearer first hint']]);
        Question::find($ids[1])->update(['paused' => true]); // hidden after reports
        $keep = $ids->slice(2)->values();

        $out = $this->postJson("/api/v1/units/{$this->unit->id}/practice-pack/changes", ['ids' => $ids->all(), 'since' => $savedAt])->assertOk()->json();
        $this->assertSame([$ids[0]], collect($out['replace'])->pluck('id')->all());
        $this->assertSame('A clearer first hint', $out['replace'][0]['hint_texts'][0]);
        $this->assertSame([$ids[1]], $out['remove']);
        $this->assertSame([], $out['add']);
        $this->assertNotSame($pack['version'], $out['version']);

        // A phone missing some questions gets them added; nothing changed means an empty answer.
        $out = $this->postJson("/api/v1/units/{$this->unit->id}/practice-pack/changes", ['ids' => $keep->all(), 'since' => now()->toIso8601String()])->json();
        $this->assertSame([$ids[0]], collect($out['add'])->pluck('id')->all());
        $this->assertSame([[], []], [$out['replace'], $out['remove']]);
        $this->postJson("/api/v1/units/{$this->unit->id}/practice-pack/changes", ['since' => $savedAt])->assertUnprocessable();
    }

    public function test_a_3d_report_keeps_the_students_view_and_picture_for_the_expert(): void
    {
        $model = ModelAsset::create(['name' => 'Convex lens', 'subject' => 'Physics', 'source' => 'cgtrader_ai', 'original_path' => 'm.glb', 'status' => 'approved']);
        $this->student('+919800000001');
        $jpeg = 'data:image/jpeg;base64,'.base64_encode("\xFF\xD8\xFF\xE0 small jpeg");
        $this->postJson('/api/v1/reports', [
            'kind' => 'model', 'id' => $model->id, 'reason' => 'model_wrong', 'note' => 'The lens is too thick',
            'view' => ['camera' => [1.23456, 2, 3], 'target' => [0, 0, 0], 't' => 4.567], 'snapshot' => $jpeg,
        ])->assertOk();
        $report = ContentReport::query()->sole();
        $this->assertEquals(['camera' => [1.235, 2.0, 3.0], 'target' => [0.0, 0.0, 0.0], 't' => 4.57], $report->detail['view']);
        Storage::disk('local')->assertExists($report->detail['snapshot']);

        // Not a JPEG: the report is kept without the picture.
        $this->student('+919800000002');
        $this->postJson('/api/v1/reports', ['kind' => 'model', 'id' => $model->id, 'reason' => 'model_wrong', 'snapshot' => base64_encode('<svg/>'),
            'view' => ['camera' => [1, 2, 3], 'target' => [0, 0, 0]]])->assertOk();
        $this->assertArrayNotHasKey('snapshot', ContentReport::query()->latest('id')->first()->detail);

        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->get('/hq/reports')->assertOk()->assertInertia(fn ($p) => $p->component('hq/reports/index')
            ->where('items.0.views.0.t', 4.57)->has('items.0.views', 2)->has('signals'));
        $this->get("/hq/reports/snapshots/{$report->id}")->assertOk();
        $this->actingAs(User::factory()->create())->get("/hq/reports/snapshots/{$report->id}")->assertForbidden();
    }

    public function test_answer_signals_and_how_many_students_a_fix_reached(): void
    {
        $q = Question::query()->orderBy('id')->first();
        $q->update(['level' => 1]);
        $session = PracticeSession::create(['student_id' => $this->student('+919800000009')->id, 'unit_id' => $this->unit->id, 'kind' => 'practice', 'size' => 40, 'level_start' => 1, 'level' => 1, 'level_best' => 1]);
        $wrong = collect($q->options)->firstWhere('is_correct', false)['label'];
        for ($i = 0; $i < 30; $i++) {
            $s = Student::create(['phone' => '+91980000'.str_pad((string) (100 + $i), 4, '0', STR_PAD_LEFT), 'consent_state' => 'granted']);
            PracticeAttempt::create(['practice_session_id' => $session->id, 'student_id' => $s->id, 'question_id' => $q->id, 'unit_id' => $this->unit->id,
                'level' => 1, 'answer' => ['value' => $i < 4 ? 'X' : $wrong], 'skipped' => false, 'correct' => $i < 4, 'hints_used' => 0, 'seconds' => 40]);
        }
        $this->assertSame(1, app(AnswerSignals::class)->refresh());
        $kinds = collect($q->fresh()->signals['items'])->pluck('kind')->all();
        $this->assertSame(['common_wrong', 'too_hard'], $kinds);
        $this->artisan('mva:question-signals')->assertSuccessful();

        // A student who reported it hears how many students the fix has reached.
        $reporter = $this->student('+919800000777');
        $this->postJson('/api/v1/reports', ['kind' => 'question', 'id' => $q->id, 'reason' => 'wrong_answer'])->assertOk();
        $this->actingAs(User::factory()->hqAdmin()->create())->post("/hq/reports/question/{$q->id}", ['outcome' => 'fixed']);
        $this->travel(1)->hours();
        $later = Student::create(['phone' => '+919800000888', 'consent_state' => 'granted']);
        PracticeAttempt::create(['practice_session_id' => $session->id, 'student_id' => $later->id, 'question_id' => $q->id, 'unit_id' => $this->unit->id,
            'level' => 1, 'answer' => ['value' => $wrong], 'skipped' => false, 'correct' => false, 'hints_used' => 0, 'seconds' => 40]);
        Sanctum::actingAs($reporter, ['study']);
        $this->getJson('/api/v1/reports')->assertOk()->assertJsonPath('reports.0.reached', 1);
    }
}
