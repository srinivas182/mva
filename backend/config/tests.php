<?php

/*
| Tests and mocks (Sprint 6). Exam blueprints follow the official patterns (checked 13 Dec 2026):
| - NEET UG: 180 compulsory single-answer questions (Physics 45, Chemistry 45, Biology 90), 180
|   minutes, +4 / −1.
| - JEE Main Paper 1: 75 questions, 25 per subject (20 single-answer + 5 numerical), 180 minutes,
|   +4 / −1 for both kinds.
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
