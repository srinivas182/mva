<?php

// Sprint 22E: the free MVA talent search and scholarship seats.
return [
    'rules' => 'One paper for everyone, on the exam screen. Stay on the test screen: leaving it is counted. No camera and no photo. You get your own score; nobody sees a rank list.',
    'closed' => 'This talent search is not open right now.',
    'flags' => [
        'away' => 'Left the test screen :n times',
        'fast' => 'Very fast answers (median :s seconds) with a high score',
        'same' => 'The same wrong answers, in the same places, as another student',
    ],
    'push' => [
        'title' => 'You won a scholarship seat',
        'body' => 'Well done! Free Mayura access for :days days, funded by :sponsor. Keep going.',
    ],
];
