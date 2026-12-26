<?php

// Sprint 22B: counselling guides. Dates and fees come from HQ each year (admission_events), never from here.
return [
    'check' => 'Rules change every year. Always read this year’s information bulletin on the official site.',
    'not_announced' => 'Not announced yet. Mayura will remind you when it is.',
    'last_year' => 'Last year (:year)',
    'unverified' => 'from news reports; check the official notice',
    'guides' => [
        'kea' => [
            'name' => 'KEA: Karnataka state quota (MBBS, BDS, AYUSH)',
            'short' => 'KEA',
            'who' => 'For NEET students who studied in Karnataka. Government seats in Karnataka colleges, private colleges’ government quota, and other state-quota seats.',
            'steps' => [
                'register' => ['title' => 'Apply on the KEA portal', 'what' => 'Fill the online application and pay the fee. Use the same name and date of birth as your marks cards.', 'docs' => 'Photo, signature, Class 10 and 12 details, category and special-quota claims (rural, Kannada medium, 371J).'],
                'link_roll' => ['title' => 'Link your NEET roll number', 'what' => 'Enter your NEET roll number so KEA can fetch your NEET score and rank.'],
                'verify' => ['title' => 'Document verification', 'what' => 'Most claims are checked online (RD numbers for caste, income and 371J; SATS for study records). Some students must book a slot and visit a verification centre. Download your verification slip.', 'docs' => 'Originals and copies of every certificate on your list.'],
                'merit' => ['title' => 'Merit list', 'what' => 'KEA publishes the state merit list. Check that your category and quotas are shown correctly; raise a query at once if not.'],
                'options' => ['title' => 'Option entry', 'what' => 'List colleges and courses in the order you want them. Put the one you want most first, even if it looks out of reach. Never list a college you would not join.'],
                'mock' => ['title' => 'Mock allotment', 'what' => 'A trial result from your options. Use it to reorder or add options before the real round. It is not a seat.'],
                'round1' => ['title' => 'Round 1 allotment and your choice', 'what' => 'If you get a seat, you pick one of four choices: accept and join; accept but wait for a better seat; reject and wait for a better seat; or quit counselling. Read what each one means below.'],
                'report' => ['title' => 'Pay the fee and report', 'what' => 'Pay the fee, download the admission order and report to the college with originals before the last date. Missing the date can cost the seat.'],
                'later' => ['title' => 'Round 2 and later rounds', 'what' => 'New options can be added before round 2. Rules for leaving a seat get stricter in later rounds.'],
            ],
        ],
        'mcc' => [
            'name' => 'MCC: All India Quota (MBBS, BDS)',
            'short' => 'MCC',
            'who' => 'For every NEET student. 15% All India Quota seats in government colleges, and AIIMS, JIPMER, central and deemed universities. No domicile needed for AIQ seats.',
            'steps' => [
                'register' => ['title' => 'Register on mcc.nic.in', 'what' => 'Register with your NEET roll number and pay the registration fee and the security deposit. Read the refund rules first.'],
                'choices' => ['title' => 'Fill and lock choices', 'what' => 'List colleges in the order you want them, most wanted first. Lock them before the deadline; unlocked choices are locked automatically.'],
                'round1' => ['title' => 'Round 1 result', 'what' => 'If you get a seat, download the allotment letter.'],
                'report' => ['title' => 'Report to the college', 'what' => 'Report with originals before the last date and choose whether you want to be considered for a better seat in the next round.', 'docs' => 'Allotment letter, NEET admit card and scorecard, Class 10 and 12 marks cards, ID proof, photos, category certificate in the central format.'],
                'round2' => ['title' => 'Round 2', 'what' => 'Fill fresh choices. A better seat here replaces the earlier one.'],
                'round3' => ['title' => 'Round 3', 'what' => 'The last regular round. Leaving a seat from now on usually costs the security deposit.'],
                'stray' => ['title' => 'Stray vacancy round', 'what' => 'Seats left over after round 3, for students who are not holding a seat. Read who can join before registering.'],
            ],
        ],
        'josaa' => [
            'name' => 'JoSAA: IITs, NITs, IIITs and GFTIs',
            'short' => 'JoSAA',
            'who' => 'For JEE students. IITs need a JEE Advanced rank; NITs, IIITs and GFTIs use the JEE Main rank.',
            'steps' => [
                'register' => ['title' => 'Register and fill choices on josaa.nic.in', 'what' => 'Register after the JEE Advanced result and fill institute–branch choices, most wanted first. You can change them until they are locked.'],
                'mock' => ['title' => 'Mock allocations', 'what' => 'Two trial results from your choices. Use them to reorder or add choices. They are not seats.'],
                'lock' => ['title' => 'Lock your choices', 'what' => 'Lock before the deadline; choices still open are locked automatically.'],
                'round1' => ['title' => 'Round 1 seat allocation', 'what' => 'Check your allocation on the portal.'],
                'online_report' => ['title' => 'Online reporting', 'what' => 'Pay the seat acceptance fee, upload documents and pick Freeze, Float or Slide before the deadline. Missing it cancels the seat.', 'docs' => 'JEE scorecards, Class 10 and 12 marks cards, ID proof, photos, category or PwD certificate if claimed.'],
                'queries' => ['title' => 'Answer document queries', 'what' => 'If the verifying institute raises a query, answer it on the portal before the deadline.'],
                'rounds' => ['title' => 'Rounds 2 to the last round', 'what' => 'Float and Slide may move you up. You may withdraw only in the windows JoSAA announces.'],
                'physical' => ['title' => 'Report at the institute', 'what' => 'After the last round, report at the institute on the date it gives, with originals.'],
                'csab' => ['title' => 'CSAB special rounds', 'what' => 'Seats left at NITs, IIITs and GFTIs are filled by CSAB after JoSAA. See the CSAB guide.'],
            ],
        ],
        'csab' => [
            'name' => 'CSAB: special rounds for NITs, IIITs and GFTIs',
            'short' => 'CSAB',
            'who' => 'For JEE Main students after JoSAA ends, whether or not JoSAA gave them a seat. Read this year’s rules on who can join.',
            'steps' => [
                'register' => ['title' => 'Register on csab.nic.in', 'what' => 'Register and pay the fee in the window CSAB announces.'],
                'choices' => ['title' => 'Fill choices', 'what' => 'Only vacant seats are offered. List them most wanted first.'],
                'rounds' => ['title' => 'Special rounds', 'what' => 'Check each round’s result and accept on time.'],
                'report' => ['title' => 'Report', 'what' => 'Pay the fee, upload documents and report as CSAB instructs.'],
            ],
        ],
    ],
    'decisions' => [
        'freeze' => ['title' => 'Freeze', 'means' => 'I accept this seat and leave the process. No more upgrades.', 'when' => 'When this is the seat you want most among those you can still get.'],
        'float' => ['title' => 'Float', 'means' => 'I accept this seat, but move me to a higher choice at any institute if one opens up.', 'when' => 'When a higher choice at another institute is still possible and you would join it.'],
        'slide' => ['title' => 'Slide', 'means' => 'I accept this institute, but move me to a higher branch choice at the same institute if one opens up.', 'when' => 'When you like the institute and only want a better branch there.'],
        'kea_choice2' => ['title' => 'Accept and wait for better', 'means' => 'You keep this seat and pay the fee, and you stay in the next round for a higher option.', 'when' => 'When you would happily join this seat but a higher option is still possible.'],
        'kea_choice3' => ['title' => 'Reject and wait for better', 'means' => 'You give up this seat and stay in the next round only for higher options.', 'when' => 'Only when you would truly not join this seat. You may end up with nothing.'],
        'kea_quit' => ['title' => 'Quit counselling', 'means' => 'You leave KEA counselling.', 'when' => 'When you have a seat elsewhere you will join.'],
        'mcc_upgrade' => ['title' => 'Join and ask for an upgrade', 'means' => 'You join the allotted college and stay in the next round for a higher choice.', 'when' => 'When a higher choice is still possible and you would move.'],
        'mcc_late_exit' => ['title' => 'Leaving a seat in later rounds', 'means' => 'In later rounds, leaving a seat usually means losing the security deposit and sometimes the right to take part further.', 'when' => 'Read the bulletin before you accept any seat in round 3 or the stray round.'],
    ],
    // Scenario questions for the decisions (answered in the app; nothing stored).
    'scenarios' => [
        'josaa' => [
            ['q' => 'You got your 3rd choice: NIT Surathkal, Civil. Your 1st choice is NIT Surathkal, Computer Science, and your 2nd is NIT Trichy, Computer Science. You would join any of them.', 'options' => ['freeze', 'float', 'slide'], 'answer' => 'float', 'why' => 'Your 2nd choice is at another institute, so only Float can move you there. Slide would only look at Surathkal branches.'],
            ['q' => 'You got NIT Warangal, Electrical. All your higher choices are other branches at NIT Warangal.', 'options' => ['freeze', 'float', 'slide'], 'answer' => 'slide', 'why' => 'Slide keeps you at Warangal and moves you up to a better branch there if one opens up.'],
            ['q' => 'You got your 1st choice.', 'options' => ['freeze', 'float', 'slide'], 'answer' => 'freeze', 'why' => 'There is nothing higher to move to, so Freeze and relax.'],
        ],
        'kea' => [
            ['q' => 'Round 1 gives you a government seat 160 km away. A college near home that you want more is still possible in round 2. You would happily join either.', 'options' => ['kea_choice2', 'kea_choice3', 'kea_quit'], 'answer' => 'kea_choice2', 'why' => 'Accepting keeps this seat safe while you wait for the one you want more.'],
        ],
    ],
    'practice' => [
        'title' => 'Practise choice filling',
        'lead' => 'Your practice rank is :rank and your family can pay up to :budget a year. Your wish list is shown on each card. Order the colleges, remove any you would not join, then see what you would get.',
        'college' => 'Practice College :n',
        'types' => ['government' => 'Government', 'private_govt_quota' => 'Private (government quota)', 'private' => 'Private (management)'],
        'result' => [
            'best' => 'You got :got, the best seat within your reach. You ordered by what you want, and that is the whole trick.',
            'lower' => 'You got :got. You were also within reach of :better, which you wanted more, but you placed :got above it. The system gives the first college in your order that your rank reaches.',
            'unaffordable' => 'You got :got, but the fee is above what your family can pay. Never list a college you would not join: if you are allotted it, you may lose the seat and the fee.',
            'none' => 'No seat this time: every college left in your list closed before your rank. Add more colleges you would join, lower in the order.',
            'out_of_reach' => 'Out of reach this year: :list. Putting the colleges you want most at the top never costs you a seat, even when they turn out to be out of reach.',
        ],
        'closing' => 'Last rank admitted: :rank',
        'fee' => 'Fee :fee a year',
        'km' => ':km km from home',
        'wish' => 'Your wish: #:n',
    ],
    'calendar' => [
        'opens' => ':step opens tomorrow (:guide).',
        'closes' => 'Last day today: :step (:guide).',
        'title' => 'Counselling today',
    ],
];
