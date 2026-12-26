<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BatchQuestion;
use App\Models\CollegeSession;
use App\Models\User;
use App\Services\College\Alumni;
use App\Services\College\Effort;
use App\Services\College\QuestionOfTheDay;
use App\Services\College\Sessions;
use App\Services\Messaging\StudentWhatsapp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sprint 23: the student's side of colleges and community. 23A: question of the day and WhatsApp choices. */
class CommunityController extends Controller
{
    public function qotd(Request $request, QuestionOfTheDay $qotd): JsonResponse
    {
        return response()->json(['questions' => $qotd->forStudent($request->user())]);
    }

    public function answerQotd(Request $request, BatchQuestion $question, QuestionOfTheDay $qotd): JsonResponse
    {
        $d = $request->validate(['answer' => ['required']]);
        $value = $d['answer'];
        abort_if(is_array($value) && collect($value)->contains(fn ($v) => ! is_string($v) || strlen($v) > 4), 422);

        return response()->json(['question' => $qotd->answer($request->user(), $question->load(['question', 'batch']), $value)]);
    }

    public function whatsapp(Request $request): JsonResponse
    {
        $p = $request->user()->profile;

        return response()->json($this->state($p));
    }

    public function saveWhatsapp(Request $request): JsonResponse
    {
        $d = $request->validate(['whatsapp_ok' => ['boolean'], 'whatsapp_practice' => ['boolean'], 'whatsapp_hour' => ['integer', 'between:6,21']]);
        if (! StudentWhatsapp::practiceOn()) {
            unset($d['whatsapp_practice']);
        }
        $p = $request->user()->profile()->firstOrCreate([], ['exam_choice' => 'neet']);
        $p->update($d);

        return response()->json($this->state($p->fresh()));
    }

    private function state($p): array
    {
        return [
            'whatsapp_ok' => (bool) $p?->whatsapp_ok, 'whatsapp_practice' => (bool) $p?->whatsapp_practice, 'whatsapp_hour' => (int) ($p?->whatsapp_hour ?? 18),
            'practice_available' => StudentWhatsapp::practiceOn(), 'daily' => StudentWhatsapp::DAILY,
        ];
    }

    /** 23B: the student's college sessions. */
    public function sessions(Request $request, Sessions $sessions): JsonResponse
    {
        return response()->json(['sessions' => $sessions->forStudent($request->user())]);
    }

    public function askSession(Request $request, CollegeSession $session, Sessions $sessions): JsonResponse
    {
        $d = $request->validate(['text' => ['required', 'string', 'min:5', 'max:500']]);
        $sessions->ask($request->user(), $session, $d['text']);

        return response()->json(['sessions' => $sessions->forStudent($request->user())]);
    }

    /** 23C: your batch this week: the batch challenge, effort shout-outs and badges. */
    public function batch(Request $request, Effort $effort): JsonResponse
    {
        return response()->json($effort->forStudent($request->user()->load('profile')));
    }

    public function shoutouts(Request $request, Effort $effort): JsonResponse
    {
        $d = $request->validate(['on' => ['required', 'boolean']]);
        $request->user()->profile()->firstOrCreate([], ['exam_choice' => 'neet'])->update(['shoutout_ok' => $d['on']]);

        return response()->json($effort->forStudent($request->user()->load('profile')));
    }

    /** 23E: alumni mentors from the student's district. */
    public function alumni(Request $request, Alumni $alumni): JsonResponse
    {
        return response()->json($alumni->forStudent($request->user()->load('profile')));
    }

    public function district(Request $request, Alumni $alumni): JsonResponse
    {
        $d = $request->validate(['district' => ['required', 'string', 'min:3', 'max:60']]);

        return response()->json($alumni->setDistrict($request->user()->load('profile'), $d['district']));
    }

    public function askAlumni(Request $request, User $mentor, Alumni $alumni): JsonResponse
    {
        $d = $request->validate(['message' => ['nullable', 'string', 'max:300']]);
        $alumni->request($request->user()->load('profile'), $mentor, $d['message'] ?? null);

        return response()->json($alumni->forStudent($request->user()->load('profile')));
    }
}
