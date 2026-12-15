<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Pilot;
use App\Services\Learning\Tests;
use App\Services\Pilots\Pilots;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sprint 15C: a student's pilot: the open check and the feedback form. */
class PilotController extends Controller
{
    public function show(Request $request, Pilots $pilots): JsonResponse
    {
        return response()->json($pilots->forStudent($request->user()));
    }

    public function check(Request $request, Pilots $pilots, Tests $tests): JsonResponse
    {
        return response()->json(['test' => $tests->paper($pilots->startCheck($request->user()))]);
    }

    public function feedback(Request $request, Pilots $pilots): JsonResponse
    {
        $d = $request->validate(['scores' => ['required', 'array'], 'scores.*' => ['integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']]);
        $state = $pilots->forStudent($request->user());
        abort_unless($state['pilot'] !== null, 404);
        $pilot = Pilot::query()->findOrFail($state['pilot']['id']);
        $pilots->feedback($pilot, 'student', 'student:'.$request->user()->id, $d['scores'], $d['comment'] ?? null);

        return response()->json($pilots->forStudent($request->user()));
    }
}
