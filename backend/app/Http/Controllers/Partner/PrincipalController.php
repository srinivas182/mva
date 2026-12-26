<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Partner;
use App\Services\College\Principal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 23D: the principal's (HOD's) dashboard and the printable monthly report, for colleges. */
class PrincipalController extends Controller
{
    private function college(Request $request): Partner
    {
        $p = $request->user()->partner;
        abort_if(! $p || $p->isSponsor() || $p->kind !== 'school', 404);

        return $p;
    }

    private function month(Request $request): ?string
    {
        $m = (string) $request->query('month', '');

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m) ? $m : null;
    }

    public function index(Request $request, Principal $principal): Response
    {
        $p = $this->college($request);

        return Inertia::render('partner/report', ['report' => $principal->report($p, $this->month($request))]);
    }

    public function pdf(Request $request, Principal $principal): HttpResponse
    {
        $p = $this->college($request);
        $r = $principal->report($p, $this->month($request));
        AuditLog::record('principal.report_pdf', $p, ['month' => $r['month_key']], 'user', $request->user()->id);

        return Pdf::loadView('reports.principal', ['r' => $r])->setPaper('a4')->download("mva-report-{$r['month_key']}.pdf");
    }
}
