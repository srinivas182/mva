<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Audit log (Sprint 8C): read-only. Staff changes, sign-ins, two-step events, student and consent events. */
class AuditController extends Controller
{
    public function index(Request $request): Response
    {
        $q = AuditLog::query()->latest('id');
        if ($request->filled('who')) {
            $q->where('actor_type', 'user')->where('actor_id', (int) $request->input('who'));
        }
        if ($request->filled('what')) {
            $q->where('action', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->input('what')).'%');
        }
        $rows = $q->limit(200)->get();
        $users = User::query()->whereIn('id', $rows->where('actor_type', 'user')->pluck('actor_id')->unique())->pluck('name', 'id');

        return Inertia::render('hq/audit/index', [
            'filters' => ['who' => $request->input('who'), 'what' => $request->input('what')],
            'staff' => User::query()->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name]),
            'rows' => $rows->map(fn (AuditLog $a) => [
                'id' => $a->id, 'at' => $a->created_at?->timezone('Asia/Kolkata')->format('d M Y, g:i:s a'), 'action' => $a->action,
                'who' => $a->actor_type === 'user' ? ($users[$a->actor_id] ?? 'Staff #'.$a->actor_id) : ($a->actor_type === 'student' ? 'Student #'.$a->actor_id : 'System'),
                'subject' => $a->subject_type ? $a->subject_type.' #'.$a->subject_id : null, 'meta' => $a->meta, 'ip' => $a->ip,
            ]),
        ]);
    }
}
