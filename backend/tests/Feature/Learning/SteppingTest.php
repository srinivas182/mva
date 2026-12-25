<?php

namespace Tests\Feature\Learning;

use App\Models\Exam;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\QuestionTemplate;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Services\Content\Templates;
use App\Services\Learning\Practice;
use App\Services\Learning\Tests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

class SteppingTest extends TestCase
{
    use BuildsCollege, RefreshDatabase;

    private Student $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->ravi = $this->student('+919800000021', 'Ravi');
        StudentProfile::query()->updateOrCreate(['student_id' => $this->ravi->id], ['exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027,
            'daily_minutes' => 60, 'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'onboarded_at' => now()]);
    }

    private function sitting(int $level): PracticeSession
    {
        return PracticeSession::create(['student_id' => $this->ravi->id, 'unit_id' => $this->units['Physics']->id, 'kind' => 'practice',
            'size' => 15, 'level' => $level, 'level_start' => $level, 'level_best' => $level, 'status' => 'active']);
    }

    private function answer(PracticeSession $s, bool $right): array
    {
        $step = app(Practice::class)->step($s->fresh());

        return [$step['question'], app(Practice::class)->answer($s->fresh(), ['question_id' => $step['question']['id'], 'answer' => $right ? 'A' : 'B'])];
    }

    public function test_a_wrong_answer_brings_a_step_back_then_the_same_idea_again(): void
    {
        $s = $this->sitting(3);
        [$missed, $r] = $this->answer($s, false);
        $this->assertSame(3, $missed['level']);
        $this->assertStringContainsString('one step back', strtolower($r['result']['cheer'] ?? $r['cheer'] ?? json_encode($r)));
        $s->refresh();
        $this->assertCount(2, $s->steps['easier']);
        $this->assertNotNull($s->steps['back']);
        $this->assertSame(18, $s->size); // the sitting grows by the stepping stones

        $this->assertSame(['asked' => 1, 'total' => 15], array_intersect_key(app(Practice::class)->step($s->fresh())['progress'], ['asked' => 0, 'total' => 0])); // a side step: the count stays
        [$q1] = $this->answer($s, true);
        $this->assertSame('easier', $q1['step']);
        $this->assertLessThan(3, $q1['level']);
        [$q2] = $this->answer($s, true);
        $this->assertSame('easier', $q2['step']);
        $this->assertSame(3, $s->fresh()->level); // stepping stones never move the level

        [$back, $r] = $this->answer($s, true);
        $this->assertSame(['back', 3], [$back['step'], $back['level']]);
        $this->assertNotSame($missed['id'], $back['id']);
        $this->assertStringContainsString('That idea is yours', json_encode($r));
        $this->assertNull($s->fresh()->steps);
    }

    public function test_a_template_question_comes_back_with_fresh_numbers(): void
    {
        $topic = $this->units['Physics']->topics()->first();
        $t = QuestionTemplate::create(['topic_id' => $topic->id, 'level' => 3, 'answer_type' => 'single', 'status' => 'approved', 'origin' => 'manual', 'body' => [
            'stem' => 'A stone is dropped from a height of {h} m. Taking g = {g} m/s², find its speed just before it hits the ground.',
            'variables' => [['name' => 'h', 'min' => 5, 'max' => 80, 'step' => 5], ['name' => 'g', 'choices' => [9.8, 10]]],
            'answer' => ['expr' => 'sqrt(2*g*h)', 'decimals' => 1, 'unit' => 'm/s'],
            'distractors' => [['expr' => '2*g*h', 'why_tempting' => 'No root'], ['expr' => 'sqrt(g*h)', 'why_tempting' => 'Dropped 2'], ['expr' => 'g*sqrt(h)', 'why_tempting' => 'Mix-up']],
            'hints' => ['u = 0'], 'solution' => ['v = {=sqrt(2*g*h):1} m/s'],
        ]]);
        Question::query()->where('topic_id', $topic->id)->where('level', 3)->delete();
        app(Templates::class)->generate($t, 1);
        $variant = Question::query()->where('template_id', $t->id)->sole();

        $s = $this->sitting(3);
        $s->update(['current_question_id' => $variant->id]);
        app(Practice::class)->answer($s->fresh(), ['question_id' => $variant->id, 'answer' => 'Z']);
        $back = Question::find($s->fresh()->steps['back']);
        $this->assertSame($t->id, $back->template_id);
        $this->assertNotSame($variant->id, $back->id);
        $this->assertNotSame($variant->stem, $back->stem);
    }

    public function test_question_type_map_states(): void
    {
        $topic = $this->units['Physics']->topics()->first();
        $p = $topic->patterns()->create(['code' => 'signs', 'name' => 'Sign convention', 'is_active' => true]);
        $topic->patterns()->create(['code' => 'maker', 'name' => 'Lens maker', 'is_active' => true]);
        Question::query()->where('topic_id', $topic->id)->update(['pattern_id' => $p->id]);
        $practice = app(Practice::class);
        $this->assertSame('to_meet', $practice->typeState($this->ravi, $this->units['Physics']->id, $p->id));
        $s = $this->sitting(3);
        $this->answer($s, false);
        $this->assertSame('met', $practice->typeState($this->ravi, $this->units['Physics']->id, $p->id));
        for ($i = 0; $i < 5; $i++) {
            $this->answer($s, true);
        }
        $this->assertSame('mastered', $practice->typeState($this->ravi, $this->units['Physics']->id, $p->id));
        $types = collect($practice->examiner($this->ravi, $this->units['Physics'])['types'])->pluck('state', 'name');
        $this->assertSame(['mastered', 'to_meet'], [$types['Sign convention'], $types['Lens maker']]);
    }

    public function test_a_short_chapter_pool_is_filled_with_fresh_variants_never_repeats(): void
    {
        $exam = Exam::query()->where('code', 'neet-ug')->sole();
        $tests = app(Tests::class);
        $first = $tests->start($this->ravi, 'chapter', $exam, $this->units['Physics']);
        $tests->submit($first, []);
        $firstIds = collect($first->paper['sections'])->flatMap(fn ($x) => $x['question_ids'])->all();
        $this->assertCount(15, $firstIds);

        QuestionTemplate::create(['topic_id' => $this->units['Physics']->topics()->first()->id, 'level' => 3, 'answer_type' => 'single', 'status' => 'approved', 'origin' => 'manual', 'body' => [
            'stem' => 'A stone is dropped from a height of {h} m. Taking g = {g} m/s², find its speed just before it hits the ground.',
            'variables' => [['name' => 'h', 'min' => 5, 'max' => 80, 'step' => 5], ['name' => 'g', 'choices' => [9.8, 10]]],
            'answer' => ['expr' => 'sqrt(2*g*h)', 'decimals' => 1, 'unit' => 'm/s'],
            'distractors' => [['expr' => '2*g*h', 'why_tempting' => 'No root'], ['expr' => 'sqrt(g*h)', 'why_tempting' => 'Dropped 2'], ['expr' => 'g*sqrt(h)', 'why_tempting' => 'Mix-up']],
            'hints' => ['u = 0'], 'solution' => ['v = {=sqrt(2*g*h):1} m/s'],
        ]]);
        $second = $tests->start($this->ravi, 'chapter', $exam, $this->units['Physics'], null, true);
        $secondIds = collect($second->paper['sections'])->flatMap(fn ($x) => $x['question_ids'])->all();
        $this->assertSame([], array_values(array_intersect($firstIds, $secondIds)));
        $this->assertNotEmpty($secondIds);
        $this->assertTrue(Question::query()->whereIn('id', $secondIds)->whereNotNull('template_id')->exists());
    }
}
