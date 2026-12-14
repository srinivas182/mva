<?php

namespace App\Http\Controllers\Hq;

use App\Enums\PortalRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Subject;
use App\Models\User;
use App\Services\Security\TwoFactor;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Team (Sprint 8C): HQ admins add, change and remove staff. A new person gets a one-time
 * link (valid 60 minutes) to set their own password; nobody shares a password. Two-step sign-in
 * status is shown for everyone. The last HQ admin cannot be removed, and nobody removes themselves.
 */
class TeamController extends Controller
{
    public function index(Request $request): Response
    {
        $signIns = AuditLog::query()->where('action', 'user.signed_in')->where('actor_type', 'user')->selectRaw('actor_id, max(created_at) as at')->groupBy('actor_id')->pluck('at', 'actor_id');

        return Inertia::render('hq/team/index', [
            'people' => User::query()->whereIn('role', array_map(fn ($r) => $r->value, PortalRole::hq()))->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role?->value, 'subjects' => $u->expert_subjects ?? [],
                'two_factor' => TwoFactor::enabled($u), 'me' => $u->id === $request->user()->id,
                'last_sign_in' => isset($signIns[$u->id]) ? Carbon::parse($signIns[$u->id])->timezone('Asia/Kolkata')->format('d M Y, g:i a') : null,
            ]),
            'roles' => collect(PortalRole::hq())->mapWithKeys(fn ($r) => [$r->value => $r->label()]),
            'subjects' => Subject::query()->orderBy('name')->distinct()->pluck('name')->values(),
            'link' => $request->session()->get('team.link'),
            'two_factor_required' => TwoFactor::required(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->validated($request, null);
        $user = User::query()->create(['name' => $d['name'], 'email' => strtolower($d['email']), 'password' => Str::random(48)]);
        $user->forceFill(['role' => $d['role'], 'expert_subjects' => $d['role'] === PortalRole::SubjectExpert->value ? $d['subjects'] : null, 'email_verified_at' => now()])->save();

        return back()->with('team.link', ['name' => $user->name, 'url' => $this->link($user)])->with('success', "{$user->name} added. Send them the link below to set their password.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, PortalRole::hq(), true), 404); // partner, college and mentor people are managed elsewhere
        $d = $this->validated($request, $user);
        if ($user->role === PortalRole::HqAdmin && $d['role'] !== PortalRole::HqAdmin->value) {
            $this->keepOneAdmin($user);
        }
        $user->forceFill(['name' => $d['name'], 'role' => $d['role'], 'expert_subjects' => $d['role'] === PortalRole::SubjectExpert->value ? $d['subjects'] : null])->save();

        return back()->with('success', 'Saved.');
    }

    /** A set-password link for one person (60 minutes, works once). */
    private function link(User $user): string
    {
        $token = Password::broker()->createToken($user);

        return route('password.reset', ['token' => $token, 'email' => $user->email]);
    }

    public function resend(User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, PortalRole::hq(), true), 404);

        return back()->with('team.link', ['name' => $user->name, 'url' => $this->link($user)]);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, PortalRole::hq(), true), 404);
        if ($user->id === $request->user()->id) {
            throw ValidationException::withMessages(['user' => 'You cannot remove yourself.']);
        }
        if ($user->role === PortalRole::HqAdmin) {
            $this->keepOneAdmin($user);
        }
        $user->forceFill(['role' => null, 'expert_subjects' => null, 'password' => Str::random(48), 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete(); // signed out everywhere

        return back()->with('success', "{$user->name} can no longer sign in to HQ or review.");
    }

    private function validated(Request $request, ?User $user): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => [$user ? 'nullable' : 'required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(array_map(fn ($r) => $r->value, PortalRole::hq()))],
            'subjects' => ['array'], 'subjects.*' => ['string', 'max:60'],
        ]);
        if ($d['role'] === PortalRole::SubjectExpert->value && empty($d['subjects'])) {
            throw ValidationException::withMessages(['subjects' => 'Choose at least one subject for an expert.']);
        }

        return $d + ['subjects' => []];
    }

    private function keepOneAdmin(User $user): void
    {
        if (User::query()->where('role', PortalRole::HqAdmin->value)->where('id', '!=', $user->id)->doesntExist()) {
            throw ValidationException::withMessages(['user' => 'HQ needs at least one admin.']);
        }
    }
}
