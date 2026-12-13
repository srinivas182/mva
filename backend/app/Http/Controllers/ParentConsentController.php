<?php

namespace App\Http\Controllers;

use App\Services\Identity\ConsentService;
use App\Services\Identity\PrivacyNotice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The page a parent opens from the WhatsApp or SMS link: read, agree or decline, withdraw later. */
class ParentConsentController extends Controller
{
    public function show(string $token, ConsentService $consents): View
    {
        $consent = $consents->findByToken($token);
        abort_unless($consent, 404);

        return view('parent-consent', [
            'consent' => $consent, 'student' => $consent->student, 'notice' => PrivacyNotice::toArray(), 'token' => $token,
            'expired' => $consent->status === 'pending' && $consent->expires_at?->isPast(),
        ]);
    }

    public function decide(Request $request, string $token, ConsentService $consents): RedirectResponse
    {
        $consent = $consents->findByToken($token);
        abort_unless($consent, 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['agree', 'decline'])], 'parent_name' => ['required', 'string', 'min:2', 'max:80'], 'confirm' => ['required_if:decision,agree', 'accepted_if:decision,agree']]);
        $consents->parentDecision($consent, $data['decision'] === 'agree', $data['parent_name']);

        return back();
    }

    public function withdraw(Request $request, string $token, ConsentService $consents): RedirectResponse
    {
        $consent = $consents->findByToken($token);
        abort_unless($consent && $consent->status === 'granted', 404);
        $request->validate(['confirm' => ['required', 'accepted']]);
        $consents->withdraw($consent->student, 'parent', $consent->id);

        return back();
    }
}
