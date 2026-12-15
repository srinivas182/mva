<?php

namespace App\Http\Controllers\Partner;

use App\Enums\PortalRole;
use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\User;
use App\Services\Billing\Referrals;
use App\Services\Partners\Partners;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 9B: the partner portal (schools, coaching centres, teachers, NGOs). */
class PortalController extends Controller
{
    public function __construct(private readonly Partners $partners, private readonly Referrals $referrals) {}

    private function partner(Request $request): Partner
    {
        return $request->user()->partner;
    }

    public function home(Request $request): Response|RedirectResponse
    {
        $p = $this->partner($request);
        if ($p->isSponsor()) {
            return redirect()->route('partner.sponsor'); // Sprint 11
        }

        return Inertia::render('partner/home', [
            'partner' => ['name' => $p->name, 'code' => $this->referrals->codeForPartner($p)->code, 'commission_pct' => $p->commission_pct, 'commission_months' => $p->commission_months],
            'summary' => $this->partners->summary($p, $request->user()->can('partner-money')),
            'link' => route('join', ['code' => $this->referrals->codeForPartner($p)->code]),
        ]);
    }

    public function students(Request $request): Response
    {
        return Inertia::render('partner/students', ['students' => $this->partners->students($this->partner($request))]);
    }

    public function codes(Request $request): Response
    {
        $p = $this->partner($request);
        $code = $this->referrals->codeForPartner($p)->code;

        return Inertia::render('partner/codes', ['code' => $code, 'link' => route('join', ['code' => $code]), 'qr' => self::qr(route('join', ['code' => $code]))]);
    }

    /** A printable A4 poster in the Mayura brand (print to paper or PDF from the browser). */
    public function poster(Request $request): View
    {
        $p = $this->partner($request);
        $code = $this->referrals->codeForPartner($p)->code;

        return view('partner.poster', ['partner' => $p->name, 'code' => $code, 'link' => route('join', ['code' => $code]), 'qr' => self::qr(route('join', ['code' => $code]), 360)]);
    }

    public function team(Request $request): Response
    {
        $p = $this->partner($request);

        return Inertia::render('partner/team', [
            'people' => $p->users()->whereNotNull('role')->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role?->label().($u->role === PortalRole::Faculty && $u->is_mentor ? ' and mentor' : ''),
                'owner' => $u->role === PortalRole::PartnerOwner, 'me' => $u->id === $request->user()->id,
            ]),
            'link' => $request->session()->get('partner.link'),
        ]);
    }

    public function addStaff(Request $request): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:160'],
            'role' => ['nullable', 'in:partner_staff,faculty,mentor'], 'is_mentor' => ['nullable', 'boolean']]);
        $role = PortalRole::from($d['role'] ?? 'partner_staff');
        $u = $this->partners->person($this->partner($request), $d['name'], $d['email'], $role);
        if ($role === PortalRole::Faculty && ! empty($d['is_mentor'])) {
            $u->forceFill(['is_mentor' => true])->save();
        }

        return back()->with('partner.link', ['name' => $u->name, 'url' => $this->partners->link($u)])->with('success', "{$u->name} added. Send them the link below to set a password.");
    }

    public function resend(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->partner_id === $request->user()->partner_id && in_array($user->role, [PortalRole::PartnerStaff, PortalRole::Faculty, PortalRole::Mentor], true), 404);

        return back()->with('partner.link', ['name' => $user->name, 'url' => $this->partners->link($user)]);
    }

    public function removeStaff(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->partner_id === $request->user()->partner_id && in_array($user->role, [PortalRole::PartnerStaff, PortalRole::Faculty, PortalRole::Mentor], true), 404);
        $this->partners->removePerson($user);

        return back()->with('success', "{$user->name} can no longer sign in.");
    }

    public function terms(Request $request): Response
    {
        $p = $this->partner($request);
        $page = json_decode((string) file_get_contents(resource_path($p->isSponsor() ? 'site/sponsor-terms.json' : 'site/partner-terms.json')), true); // Sprint 11

        return Inertia::render('partner/terms', [
            'blocks' => collect($page['blocks'] ?? [])->where('type', 'text_section')->map(fn ($b) => $b['data'])->values(),
            'accepted' => $this->partners->termsAccepted($p) ? $p->terms_accepted_at?->timezone('Asia/Kolkata')->format('d M Y') : null,
            'version' => Partners::TERMS_VERSION,
            'can_accept' => $request->user()->can('partner-money'),
        ]);
    }

    public function acceptTerms(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('partner-money'), 403);
        $request->validate(['agree' => ['accepted']]);
        $this->partners->acceptTerms($this->partner($request), $request->user(), $request->ip());

        return redirect()->route('partner.home')->with('success', 'Thank you. Welcome to Mayura Virtual Academy.');
    }

    public static function qr(string $text, int $size = 240): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($text);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
