<?php

/*
 * Sprint 22A: the certificates a student may need for college admission (KEA, MCC, JoSAA).
 *
 * Each entry says who needs it (`when`), which counsellings ask for it, where it comes from, the
 * form name, roughly how long offices take, and why it matters. The student's own checklist is
 * built from their answers to a few questions (see App\Services\Admission\Certificates).
 *
 * Usual times are guidance only and shown as "usually"; HQ can override any entry in
 * HQ → Admission → Certificates (AppSetting 'admission.certificates'). Official links point to
 * government portals only. Certificate and RD numbers are never stored: only the status.
 *
 * `when` keys: always, karnataka, category:<list>, rural, kannada, kk, income_below:<band>,
 * pwd, central (MCC or JoSAA in the student's exams), ews.
 */
return [
    'questions' => [
        'state' => ['karnataka', 'other'],
        'category' => ['gm', 'sc', 'st', 'cat1', '2a', '2b', '3a', '3b'],
        'rural' => ['yes', 'no'],
        'kannada' => ['yes', 'no'],
        'kk' => ['yes', 'no'],
        'income' => ['below_2_5', '2_5_to_8', '8_to_10', 'above_10'],
        'pwd' => ['yes', 'no'],
    ],

    'statuses' => ['not_started', 'applied', 'ready', 'not_needed'],

    'items' => [
        'marks_10' => [
            'when' => ['always'], 'for' => ['kea', 'mcc', 'josaa'], 'office' => 'school', 'days' => 0,
        ],
        'aadhaar' => [
            'when' => ['always'], 'for' => ['kea', 'mcc', 'josaa'], 'office' => 'aadhaar', 'days' => 0,
            'link' => 'https://uidai.gov.in',
        ],
        'photos' => [
            'when' => ['always'], 'for' => ['kea', 'mcc', 'josaa'], 'office' => 'studio', 'days' => 1,
        ],
        'study_karnataka' => [
            'when' => ['karnataka'], 'for' => ['kea'], 'office' => 'school_beo', 'days' => 15,
            'link' => 'https://cetonline.karnataka.gov.in/kea/',
        ],
        'caste_d' => [
            'when' => ['karnataka', 'category:sc,st'], 'for' => ['kea'], 'office' => 'tahsildar', 'form' => 'Form D', 'days' => 21,
            'link' => 'https://nadakacheri.karnataka.gov.in',
        ],
        'caste_e' => [
            'when' => ['karnataka', 'category:cat1'], 'for' => ['kea'], 'office' => 'tahsildar', 'form' => 'Form E', 'days' => 21,
            'link' => 'https://nadakacheri.karnataka.gov.in',
        ],
        'caste_income_f' => [
            'when' => ['karnataka', 'category:2a,2b,3a,3b'], 'for' => ['kea'], 'office' => 'tahsildar', 'form' => 'Form F', 'days' => 21,
            'link' => 'https://nadakacheri.karnataka.gov.in',
        ],
        'caste_central' => [
            'when' => ['central', 'category:sc,st'], 'for' => ['mcc', 'josaa'], 'office' => 'tahsildar', 'form' => 'central format', 'days' => 21,
            'link' => 'https://nadakacheri.karnataka.gov.in',
        ],
        'obc_ncl_central' => [
            'when' => ['central', 'category:cat1,2a,2b,3a,3b'], 'for' => ['mcc', 'josaa'], 'office' => 'tahsildar', 'form' => 'OBC-NCL (central list)', 'days' => 21,
            'link' => 'https://nadakacheri.karnataka.gov.in',
        ],
        'ews' => [
            'when' => ['ews'], 'for' => ['kea', 'mcc', 'josaa'], 'office' => 'tahsildar', 'form' => 'EWS', 'days' => 21,
            'link' => 'https://nadakacheri.karnataka.gov.in',
        ],
        'income' => [
            'when' => ['income_below:8_to_10'], 'for' => ['kea', 'scholarships'], 'office' => 'tahsildar', 'days' => 15,
            'link' => 'https://nadakacheri.karnataka.gov.in',
        ],
        'rural' => [
            'when' => ['karnataka', 'rural'], 'for' => ['kea'], 'office' => 'school_beo', 'days' => 30,
        ],
        'kannada_medium' => [
            'when' => ['karnataka', 'kannada'], 'for' => ['kea'], 'office' => 'school_beo', 'days' => 30,
        ],
        'kk_371j' => [
            'when' => ['karnataka', 'kk'], 'for' => ['kea'], 'office' => 'assistant_commissioner', 'form' => 'Annexure-A', 'days' => 30,
            'link' => 'https://nadakacheri.karnataka.gov.in',
        ],
        'pwd' => [
            'when' => ['pwd'], 'for' => ['kea', 'mcc', 'josaa'], 'office' => 'medical_board', 'form' => 'UDID', 'days' => 45,
            'link' => 'https://www.swavlambancard.gov.in',
        ],
        // These two can only be got after the exam; they are listed so the family knows they are coming.
        'marks_12' => [
            'when' => ['always'], 'for' => ['kea', 'mcc', 'josaa'], 'office' => 'board', 'days' => 0, 'after_results' => true,
        ],
        'scorecard' => [
            'when' => ['always'], 'for' => ['kea', 'mcc', 'josaa'], 'office' => 'nta', 'days' => 0, 'after_results' => true,
            'link' => 'https://nta.ac.in',
        ],
    ],

    // What to carry to the taluk office (Nadakacheri) for caste, income and residence certificates.
    'carry' => ['aadhaar_both', 'ration_card', 'school_record', 'parent_caste', 'income_proof', 'photos'],

    // Reminders: monthly from Class 12 term 1 (June of the year before the exam), weekly in the
    // last two months before results (April–May of the exam year). Sent in the evening.
    'reminders' => ['start_month' => 6, 'final_months' => [4, 5], 'end_month' => 6, 'day' => 5, 'hour' => 18],
];
