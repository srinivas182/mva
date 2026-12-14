<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Partners\Partners;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sprint 9B: the student chooses whether the partner that sent them sees their study days. */
class PartnerShareController extends Controller
{
    public function show(Request $request, Partners $partners): JsonResponse
    {
        return response()->json(['share' => $partners->shareState($request->user())]);
    }

    public function update(Request $request, Partners $partners): JsonResponse
    {
        $d = $request->validate(['on' => ['required', 'boolean']]);

        return response()->json(['share' => $partners->setShare($request->user(), (bool) $d['on'])]);
    }
}
