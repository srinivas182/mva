<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CounsellorReferral;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 10C/10F: HQ → Counsellor referrals. A reason category only; the Sprint 11 counsellor portal picks these up. */
class CounsellorReferralController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('hq/counsellor-referrals', [
            'reasons' => CounsellorReferral::REASONS,
            'referrals' => CounsellorReferral::query()->with('student:id,name,phone', 'referrer:id,name,partner_id', 'referrer.partner:id,name')
                ->orderByRaw("case status when 'open' then 0 when 'picked_up' then 1 else 2 end")->latest('id')->limit(200)->get()
                ->map(fn (CounsellorReferral $r) => ['id' => $r->id, 'student' => $r->student?->name ?: 'Student', 'phone' => $r->student?->phone,
                    'reason' => CounsellorReferral::REASONS[$r->reason] ?? $r->reason, 'by' => $r->referrer?->name, 'role' => $r->referrer_role,
                    'college' => $r->referrer?->partner?->name ?? 'Mayura Virtual Academy', 'status' => $r->status,
                    'at' => $r->created_at->timezone('Asia/Kolkata')->format('d M, g:i a')]),
        ]);
    }

    public function update(Request $request, CounsellorReferral $referral): RedirectResponse
    {
        $d = $request->validate(['status' => ['required', 'in:picked_up,closed']]);
        $referral->update(['status' => $d['status'], 'handled_by' => $request->user()->id, 'handled_at' => now()]);
        AuditLog::record('counsellor.referral_'.$d['status'], $referral, [], 'user', $request->user()->id);

        return back()->with('success', $d['status'] === 'closed' ? 'Referral closed.' : 'Marked as picked up.');
    }
}
