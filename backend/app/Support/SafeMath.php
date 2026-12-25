<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Sprint 16A: a small, safe calculator for parametric question templates. It reads arithmetic,
 * comparisons and a fixed list of functions; it can never run code. Used to work out answers,
 * wrong-option values and constraints exactly, with no AI.
 *
 *   2*a + b^2, sqrt(m*g*h), sind(30), round(x, 2), a > b && b != 0, pi, e
 *
 * Trigonometry: sin, cos, tan take radians; sind, cosd, tand take degrees. log is base 10, ln natural.
 */
final class SafeMath
{
    private const FUNCTIONS = [
        'sqrt' => 1, 'cbrt' => 1, 'abs' => 1, 'ln' => 1, 'log' => 1, 'log2' => 1, 'exp' => 1,
        'sin' => 1, 'cos' => 1, 'tan' => 1, 'asin' => 1, 'acos' => 1, 'atan' => 1,
        'sind' => 1, 'cosd' => 1, 'tand' => 1, 'asind' => 1, 'acosd' => 1, 'atand' => 1,
        'floor' => 1, 'ceil' => 1, 'round' => -1, 'min' => -1, 'max' => -1, 'pow' => 2, 'fact' => 1, 'ncr' => 2, 'npr' => 2,
    ];

    /** @var list<array{0: string, 1: string|float}> */
    private array $tokens = [];

    private int $pos = 0;

    /** @param array<string, float|int> $vars */
    private function __construct(private readonly array $vars) {}

    /** @param array<string, float|int> $vars */
    public static function evaluate(string $expr, array $vars = []): float
    {
        $m = new self($vars);
        $m->tokens = self::tokenize($expr);
        $m->pos = 0;
        $v = $m->orExpr();
        if ($m->pos !== count($m->tokens)) {
            throw new InvalidArgumentException('Unexpected "'.$m->tokens[$m->pos][1].'" in '.$expr);
        }
        if (is_nan($v) || is_infinite($v)) {
            throw new InvalidArgumentException("The result of {$expr} is not a number (division by zero or out of range).");
        }

        return $v;
    }

    /** Names used in an expression that are not functions or constants. @return list<string> */
    public static function names(string $expr): array
    {
        return collect(self::tokenize($expr))->filter(fn ($t) => $t[0] === 'name' && ! isset(self::FUNCTIONS[$t[1]]) && ! in_array($t[1], ['pi', 'e'], true))
            ->map(fn ($t) => (string) $t[1])->unique()->values()->all();
    }

    /** @return list<array{0: string, 1: string|float}> */
    private static function tokenize(string $s): array
    {
        $out = [];
        $i = 0;
        $n = strlen($s);
        while ($i < $n) {
            $c = $s[$i];
            if (ctype_space($c)) {
                $i++;
            } elseif (ctype_digit($c) || ($c === '.' && $i + 1 < $n && ctype_digit($s[$i + 1]))) {
                preg_match('/\G\d*\.?\d+(?:[eE][+-]?\d+)?/', $s, $m, 0, $i);
                $out[] = ['num', (float) $m[0]];
                $i += strlen($m[0]);
            } elseif (ctype_alpha($c) || $c === '_') {
                preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $s, $m, 0, $i);
                $out[] = ['name', $m[0]];
                $i += strlen($m[0]);
            } else {
                $two = substr($s, $i, 2);
                if (in_array($two, ['<=', '>=', '==', '!=', '&&', '||', '**'], true)) {
                    $out[] = ['op', $two === '**' ? '^' : $two];
                    $i += 2;
                } elseif (str_contains('+-*/^%(),<>!', $c)) {
                    $out[] = ['op', $c];
                    $i++;
                } else {
                    throw new InvalidArgumentException("The character \"{$c}\" is not allowed in a formula.");
                }
            }
        }

        return $out;
    }

    private function peek(): ?string
    {
        return isset($this->tokens[$this->pos]) && $this->tokens[$this->pos][0] === 'op' ? (string) $this->tokens[$this->pos][1] : null;
    }

    private function take(string $op): bool
    {
        if ($this->peek() === $op) {
            $this->pos++;

            return true;
        }

        return false;
    }

    private function orExpr(): float
    {
        $v = $this->andExpr();
        while ($this->take('||')) {
            $r = $this->andExpr();
            $v = ($v != 0 || $r != 0) ? 1.0 : 0.0;
        }

        return $v;
    }

    private function andExpr(): float
    {
        $v = $this->compare();
        while ($this->take('&&')) {
            $r = $this->compare();
            $v = ($v != 0 && $r != 0) ? 1.0 : 0.0;
        }

        return $v;
    }

    private function compare(): float
    {
        $v = $this->sum();
        foreach (['<=', '>=', '==', '!=', '<', '>'] as $op) {
            if ($this->take($op)) {
                $r = $this->sum();
                $eq = abs($v - $r) <= 1e-9 * max(1, abs($v), abs($r));

                return (float) match ($op) {
                    '<' => $v < $r && ! $eq, '>' => $v > $r && ! $eq, '<=' => $v < $r || $eq, '>=' => $v > $r || $eq, '==' => $eq, '!=' => ! $eq,
                };
            }
        }

        return $v;
    }

    private function sum(): float
    {
        $v = $this->product();
        while (true) {
            if ($this->take('+')) {
                $v += $this->product();
            } elseif ($this->take('-')) {
                $v -= $this->product();
            } else {
                return $v;
            }
        }
    }

    private function product(): float
    {
        $v = $this->unary();
        while (true) {
            if ($this->take('*')) {
                $v *= $this->unary();
            } elseif ($this->take('/')) {
                $d = $this->unary();
                if ($d == 0) {
                    throw new InvalidArgumentException('Division by zero.');
                }
                $v /= $d;
            } elseif ($this->take('%')) {
                $d = $this->unary();
                if ($d == 0) {
                    throw new InvalidArgumentException('Division by zero.');
                }
                $v = fmod($v, $d);
            } else {
                return $v;
            }
        }
    }

    private function unary(): float
    {
        if ($this->take('-')) {
            return -$this->unary();
        }
        if ($this->take('+')) {
            return $this->unary();
        }
        if ($this->take('!')) {
            return $this->unary() == 0 ? 1.0 : 0.0;
        }

        return $this->power();
    }

    private function power(): float
    {
        $base = $this->atom();
        if ($this->take('^')) {
            $exp = $this->unary(); // right-associative: 2^3^2 = 2^9

            return $base ** $exp;
        }

        return $base;
    }

    private function atom(): float
    {
        $t = $this->tokens[$this->pos] ?? null;
        if ($t === null) {
            throw new InvalidArgumentException('The formula ends too early.');
        }
        if ($t[0] === 'num') {
            $this->pos++;

            return (float) $t[1];
        }
        if ($this->take('(')) {
            $v = $this->orExpr();
            if (! $this->take(')')) {
                throw new InvalidArgumentException('A bracket is not closed.');
            }

            return $v;
        }
        if ($t[0] === 'name') {
            $this->pos++;
            $name = (string) $t[1];
            if ($this->peek() === '(') {
                return $this->call($name);
            }
            if ($name === 'pi') {
                return M_PI;
            }
            if ($name === 'e' && ! array_key_exists('e', $this->vars)) {
                return M_E;
            }
            if (! array_key_exists($name, $this->vars)) {
                throw new InvalidArgumentException("Unknown name \"{$name}\".");
            }

            return (float) $this->vars[$name];
        }
        throw new InvalidArgumentException('Unexpected "'.$t[1].'".');
    }

    private function call(string $fn): float
    {
        if (! isset(self::FUNCTIONS[$fn])) {
            throw new InvalidArgumentException("Unknown function \"{$fn}\".");
        }
        $this->take('(');
        $args = [];
        if (! $this->take(')')) {
            do {
                $args[] = $this->orExpr();
            } while ($this->take(','));
            if (! $this->take(')')) {
                throw new InvalidArgumentException("A bracket after {$fn} is not closed.");
            }
        }
        $want = self::FUNCTIONS[$fn];
        if ($want > 0 && count($args) !== $want) {
            throw new InvalidArgumentException("{$fn} takes {$want} value(s).");
        }
        if ($args === []) {
            throw new InvalidArgumentException("{$fn} needs a value.");
        }
        $a = $args[0];
        $deg = M_PI / 180;
        $domain = fn (bool $ok) => $ok ? null : throw new InvalidArgumentException("{$fn} is not defined for this value.");

        return match ($fn) {
            'sqrt' => $domain($a >= 0) ?? sqrt($a),
            'cbrt' => $a < 0 ? -(-$a) ** (1 / 3) : $a ** (1 / 3),
            'abs' => abs($a),
            'ln' => $domain($a > 0) ?? log($a),
            'log' => $domain($a > 0) ?? log10($a),
            'log2' => $domain($a > 0) ?? log($a, 2),
            'exp' => exp($a),
            'sin' => sin($a), 'cos' => cos($a), 'tan' => tan($a),
            'asin' => $domain(abs($a) <= 1) ?? asin($a), 'acos' => $domain(abs($a) <= 1) ?? acos($a), 'atan' => atan($a),
            'sind' => sin($a * $deg), 'cosd' => cos($a * $deg), 'tand' => tan($a * $deg),
            'asind' => $domain(abs($a) <= 1) ?? asin($a) / $deg, 'acosd' => $domain(abs($a) <= 1) ?? acos($a) / $deg, 'atand' => atan($a) / $deg,
            'floor' => floor($a), 'ceil' => ceil($a),
            'round' => round($a, (int) ($args[1] ?? 0)),
            'min' => min($args), 'max' => max($args),
            'pow' => $a ** $args[1],
            'fact' => $domain($a >= 0 && $a <= 170 && floor($a) == $a) ?? (float) array_product(range(1, max(1, (int) $a))),
            'ncr' => self::ncr((int) $a, (int) $args[1]),
            'npr' => self::ncr((int) $a, (int) $args[1]) * (float) array_product(range(1, max(1, (int) $args[1]))),
        };
    }

    private static function ncr(int $n, int $r): float
    {
        if ($r < 0 || $n < 0 || $r > $n) {
            throw new InvalidArgumentException('nCr needs 0 ≤ r ≤ n.');
        }
        $r = min($r, $n - $r);
        $v = 1.0;
        for ($i = 1; $i <= $r; $i++) {
            $v = $v * ($n - $r + $i) / $i;
        }

        return round($v);
    }
}
