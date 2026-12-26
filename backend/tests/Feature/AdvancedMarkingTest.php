<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Services\Exams\Marking;
use Tests\TestCase;

/** Sprint 21A: JEE Advanced partial marking and the per-section marking engine. */
class AdvancedMarkingTest extends TestCase
{
    private function multi(array $correct): Question
    {
        return new Question(['answer_type' => 'multiple', 'options' => collect(['A', 'B', 'C', 'D'])
            ->map(fn ($l) => ['label' => $l, 'text' => $l, 'is_correct' => in_array($l, $correct, true)])->all()]);
    }

    public function test_iit_partial_marking_follows_the_official_rule(): void
    {
        $rule = ['right' => 4, 'wrong' => -1, 'blank' => 0, 'partial' => 'jee-advanced'];
        $all = $this->multi(['A', 'B', 'C', 'D']);
        $this->assertSame(4, Marking::score($all, ['A', 'B', 'C', 'D'], $rule)['marks']);
        $this->assertSame(3, Marking::score($all, ['A', 'B', 'C'], $rule)['marks']);
        $this->assertSame(2, Marking::score($all, ['A', 'B'], $rule)['marks']);
        $this->assertSame(1, Marking::score($all, ['D'], $rule)['marks']);

        $three = $this->multi(['A', 'B', 'C']);
        $this->assertSame(2, Marking::score($three, ['A', 'C'], $rule)['marks']);
        $this->assertSame(1, Marking::score($three, ['B'], $rule)['marks']);
        $this->assertSame(-1, Marking::score($three, ['A', 'B', 'D'], $rule)['marks']);

        $two = $this->multi(['B', 'D']);
        $this->assertSame(1, Marking::score($two, ['D'], $rule)['marks']);
        $this->assertTrue(Marking::score($two, ['D'], $rule)['partial']);
        $this->assertSame(4, Marking::score($two, ['D', 'B'], $rule)['marks']);

        $one = $this->multi(['C']);
        $this->assertSame(4, Marking::score($one, ['C'], $rule)['marks']);
        $this->assertSame(-1, Marking::score($one, ['C', 'A'], $rule)['marks']);
        $this->assertSame(0, Marking::score($one, [], $rule)['marks']);
        $this->assertNull(Marking::score($one, null, $rule)['correct']);
    }

    public function test_without_a_partial_rule_one_or_more_is_all_or_nothing(): void
    {
        $q = $this->multi(['A', 'B']);
        $this->assertSame(-1, Marking::score($q, ['A'], ['right' => 4, 'wrong' => -1])['marks']);
    }

    public function test_matching_and_numerical_use_their_section_rule(): void
    {
        $match = new Question(['answer_type' => 'match', 'options' => [
            ['label' => 'A', 'text' => 'P-1, Q-2', 'is_correct' => false], ['label' => 'B', 'text' => 'P-2, Q-1', 'is_correct' => true],
        ]]);
        $this->assertSame(4, Marking::score($match, 'B', ['right' => 4, 'wrong' => -1])['marks']);
        $this->assertSame(-1, Marking::score($match, 'A', ['right' => 4, 'wrong' => -1])['marks']);

        $num = new Question(['answer_type' => 'numerical', 'numerical_answer' => 2.5, 'tolerance' => 0.01]);
        $this->assertSame(0, Marking::score($num, 7, ['right' => 4, 'wrong' => 0])['marks']);
        $this->assertSame(2, Marking::score($num, '2.5', ['right' => 2, 'wrong' => 0])['marks']);
    }

    public function test_coach_names_the_tick_that_would_have_made_it_four(): void
    {
        $q = $this->multi(['A', 'C', 'D']);
        $c = Marking::coach($q, ['A', 'C']);
        $this->assertSame(2, $c['marks']);
        $this->assertSame(['D'], $c['missed']);
        $this->assertStringContainsString('D', $c['line']);
        $over = Marking::coach($q, ['A', 'B']);
        $this->assertSame(-1, $over['marks']);
        $this->assertSame(['B'], $over['extra']);
    }
}
