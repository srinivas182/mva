<?php

/*
 * Sprint 14D: the exam-day checklist as first drafted from NTA's 2026 information bulletins and
 * admit-card instructions (NEET UG 2026, JEE Main 2026). This is only the draft HQ starts from:
 * NTA changes details every year, so HQ checks every line against the new bulletin and approves it
 * (HQ → Exam checklist) before students see it. Nothing here reaches a student until approved.
 *
 * Groups: before (the days before), documents, wear, carry, leave (do not bring), timing.
 */

return [
    'groups' => ['before', 'documents', 'wear', 'carry', 'leave', 'timing'],
    'drafts' => [
        'neet-ug' => [
            'source' => 'NTA NEET (UG) 2026 information bulletin and admit card',
            'exam_time' => '14:00',
            'reporting' => '13:30',
            'items' => [
                'before' => [
                    'Download your admit card from the NTA website and print it on A4 paper.',
                    'Check your name, photo, exam centre and reporting time on the admit card.',
                    'Visit or map your exam centre a day early and plan how long the journey takes.',
                    'Paste the same passport-size photo you uploaded on the form (keep one extra).',
                ],
                'documents' => [
                    'Printed admit card (with the undertaking filled in, photo pasted and signed where asked).',
                    'One passport-size photo, the same as on your form, for the attendance sheet.',
                    'An original, valid photo ID (Aadhaar, school ID, passport, voter ID or another ID NTA lists).',
                    'PwD certificate, if you are claiming a scribe or extra time.',
                ],
                'wear' => [
                    'Light-coloured, half-sleeved clothes; no big buttons, brooches or badges.',
                    'Slippers or low-heeled sandals; no shoes.',
                    'No jewellery, metal items, watch or cap.',
                    'If you wear customary or religious dress, reach the centre at least an hour before the last reporting time for checking.',
                ],
                'carry' => [
                    'A simple transparent water bottle.',
                    'Hand sanitiser (small) if allowed on your admit card.',
                    'Diabetic students: sugar tablets or fruit and a transparent water bottle, as the bulletin allows.',
                ],
                'leave' => [
                    'Mobile phone, earphones, smart watch, calculator or any electronic device.',
                    'Paper, notes, geometry box, pencil box, pen (the centre gives you a pen).',
                    'Wallet, handbag, goggles, belt, food (unless allowed for medical reasons).',
                ],
                'timing' => [
                    'Reach well before the reporting time on your admit card; gates close at the time printed and late students are not let in.',
                    'Fill in your details on the test booklet and OMR sheet when told (1:50 pm); the paper starts at 2:00 pm.',
                    'Do not leave the hall before the paper ends at 5:00 pm; hand in the OMR sheet to the invigilator.',
                ],
            ],
        ],
        'jee-main' => [
            'source' => 'NTA JEE (Main) 2026 information bulletin and admit card',
            'exam_time' => '09:00',
            'reporting' => '07:00',
            'items' => [
                'before' => [
                    'Download your admit card from the NTA website and print it on A4 paper.',
                    'Check your shift, centre and reporting time; shifts are 9:00 am and 3:00 pm.',
                    'Visit or map your exam centre a day early and plan how long the journey takes.',
                    'Fill in the self-declaration (undertaking) on the admit card and paste your photo.',
                ],
                'documents' => [
                    'Printed admit card with the self-declaration filled in and your photo pasted.',
                    'One passport-size photo, the same as on your form, for the attendance sheet.',
                    'An original, valid photo ID (Aadhaar, school ID, passport, voter ID or another ID NTA lists).',
                    'PwD certificate, if you are claiming a scribe or extra time.',
                ],
                'wear' => [
                    'Comfortable, light clothes; no clothes with big buttons or many metal parts.',
                    'Simple footwear; no jewellery or metal items.',
                    'If you wear customary or religious dress, reach early for checking.',
                ],
                'carry' => [
                    'A simple transparent ballpoint pen.',
                    'A simple transparent water bottle.',
                    'Diabetic students: sugar tablets or fruit, as the bulletin allows.',
                ],
                'leave' => [
                    'Mobile phone, earphones, smart watch, calculator or any electronic device.',
                    'Paper, notes, log tables, geometry box (rough sheets are given at the centre).',
                    'Wallet, bag, goggles, food (unless allowed for medical reasons).',
                ],
                'timing' => [
                    'Reach well before the reporting time on your admit card; gates close at the time printed.',
                    'Read the instructions on the computer screen before the paper starts.',
                    'Write rough work only on the sheets given, and hand them in at the end.',
                ],
            ],
        ],
    ],
];
