<?php

// Sprint 22C: after results and the college predictor.
return [
    'note' => 'Based on the closing ranks of :year (final round). Ranks move every year, so this is a guide, not a promise.',
    'exams' => ['neet' => 'NEET UG', 'jee-main' => 'JEE Main', 'jee-advanced' => 'JEE Advanced'],
    'bands' => [
        'safe' => 'Safe: last year your rank was well inside the closing rank.',
        'likely' => 'Likely: close to last year’s closing rank.',
        'reach' => 'Reach: a little beyond last year’s closing rank. Worth listing high, in case ranks move.',
    ],
    'calm' => 'Whatever the number, there is a good next step. Here is what you can do this week.',
    'paths' => [
        'neet' => [
            'MBBS and BDS through MCC (All India Quota) and your state counselling.',
            'AYUSH courses (BAMS, BHMS, BUMS, BSMS) through the same NEET counselling.',
            'Other health courses Karnataka fills through KEA, such as nursing and allied health sciences. Check which exam or marks each one uses this year.',
            'Prepare again: a repeat year with Mayura starts from your own mistakes and the topics that cost you marks.',
        ],
        'jee' => [
            'IITs with a JEE Advanced rank, and NITs, IIITs and GFTIs with a JEE Main rank, through JoSAA and then CSAB.',
            'Engineering in Karnataka through KCET (your KCET rank, not JEE).',
            'State and private universities that admit on JEE Main scores.',
            'Prepare again: a repeat year with Mayura starts from your own mistakes and the topics that cost you marks.',
        ],
    ],
];
