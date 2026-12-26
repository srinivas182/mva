<?php

return [
    'coach' => [
        'blank' => 'Left blank: 0 marks. In JEE Advanced, a blank never loses marks, so leave it when you cannot prove any option.',
        'full' => 'Full +4: every correct option and nothing else. That is the skill IIT pays for.',
        'extra' => '{1} Ticking :options cost you: one wrong tick turns the whole answer into −1. Tick only what you can prove.|[2,*] Ticking :options cost you: one wrong tick turns the whole answer into −1. Tick only what you can prove.',
        'partial' => '{1} You scored +:marks with only right ticks. Ticking :options as well would have made it +4.|[2,*] You scored +:marks with only right ticks. Ticking :options as well would have made it +4.',
    ],
    'night' => 'Today\'s one-or-more ticks: :lost marks lost to wrong ticks, :left left by stopping short. Tomorrow, prove each option before you tick it. In matching lists, find one pair you are sure of and cross out every option without it.',
    'risk' => [
        'over' => 'Most marks went on extra ticks. In one-or-more questions, tick only the options you can prove; a sure +2 beats a risky −1.',
        'under' => 'You stopped short a few times. When you can prove an option, tick it: each proven tick moves you towards +4.',
        'good' => 'Your ticking was careful and complete. Keep proving every option before you tick it.',
    ],
];
