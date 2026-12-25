<?php

namespace App\Services\Content;

use App\Enums\ReviewStatus;
use App\Models\AuditLog;
use App\Models\Question;
use App\Models\QuestionTemplate;
use App\Models\User;
use App\Services\AiMediaClient;
use App\Support\SafeMath;
use App\Support\SeededRandom;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Sprint 16A: parametric question templates.
 *
 * A template is reviewed once. Its variants keep the skill, the question type, the level and the
 * misconception behind every wrong option; only the numbers (or listed words) change. MVA works out
 * each variant's answer and wrong options with its own calculator, so a variant needs no AI and
 * no second solve. Variants still pass the duplicate check before they reach students.
 *
 * Template text: {h} is a variable; {=2*g*h} is a worked-out value; {=sqrt(2*g*h):1} keeps one decimal.
 */
class Templates
{
    public const LABELS = ['A', 'B', 'C', 'D'];

    public const MAX_TRIES = 60;

    public function __construct(private readonly DuplicateDetector $duplicates, private readonly AiMediaClient $ai) {}

    /** Draws one set of values for variant $n. Returns null when the constraints cannot be met. */
    public function draw(QuestionTemplate $t, int $n): ?array
    {
        $b = $t->body;
        for ($try = 0; $try < self::MAX_TRIES; $try++) {
            $rng = new SeededRandom("tpl:{$t->id}:{$n}:{$try}");
            $vals = [];
            foreach ($b['variables'] ?? [] as $v) {
                if (isset($v['choices'])) {
                    $vals[$v['name']] = $v['choices'][$rng->int(0, count($v['choices']) - 1)];
                } else {
                    $step = (float) ($v['step'] ?? 1) ?: 1;
                    $count = (int) floor(((float) $v['max'] - (float) $v['min']) / $step + 1e-9);
                    $vals[$v['name']] = round((float) $v['min'] + $step * $rng->int(0, max(0, $count)), 10);
                }
            }
            try {
                $num = array_filter($vals, 'is_numeric');
                foreach ($b['derived'] ?? [] as $d) {
                    $num[$d['name']] = $vals[$d['name']] = SafeMath::evaluate($d['expr'], $num);
                }
                foreach ($b['constraints'] ?? [] as $c) {
                    if (SafeMath::evaluate($c, $num) == 0) {
                        continue 2;
                    }
                }

                return ['values' => $vals, 'numeric' => $num, 'rng' => $rng];
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        return null;
    }

    public static function format(float|int|string $v, ?int $decimals = null): string
    {
        if (! is_numeric($v)) {
            return (string) $v;
        }
        $v = (float) $v;
        if ($decimals === null) {
            $decimals = abs($v - round($v)) < 1e-9 ? 0 : (abs($v) >= 100 ? 1 : 2);
        }
        $s = number_format($v, $decimals, '.', '');

        return str_contains($s, '.') && $decimals > 0 ? $s : $s;
    }

    /** Replaces {name} and {=expr[:decimals]} in template text. */
    public function render(string $text, array $values, array $numeric, array $variables = []): string
    {
        $decimalsOf = collect($variables)->mapWithKeys(fn ($v) => [$v['name'] => $v['decimals'] ?? null])->all();

        return preg_replace_callback('/\{(=?)([^{}]+?)\}/', function ($m) use ($values, $numeric, $decimalsOf) {
            if ($m[1] === '=') {
                [$expr, $dp] = array_pad(explode(':', $m[2], 2), 2, null);

                return self::format(SafeMath::evaluate(trim($expr), $numeric), $dp !== null ? (int) $dp : null);
            }
            $name = trim($m[2]);
            if (! array_key_exists($name, $values)) {
                throw new InvalidArgumentException("The text uses {{$name}}, which is not a variable.");
            }

            return self::format($values[$name], $decimalsOf[$name] ?? null);
        }, $text);
    }

    /**
     * Builds variant $n without saving it. Null when this draw does not give a clean question
     * (constraints not met, two options showing the same value, a formula that fails).
     */
    public function variant(QuestionTemplate $t, int $n): ?array
    {
        $b = $t->body;
        $draw = $this->draw($t, $n);
        if (! $draw) {
            return null;
        }
        ['values' => $vals, 'numeric' => $num, 'rng' => $rng] = $draw;
        try {
            $vars = $b['variables'] ?? [];
            $answer = SafeMath::evaluate($b['answer']['expr'], $num);
            $dp = $b['answer']['decimals'] ?? null;
            $unit = trim((string) ($b['answer']['unit'] ?? ''));
            $show = fn (float $x) => trim(self::format($x, $dp).($unit !== '' ? ' '.$unit : ''));
            $q = [
                'stem' => $this->render($b['stem'], $vals, $num, $vars),
                'hints' => array_map(fn ($h) => $this->render($h, $vals, $num, $vars), $b['hints'] ?? []),
                'solution_steps' => array_map(fn ($s) => $this->render($s, $vals, $num, $vars), $b['solution'] ?? []),
                'values' => $vals,
            ];
            if ($t->answer_type === 'numerical') {
                return $q + ['numerical_answer' => round($answer, 6), 'tolerance' => (float) ($b['tolerance'] ?? max(0.01, abs($answer) * 0.01)), 'options' => null];
            }
            $right = $show($answer);
            $options = [['text' => $right, 'is_correct' => true, 'why_tempting' => null]];
            foreach ($b['distractors'] ?? [] as $d) {
                $x = SafeMath::evaluate($d['expr'], $num);
                $text = $show($x);
                if (abs($x - $answer) <= max(1e-9, abs($answer) * 0.01) || collect($options)->contains('text', $text)) {
                    return null; // a wrong option would look like the right one, or two options match
                }
                $options[] = ['text' => $text, 'is_correct' => false, 'why_tempting' => $this->render((string) ($d['why_tempting'] ?? ''), $vals, $num, $vars) ?: null];
            }
            if (count($options) !== 4) {
                return null;
            }
            $options = $rng->shuffle($options);
            foreach ($options as $i => &$o) {
                $o = ['label' => self::LABELS[$i]] + $o;
            }

            return $q + ['options' => $options, 'numerical_answer' => null, 'tolerance' => null];
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** Problems an expert must fix before approving; empty when the template is ready. @return list<string> */
    public function problems(QuestionTemplate $t): array
    {
        $b = $t->body;
        $p = [];
        $names = collect($b['variables'] ?? [])->pluck('name')->merge(collect($b['derived'] ?? [])->pluck('name'))->all();
        foreach ($b['variables'] ?? [] as $v) {
            if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) ($v['name'] ?? ''))) {
                $p[] = 'Every variable needs a simple name (letters, digits, _).';
            } elseif (! isset($v['choices']) && (! is_numeric($v['min'] ?? null) || ! is_numeric($v['max'] ?? null) || $v['min'] > $v['max'])) {
                $p[] = "Variable {$v['name']} needs a lowest and highest value (or a list of choices).";
            }
        }
        foreach (array_filter([$b['answer']['expr'] ?? null, ...array_column($b['distractors'] ?? [], 'expr'), ...collect($b['derived'] ?? [])->pluck('expr')->all(), ...($b['constraints'] ?? [])]) as $expr) {
            try {
                $unknown = array_diff(SafeMath::names($expr), $names);
                if ($unknown) {
                    $p[] = "The formula \"{$expr}\" uses ".implode(', ', $unknown).', which is not a variable.';
                }
            } catch (InvalidArgumentException $e) {
                $p[] = "The formula \"{$expr}\": ".$e->getMessage();
            }
        }
        if (empty($b['answer']['expr'])) {
            $p[] = 'Write the formula for the answer.';
        }
        if ($t->answer_type === 'single' && count($b['distractors'] ?? []) !== 3) {
            $p[] = 'A single-answer template needs three wrong options, each with the mistake behind it.';
        }
        foreach ($b['distractors'] ?? [] as $d) {
            if (trim((string) ($d['why_tempting'] ?? '')) === '') {
                $p[] = 'Say why each wrong option tempts students: that is what the feedback teaches.';
                break;
            }
        }
        if ($p) {
            return array_values(array_unique($p));
        }
        $good = collect(range(1, 30))->filter(fn ($n) => $this->variant($t, $n) !== null)->count();
        if ($good < 20) {
            $p[] = "Only {$good} of 30 tries gave a clean question. Widen the ranges, loosen the constraints or check the formulas.";
        }

        return $p;
    }

    /** Ten variants to look at before approving. */
    public function preview(QuestionTemplate $t, int $count = 10): array
    {
        $out = [];
        for ($n = 1; count($out) < $count && $n <= $count * 4; $n++) {
            if ($v = $this->variant($t, $n)) {
                $out[] = $v;
            }
        }

        return $out;
    }

    public function approve(QuestionTemplate $t, User $by): void
    {
        if ($p = $this->problems($t)) {
            throw ValidationException::withMessages(['template' => $p[0]]);
        }
        $t->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()]);
        AuditLog::record('template.approved', $t, ['topic' => $t->topic_id]);
    }

    /**
     * Saves up to $count new variants as questions (skipping ones already made and any that the
     * duplicate check rejects). Returns how many were saved.
     */
    public function generate(QuestionTemplate $t, int $count): int
    {
        if ($t->status !== 'approved') {
            return 0;
        }
        $made = 0;
        $n = $t->variants;
        $limit = $n + $count * 5;
        while ($made < $count && $n < $limit) {
            $n++;
            $v = $this->variant($t, $n);
            if (! $v) {
                continue;
            }
            $key = substr(sha1(json_encode($v['values'])), 0, 40);
            if (Question::query()->where('template_id', $t->id)->where('variant_key', $key)->exists()) {
                continue;
            }
            $q = new Question([
                'topic_id' => $t->topic_id, 'pattern_id' => $t->pattern_id, 'level' => $t->level, 'answer_type' => $t->answer_type,
                'stem' => $v['stem'], 'options' => $v['options'], 'numerical_answer' => $v['numerical_answer'], 'tolerance' => $v['tolerance'],
                'hints' => $v['hints'], 'solution_steps' => $v['solution_steps'], 'concept' => $t->body['concept'] ?? null,
                'estimated_seconds' => (int) ($t->body['estimated_seconds'] ?? 90), 'source' => 'template',
                // The template was reviewed once; its variants carry that approval.
                'status' => ReviewStatus::Approved, 'version' => 1,
            ]);
            $q->template_id = $t->id;
            $q->variant_key = $key;
            $dup = $this->duplicates->check($q);
            if (! $dup['passed'] && (($dup['similar_to']['type'] ?? '') === 'past_question'
                || Question::query()->whereKey($dup['similar_to']['id'] ?? 0)->value('template_id') !== $t->id)) {
                continue; // never close to an official past question, or to a question outside this template
            }
            $q->checks = [
                'independent_solve' => ['passed' => true, 'computed' => true, 'answer' => $q->correctKey()],
                'duplicate' => ['passed' => true, 'note' => 'Variant of template '.$t->id],
                'syllabus' => ['passed' => true, 'inherited' => 'template '.$t->id],
                'checked_at' => now()->toIso8601String(),
            ];
            $q->flagged = false;
            $q->save();
            $made++;
        }
        $t->update(['variants' => $n]);

        return $made;
    }

    /** "Make a template from this question": the AI proposes variables and formulas; an expert checks them. */
    public function fromQuestion(Question $q, User $by): QuestionTemplate
    {
        if (! in_array($q->answer_type, ['single', 'numerical'], true)) {
            throw ValidationException::withMessages(['question' => 'Templates work for single-answer and numerical questions.']);
        }
        try {
            $draft = $this->ai->templatise($q->topic->aiContext(), $q->toAi());
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['question' => 'The AI could not propose a template: '.mb_substr($e->getMessage(), 0, 200)]);
        }
        $body = Arr::only($draft, ['stem', 'variables', 'derived', 'constraints', 'answer', 'distractors', 'hints', 'solution', 'tolerance']);
        $body += ['concept' => $q->concept, 'estimated_seconds' => $q->estimated_seconds, 'offline' => (bool) ($draft['offline'] ?? false)];
        $t = QuestionTemplate::query()->create([
            'topic_id' => $q->topic_id, 'pattern_id' => $q->pattern_id, 'source_question_id' => $q->id, 'level' => $q->level,
            'answer_type' => $q->answer_type, 'body' => $body, 'status' => 'draft', 'origin' => 'ai', 'created_by' => $by->id,
        ]);
        AuditLog::record('template.drafted', $t, ['question' => $q->id]);

        return $t;
    }
}
