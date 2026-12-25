<?php

namespace App\Http\Controllers\Review;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\NcertRef;
use App\Models\Question;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Sprint 19D: a reviewer sets, approves or removes a question's NCERT reference (page and lines only). */
class NcertController extends Controller
{
    public function store(Request $request, Question $question): RedirectResponse
    {
        $d = $request->validate([
            'book' => ['required', Rule::in(array_keys(config('ncert.books')))],
            'chapter' => ['required', 'integer', 'between:1,30'],
            'page' => ['required', 'integer', 'between:1,600'],
            'line_from' => ['required', 'integer', 'between:1,80'],
            'line_to' => ['required', 'integer', 'between:1,80', 'gte:line_from'],
        ]);
        NcertRef::query()->where('linkable_type', Question::class)->where('linkable_id', $question->id)->delete();
        $ref = NcertRef::create($d + ['linkable_type' => Question::class, 'linkable_id' => $question->id, 'status' => 'approved', 'source' => 'reviewer', 'reviewed_by' => $request->user()->id]);
        AuditLog::record('ncert.set', $question, ['ref' => $ref->label()], 'user', $request->user()->id);

        return back()->with('success', 'NCERT reference saved: '.$ref->label().'.');
    }

    public function approve(Request $request, NcertRef $ref): RedirectResponse
    {
        $ref->update(['status' => 'approved', 'reviewed_by' => $request->user()->id]);
        AuditLog::record('ncert.approved', $ref, [], 'user', $request->user()->id);

        return back()->with('success', 'NCERT reference approved.');
    }

    public function destroy(Request $request, NcertRef $ref): RedirectResponse
    {
        $ref->update(['status' => 'rejected', 'reviewed_by' => $request->user()->id]);

        return back()->with('success', 'NCERT reference removed.');
    }
}
