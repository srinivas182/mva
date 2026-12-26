<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Identity\AccountDeletion;
use App\Services\Identity\ConsentService;
use App\Services\Identity\Phone;
use App\Services\Identity\PrivacyNotice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The privacy notice, the student's consent, and the parent-consent request for under-18s. */
class ConsentController extends Controller
{
    public function notice(): JsonResponse
    {
        return response()->json(PrivacyNotice::toArray());
    }

    public function store(Request $request, ConsentService $consents): JsonResponse
    {
        $year = (int) now()->year;
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'birth_year' => ['required', 'integer', 'between:'.($year - 40).','.($year - 10)],
            'birth_month' => ['required', 'integer', 'between:1,12'],
            'notice_version' => ['required', Rule::in([PrivacyNotice::VERSION])],
            'accept' => ['required', 'accepted'],
        ], ['notice_version.in' => 'The notice has changed. Please read it again.']);
        $student = $consents->studentConsent($request->user(), $data);

        return response()->json(['student' => AuthController::profile($student)]);
    }

    public function requestParent(Request $request, ConsentService $consents): JsonResponse
    {
        $request->validate([
            'relation' => ['required', Rule::in(['mother', 'father', 'guardian'])],
            'channel' => ['nullable', Rule::in(['whatsapp', 'sms'])],
        ]);
        $parent = Phone::normalise($request->input('parent_phone'));
        if (! $parent) {
            throw ValidationException::withMessages(['parent_phone' => 'Enter a 10-digit Indian mobile number.']);
        }
        $consent = $consents->requestParent($request->user(), $parent, $request->input('relation'), $request->input('channel'));

        return response()->json(['status' => $consent->status, 'sent_to' => Phone::mask($parent), 'method' => $consent->method, 'expires_at' => $consent->expires_at?->toIso8601String()]);
    }

    public function status(Request $request): JsonResponse
    {
        $student = $request->user();
        $parent = $student->consents()->where('given_by', 'parent')->latest('id')->first();

        return response()->json([
            'student' => AuthController::profile($student),
            'parent' => $parent ? ['status' => $parent->status, 'sent_to' => $parent->parent_phone ? Phone::mask($parent->parent_phone) : null, 'relation' => $parent->relation] : null,
        ]);
    }

    /**
     * Sprint 8E: deletes the account. The student types DELETE to confirm; they are signed out
     * everywhere and everything about their learning is erased (see AccountDeletion).
     */
    /** Sprint 25C (DPDP): a summary of what MVA holds about the student. */
    public function data(Request $request, AccountDeletion $deletion): JsonResponse
    {
        return response()->json($deletion->summary($request->user()));
    }

    public function destroy(Request $request, AccountDeletion $deletion): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'string', 'in:DELETE,delete']], ['confirm.in' => 'Type DELETE to confirm.']);
        $deletion->delete($request->user(), 'student');

        return response()->json(['deleted' => true]);
    }

    public function withdraw(Request $request, ConsentService $consents): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']]);
        $consents->withdraw($request->user(), 'student', $request->user()->id);

        return response()->json(['ok' => true]);
    }
}
