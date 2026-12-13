<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Integration;
use App\Models\ParentMessage;
use App\Services\Identity\Phone;
use App\Services\Integrations\Catalogue;
use App\Services\Messaging\ParentBot;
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
    public function index(ParentBot $bot): Response
    {
        $contacts = $bot->syncContacts();
        $sample = $contacts->first();

        return Inertia::render('hq/parents/index', [
            'settings' => ParentBot::settings() + ['contact' => (string) AppSetting::get('parents.contact', ''), 'tips_whatsapp' => (bool) AppSetting::get('tips.whatsapp', false)],
            'whatsapp' => Catalogue::connected(Integration::KIND_WHATSAPP),
            'webhook' => route('webhooks.whatsapp'),
            'templates' => [
                ['name' => 'mva_parent_weekly', 'category' => 'Utility', 'text' => "Namaste {{1}}, here is {{2}}'s week at Mayura Virtual Academy. Days studied: {{3}}. Tests: {{4}}. Getting stronger in: {{5}}. Next week: {{6}}. Reply PLAN for this week's plan, HELP for help, or STOP to stop these messages."],
                ['name' => 'mva_daily_tip', 'category' => 'Utility', 'text' => '{{1}} from Gargi, your AI coach at Mayura Virtual Academy: {{2}} Open the app for the full tip.'],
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
            'contact' => ['nullable', 'string', 'max:120'], 'tips_whatsapp' => ['required', 'boolean'],
        ]);
        AppSetting::put('parents.weekly', ['on' => (bool) $d['on'], 'day' => (int) $d['day'], 'hour' => (int) $d['hour']]);
        AppSetting::put('parents.contact', trim((string) ($d['contact'] ?? '')));
        AppSetting::put('tips.whatsapp', (bool) $d['tips_whatsapp']);

        return back()->with('success', 'Saved.');
    }
}
