<?php

namespace App\Http\Controllers\Partner;

use App\Enums\PortalRole;
use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\BatchStudent;
use App\Models\Subject;
use App\Models\User;
use App\Services\College\Batches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 10A: the college's batches (partner owner and staff). */
class BatchController extends Controller
{
    public function __construct(private readonly Batches $batches) {}

    private function own(Request $request, Batch $batch): Batch
    {
        abort_unless($batch->partner_id === $request->user()->partner_id, 404);

        return $batch;
    }

    public function index(Request $request): Response
    {
        $pid = $request->user()->partner_id;

        return Inertia::render('partner/batches', [
            'batches' => Batch::query()->where('partner_id', $pid)->withCount(['members as active' => fn ($q) => $q->where('status', 'active'),
                'members as waiting' => fn ($q) => $q->whereIn('status', ['invited', 'waiting_parent'])])->with('faculty.user', 'faculty.subject')->orderByDesc('active')->orderBy('name')->get()
                ->map(fn (Batch $b) => ['id' => $b->id, 'name' => $b->name, 'exam_choice' => $b->exam_choice, 'exam_year' => $b->exam_year, 'code' => $b->code, 'active' => $b->active,
                    'students' => $b->active_count ?? $b->getAttribute('active'), 'waiting' => $b->waiting,
                    'faculty' => $b->faculty->map(fn ($f) => ['user_id' => $f->user_id, 'subject_id' => $f->subject_id, 'name' => $f->user->name, 'subject' => $f->subject?->name])->values()]),
            'lecturers' => User::query()->where('partner_id', $pid)->where('role', PortalRole::Faculty->value)->orderBy('name')->get(['id', 'name']),
            'subjects' => Subject::query()->with('exam:id,code')->orderBy('exam_id')->orderBy('position')->get()
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'exam' => $s->exam?->code]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:80'], 'exam_choice' => ['required', 'in:neet,jee,both'], 'exam_year' => ['required', 'integer', 'between:2025,2035']]);
        $b = $this->batches->create($request->user()->partner, $d, $request->user());

        return redirect()->route('partner.batches.show', $b)->with('success', "{$b->name} created. Its class code is {$b->code}.");
    }

    public function show(Request $request, Batch $batch): Response
    {
        $this->own($request, $batch);

        return Inertia::render('partner/batch', [
            'batch' => ['id' => $batch->id, 'name' => $batch->name, 'code' => $batch->code, 'active' => $batch->active, 'exam_choice' => $batch->exam_choice, 'exam_year' => $batch->exam_year],
            'members' => BatchStudent::query()->with('student:id,name,phone')->where('batch_id', $batch->id)->orderBy('status')->orderByDesc('id')->get()->map(fn (BatchStudent $m) => [
                'id' => $m->id, 'name' => $m->student?->name ?? 'Not signed up yet', 'phone' => '••••'.substr((string) ($m->student?->phone ?? $m->phone), -4),
                'status' => $m->status, 'via' => $m->joined_via, 'since' => ($m->agreed_at ?? $m->created_at)->timezone('Asia/Kolkata')->format('d M Y'),
            ]),
            'sees' => array_values(Batches::sees()), 'never' => Batches::NEVER,
            'lecturers' => User::query()->where('partner_id', $batch->partner_id)->where('role', PortalRole::Faculty->value)->orderBy('name')->get(['id', 'name']),
            'subjects' => Subject::query()->with('exam:id,code')->orderBy('exam_id')->orderBy('position')->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'exam' => $s->exam?->code]),
            'faculty' => $batch->faculty()->get(['user_id', 'subject_id']),
        ]);
    }

    public function update(Request $request, Batch $batch): RedirectResponse
    {
        $this->own($request, $batch);
        $d = $request->validate(['name' => ['required', 'string', 'max:80'], 'active' => ['required', 'boolean'],
            'faculty' => ['array', 'max:20'], 'faculty.*.user_id' => ['required', 'integer'], 'faculty.*.subject_id' => ['nullable', 'integer']]);
        $batch->update(['name' => $d['name'], 'active' => $d['active']]);
        $this->batches->setFaculty($batch, $d['faculty'] ?? []);

        return back()->with('success', 'Batch saved.');
    }

    public function add(Request $request, Batch $batch): RedirectResponse
    {
        $this->own($request, $batch);
        $d = $request->validate(['lines' => ['required', 'string', 'max:20000']]);
        $r = $this->batches->addNumbers($batch, array_slice(preg_split('/[\r\n,;]+/', $d['lines']) ?: [], 0, 500));

        return back()->with('success', "{$r['invited']} invited in the app; {$r['waiting']} will be invited when they sign up.".($r['skipped'] ? ' Not mobile numbers: '.implode(', ', array_slice($r['skipped'], 0, 8)) : '')
            .' Each student sees what lecturers will see and agrees first.');
    }

    public function remove(Request $request, Batch $batch, BatchStudent $member): RedirectResponse
    {
        $this->own($request, $batch);
        abort_unless($member->batch_id === $batch->id, 404);
        $member->update(['status' => 'left', 'left_at' => now()]);

        return back()->with('success', 'Removed from the batch.');
    }
}
