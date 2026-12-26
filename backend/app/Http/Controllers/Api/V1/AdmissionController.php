<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Scholarship;
use App\Models\TalentSearch;
use App\Models\TestAttempt;
use App\Services\Admission\Certificates;
use App\Services\Admission\Guides;
use App\Services\Admission\Predictor;
use App\Services\Admission\Scholarships;
use App\Services\Admission\TalentSearches;
use App\Services\Learning\Tests;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Sprint 22: from exam to college seat. 22A: certificates checklist. 22B: counselling guides, calendar, choice-filling practice. */
class AdmissionController extends Controller
{
    public function certificates(Request $request, Certificates $certificates): JsonResponse
    {
        return response()->json($certificates->checklist($request->user()->load('profile')));
    }

    public function answers(Request $request, Certificates $certificates): JsonResponse
    {
        $rules = collect(config('certificates.questions'))->mapWithKeys(fn ($opts, $q) => [$q => ['nullable', Rule::in($opts)]])->all();

        return response()->json($certificates->saveAnswers($request->user()->load('profile'), $request->validate($rules)));
    }

    public function status(Request $request, string $item, Certificates $certificates): JsonResponse
    {
        $d = $request->validate(['status' => ['required', Rule::in(config('certificates.statuses'))]]);

        return response()->json($certificates->setStatus($request->user()->load('profile'), $item, $d['status']));
    }

    public function sendToParent(Request $request, Certificates $certificates): JsonResponse
    {
        $sent = $certificates->sendToParent($request->user()->load('profile'), 'ask-'.CarbonImmutable::now('Asia/Kolkata')->format('md'));

        return response()->json(['sent' => $sent]);
    }

    public function guides(Request $request, Guides $guides): JsonResponse
    {
        return response()->json($guides->index($request->user()->load('profile')));
    }

    public function guide(Request $request, string $guide, Guides $guides): JsonResponse
    {
        return response()->json($guides->show($request->user()->load('profile'), $guide));
    }

    public function practice(Request $request, Guides $guides): JsonResponse
    {
        return response()->json($guides->practice($request->user()));
    }

    public function allot(Request $request, Guides $guides): JsonResponse
    {
        $d = $request->validate(['order' => ['present', 'array', 'max:10'], 'order.*' => ['string', 'max:8']]);

        return response()->json($guides->allot($request->user(), $d['order']));
    }

    /** 22C: after results — rank (real or estimated), where it can lead, this week's steps. */
    public function results(Request $request, Predictor $predictor): JsonResponse
    {
        return response()->json($predictor->whatNow($request->user()->load('profile')));
    }

    public function saveResult(Request $request, Predictor $predictor): JsonResponse
    {
        $d = $request->validate([
            'exam' => ['required', Rule::in(array_keys(Predictor::EXAMS))],
            'marks' => ['nullable', 'integer', 'min:-200', 'max:720', 'required_without:rank'],
            'rank' => ['nullable', 'integer', 'min:1', 'max:3000000', 'required_without:marks'],
        ]);
        $student = $request->user()->load('profile');
        $predictor->saveResult($student, $d['exam'], $d['marks'] ?? null, $d['rank'] ?? null);

        return response()->json($predictor->whatNow($student->fresh('profile')));
    }

    public function predict(Request $request, Predictor $predictor): JsonResponse
    {
        $d = $request->validate([
            'counselling' => ['required', Rule::in(['kea', 'mcc', 'josaa'])],
            'rank' => ['required', 'integer', 'min:1', 'max:3000000'],
            'category' => ['nullable', 'string', 'max:16'],
            'gender' => ['nullable', Rule::in(['neutral', 'female'])],
        ]);
        $student = $request->user()->load('profile');
        $category = $d['category'] ?? $predictor->defaultCategory($student, $d['counselling']);
        abort_unless(in_array($category, Predictor::categories($d['counselling']), true), 422, 'Unknown category.');

        return response()->json($predictor->predict($d['counselling'], $d['rank'], $category, $d['gender'] ?? 'neutral') + [
            'categories' => Predictor::categories($d['counselling']),
            'bands' => (array) __('predictor.bands'),
        ]);
    }

    /** 22D: scholarships that may fit, and ones to check. */
    public function scholarships(Request $request, Scholarships $scholarships): JsonResponse
    {
        return response()->json($scholarships->forStudent($request->user()->load('profile')));
    }

    public function markScholarship(Request $request, Scholarship $scholarship, Scholarships $scholarships): JsonResponse
    {
        abort_unless($scholarship->active, 404);
        $d = $request->validate(['status' => ['nullable', Rule::in(['applied', 'not_for_me'])]]);

        return response()->json($scholarships->mark($request->user()->load('profile'), $scholarship, $d['status'] ?? null));
    }

    /** 22E: talent searches for the student's exams. */
    public function talent(Request $request, TalentSearches $talent): JsonResponse
    {
        return response()->json(['searches' => $talent->forStudent($request->user()->load('profile'))]);
    }

    public function startTalent(Request $request, TalentSearch $search, TalentSearches $talent, Tests $tests): JsonResponse
    {
        return response()->json(['test' => $tests->paper($talent->start($request->user()->load('profile'), $search))]);
    }

    public function talentAway(Request $request, TestAttempt $test, TalentSearches $talent): JsonResponse
    {
        return response()->json(['away' => $talent->away($request->user(), $test)]);
    }
}
