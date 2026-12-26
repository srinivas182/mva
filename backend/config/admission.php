<?php

/*
 * Sprint 22B: counselling guides (KEA, MCC, JoSAA, CSAB), the choice-filling practice and the
 * decision explainers. The words live in lang/en/admission.php; dates and fees are entered by HQ
 * each year (admission_events), with the official notice link, because they change every year.
 */
return [
    'guides' => [
        'kea' => [
            'track' => 'neet', 'state' => 'karnataka', 'link' => 'https://cetonline.karnataka.gov.in/kea/',
            'steps' => ['register', 'link_roll', 'verify', 'merit', 'options', 'mock', 'round1', 'report', 'later'],
            'decisions' => ['kea_choice2', 'kea_choice3', 'kea_quit'],
        ],
        'mcc' => [
            'track' => 'neet', 'link' => 'https://mcc.nic.in',
            'steps' => ['register', 'choices', 'round1', 'report', 'round2', 'round3', 'stray'],
            'decisions' => ['mcc_upgrade', 'mcc_late_exit'],
        ],
        'josaa' => [
            'track' => 'jee', 'link' => 'https://josaa.nic.in',
            'steps' => ['register', 'mock', 'lock', 'round1', 'online_report', 'queries', 'rounds', 'physical', 'csab'],
            'decisions' => ['freeze', 'float', 'slide'],
        ],
        'csab' => [
            'track' => 'jee', 'link' => 'https://csab.nic.in',
            'steps' => ['register', 'choices', 'rounds', 'report'],
            'decisions' => [],
        ],
    ],

    // Official sites only: HQ links must end in one of these.
    'official_hosts' => ['.gov.in', '.nic.in', '.ac.in'],

    // The choice-filling practice: ten practice colleges (not real ones), a practice rank and a
    // family budget. Allotment goes down the student's order and gives the first college whose
    // closing rank the student is within. `want` is how much the student said they want it.
    'practice' => [
        'rank' => 4200,
        'budget' => 150000,
        'colleges' => [
            ['id' => 'p1', 'name' => 'F', 'type' => 'government', 'fee' => 60000, 'km' => 380, 'closing' => 1900, 'want' => 10],
            ['id' => 'p2', 'name' => 'B', 'type' => 'government', 'fee' => 60000, 'km' => 45, 'closing' => 3100, 'want' => 9],
            ['id' => 'p3', 'name' => 'H', 'type' => 'government', 'fee' => 60000, 'km' => 160, 'closing' => 4800, 'want' => 8],
            ['id' => 'p4', 'name' => 'D', 'type' => 'government', 'fee' => 60000, 'km' => 420, 'closing' => 6200, 'want' => 7],
            ['id' => 'p5', 'name' => 'A', 'type' => 'private_govt_quota', 'fee' => 140000, 'km' => 30, 'closing' => 5400, 'want' => 6],
            ['id' => 'p6', 'name' => 'J', 'type' => 'private_govt_quota', 'fee' => 140000, 'km' => 260, 'closing' => 9800, 'want' => 5],
            ['id' => 'p7', 'name' => 'C', 'type' => 'government', 'fee' => 60000, 'km' => 520, 'closing' => 7400, 'want' => 4],
            ['id' => 'p8', 'name' => 'E', 'type' => 'private', 'fee' => 1100000, 'km' => 20, 'closing' => 15000, 'want' => 3],
            ['id' => 'p9', 'name' => 'G', 'type' => 'private_govt_quota', 'fee' => 140000, 'km' => 600, 'closing' => 12000, 'want' => 2],
            ['id' => 'p10', 'name' => 'I', 'type' => 'private', 'fee' => 1400000, 'km' => 90, 'closing' => 22000, 'want' => 1],
        ],
    ],

    // Calendar reminders: the day before a step opens and on its last day, at 7:40 am.
    'reminders' => ['hour' => 7, 'minute' => 40],
];
