<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Consent;
use App\Services\Identity\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the student's parent gets on WhatsApp, and the student's own choice to share test marks. */
class ParentShareController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $student = $request->user();
        $consent = Consent::query()->where('student_id', $student->id)->where('given_by', 'parent')->where('status', 'granted')->latest('id')->first();

        return response()->json([
            'linked' => (bool) $consent, 'parent' => $consent?->parent_name, 'phone' => $consent ? Phone::mask($consent->parent_phone) : null,
            'share_marks' => (bool) $student->profile?->share_marks,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $on = (bool) $request->validate(['share_marks' => ['required', 'boolean']])['share_marks'];
        $request->user()->profile?->update(['share_marks' => $on]);

        return $this->show($request);
    }
}
