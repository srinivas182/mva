<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\MisuseAlert;
use App\Services\Partners\Misuse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 9E: HQ → Misuse alerts. */
class MisuseController extends Controller
{
    public function index(): Response
    {
        $map = fn (MisuseAlert $a) => [
            'id' => $a->id, 'rule' => $a->rule, 'title' => Misuse::RULES[$a->rule][1] ?? $a->rule, 'severity' => $a->severity, 'partner' => $a->partner?->name,
            'partner_id' => $a->partner_id, 'summary' => $a->summary, 'evidence' => $a->evidence, 'status' => $a->status, 'auto_held' => $a->auto_held,
            'held' => (bool) $a->partner?->payouts_held_at, 'code_paused' => (bool) $a->partner?->code?->paused_at, 'action' => $a->action, 'note' => $a->note,
            'at' => $a->created_at->timezone('Asia/Kolkata')->format('d M Y'), 'resolved' => $a->resolved_at?->timezone('Asia/Kolkata')->format('d M Y'),
        ];

        return Inertia::render('hq/misuse/index', [
            'open' => MisuseAlert::query()->with('partner.code')->where('status', 'open')->orderByRaw("case severity when 'high' then 0 when 'medium' then 1 else 2 end")->latest('id')->get()->map($map),
            'closed' => MisuseAlert::query()->with('partner.code')->where('status', '!=', 'open')->latest('resolved_at')->limit(50)->get()->map($map),
            'rules' => collect(Misuse::RULES)->map(fn ($r, $k) => ['rule' => $k, 'severity' => $r[0], 'title' => $r[1], 'auto' => in_array($k, Misuse::AUTO_HOLD, true)])->values(),
        ]);
    }

    public function act(Request $request, MisuseAlert $alert, Misuse $misuse): RedirectResponse
    {
        $d = $request->validate(['action' => ['required', 'in:hold,release,pause_code,take_back_seats,dismiss'], 'note' => ['nullable', 'string', 'max:300']]);
        if ($d['action'] === 'dismiss' && empty($d['note'])) {
            return back()->withErrors(['note' => 'Say why it is fine, for the record.']);
        }
        $misuse->act($alert, $d['action'], $d['note'] ?? null, $request->user());

        return back()->with('success', 'Done. It is in the audit log.');
    }

    public function run(Misuse $misuse): RedirectResponse
    {
        return back()->with('success', 'Checked now: '.$misuse->check().' new alerts.');
    }
}
