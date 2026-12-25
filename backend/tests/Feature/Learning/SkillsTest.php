<?php

namespace Tests\Feature\Learning;

use App\Models\CollegeTarget;
use App\Models\Exam;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\Learning\Skills;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

class SkillsTest extends TestCase
{
    use BuildsCollege, RefreshDatabase;

    private Student $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->ravi = $this->student('+919800000011', 'Ravi');
        StudentProfile::query()->updateOrCreate(['student_id' => $this->ravi->id], ['exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027,
            'daily_minutes' => 60, 'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'onboarded_at' => now()]);
    }

    private function physics(): Collection
    {
        return Question::query()->whereHas('topic', fn ($t) => $t->where('unit_id', $this->units['Physics']->id))->orderBy('level')->get();
    }

    private function practise(Collection $questions, callable $right): void
    {
        $unit = $this->units['Physics']->id;
        $s = PracticeSession::create(['student_id' => $this->ravi->id, 'unit_id' => $unit, 'kind' => 'practice', 'size' => 50, 'level' => 2, 'status' => 'active']);
        foreach ($questions->values() as $i => $q) {
            PracticeAttempt::create(['practice_session_id' => $s->id, 'student_id' => $this->ravi->id, 'unit_id' => $unit, 'question_id' => $q->id,
                'level' => $q->level, 'answer' => ['A'], 'correct' => $right($q, $i), 'seconds' => 30]);
        }
    }

    private function neet(): array
    {
        return app(Skills::class)->forExam($this->ravi, Exam::query()->where('code', 'neet-ug')->sole());
    }

    private function chapter(array $exam, string $subject): array
    {
        return collect($exam['chapters'])->firstWhere('subject', $subject);
    }

    public function test_skill_rises_with_right_answers_at_higher_levels_and_dips_with_mistakes(): void
    {
        $this->assertSame(0, $this->chapter($this->neet(), 'Physics')['score']);
        $this->practise($this->physics()->where('level', '<=', 2), fn () => true);
        $low = $this->chapter($this->neet(), 'Physics')['score'];
        $this->assertGreaterThan(0, $low);

        $this->practise($this->physics()->where('level', '>=', 4), fn () => true);
        $high = $this->chapter($this->neet(), 'Physics')['score'];
        $this->assertGreaterThan($low, $high); // right answers at higher levels lift it more

        $this->practise($this->physics()->where('level', 3), fn () => false);
        $after = $this->chapter($this->neet(), 'Physics')['score'];
        $this->assertLessThan($high, $after);
        $this->assertGreaterThan($high - 25, $after); // a dip, not a collapse
        $this->assertLessThanOrEqual(100, $after);
        $this->assertSame(0, $this->chapter($this->neet(), 'Chemistry')['score']); // other chapters untouched
    }

    public function test_readiness_weights_chapters_by_marks_and_the_range_narrows_with_mocks(): void
    {
        $this->practise($this->physics(), fn ($q) => $q->level <= 3);
        $neet = $this->neet();
        $physics = $this->chapter($neet, 'Physics');
        $this->assertSame(720, $neet['exam']['max']);
        $this->assertSame(180.0, $physics['marks']); // 45 questions × 4 marks, one chapter in the subject
        $this->assertSame((int) round($physics['score'] * 180 / 720), $neet['readiness']);
        $this->assertSame('readiness', $neet['predicted']['basis']);
        $wide = $neet['predicted']['high'] - $neet['predicted']['low'];

        $exam = Exam::query()->where('code', 'neet-ug')->sole();
        foreach ([500, 520, 540] as $score) {
            TestAttempt::create(['student_id' => $this->ravi->id, 'exam_id' => $exam->id, 'kind' => 'mock', 'title' => 'Mock', 'paper' => [], 'minutes' => 180,
                'started_at' => now()->subHours(4), 'deadline_at' => now()->subHour(), 'submitted_at' => now()->subHours(1), 'status' => 'submitted', 'score' => $score, 'max_score' => 720]);
        }
        $p = $this->neet()['predicted'];
        $this->assertSame(['mocks', 3], [$p['basis'], $p['mocks']]);
        $this->assertLessThan($wide, $p['high'] - $p['low']);
        $this->assertLessThan(520, $p['low'] + 1);
    }

    public function test_focus_here_next_names_the_question_type_with_recent_misses(): void
    {
        $topic = $this->units['Physics']->topics()->first();
        $signs = $topic->patterns()->create(['code' => 'signs', 'name' => 'Sign-convention problems', 'is_active' => true]);
        $topic->patterns()->create(['code' => 'maker', 'name' => 'Lens maker problems', 'is_active' => true]);
        $qs = $this->physics()->take(5);
        Question::query()->whereIn('id', $qs->pluck('id'))->update(['pattern_id' => $signs->id]);
        $this->practise($qs->fresh(), fn ($q, $i) => $i < 2);

        $c = $this->chapter($this->neet(), 'Physics');
        $this->assertSame(['kind' => 'misses', 'pattern' => 'Sign-convention problems', 'wrong' => 3, 'of' => 5], $c['focus']);
        $this->assertSame([1, 2], [$c['patterns_met'], $c['patterns']]);
        $this->assertStringContainsString('Sign-convention problems in Physics 1. 3 of your last 5 were wrong', Skills::focusLine($c['focus'], 'Physics 1'));
    }

    public function test_dream_college_goal_shows_the_distance_in_plain_words(): void
    {
        $exam = Exam::query()->where('code', 'neet-ug')->sole();
        $target = CollegeTarget::create(['exam_id' => $exam->id, 'name' => 'Govt MBBS, Karnataka state quota', 'category' => 'General',
            'closing_score' => 600, 'year' => 2026, 'source_url' => 'https://cetonline.karnataka.gov.in/kea/', 'active' => true]);
        $this->practise($this->physics(), fn ($q) => $q->level <= 4);
        Sanctum::actingAs($this->ravi, ['study']);

        $this->getJson('/api/v1/skills')->assertOk()->assertJsonPath('targets.0.name', 'Govt MBBS, Karnataka state quota')->assertJsonPath('target_id', null);
        $this->postJson('/api/v1/skills/goal', ['target_id' => 999])->assertStatus(422);
        $this->postJson('/api/v1/skills/goal', ['target_id' => $target->id])->assertOk();
        $r = $this->getJson('/api/v1/skills')->assertOk()->json('exams.0');
        $this->assertSame('Govt MBBS, Karnataka state quota', $r['goal']['target']['name']);
        $this->assertSame(600 - $r['predicted']['high'], $r['goal']['gap_low']);
        $this->assertFalse($r['goal']['reached']);
        $this->assertCount(2, $r['goal']['best_chapters']);
        $this->assertSame('Biology', collect($r['chapters'])->sortByDesc('marks')->first()['subject']); // 90 questions: the most marks

        // HQ adds goals with the official page only.
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post('/hq/targets', ['exam_id' => $exam->id, 'name' => 'AIIMS', 'category' => 'General', 'closing_score' => 700, 'year' => 2026, 'source_url' => 'not a url'])
            ->assertSessionHasErrors('source_url');
        $this->get('/hq/targets')->assertOk()->assertInertia(fn ($p) => $p->component('hq/targets/index')->has('targets', 1));
    }
}
