<?php

namespace App\Http\Controllers\Hq;

use App\Enums\PortalRole;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\CounsellorProfile;
use App\Models\CrisisFlag;
use App\Models\User;
use App\Services\Identity\Phone;
use App\Services\Wellbeing\Safety;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 12C: HQ → Counsellors. Empanel counsellors, check qualifications, and the wellbeing settings. */
class CounsellorController extends Controller
{
    public function index(Request $request): Response
    {
        $people = User::query()->where('role', PortalRole::Counsellor->value)->with('counsellorProfile')->orderBy('name')->get();

        return Inertia::render('hq/counsellors', [
            'counsellors' => $people->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email,
                'qualification' => $u->counsellorProfile?->qualification, 'registration_no' => $u->counsellorProfile?->registration_no,
                'languages' => $u->counsellorProfile?->languages ?? [], 'has_phone' => (bool) $u->counsellorProfile?->phone,
                'verified' => $u->counsellorProfile?->verified_at?->timezone('Asia/Kolkata')->format('d M Y'), 'on_duty' => (bool) $u->counsellorProfile?->on_duty,
                'overnight' => (bool) $u->counsellorProfile?->overnight]),
            'settings' => Safety::settings(),
            'stats' => ['open' => CrisisFlag::query()->whereIn('status', ['open', 'acknowledged'])->count(),
                'overdue' => CrisisFlag::query()->where('status', 'open')->where('due_at', '<', now())->count(),
                'month' => CrisisFlag::query()->where('created_at', '>=', now()->startOfMonth())->count()],
            'link' => $request->session()->get('team.link'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')],
            'qualification' => ['required', 'string', 'max:200'], 'registration_no' => ['nullable', 'string', 'max:60'],
            'languages' => ['nullable', 'string', 'max:200'], 'phone' => ['nullable', 'string', 'max:16']]);
        $phone = $d['phone'] ? Phone::normalise($d['phone']) : null;
        $u = User::query()->create(['name' => $d['name'], 'email' => strtolower($d['email']), 'password' => Str::random(48)]);
        $u->forceFill(['role' => PortalRole::Counsellor->value, 'email_verified_at' => now()])->save();
        CounsellorProfile::query()->create(['user_id' => $u->id, 'qualification' => $d['qualification'], 'registration_no' => $d['registration_no'] ?? null,
            'languages' => array_values(array_filter(array_map('trim', explode(',', (string) ($d['languages'] ?? 'English'))))), 'phone' => $phone]);
        $url = route('password.reset', ['token' => Password::broker()->createToken($u), 'email' => $u->email]);

        return back()->with('team.link', ['name' => $u->name, 'url' => $url])->with('success', "{$u->name} added. Check their qualification before they can see anything.");
    }

    public function verify(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === PortalRole::Counsellor && $user->counsellorProfile, 404);
        $user->counsellorProfile->update(['verified_at' => now(), 'verified_by' => $request->user()->id]);
        AuditLog::record('counsellor.verified', $user, [], 'user', $request->user()->id);

        return back()->with('success', "{$user->name}'s qualification is checked; they can now use the counsellor portal.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === PortalRole::Counsellor && $user->counsellorProfile, 404);
        $d = $request->validate(['phone' => ['nullable', 'string', 'max:16'], 'qualification' => ['required', 'string', 'max:200'], 'registration_no' => ['nullable', 'string', 'max:60']]);
        $user->counsellorProfile->update(['phone' => $d['phone'] ? Phone::normalise($d['phone']) : null, 'qualification' => $d['qualification'], 'registration_no' => $d['registration_no'] ?? null]);

        return back()->with('success', 'Saved.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === PortalRole::Counsellor, 404);
        CrisisFlag::query()->where('counsellor_id', $user->id)->where('status', 'acknowledged')->update(['status' => 'open', 'counsellor_id' => null, 'due_at' => now()]);
        $user->counsellorProfile?->update(['verified_at' => null, 'on_duty' => false, 'overnight' => false]);
        $user->forceFill(['role' => null, 'password' => Str::random(48), 'remember_token' => null])->save();

        return back()->with('success', "{$user->name} can no longer sign in; any student they were helping is back in the queue.");
    }

    public function settings(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'saathi_on' => ['required', 'boolean'], 'response_minutes' => ['required', 'integer', 'between:5,120'],
            'hours_start' => ['required', 'date_format:H:i'], 'hours_end' => ['required', 'date_format:H:i', 'after:hours_start'],
            'overnight' => ['required', 'boolean'], 'sessions_per_month' => ['required', 'integer', 'between:0,10'],
            'saathi_daily_limit' => ['required', 'integer', 'between:10,200'], 'keep_days' => ['required', 'integer', 'between:7,30'],
            'keep_flagged_days' => ['required', 'integer', 'between:30,90'],
        ]);
        AppSetting::put('wellbeing.settings', $d);

        return back()->with('success', 'Wellbeing settings saved.');
    }
}
