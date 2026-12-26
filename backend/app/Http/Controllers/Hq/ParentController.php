<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Integration;
use App\Models\ParentMessage;
use App\Services\Costs\Rates;
use App\Services\Identity\Phone;
use App\Services\Integrations\Catalogue;
use App\Services\Messaging\ParentBot;
use App\Services\Messaging\StudentWhatsapp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Parents on WhatsApp (Sprint 7D): when the Sunday summary goes, the template texts to
 * register with Meta, a preview, the WhatsApp tips switch (off by default) and the message log.
 * Parents' own words are never stored, so the log shows only which reply they chose.
 */
class ParentController extends Controller
{
    public function index(ParentBot $bot, Rates $rates): Response
    {
        $contacts = $bot->syncContacts();
        $sample = $contacts->first();

        return Inertia::render('hq/parents/index', [
            'settings' => ParentBot::settings() + ['contact' => (string) AppSetting::get('parents.contact', ''), 'tips_whatsapp' => (bool) AppSetting::get('tips.whatsapp', false),
                'daily_practice' => StudentWhatsapp::practiceOn()],
            // Sprint 23A: one utility template a day per student on the practice route; replies within 24 hours are free.
            'practice_cost' => round(30 * (float) ($rates->all()['message']['whatsapp_utility'] ?? 0.16), 2),
            'whatsapp' => Catalogue::connected(Integration::KIND_WHATSAPP),
            'webhook' => route('webhooks.whatsapp'),
            'templates' => [
                ['name' => 'mva_parent_weekly', 'category' => 'Utility', 'text' => "Namaste {{1}}, here is {{2}}'s week at Mayura Virtual Academy. Days studied: {{3}}. Tests: {{4}}. Getting stronger in: {{5}}. Next week: {{6}}. Reply PLAN for this week's plan, HELP for help, or STOP to stop these messages."],
                ['name' => 'mva_daily_tip', 'category' => 'Utility', 'text' => '{{1}} from Gargi, your AI coach at Mayura Virtual Academy: {{2}} Open the app for the full tip.'],
                // Sprints 22–23: certificates and scholarships for parents (Kannada), question of the day and daily practice for students.
                ['name' => 'mva_parent_certificates_kn', 'category' => 'Utility', 'text' => 'ನಮಸ್ಕಾರ {{1}}. {{2}} ಅವರ ಕಾಲೇಜು ಪ್ರವೇಶಕ್ಕೆ ಬೇಕಾದ ಪ್ರಮಾಣಪತ್ರಗಳು: {{3}}. ಇನ್ನೂ ಬೇಕಾದವು: {{4}}. ತಾಲೂಕು ಕಚೇರಿಗೆ (ನಾಡಕಚೇರಿ) ತೆಗೆದುಕೊಂಡು ಹೋಗಿ: {{5}}. ಸಂದೇಶ ನಿಲ್ಲಿಸಲು STOP ಎಂದು ಉತ್ತರಿಸಿ. – ಮಯೂರ ವರ್ಚುವಲ್ ಅಕಾಡೆಮಿ'],
                ['name' => 'mva_parent_scholarship_kn', 'category' => 'Utility', 'text' => 'ನಮಸ್ಕಾರ {{1}}. {{2}} ಅವರಿಗೆ ಸೂಕ್ತವಾಗಬಹುದಾದ ವಿದ್ಯಾರ್ಥಿವೇತನ: {{3}}. ಕೊನೆಯ ದಿನಾಂಕ: {{4}}. ಅಧಿಕೃತ ಪೋರ್ಟಲ್‌ನಲ್ಲಿ ಪರಿಶೀಲಿಸಿ ಅರ್ಜಿ ಸಲ್ಲಿಸಿ. – ಮಯೂರ ವರ್ಚುವಲ್ ಅಕಾಡೆಮಿ'],
                ['name' => 'mva_question_of_the_day', 'category' => 'Utility', 'text' => 'Question of the day from {{1}}: {{2}} The answer comes at {{3}}. Reply STOP to stop.'],
                ['name' => 'mva_daily_practice', 'category' => 'Utility', 'text' => 'Your 5 questions for today ({{1}}). Question 1: {{2}} Reply with your answer. Reply STOP to stop.'],
            ],
            'counts' => [
                'parents' => $contacts->count(),
                'stopped' => $contacts->whereNotNull('stopped_at')->count(),
                'sent_week' => ParentMessage::query()->where('kind', 'weekly')->where('direction', 'out')->where('created_at', '>=', now()->subDays(7))->count(),
            ],
            'preview' => $sample ? array_diff_key($bot->weekly($sample), ['raw' => 1]) : null,
            'log' => ParentMessage::query()->with('contact')->latest('id')->limit(40)->get()->map(fn (ParentMessage $m) => [
                'id' => $m->id, 'at' => $m->created_at?->timezone('Asia/Kolkata')->format('d M, g:i a'), 'direction' => $m->direction, 'kind' => $m->kind,
                'status' => $m->status, 'phone' => $m->contact ? Phone::mask($m->contact->phone) : null,
            ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'on' => ['required', 'boolean'], 'day' => ['required', 'integer', 'between:0,6'], 'hour' => ['required', 'integer', 'between:6,21'],
            'contact' => ['nullable', 'string', 'max:120'], 'tips_whatsapp' => ['required', 'boolean'], 'daily_practice' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('daily_practice', $d)) {
            AppSetting::put('whatsapp.daily_on', (bool) $d['daily_practice']);
        }
        AppSetting::put('parents.weekly', ['on' => (bool) $d['on'], 'day' => (int) $d['day'], 'hour' => (int) $d['hour']]);
        AppSetting::put('parents.contact', trim((string) ($d['contact'] ?? '')));
        AppSetting::put('tips.whatsapp', (bool) $d['tips_whatsapp']);

        return back()->with('success', 'Saved.');
    }
}
