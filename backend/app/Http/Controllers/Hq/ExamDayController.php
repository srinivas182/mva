<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamDay;
use App\Services\Exams\ExamDays;
use App\Services\Learning\Tests;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 14C: HQ → Exam Day. The first Sunday of each month is filled in; HQ can add, move or cancel. */
class ExamDayController extends Controller
{
    public function index(ExamDays $days): Response
    {
        return Inertia::render('hq/exam-days', [
            'days' => $days->list(),
            'exams' => Exam::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, Tests $tests): RedirectResponse
    {
        $d = $request->validate([
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'starts_at' => ['required', 'date'],
            'join_minutes' => ['required', 'integer', 'between:5,120'],
        ]);
        $exam = Exam::query()->findOrFail($d['exam_id']);
        $start = CarbonImmutable::parse($d['starts_at'], 'Asia/Kolkata');
        if ($start->lte(now())) {
            return back()->withErrors(['starts_at' => 'Choose a time that is still to come.']);
        }
        $day = ExamDay::query()->create([
            'exam_id' => $exam->id, 'starts_at' => $start->utc(), 'join_minutes' => $d['join_minutes'],
            'minutes' => $tests->layout(null, 'mock', $exam)['minutes'], 'created_by' => $request->user()->id,
            'title' => __('exam_day.title', ['exam' => $exam->name, 'date' => $start->format('j M')]),
        ]);
        AuditLog::record('exam_day.created', $day, [], 'user', $request->user()->id);

        return back()->with('success', 'Exam Day added. Students see it on Today and in Tests.');
    }

    public function cancel(Request $request, ExamDay $day): RedirectResponse
    {
        abort_if($day->starts_at->lte(now()), 422, 'This Exam Day has already started.');
        $day->update(['cancelled_at' => now()]);
        AuditLog::record('exam_day.cancelled', $day, [], 'user', $request->user()->id);

        return back()->with('success', 'Cancelled.');
    }

    public function schedule(ExamDays $days): RedirectResponse
    {
        $n = $days->schedule();

        return back()->with('success', $n ? "Added {$n} Exam Day".($n === 1 ? '' : 's').'.' : 'The next three months are already scheduled.');
    }
}
