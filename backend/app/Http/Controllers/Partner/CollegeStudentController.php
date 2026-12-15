<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\CollegeStudent;
use App\Models\Partner;
use App\Services\Partners\Sponsorships;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 11B: the college confirms who studies there. Confirmed students of a sponsored college learn free. */
class CollegeStudentController extends Controller
{
    public function __construct(private readonly Sponsorships $sponsorships) {}

    private function college(Request $request): Partner
    {
        $p = $request->user()->partner;
        abort_if(! $p || $p->isSponsor(), 404);

        return $p;
    }

    public function index(Request $request): Response
    {
        $p = $this->college($request);
        $live = Sponsorships::liveFor($p->id);
        $rows = CollegeStudent::query()->where('partner_id', $p->id)->where('status', '!=', 'removed')->orderByRaw("case status when 'pending' then 0 else 1 end")->orderBy('name')->limit(3000)->get();

        return Inertia::render('partner/college-students', [
            'code' => $this->sponsorships->collegeCode($p),
            'sponsor' => $live ? ['name' => $live->sponsor->name, 'course' => $live->package->name, 'year' => $live->academic_year, 'to' => $live->ends_on->format('d M Y'),
                'waiting' => $this->sponsorships->waiting($live)] : null,
            'students' => $rows->map(fn (CollegeStudent $c) => ['id' => $c->id, 'name' => $c->name ?: 'Student', 'class' => $c->class_level,
                'phone' => $c->phone ? '••••'.substr($c->phone, -4) : null, 'status' => $c->status, 'source' => $c->source,
                'joined' => (bool) $c->student_id, 'covered' => (bool) $c->seat_id]),
            'counts' => ['confirmed' => $rows->where('status', 'confirmed')->count(), 'pending' => $rows->where('status', 'pending')->count(),
                'joined' => $rows->where('status', 'confirmed')->whereNotNull('student_id')->count()],
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $d = $request->validate(['lines' => ['required', 'string', 'max:200000']]);
        $r = $this->sponsorships->upload($this->college($request), $d['lines'], $request->user());
        $msg = "{$r['confirmed']} students confirmed".($r['updated'] ? ", {$r['updated']} updated" : '').'.';
        if ($r['skipped']) {
            $msg .= ' Not read (no valid mobile number): '.implode('; ', array_slice($r['skipped'], 0, 5)).(count($r['skipped']) > 5 ? '…' : '');
        }

        return back()->with('success', $msg);
    }

    public function confirm(Request $request, CollegeStudent $student): RedirectResponse
    {
        $this->sponsorships->confirm($this->college($request), $student, $request->user());

        return back()->with('success', 'Confirmed.');
    }

    public function remove(Request $request, CollegeStudent $student): RedirectResponse
    {
        $this->sponsorships->remove($this->college($request), $student, $request->user());

        return back()->with('success', 'Removed. If the student was sponsored, their plan has stopped.');
    }
}
