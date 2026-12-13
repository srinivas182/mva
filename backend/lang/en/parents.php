<?php

/*
 * Sprint 7D: the parent WhatsApp bot. Warm, short, about effort. Never wellbeing, never rank,
 * never pressure; marks only when the student chooses to share them.
 *
 * The Sunday summary is a WhatsApp utility template that HQ registers in WhatsApp Manager with
 * this text (the six values are filled in by MVA):
 *   Namaste {{1}}, here is {{2}}'s week at Mayura Virtual Academy. Days studied: {{3}}. Tests: {{4}}.
 *   Getting stronger in: {{5}}. Next week: {{6}}. Reply PLAN for this week's plan, HELP for help, or STOP to stop these messages.
 */
return [
    'parent' => 'Parent',
    'days' => ':days of 7 days, about :time',
    'days_none' => 'a quieter week; a fresh start is ready for Monday',
    'test_done' => 'weekly test done',
    'test_done_marks' => 'weekly test done, :score out of :max (shared by :name)',
    'test_not_yet' => 'weekly test not taken this week',
    'stronger_none' => 'steady practice this week',
    'next_none' => 'the next chapters in the plan',
    'hours' => ':h h :m min',
    'minutes' => ':m min',

    'plan_title' => ':name\'s plan for the next 7 days:',
    'plan_test' => 'Weekly test on :day.',
    'plan_empty' => ':name\'s plan for this week is being set up. Check again tomorrow.',
    'help' => "Mayura Virtual Academy — parent messages.\nEvery Sunday you get a short summary of :names's week: days studied, tests done and chapters getting stronger.\n\nReply:\nPLAN — this week's plan\nPAY — plans and a link to pay on our website\nSTOP — stop these messages\nSTART — start them again\n\nFor anything else, write to :contact.",
    'help_contact' => 'us through the app',
    'stop' => 'Done. You will not get weekly summaries any more. Reply START any time to get them again. This does not change your consent; to withdraw consent, use the link in your consent message.',
    'start' => 'Welcome back. You will get :names\'s summary every Sunday.',
    'unknown' => 'Sorry, we did not recognise this number. If your child uses Mayura Virtual Academy, they can add you as their parent in the app.',
    'pay_soon' => 'Payments for :name open soon. Studying stays open until then.',
    'pay_ended' => ":name's plan has ended. Lessons, practice and tests open again as soon as a plan is paid.",
    'pay_left' => ':name has :days days left on the current plan. Paying now adds time after that, so no day is lost.',
    'pay_link' => "Choose a plan and pay on our website (link valid 7 days):\n:link",
];
