<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StaffPasskey;
use App\Services\Security\Passkeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 26B: Settings → Passkeys. Add a passkey (fingerprint, face, phone or security key) and remove old ones. */
class PasskeyController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/passkeys', [
            'passkeys' => StaffPasskey::query()->where('user_id', $request->user()->id)->latest()->get()
                ->map(fn (StaffPasskey $p) => ['id' => $p->id, 'name' => $p->name, 'added' => $p->created_at?->toIso8601String(), 'used' => $p->last_used_at?->toIso8601String()]),
            'required' => Passkeys::requiredFor($request->user()),
        ]);
    }

    public function options(Request $request, Passkeys $passkeys): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        return response()->json($passkeys->registerOptions($request, $request->user()));
    }

    public function store(Request $request, Passkeys $passkeys): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'clientDataJSON' => ['required', 'string', 'max:4000'],
            'attestationObject' => ['required', 'string', 'max:20000'],
        ]);
        $key = $passkeys->register($request, $request->user(), $d, (string) ($d['name'] ?? ''));
        AuditLog::record('user.passkey_added', $request->user(), ['name' => $key->name], 'user', $request->user()->id);

        return back()->with('success', "Passkey \"{$key->name}\" added. Next time, choose \"Sign in with a passkey\".");
    }

    public function destroy(Request $request, StaffPasskey $passkey): RedirectResponse
    {
        abort_unless($passkey->user_id === $request->user()->id, 404);
        $request->validate(['password' => ['required', 'current_password']]);
        $passkey->delete();
        AuditLog::record('user.passkey_removed', $request->user(), ['name' => $passkey->name], 'user', $request->user()->id);

        return back()->with('success', 'Passkey removed.');
    }
}
