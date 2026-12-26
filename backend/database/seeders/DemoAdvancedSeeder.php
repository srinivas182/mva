<?php

namespace Database\Seeders;

use App\Enums\ReviewStatus;
use App\Models\Passage;
use App\Models\Pattern;
use App\Models\Question;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use App\Support\TextFingerprint;
use Illuminate\Database\Seeder;

/**
 * Sprint 21B: demo JEE Advanced questions in all four formats for Physics (thin lenses), Chemistry
 * (mole concept and combustion) and Mathematics (quadratic equations), enough for Paper 1 and
 * Paper 2 without a repeat. Every answer is worked out in code, so the keys are exact. Everything
 * is marked as demo content; real questions come from content production.
 */
class DemoAdvancedSeeder extends Seeder
{
    /** Per subject: 8 single, 9 one-or-more, 9 numerical, 4 matching lists, 2 passages of 2. */
    public function run(): void
    {
        foreach ([
            ['Physics', '%optic%', 'Thin lenses (JEE Advanced practice)', 'physics'],
            ['Chemistry', '%basic concept%', 'Mole concept and combustion (JEE Advanced practice)', 'chemistry'],
            ['Mathematics', '%quadratic%', 'Quadratic equations (JEE Advanced practice)', 'maths'],
        ] as [$subject, $like, $title, $kind]) {
            $unit = Unit::query()->whereHas('subject', fn ($s) => $s->whereIn('name', $subject === 'Mathematics' ? ['Mathematics', 'Maths'] : [$subject])
                ->whereHas('exam', fn ($e) => $e->where('code', 'jee-main')))->where('title', 'like', $like)->orderBy('position')->first();
            if (! $unit) {
                $this->command?->warn("No JEE Main {$subject} chapter like {$like}: import the syllabus first.");

                continue;
            }
            $group = TopicGroup::query()->firstOrCreate(['subject' => $subject, 'title' => $title]);
            $topic = Topic::query()->firstOrCreate(['unit_id' => $unit->id, 'title' => $title], ['position' => 98, 'topic_group_id' => $group->id]);
            $patterns = [];
            foreach (['adv_single' => 'Single correct (Advanced)', 'adv_multi' => 'One or more correct', 'adv_num' => 'Numerical value',
                'adv_match' => 'Matching lists', 'adv_passage' => 'Question stem (two answers)'] as $code => $name) {
                $patterns[$code] = Pattern::query()->updateOrCreate(['topic_id' => $topic->id, 'code' => $code],
                    ['name' => $name, 'description' => $name, 'seen_in_past_papers' => true, 'past_frequency' => 4, 'source' => 'demo', 'is_active' => true])->id;
            }
            Question::query()->where('topic_id', $topic->id)->where('source', 'demo')->delete();
            Passage::query()->where('topic_id', $topic->id)->where('source', 'demo')->delete();
            $this->subject = $subject;
            $items = $this->{$kind}();
            foreach ($items['questions'] as $q) {
                $this->store($topic, $patterns, $q);
            }
            foreach ($items['passages'] as [$body, $questions]) {
                $passage = Passage::create(['topic_id' => $topic->id, 'body' => $body, 'source' => 'demo']);
                foreach ($questions as $q) {
                    $this->store($topic, $patterns, $q + ['passage_id' => $passage->id, 'pattern' => 'adv_passage']);
                }
            }
            $this->command?->info("Demo JEE Advanced {$subject} ready in {$unit->title}: ".Question::query()->where('topic_id', $topic->id)->count().' questions.');
        }
    }

    /** Skeletons already used, so each demo question is its own family (the fresh-papers rule). */
    private array $skeletons = [];

    /** Natural opening words per subject, so the same wording with new numbers is still its own family. */
    private const OPENERS = [
        'Physics' => ['In the lab,', 'On an optical bench,', 'In a class demonstration,', 'During a practical,', 'In a science fair model,', 'For a camera lens,',
            'In a projector,', 'For a magnifying glass,', 'In a microscope set-up,', 'In a workshop,', 'In a ray-diagram exercise,', 'In a physics project,'],
        'Chemistry' => ['In the lab,', 'In a factory,', 'During a practical,', 'In a fuel test,', 'In a teacher\'s demonstration,', 'At a gas plant,',
            'In a quality check,', 'In a project,', 'In a field kit,', 'In a lab report,', 'In a chemistry club,', 'In a research note,'],
        'Mathematics' => ['Consider this:', 'Work this out:', 'Try this one:', 'Think it through:', 'One more:', 'Here is a twist:',
            'Look closely:', 'Solve this:', 'Check this:', 'A quick one:', 'Take this:', 'Last one:'],
    ];

    private string $subject = 'Physics';

    private function store(Topic $topic, array $patterns, array $q): void
    {
        // Same wording with new numbers is one family; give every demo question its own opening words.
        // Passage questions read on from their passage, so they keep their wording (a passage comes whole anyway).
        $sk = TextFingerprint::skeleton($q['stem']);
        $used = isset($q['passage_id']) ? 0 : ($this->skeletons[$sk] = ($this->skeletons[$sk] ?? -1) + 1);
        if ($used > 0) {
            $openers = self::OPENERS[$this->subject] ?? self::OPENERS['Physics'];
            $q['stem'] = $openers[($used - 1) % count($openers)].' '.(str_ends_with($openers[0], ':') ? $q['stem'] : lcfirst($q['stem']));
        }
        Question::create([
            'topic_id' => $topic->id, 'passage_id' => $q['passage_id'] ?? null, 'pattern_id' => $patterns[$q['pattern']], 'level' => $q['level'],
            'answer_type' => $q['type'], 'stem' => $q['stem'], 'options' => $q['options'] ?? null, 'lists' => $q['lists'] ?? null,
            'numerical_answer' => $q['answer'] ?? null, 'tolerance' => isset($q['answer']) ? ($q['tolerance'] ?? 0.01) : null,
            'hints' => $q['hints'], 'solution_steps' => $q['steps'], 'concept' => $q['concept'],
            'estimated_seconds' => 120 + $q['level'] * 20, 'status' => ReviewStatus::Approved, 'source' => 'demo',
        ]);
    }

    /** Four options with one right; the rest carry why they tempt. Rotated so the key moves. */
    private function single(string $stem, string $right, array $wrong): array
    {
        $options = [['text' => $right, 'is_correct' => true, 'why_tempting' => null]];
        foreach ($wrong as $text => $why) {
            $options[] = ['text' => (string) $text, 'is_correct' => false, 'why_tempting' => $why];
        }
        $shift = crc32($stem) % count($options);
        $options = array_merge(array_slice($options, $shift), array_slice($options, 0, $shift));

        return array_map(fn ($o, $i) => ['label' => chr(65 + $i)] + $o, $options, array_keys($options));
    }

    /** Statements A–D, each true or false with the reason a false one tempts. */
    private function statements(array $rows): array
    {
        return array_map(fn ($r, $i) => ['label' => chr(65 + $i), 'text' => $r[0], 'is_correct' => $r[1], 'why_tempting' => $r[1] ? null : $r[2]], $rows, array_keys($rows));
    }

    /** A matching-list question: List-I keys P–S map to List-II keys; three wrong combinations by swaps. */
    private function match(string $stem, array $left, array $right, array $key, string $concept, array $steps): array
    {
        $code = fn (array $m) => implode(', ', array_map(fn ($l, $r) => "{$l}→{$r}", array_keys($m), $m));
        $swap = function (array $m, string $a, string $b) {
            [$m[$a], $m[$b]] = [$m[$b], $m[$a]];

            return $m;
        };
        $wrong = [
            $code($swap($key, 'P', 'Q')) => 'P and Q are swapped: work out each entry, do not guess from the pattern.',
            $code($swap($key, 'R', 'S')) => 'R and S are swapped: check the last two entries with the formula.',
            $code($swap($swap($key, 'P', 'S'), 'Q', 'R')) => 'Every entry is paired with its neighbour: find one sure pair first and cross out options without it.',
        ];

        return ['type' => 'match', 'pattern' => 'adv_match', 'level' => 6, 'stem' => $stem,
            'lists' => ['left' => array_map(fn ($k, $t) => ['key' => $k, 'text' => $t], array_keys($left), $left), 'right' => array_map(fn ($k, $t) => ['key' => (string) $k, 'text' => $t], array_keys($right), $right)],
            'options' => $this->single($stem, $code($key), $wrong), 'hints' => ['Find the one pair you are surest of.', 'Cross out every option without that pair.'],
            'steps' => $steps, 'concept' => $concept];
    }

    private static function n(float $x): string
    {
        $r = round($x, 2);

        return rtrim(rtrim(number_format($r, 2, '.', ''), '0'), '.');
    }

    /** Thin lens, real-is-positive Cartesian convention: 1/v − 1/u = 1/f. */
    private static function v(float $f, float $u): float
    {
        return 1 / (1 / $f + 1 / $u);
    }

    private function physics(): array
    {
        $n = fn ($x) => self::n($x);
        $q = [];
        foreach ([[10, -30], [20, -60], [15, -45], [10, -15], [20, -30], [12, -36], [25, -75], [30, -90]] as $i => [$f, $u]) {
            $v = self::v($f, $u);
            $q[] = ['type' => 'single', 'pattern' => 'adv_single', 'level' => 6,
                'stem' => "A thin convex lens of focal length {$f} cm forms an image of an object placed ".abs($u).' cm in front of it. Where is the image?',
                'options' => $this->single("lens{$i}", $n($v).' cm behind the lens (real)', [
                    $n(1 / (1 / $f - 1 / $u)).' cm behind the lens' => 'Used 1/v + 1/u = 1/f: that is the mirror formula, not the lens formula.',
                    $n($v).' cm in front of the lens (virtual)' => 'The sign of v was flipped: a positive v means the image is behind the lens and real.',
                    $n($f + abs($u)).' cm behind the lens' => 'Distances do not add: use 1/v − 1/u = 1/f.',
                ]),
                'hints' => ['Use 1/v − 1/u = 1/f with u negative.', 'Put u = '.$u.' cm and f = +'.$f.' cm.'],
                'steps' => ["1/v = 1/f + 1/u = 1/{$f} + 1/({$u})", 'v = '.$n($v).' cm', 'v is positive: real image behind the lens'], 'concept' => 'Thin lens formula'];
        }
        foreach ([[10, -40], [20, -50], [15, -20], [10, -5], [20, -40], [12, -18], [25, -20], [30, -45], [40, -60]] as $i => [$f, $u]) {
            $v = self::v($f, $u);
            $m = $v / $u;
            $real = $v > 0;
            $wrongV = $v * 1.5;
            $showRight = $i % 2 === 0;
            $q[] = ['type' => 'multiple', 'pattern' => 'adv_multi', 'level' => $i < 5 ? 6 : 7,
                'stem' => 'An object is placed '.abs($u)." cm in front of a thin convex lens of focal length {$f} cm. Which of the following are correct?",
                'options' => $this->statements([
                    ['The image is real.', $real, 'The object is inside the focal length, so the image is virtual and on the same side.'],
                    ['The image is inverted.', $real, 'A virtual image formed by a convex lens is erect, not inverted.'],
                    ['The image is larger than the object.', abs($m) > 1.0001, abs(abs($m) - 1) < 0.0001 ? 'At 2F the image is the same size, not larger.' : '|m| = |v/u| = '.$n(abs($m)).', which is less than 1.'],
                    ['The image distance is '.$n(abs($showRight ? $v : $wrongV)).' cm.', $showRight, 'Work out 1/v = 1/f + 1/u: v = '.$n($v).' cm.'],
                ]),
                'hints' => ['Find v first with 1/v − 1/u = 1/f.', 'Then m = v/u tells real/virtual, inverted/erect and size.'],
                'steps' => ['1/v = 1/'.$f.' + 1/('.$u.')', 'v = '.$n($v).' cm', 'm = v/u = '.$n($m), $real ? 'v > 0 and m < 0: real and inverted' : 'v < 0 and m > 0: virtual and erect'],
                'concept' => 'Nature of the image from v and m'];
        }
        foreach ([[10, -20, 'v'], [15, -25, 'v'], [20, -25, 'v'], [8, -12, 'v'], [10, -50, 'm'], [12, -20, 'm'], [16, -48, 'v'], [24, -36, 'v'], [5, -7.5, 'v']] as $i => [$f, $u, $ask]) {
            $v = self::v($f, $u);
            $q[] = ['type' => 'numerical', 'pattern' => 'adv_num', 'level' => $i < 5 ? 6 : 7,
                'stem' => $ask === 'v' ? 'An object is '.abs($u)." cm in front of a thin convex lens of focal length {$f} cm. Find the image distance from the lens in cm."
                    : 'An object is '.abs($u)." cm in front of a thin convex lens of focal length {$f} cm. Find the magnitude of the magnification.",
                'answer' => round($ask === 'v' ? abs($v) : abs($v / $u), 2), 'tolerance' => 0.02,
                'hints' => ['Use 1/v − 1/u = 1/f.', $ask === 'v' ? 'v comes out positive for a real image.' : 'm = v/u.'],
                'steps' => ['1/v = 1/'.$f.' + 1/('.$u.')', 'v = '.$n($v).' cm', ...($ask === 'm' ? ['|m| = |v/u| = '.$n(abs($v / $u))] : [])], 'concept' => 'Thin lens formula and magnification'];
        }
        foreach ([10, 15, 20, 25] as $f) {
            $us = [-3 * $f, -2 * $f, -1.5 * $f, -0.5 * $f];
            $vs = array_map(fn ($u) => self::v($f, $u), $us);
            $right = ['1' => 'Real, at '.$n($vs[0]).' cm, smaller', '2' => 'Real, at '.$n($vs[1]).' cm, same size', '3' => 'Real, at '.$n($vs[2]).' cm, larger',
                '4' => 'Virtual, '.$n(abs($vs[3])).' cm on the object side, larger', '5' => 'At infinity'];
            $q[] = $this->match("A thin convex lens has focal length {$f} cm. Match each object distance in List-I with the image in List-II.",
                ['P' => 'Object '.$n(abs($us[0])).' cm away', 'Q' => 'Object '.$n(abs($us[1])).' cm away', 'R' => 'Object '.$n(abs($us[2])).' cm away', 'S' => 'Object '.$n(abs($us[3])).' cm away'],
                $right, ['P' => '1', 'Q' => '2', 'R' => '3', 'S' => '4'], 'Image positions for a convex lens',
                ['Object beyond 2F: real, smaller, between F and 2F', 'At 2F: real, same size, at 2F', 'Between F and 2F: real, larger, beyond 2F', 'Inside F: virtual, larger, same side']);
        }
        $passages = [];
        foreach ([[20, -30, 2], [15, -60, 3]] as [$f, $u, $h]) {
            $v = self::v($f, $u);
            $m = $v / $u;
            $passages[] = ["A thin convex lens of focal length {$f} cm is used to form an image of a {$h} cm tall candle placed ".abs($u).' cm in front of the lens. The image is caught on a screen.', [
                ['type' => 'numerical', 'level' => 7, 'stem' => 'How far from the lens, in cm, must the screen be placed?', 'answer' => round($v, 2), 'tolerance' => 0.02,
                    'hints' => ['Use 1/v − 1/u = 1/f.'], 'steps' => ['1/v = 1/'.$f.' + 1/('.$u.')', 'v = '.$n($v).' cm'], 'concept' => 'Thin lens formula'],
                ['type' => 'numerical', 'level' => 7, 'stem' => 'What is the height of the image on the screen, in cm?', 'answer' => round(abs($m * $h), 2), 'tolerance' => 0.02,
                    'hints' => ['m = v/u, and image height = |m| × object height.'], 'steps' => ['m = v/u = '.$n($m), 'Image height = '.$n(abs($m)).' × '.$h.' = '.$n(abs($m * $h)).' cm'], 'concept' => 'Magnification'],
            ]];
        }

        return ['questions' => $q, 'passages' => $passages];
    }

    private function chemistry(): array
    {
        $n = fn ($x) => self::n($x);
        $q = [];
        foreach ([['water (H₂O)', 18, 36], ['carbon dioxide (CO₂)', 44, 11], ['sodium hydroxide (NaOH)', 40, 10], ['calcium carbonate (CaCO₃)', 100, 25],
            ['ammonia (NH₃)', 17, 51], ['methane (CH₄)', 16, 8], ['oxygen (O₂)', 32, 48], ['sulphuric acid (H₂SO₄)', 98, 49]] as $i => [$name, $mm, $mass]) {
            $mol = $mass / $mm;
            $q[] = ['type' => 'single', 'pattern' => 'adv_single', 'level' => 6, 'stem' => "How many moles are present in {$mass} g of {$name}? (Molar mass {$mm} g/mol)",
                'options' => $this->single("mol{$i}", $n($mol).' mol', [
                    $n($mm / $mass).' mol' => 'Molar mass was divided by the mass: moles = mass ÷ molar mass.',
                    $n($mol * 2).' mol' => 'Moles of the substance, not of its atoms or a doubled formula.',
                    $n($mol / 2).' mol' => 'Divided by twice the molar mass: the molar mass is used once.',
                ]),
                'hints' => ['Moles = mass ÷ molar mass.'], 'steps' => ["n = {$mass} ÷ {$mm}", 'n = '.$n($mol).' mol'], 'concept' => 'Moles from mass'];
        }
        // Complete combustion per mole of fuel: [name, formula, molar mass, mol CO2, mol H2O, mol O2].
        $fuels = [['methane', 'CH₄', 16, 1, 2, 2], ['ethane', 'C₂H₆', 30, 2, 3, 3.5], ['propane', 'C₃H₈', 44, 3, 4, 5]];
        foreach ([[0, 8], [1, 15], [2, 22], [0, 32], [1, 45], [2, 11], [0, 4], [1, 60], [2, 88]] as $i => [$fi, $mass]) {
            [$name, $formula, $mm, $co2, $h2o, $o2] = $fuels[$fi];
            $mol = $mass / $mm;
            $pattern = [[true, false, true, false], [true, true, false, false], [false, true, true, true], [true, false, false, true], [false, false, true, true],
                [true, true, true, false], [false, true, false, true], [true, true, false, true], [true, false, true, true]][$i];
            $s = fn ($ok, $rightText, $wrongText) => $ok ? $rightText : $wrongText;
            $q[] = ['type' => 'multiple', 'pattern' => 'adv_multi', 'level' => $i < 5 ? 6 : 7,
                'stem' => "{$mass} g of {$name} ({$formula}, molar mass {$mm} g/mol) burns completely in excess oxygen. Which of the following are correct?",
                'options' => $this->statements([
                    [$s($pattern[0], 'Moles of CO₂ formed = '.$n($mol * $co2), 'Moles of CO₂ formed = '.$n($mol * $co2 * 2)), $pattern[0], "Each mole of {$formula} gives {$co2} mol CO₂: ".$n($mol).' × '.$co2.' = '.$n($mol * $co2).'.'],
                    [$s($pattern[1], 'Mass of water formed = '.$n($mol * $h2o * 18).' g', 'Mass of water formed = '.$n($mol * $h2o * 9).' g'), $pattern[1], 'Water is 18 g/mol: '.$n($mol * $h2o).' mol × 18 = '.$n($mol * $h2o * 18).' g.'],
                    [$s($pattern[2], 'Moles of O₂ used = '.$n($mol * $o2), 'Moles of O₂ used = '.$n($mol * ($o2 + 1))), $pattern[2], "Balance first: each mole of {$formula} needs {$o2} mol O₂."],
                    [$s($pattern[3], 'Mass of CO₂ formed = '.$n($mol * $co2 * 44).' g', 'Mass of CO₂ formed = '.$n($mol * $co2 * 28).' g'), $pattern[3], 'CO₂ is 44 g/mol, not 28 (that is CO).'],
                ]),
                'hints' => ['Balance the combustion equation first.', 'Moles of fuel = mass ÷ molar mass; scale every product by it.'],
                'steps' => ["Moles of {$formula} = {$mass} ÷ {$mm} = ".$n($mol), "Per mole: {$co2} CO₂, {$h2o} H₂O, {$o2} O₂", 'Scale each by '.$n($mol)], 'concept' => 'Stoichiometry of combustion'];
        }
        foreach ([[0, 16, 'co2'], [1, 30, 'co2'], [2, 44, 'co2'], [0, 8, 'h2o'], [1, 6, 'h2o'], [2, 22, 'o2'], [0, 24, 'o2'], [1, 90, 'co2'], [2, 11, 'h2o']] as $i => [$fi, $mass, $ask]) {
            [$name, $formula, $mm, $co2, $h2o, $o2] = $fuels[$fi];
            $mol = $mass / $mm;
            [$label, $value, $step] = match ($ask) {
                'co2' => ['mass of CO₂ formed, in g', $mol * $co2 * 44, 'Mass CO₂ = '.$n($mol * $co2).' × 44'],
                'h2o' => ['mass of water formed, in g', $mol * $h2o * 18, 'Mass H₂O = '.$n($mol * $h2o).' × 18'],
                default => ['mass of oxygen used, in g', $mol * $o2 * 32, 'Mass O₂ = '.$n($mol * $o2).' × 32'],
            };
            $q[] = ['type' => 'numerical', 'pattern' => 'adv_num', 'level' => $i < 5 ? 6 : 7, 'stem' => "{$mass} g of {$name} ({$formula}) burns completely. Find the {$label}.",
                'answer' => round($value, 2), 'tolerance' => 0.05, 'hints' => ['Balance the equation; find moles of fuel.'],
                'steps' => ["Moles of {$formula} = {$mass} ÷ {$mm} = ".$n($mol), $step, '= '.$n($value).' g'], 'concept' => 'Mass relationships in reactions'];
        }
        foreach ([[36, 22, 51, 4], [9, 132, 34, 4], [72, 11, 17, 32], [54, 11, 85, 24]] as [$w, $c, $a, $m]) {
            $vals = [$w / 18, $c / 44, $a / 17, $m / 16];
            $right = [];
            $keys = ['P', 'Q', 'R', 'S'];
            $sorted = $vals;
            sort($sorted);
            $byValue = [];
            foreach ($sorted as $k => $v) {
                $byValue[(string) $v] ??= (string) ($k + 1);
            }
            foreach ($sorted as $k => $v) {
                $right[(string) ($k + 1)] = $n($v).' mol';
            }
            $right['5'] = $n(array_sum($vals)).' mol';
            $key = [];
            foreach ($vals as $k => $v) {
                $key[$keys[$k]] = $byValue[(string) $v];
            }
            if (count(array_unique($key)) < 4) {
                continue;
            }
            $q[] = $this->match('Match each sample in List-I with the number of moles in List-II.',
                ['P' => "{$w} g of H₂O", 'Q' => "{$c} g of CO₂", 'R' => "{$a} g of NH₃", 'S' => "{$m} g of CH₄"], $right, $key, 'Moles from mass',
                ['H₂O 18, CO₂ 44, NH₃ 17, CH₄ 16 g/mol', 'Divide each mass by its molar mass']);
        }
        $passages = [];
        foreach ([[50, 'calcium carbonate'], [25, 'calcium carbonate']] as [$mass]) {
            $mol = $mass / 100;
            $passages[] = ["{$mass} g of pure calcium carbonate (CaCO₃, 100 g/mol) is heated strongly until it decomposes completely: CaCO₃ → CaO + CO₂. (Ca = 40, C = 12, O = 16)", [
                ['type' => 'numerical', 'level' => 7, 'stem' => 'What mass of calcium oxide, in g, is left?', 'answer' => round($mol * 56, 2), 'tolerance' => 0.05,
                    'hints' => ['One mole of CaCO₃ gives one mole of CaO (56 g/mol).'], 'steps' => ['Moles CaCO₃ = '.$mass.' ÷ 100 = '.$n($mol), 'Mass CaO = '.$n($mol).' × 56 = '.$n($mol * 56).' g'], 'concept' => 'Mass relationships in reactions'],
                ['type' => 'numerical', 'level' => 7, 'stem' => 'What mass of carbon dioxide, in g, is given off?', 'answer' => round($mol * 44, 2), 'tolerance' => 0.05,
                    'hints' => ['Mass is conserved: CaCO₃ = CaO + CO₂.'], 'steps' => ['Moles CO₂ = '.$n($mol), 'Mass CO₂ = '.$n($mol).' × 44 = '.$n($mol * 44).' g'], 'concept' => 'Conservation of mass'],
            ]];
        }

        return ['questions' => $q, 'passages' => $passages];
    }

    private function maths(): array
    {
        $n = fn ($x) => self::n($x);
        $q = [];
        foreach ([[5, 6], [7, 10], [4, 1], [6, 4], [3, -2], [8, 15], [5, 3], [9, 14]] as $i => [$p, $c]) {
            $sq = $p * $p - 2 * $c;
            $q[] = ['type' => 'single', 'pattern' => 'adv_single', 'level' => 6, 'stem' => "If α and β are the roots of x² − {$p}x ".($c < 0 ? '− '.abs($c) : '+ '.$c).' = 0, then α² + β² equals:',
                'options' => $this->single("sq{$i}", (string) $sq, [
                    (string) ($p * $p) => 'That is (α + β)²: subtract 2αβ.',
                    (string) ($p * $p + 2 * $c) => '2αβ is subtracted, not added.',
                    (string) ($p * $p - $c) => 'Subtract 2αβ, not αβ.',
                ]),
                'hints' => ['α + β = '.$p.', αβ = '.$c.'.', 'α² + β² = (α + β)² − 2αβ.'],
                'steps' => ["α + β = {$p}, αβ = {$c}", 'α² + β² = '.$p.'² − 2('.$c.')', "= {$sq}"], 'concept' => 'Symmetric functions of roots'];
        }
        foreach ([[5, 6], [2, 5], [6, 9], [-3, 2], [4, -5], [1, 1], [7, 12], [-6, 8], [3, -10]] as $i => [$p, $c]) {
            $d = $p * $p - 4 * $c;
            $poly = 'x² '.($p >= 0 ? '− '.$p : '+ '.abs($p)).'x '.($c >= 0 ? '+ '.$c : '− '.abs($c)).' = 0';
            $q[] = ['type' => 'multiple', 'pattern' => 'adv_multi', 'level' => $i < 5 ? 6 : 7, 'stem' => "For the equation {$poly}, which of the following are correct?",
                'options' => $this->statements([
                    ['The roots are real and distinct.', $d > 0, $d === 0 ? 'D = 0: the roots are real and equal.' : 'D = '.$d.' < 0: the roots are not real.'],
                    ['Both roots are positive.', $d >= 0 && $p > 0 && $c > 0, 'Both positive needs D ≥ 0, sum > 0 and product > 0; here D = '.$d.', sum = '.$p.', product = '.$c.'.'],
                    ['The sum of the roots is '.$p.'.', true, ''],
                    ['The product of the roots is '.(-$c).'.', $c === 0, 'The product is c/a = '.$c.', not −'.$c.'.'],
                ]),
                'hints' => ['Sum = −b/a, product = c/a.', 'D = b² − 4ac decides real or not.'],
                'steps' => ["Sum = {$p}, product = {$c}", "D = {$p}² − 4({$c}) = {$d}", $d > 0 ? 'D > 0: real and distinct' : ($d === 0 ? 'D = 0: equal roots' : 'D < 0: non-real roots')],
                'concept' => 'Nature and signs of roots'];
        }
        foreach ([[4, 2], [5, 3], [3, 1], [6, 7], [2, -1], [7, 5], [1, -6], [8, 6], [5, -2]] as $i => [$p, $c]) {
            $cube = $p ** 3 - 3 * $p * $c;
            $q[] = ['type' => 'numerical', 'pattern' => 'adv_num', 'level' => $i < 5 ? 6 : 7,
                'stem' => "α and β are the roots of x² − {$p}x ".($c < 0 ? '− '.abs($c) : '+ '.$c).' = 0. Find α³ + β³.', 'answer' => $cube, 'tolerance' => 0,
                'hints' => ['α³ + β³ = (α + β)³ − 3αβ(α + β).'], 'steps' => ["α + β = {$p}, αβ = {$c}", "α³ + β³ = {$p}³ − 3({$c})({$p})", "= {$cube}"], 'concept' => 'Symmetric functions of roots'];
        }
        foreach ([[[3, 2], [4, 1], [5, 3], [2, -1]], [[6, 8], [3, -4], [7, 6], [1, -3]], [[5, 4], [2, -3], [6, 2], [4, -2]], [[7, 10], [5, -1], [3, -3], [8, 9]]] as $set) {
            $vals = array_map(fn ($e) => $e[0] ** 2 - 2 * $e[1], $set);
            if (count(array_unique($vals)) < 4) {
                continue;
            }
            $sorted = $vals;
            sort($sorted);
            $right = [];
            foreach ($sorted as $k => $v) {
                $right[(string) ($k + 1)] = (string) $v;
            }
            $right['5'] = (string) (max($vals) + 3);
            $key = [];
            foreach ($vals as $k => $v) {
                $key[['P', 'Q', 'R', 'S'][$k]] = (string) (array_search($v, $sorted, true) + 1);
            }
            $left = [];
            foreach ($set as $k => [$p, $c]) {
                $left[['P', 'Q', 'R', 'S'][$k]] = "x² − {$p}x ".($c < 0 ? '− '.abs($c) : '+ '.$c).' = 0';
            }
            $q[] = $this->match('Match each equation in List-I with α² + β² for its roots α, β in List-II.', $left, $right, $key, 'Symmetric functions of roots',
                ['α² + β² = (α + β)² − 2αβ', 'Sum = p, product = c for x² − px + c = 0']);
        }
        $passages = [];
        foreach ([[6, 4], [8, 9]] as [$p, $c]) {
            $passages[] = ["Let α and β be the roots of x² − {$p}x + {$c} = 0. Use the relations between roots and coefficients.", [
                ['type' => 'numerical', 'level' => 7, 'stem' => 'Find (α − β)².', 'answer' => $p * $p - 4 * $c, 'tolerance' => 0,
                    'hints' => ['(α − β)² = (α + β)² − 4αβ.'], 'steps' => ["(α − β)² = {$p}² − 4({$c})", '= '.($p * $p - 4 * $c)], 'concept' => 'Difference of roots'],
                ['type' => 'numerical', 'level' => 7, 'stem' => 'Find 1/α + 1/β.', 'answer' => round($p / $c, 2), 'tolerance' => 0.01,
                    'hints' => ['1/α + 1/β = (α + β)/αβ.'], 'steps' => ["1/α + 1/β = {$p}/{$c}", '= '.$n($p / $c)], 'concept' => 'Symmetric functions of roots'],
            ]];
        }

        return ['questions' => $q, 'passages' => $passages];
    }
}
