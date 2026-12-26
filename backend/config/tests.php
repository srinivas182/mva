<?php

/*
| JEE Advanced parts in IIT's order for each subject, each with its own marking and instructions.
*/
$advSections = static function (array $parts): array {
    $rules = [
        'single' => ['types' => ['single'], 'name' => 'single correct', 'marking' => ['right' => 3, 'wrong' => -1, 'blank' => 0],
            'instructions' => 'Each question has four options. ONLY ONE is correct. +3 if right, 0 if left, −1 in all other cases.'],
        'multiple' => ['types' => ['multiple'], 'name' => 'one or more', 'marking' => ['right' => 4, 'wrong' => -1, 'blank' => 0, 'partial' => 'jee-advanced'],
            'instructions' => 'ONE OR MORE options are correct. +4 if all correct options are chosen; +3, +2 or +1 if only correct options are chosen (fewer than all); 0 if left; −1 in all other cases.'],
        'numerical' => ['types' => ['numerical', 'integer'], 'name' => 'numerical', 'marking' => ['right' => 4, 'wrong' => 0, 'blank' => 0],
            'instructions' => 'The answer is a NUMERICAL VALUE. Type it with the on-screen keypad. +4 if right, 0 in all other cases.'],
        'match' => ['types' => ['match'], 'name' => 'matching lists', 'marking' => ['right' => 4, 'wrong' => -1, 'blank' => 0],
            'instructions' => 'Match each entry in List-I to the correct entry in List-II. ONLY ONE option has the right combination. +4 if right, 0 if left, −1 in all other cases.'],
        'passage' => ['types' => ['numerical', 'integer'], 'name' => 'question stems', 'marking' => ['right' => 2, 'wrong' => 0, 'blank' => 0], 'passage' => true, 'per_passage' => 2,
            'instructions' => 'Each question stem has two questions. The answer to each is a NUMERICAL VALUE. +2 if right, 0 in all other cases.'],
    ];
    $sections = [];
    foreach ([['Physics', []], ['Chemistry', []], ['Mathematics', ['Maths']]] as [$subject, $aliases]) {
        $sections[] = ['subject' => $subject, 'aliases' => $aliases, 'parts' => array_map(function ($p) use ($rules, $subject) {
            $r = $rules[$p[0]];

            return array_filter(['label' => "{$subject} · {$r['name']}", 'types' => $r['types'], 'count' => $p[1], 'marking' => $r['marking'],
                'instructions' => $r['instructions'], 'passage' => $r['passage'] ?? null, 'per_passage' => $r['per_passage'] ?? null]);
        }, $parts)];
    }

    return $sections;
};

/*
| Tests and mocks (Sprint 6). Exam blueprints follow the official patterns (checked 13 Dec 2026):
| - NEET UG: 180 compulsory single-answer questions (Physics 45, Chemistry 45, Biology 90), 180
|   minutes, +4 / −1.
| - JEE Main Paper 1: 75 questions, 25 per subject (20 single-answer + 5 numerical), 180 minutes,
|   +4 / −1 for both kinds.
| - JEE Advanced (Sprint 21B, from the official 2026 papers): two papers of 180 minutes, each with
|   Physics, Chemistry and Mathematics. Paper 1 per subject: 4 single (+3/−1), 4 one-or-more (+4,
|   partial +3/+2/+1, −1), 4 numerical (+4/0), 4 matching lists (+4/−1). Paper 2 per subject: 4 single,
|   5 one-or-more, 5 numerical, 2 question stems with two numerical answers each (+2/0). The pattern
|   changes every year: each part carries its own marking, editable in HQ.
| A new exam course adds a blueprint here (or in HQ); every screen comes from the same engine.
| HQ can change all of this (AppSetting tests.blueprints and tests.plan).
*/

return [
    'blueprints' => [
        'neet-ug' => [
            'name' => 'NEET UG',
            'minutes' => 180,
            'marking' => ['right' => 4, 'wrong' => -1, 'blank' => 0],
            'sections' => [
                ['subject' => 'Physics', 'parts' => [['label' => 'Physics', 'types' => ['single'], 'count' => 45]]],
                ['subject' => 'Chemistry', 'parts' => [['label' => 'Chemistry', 'types' => ['single'], 'count' => 45]]],
                ['subject' => 'Biology', 'aliases' => ['Botany', 'Zoology'], 'parts' => [['label' => 'Biology', 'types' => ['single'], 'count' => 90]]],
            ],
        ],
        'jee-main' => [
            'name' => 'JEE Main',
            'minutes' => 180,
            'marking' => ['right' => 4, 'wrong' => -1, 'blank' => 0],
            'sections' => [
                ['subject' => 'Physics', 'parts' => [
                    ['label' => 'Physics A', 'types' => ['single'], 'count' => 20],
                    ['label' => 'Physics B', 'types' => ['numerical', 'integer'], 'count' => 5],
                ]],
                ['subject' => 'Chemistry', 'parts' => [
                    ['label' => 'Chemistry A', 'types' => ['single'], 'count' => 20],
                    ['label' => 'Chemistry B', 'types' => ['numerical', 'integer'], 'count' => 5],
                ]],
                ['subject' => 'Mathematics', 'aliases' => ['Maths'], 'parts' => [
                    ['label' => 'Mathematics A', 'types' => ['single'], 'count' => 20],
                    ['label' => 'Mathematics B', 'types' => ['numerical', 'integer'], 'count' => 5],
                ]],
            ],
        ],

        'jee-advanced' => [
            'name' => 'JEE Advanced',
            'minutes' => 180,
            'units_from' => 'jee-main',
            'marking' => ['right' => 4, 'wrong' => -1, 'blank' => 0],
            'papers' => [
                1 => ['sections' => $advSections([
                    ['single', 4], ['multiple', 4], ['numerical', 4], ['match', 4],
                ])],
                2 => ['sections' => $advSections([
                    ['single', 4], ['multiple', 5], ['numerical', 5], ['passage', 4],
                ])],
            ],
        ],
    ],

    // Kinds of test. Chapter and weekly tests use the exam's marking and answer formats.
    'plan' => [
        'chapter' => ['questions' => 15, 'minutes' => 20],
        // Sprint 19A: a topic test inside the topic pack.
        'topic' => ['questions' => 10, 'minutes' => 15],
        // Sprint 19C: a part test across the chapters of one revision pack.
        'part' => ['questions' => 30, 'minutes' => 40],
        'weekly' => ['questions' => 30, 'minutes' => 45, 'day' => 0], // 0 = Sunday
        'mini_mock' => ['scale' => 0.25], // a quarter of the full paper, a quarter of the time
        'mock' => ['scale' => 1],
        'level_mix' => [1 => 5, 2 => 25, 3 => 40, 4 => 25, 5 => 5], // per cent, for mocks
        'late_grace_minutes' => 10,
    ],
];
