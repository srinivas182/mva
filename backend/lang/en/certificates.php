<?php

// Sprint 22A: certificates ready early (student app and parent messages).
return [
    'questions' => [
        'state' => 'Where did you study Class 1 to 12?',
        'category' => 'Your category (as on your caste certificate)',
        'rural' => 'Did you study Class 1 to 10 in a rural school?',
        'kannada' => 'Did you study Class 1 to 10 in Kannada medium?',
        'kk' => 'Are you from the Kalyana Karnataka region (Article 371J)?',
        'income' => 'Family income in a year',
        'pwd' => 'Do you have a disability certificate or need one?',
    ],
    'options' => [
        'state' => ['karnataka' => 'Karnataka (7 years or more)', 'other' => 'Another state'],
        'category' => ['gm' => 'General merit', 'sc' => 'SC', 'st' => 'ST', 'cat1' => 'Category 1', '2a' => '2A', '2b' => '2B', '3a' => '3A', '3b' => '3B'],
        'rural' => ['yes' => 'Yes, all ten years', 'no' => 'No'],
        'kannada' => ['yes' => 'Yes, all ten years', 'no' => 'No'],
        'kk' => ['yes' => 'Yes', 'no' => 'No'],
        'income' => ['below_2_5' => 'Below ₹2.5 lakh', '2_5_to_8' => '₹2.5 to 8 lakh', '8_to_10' => '₹8 to 10 lakh', 'above_10' => 'Above ₹10 lakh'],
        'pwd' => ['yes' => 'Yes', 'no' => 'No'],
    ],
    'items' => [
        'marks_10' => ['name' => 'SSLC / Class 10 marks card', 'why' => 'Proof of date of birth and Class 10 pass. Every counselling asks for it.'],
        'aadhaar' => ['name' => 'Aadhaar card', 'why' => 'Your identity at registration and verification. Your name must match your marks cards.'],
        'photos' => ['name' => 'Passport-size photos (8)', 'why' => 'Needed at verification and reporting. Same photo as your exam application.'],
        'study_karnataka' => ['name' => 'Study certificate (7 years in Karnataka)', 'why' => 'Proves you can claim Karnataka state quota seats. Signed by your school head and countersigned by the BEO or DDPI.'],
        'caste_d' => ['name' => 'Caste certificate (Form D)', 'why' => 'For SC and ST reserved seats in KEA. It must carry an RD number: KEA checks it online.'],
        'caste_e' => ['name' => 'Caste certificate (Form E)', 'why' => 'For Category 1 reserved seats in KEA. It must carry an RD number: KEA checks it online.'],
        'caste_income_f' => ['name' => 'Caste and income certificate (Form F)', 'why' => 'For 2A, 2B, 3A and 3B reserved seats in KEA. It must carry an RD number and be valid this year.'],
        'caste_central' => ['name' => 'SC/ST certificate for central counselling', 'why' => 'MCC and JoSAA ask for the certificate in the Government of India format.'],
        'obc_ncl_central' => ['name' => 'OBC-NCL certificate (central list)', 'why' => 'MCC and JoSAA give OBC seats only with a non-creamy-layer certificate in the central format, issued in the current year.'],
        'ews' => ['name' => 'EWS certificate', 'why' => 'For EWS seats when the family income is below ₹8 lakh. Issued for the current year.'],
        'income' => ['name' => 'Income certificate', 'why' => 'For fee concessions and most scholarships. In the name of the student and father.'],
        'rural' => ['name' => 'Rural study certificate (Class 1–10)', 'why' => 'For the rural quota in KEA. Ten full years in rural schools, signed by each school head and countersigned by the BEO.'],
        'kannada_medium' => ['name' => 'Kannada medium certificate (Class 1–10)', 'why' => 'For the Kannada medium quota in KEA. Ten full years in Kannada medium, countersigned by the BEO.'],
        'kk_371j' => ['name' => 'Kalyana Karnataka (371J) eligibility certificate', 'why' => 'For seats reserved for the Kalyana Karnataka region. Issued by the Assistant Commissioner in Annexure-A.'],
        'pwd' => ['name' => 'Disability certificate (UDID)', 'why' => 'For PwD seats. Medical seats also need a check at a designated disability centre.'],
        'marks_12' => ['name' => 'PUC / Class 12 marks card', 'why' => 'Comes after your board results. Keep the original and copies ready.'],
        'scorecard' => ['name' => 'Exam admit card and scorecard', 'why' => 'Download from the NTA site after results. Keep the admit card safe from now.'],
    ],
    'offices' => [
        'school' => 'Your school', 'school_beo' => 'Your school head, countersigned by the BEO', 'aadhaar' => 'Aadhaar centre (only if details need correcting)',
        'studio' => 'Any photo studio', 'tahsildar' => 'Taluk office (Nadakacheri) or online at Nadakacheri', 'assistant_commissioner' => 'Assistant Commissioner, through the taluk office',
        'medical_board' => 'District medical board (apply on the UDID portal)', 'board' => 'Your PU college', 'nta' => 'NTA website',
    ],
    'carry' => [
        'aadhaar_both' => 'Aadhaar of the student and parent', 'ration_card' => 'Ration card', 'school_record' => 'School study or transfer certificate',
        'parent_caste' => "Father's caste certificate (if any)", 'income_proof' => 'Income proof or self-declaration', 'photos' => 'Two photos',
    ],
    'phase' => [
        'early' => 'Class 11: a good time to check that names and dates match on every document.',
        'steady' => 'Start now: taluk offices often take 3 to 4 weeks, and some certificates need ten years of school records.',
        'final' => 'Results are close. Finish anything still pending this week.',
        'after' => 'Counselling season: keep originals and two copies of each in one folder.',
    ],
    'next' => 'Start with: :name. Offices usually take about :days days.',
    'push' => [
        'title' => 'Certificates for college admission',
        'body' => ':ready of :total certificates ready.',
        'questions' => 'Answer 7 quick questions to see which certificates you need for counselling.',
    ],
    'parent' => [
        'default' => 'Parent',
        'progress' => ':ready of :total ready',
        'all_ready' => 'Everything is ready',
    ],
];
