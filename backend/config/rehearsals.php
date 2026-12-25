<?php

/*
 * Sprint 20B: exam-day rehearsals. Five full papers in the last eight weeks before the exam, on the
 * exam's weekday and at its time, each followed by a short debrief. The exam's date, time and
 * reporting time come from HQ's approved exam-day checklist (Sprint 14D), never from here.
 */
return [
    // Days before the exam: weeks 8, 6, 4, 2 and 1. Multiples of seven keep the exam's weekday.
    'days_before' => [56, 42, 28, 14, 7],

    // The skip rule: a question taking longer than this is marked and left for later.
    'skip_minutes' => 2,

    // Paper length in minutes, used for the day plan's end time.
    'minutes' => ['neet-ug' => 180, 'jee-main' => 180, 'jee-advanced' => 180],

    // JEE Main runs in two shifts; the student picks theirs. Times are NTA's usual ones and are
    // replaced by the checklist's when HQ approves it for the year.
    'shifts' => [
        'jee-main' => [
            'morning' => ['exam_time' => '09:00', 'reporting' => '07:00'],
            'afternoon' => ['exam_time' => '15:00', 'reporting' => '13:00'],
        ],
    ],

    // Paper or screen, as in the hall: NEET is pen and paper (OMR); JEE is on a computer.
    'mode' => ['neet-ug' => 'paper', 'jee-main' => 'screen', 'jee-advanced' => 'screen'],
];
