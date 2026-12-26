<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Learning\Tests;
use Database\Seeders\DemoAdvancedSeeder;
use Database\Seeders\ExamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 21B: JEE Advanced Paper 1 and Paper 2 mocks on the 2026 pattern, from demo questions with exact keys. */
class AdvancedMocksTest extends TestCase
{
    use RefreshDatabase;

    private Student $kiran;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ExamSeeder::class);
        $main = Exam::query()->where('code', 'jee-main')->sole();
        foreach ([['Physics', 'Ray optics and optical instruments'], ['Chemistry', 'Some basic concepts of chemistry'], ['Mathematics', 'Quadratic equations']] as $i => [$s, $u]) {
            $subject = Subject::create(['exam_id' => $main->id, 'name' => $s, 'position' => $i + 1]);
            Unit::create(['subject_id' => $subject->id, 'label' => 'Unit 1', 'title' => $u, 'position' => 1]);
        }
        $this->seed(DemoAdvancedSeeder::class);
        $this->kiran = Student::create(['phone' => '+919800000022', 'consent_state' => 'granted', 'name' => 'Kiran', 'birth_year' => 2008, 'birth_month' => 1]);
        StudentProfile::create(['student_id' => $this->kiran->id, 'exam_choice' => 'jee', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 90,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()]);
    }

    public function test_demo_questions_have_exact_well_formed_keys(): void
    {
        $qs = Question::query()->where('source', 'demo')->get();
        $this->assertSame(102, $qs->count()); // 34 per subject
        foreach ($qs as $q) {
            $right = collect($q->options ?? [])->where('is_correct', true)->count();
            match ($q->answer_type) {
                'single', 'match' => $this->assertSame(1, $right, $q->stem),
                'multiple' => $this->assertGreaterThanOrEqual(1, $right, $q->stem),
                default => $this->assertNotNull($q->numerical_answer, $q->stem),
            };
            if (in_array($q->answer_type, ['single', 'match'], true)) {
                $this->assertCount(4, collect($q->options)->pluck('text')->unique(), 'Options must differ: '.$q->stem);
            }
            if ($q->answer_type === 'match') {
                $this->assertCount(4, $q->lists['left']);
                $this->assertCount(5, $q->lists['right']);
            }
        }
        $this->assertSame(6, Question::query()->whereNotNull('passage_id')->distinct()->count('passage_id'));
    }

    public function test_a_jee_student_takes_paper_one_and_paper_two_without_a_repeat(): void
    {
        Sanctum::actingAs($this->kiran, ['study']);
        $adv = Exam::query()->where('code', 'jee-advanced')->sole();
        $hub = $this->getJson('/api/v1/tests')->assertOk()->json('exams');
        $kinds = collect($hub)->firstWhere('code', 'jee-advanced')['kinds'];
        $this->assertSame([['mini_mock', 1], ['mock', 1], ['mini_mock', 2], ['mock', 2]], collect($kinds)->map(fn ($k) => [$k['kind'], $k['paper']])->all());
        $this->assertTrue(collect($kinds)->every(fn ($k) => $k['ready']), json_encode($kinds));

        $p1 = $this->postJson('/api/v1/tests', ['kind' => 'mock', 'exam_id' => $adv->id, 'paper' => 1])->assertOk()->json('test');
        $this->assertSame('Full mock · JEE Advanced · Paper 1', $p1['title']);
        $this->assertCount(12, $p1['sections']);
        $this->assertSame(180, array_sum(array_map(fn ($s) => count($s['questions']) * $s['marking']['right'], $p1['sections'])));
        $this->assertSame('jee-advanced', $p1['sections'][1]['marking']['partial']);
        $this->assertNotEmpty($p1['sections'][3]['questions'][0]['lists']);
        $this->assertStringContainsString('ONE OR MORE', $p1['sections'][1]['instructions']);

        $p2 = $this->postJson('/api/v1/tests', ['kind' => 'mock', 'exam_id' => $adv->id, 'paper' => 2])->assertOk()->json('test');
        $this->assertSame('Full mock · JEE Advanced · Paper 2', $p2['title']);
        $this->assertSame(180, array_sum(array_map(fn ($s) => count($s['questions']) * $s['marking']['right'], $p2['sections'])));
        $stems = collect($p2['sections'])->filter(fn ($s) => str_contains($s['label'], 'question stems'))->flatMap(fn ($s) => $s['questions']);
        $this->assertCount(12, $stems);
        $this->assertTrue($stems->every(fn ($q) => ! empty($q['passage'])));
        // Two questions per passage, together.
        $this->assertSame([2], $stems->groupBy(fn ($q) => $q['passage']['id'])->map->count()->unique()->values()->all());

        $ids = fn ($p) => collect($p['sections'])->flatMap(fn ($s) => collect($s['questions'])->pluck('id'));
        $this->assertEmpty($ids($p1)->intersect($ids($p2)));
        // Asking again resumes the same paper.
        $this->assertSame($p1['id'], $this->postJson('/api/v1/tests', ['kind' => 'mock', 'exam_id' => $adv->id, 'paper' => 1])->json('test.id'));
    }

    public function test_hq_changes_a_paper_part_marking_for_a_new_year(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $page = $this->actingAs($admin)->get('/hq/tests')->assertOk()->viewData('page')['props']['blueprints'];
        $this->assertArrayHasKey('jee-advanced:1', $page);
        $this->assertSame('JEE Advanced · Paper 2', $page['jee-advanced:2']['name']);

        $bp = $page['jee-advanced:2'];
        $counts = array_map(fn ($s) => array_column($s['parts'], 'count'), $bp['sections']);
        $marking = array_map(fn ($s) => array_map(fn ($p) => ['right' => $p['marking']['right'], 'wrong' => $p['marking']['wrong'], 'partial' => ($p['marking']['partial'] ?? null) === 'jee-advanced'], $s['parts']), $bp['sections']);
        $marking[0][2]['wrong'] = -1; // say IIT adds −1 to Paper 2 numerical questions next year
        $this->actingAs($admin)->post('/hq/tests/blueprints/jee-advanced:2', ['minutes' => 180, 'marking' => ['right' => 4, 'wrong' => -1],
            'counts' => $counts, 'part_marking' => $marking])->assertSessionHasNoErrors();

        $tests = app(Tests::class);
        $adv = Exam::query()->where('code', 'jee-advanced')->sole();
        $this->assertSame(-1, $tests->blueprint($adv, 2)['sections'][0]['parts'][2]['marking']['wrong']);
        $this->assertSame(0, $tests->blueprint($adv, 2)['sections'][1]['parts'][2]['marking']['wrong']);
        $this->assertSame('jee-advanced', $tests->blueprint($adv, 2)['sections'][0]['parts'][1]['marking']['partial']);
        $this->assertSame(0, $tests->blueprint($adv, 1)['sections'][0]['parts'][2]['marking']['wrong']); // Paper 1 untouched
    }
}
