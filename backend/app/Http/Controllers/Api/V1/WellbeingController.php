<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CounsellingSession;
use App\Models\Encouragement;
use App\Models\WellbeingCheckin;
use App\Services\Wellbeing\Crisis;
use App\Services\Wellbeing\Saathi;
use App\Services\Wellbeing\Safety;
use App\Services\Wellbeing\Sessions;
use App\Services\Wellbeing\Wellbeing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sprint 12A/B: the student's own wellbeing page, check-ins, lighter days, Saathi and call-backs. Private to the student. */
class WellbeingController extends Controller
{
    public function __construct(private readonly Wellbeing $wellbeing) {}

    public function show(Request $request): JsonResponse
    {
        $s = $request->user();

        return response()->json($this->wellbeing->summary($s) + [
            'saathi' => Saathi::on(), 'callback' => Crisis::forStudent($s), 'encouragement' => $this->wellbeing->latest($s),
            'policy_url' => url('/wellbeing-policy'),
        ]);
    }

    public function checkin(Request $request): JsonResponse
    {
        $d = $request->validate(['mood' => ['required', 'integer', 'between:1,5'], 'energy' => ['required', 'integer', 'between:1,3'],
            'sleep' => ['nullable', 'integer', 'between:0,14'], 'note' => ['nullable', 'string', 'max:500']]);

        return response()->json($this->wellbeing->checkin($request->user(), $d));
    }

    public function light(Request $request): JsonResponse
    {
        $reason = WellbeingCheckin::query()->where('student_id', $request->user()->id)->whereDate('day', Wellbeing::today()->toDateString())->where('mood', '<=', 2)->exists() ? 'low_checkin' : 'asked';

        return response()->json($this->wellbeing->lighten($request->user(), $reason));
    }

    /** The student chooses to share their check-ins with their counsellor (off by default). */
    public function share(Request $request): JsonResponse
    {
        $d = $request->validate(['on' => ['required', 'boolean']]);
        WellbeingCheckin::query()->where('student_id', $request->user()->id)->update(['shared' => $d['on']]);
        if ($d['on'] && ! WellbeingCheckin::query()->where('student_id', $request->user()->id)->exists()) {
            abort(422, 'Check in once first.');
        }

        return response()->json(['shared' => $d['on']]);
    }

    public function callback(Request $request, Crisis $crisis): JsonResponse
    {
        $d = $request->validate(['urgent' => ['sometimes', 'boolean']]);
        $crisis->callback($request->user(), (bool) ($d['urgent'] ?? false));

        return response()->json(['callback' => Crisis::forStudent($request->user()), 'helplines' => Wellbeing::HELPLINES]);
    }

    public function seen(Request $request, Encouragement $encouragement): JsonResponse
    {
        abort_unless($encouragement->student_id === $request->user()->id, 404);
        $encouragement->update(['seen_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function saathi(Request $request, Saathi $saathi): JsonResponse
    {
        abort_unless(Saathi::on(), 404);

        return response()->json(['messages' => $saathi->history($request->user()), 'helplines' => Wellbeing::HELPLINES]);
    }

    public function say(Request $request, Saathi $saathi): JsonResponse
    {
        $d = $request->validate(['text' => ['required', 'string', 'max:1000']]);

        return response()->json($saathi->send($request->user(), $d['text']));
    }

    public function clear(Request $request): JsonResponse
    {
        Saathi::clear($request->user());

        return response()->json(['messages' => []]);
    }

    // ---- Sprint 12D: booking a counsellor ----

    public function counselling(Request $request, Sessions $sessions): JsonResponse
    {
        return response()->json($sessions->forStudent($request->user()) + ['slots' => $sessions->slots(), 'in_hours' => Safety::inHours(),
            'hours' => [Safety::settings()['hours_start'], Safety::settings()['hours_end']]]);
    }

    public function book(Request $request, Sessions $sessions): JsonResponse
    {
        $d = $request->validate(['starts_at' => ['required', 'date'], 'counsellor_id' => ['required', 'integer'], 'mode' => ['required', 'in:phone,video,chat']]);
        $sessions->book($request->user(), $d['starts_at'], $d['counsellor_id'], $d['mode']);

        return $this->counselling($request, $sessions);
    }

    public function reschedule(Request $request, CounsellingSession $session, Sessions $sessions): JsonResponse
    {
        $d = $request->validate(['starts_at' => ['required', 'date'], 'counsellor_id' => ['required', 'integer']]);
        $sessions->reschedule($request->user(), $session, $d['starts_at'], $d['counsellor_id']);

        return $this->counselling($request, $sessions);
    }

    public function cancel(Request $request, CounsellingSession $session, Sessions $sessions): JsonResponse
    {
        abort_unless($session->student_id === $request->user()->id, 404);
        $sessions->cancel($session, 'student');

        return $this->counselling($request, $sessions);
    }

    public function chat(Request $request, CounsellingSession $session, Sessions $sessions): JsonResponse
    {
        abort_unless($session->student_id === $request->user()->id && $session->mode === 'chat', 404);

        return response()->json(['open' => $session->chatOpen(), 'messages' => $sessions->messages($session)]);
    }

    public function chatSay(Request $request, CounsellingSession $session, Sessions $sessions): JsonResponse
    {
        abort_unless($session->student_id === $request->user()->id, 404);
        $d = $request->validate(['text' => ['required', 'string', 'max:1000']]);
        $sessions->say($session, 'student', $d['text']);

        return $this->chat($request, $session, $sessions);
    }
}
