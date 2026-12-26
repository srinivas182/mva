<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Admission\Certificates;
use App\Services\Admission\Guides;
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
}
