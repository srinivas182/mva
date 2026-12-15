<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\Issue;
use App\Services\Ops\Backups;
use App\Services\Ops\Health;
use App\Services\Ops\Issues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 15A: HQ → System health: checks, open issues, backups and the restore drill. */
class SystemController extends Controller
{
    public function index(Health $health, Issues $issues): Response
    {
        return Inertia::render('hq/system', [
            'checks' => $health->checks(),
            'issues' => $issues->open(),
            'backups' => Backup::query()->latest('id')->limit(10)->get()->map(fn (Backup $b) => [
                'id' => $b->id, 'at' => $b->created_at->toIso8601String(), 'driver' => $b->driver, 'size_mb' => round($b->size / 1048576, 2),
                'status' => $b->status, 'note' => $b->note, 'verified_at' => $b->verified_at?->toIso8601String(), 'verify_ok' => $b->verify_ok, 'verify_note' => $b->verify_note,
            ]),
        ]);
    }

    public function resolve(Request $request, Issue $issue): RedirectResponse
    {
        $issue->update(['resolved_at' => now(), 'resolved_by' => $request->user()->id]);
        AuditLog::record('issue.resolved', $issue, ['title' => $issue->title]);

        return back()->with('success', 'Marked fixed. If it happens again it reopens on its own.');
    }

    public function backup(Backups $backups): RedirectResponse
    {
        $b = $backups->run();
        AuditLog::record('backup.run', $b, ['status' => $b->status]);

        return back()->with($b->status === 'ok' ? 'success' : 'error', $b->status === 'ok' ? 'Backup made.' : 'Backup failed: '.$b->note);
    }

    public function verify(Backup $backup, Backups $backups): RedirectResponse
    {
        $b = $backups->verify($backup);
        AuditLog::record('backup.verified', $b, ['ok' => $b->verify_ok]);

        return back()->with($b->verify_ok ? 'success' : 'error', ($b->verify_ok ? 'Restore drill passed: ' : 'Restore drill failed: ').$b->verify_note);
    }
}
