<?php

namespace Tests\Unit;

use App\Support\SafeMath;
use App\Support\SeededRandom;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SafeMathTest extends TestCase
{
    public static function sums(): array
    {
        return [
            ['1 + 2 * 3', 7], ['(1 + 2) * 3', 9], ['2^3^2', 512], ['-2^2', -4], ['10 % 4', 2],
            ['sqrt(2*g*h)', sqrt(2 * 9.8 * 20)], ['sind(30)', 0.5], ['cosd(60)', 0.5], ['ln(e)', 1], ['log(1000)', 3],
            ['ncr(5, 2)', 10], ['npr(5, 2)', 20], ['fact(5)', 120], ['max(3, 9, 4)', 9], ['round(2.567, 2)', 2.57],
            ['3 > 2 && 1 < 2', 1], ['!(2 >= 3)', 1], ['pi', M_PI],
        ];
    }

    #[DataProvider('sums')]
    public function test_it_works_out_sums(string $expr, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, SafeMath::evaluate($expr, ['g' => 9.8, 'h' => 20]), 1e-9);
    }

    public static function refused(): array
    {
        return [['system(1)'], ['1 / 0'], ['sqrt(-1)'], ['x + 1'], ['2 +'], ['$a'], ['`ls`'], ['1;2'], ['fact(200)']];
    }

    #[DataProvider('refused')]
    public function test_it_refuses_anything_unsafe_or_undefined(string $expr): void
    {
        $this->expectException(InvalidArgumentException::class);
        SafeMath::evaluate($expr);
    }

    public function test_names_lists_the_variables_used(): void
    {
        $this->assertEqualsCanonicalizing(['u', 'f'], SafeMath::names('u*f/(u - f) + sqrt(u) + pi'));
    }

    public function test_seeded_random_repeats_for_the_same_seed(): void
    {
        $a = new SeededRandom(42);
        $b = new SeededRandom(42);
        $runA = [$a->int(1, 100), $a->int(1, 100), $a->shuffle([1, 2, 3, 4])];
        $this->assertSame($runA, [$b->int(1, 100), $b->int(1, 100), $b->shuffle([1, 2, 3, 4])]);
        $this->assertNotSame($runA, [(new SeededRandom(7))->int(1, 100), 0, []]);
    }
}
