<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BatchStudent;
use App\Models\BatchTest;
use App\Models\MentorMessage;
use App\Services\College\Batches;
use App\Services\College\BatchTests;
use App\Services\College\Mentors;
use App\Services\Learning\Tests;
use App\Services\Partners\Sponsorships;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Sprint 10A: the student's college classes: invitations, agreeing, leaving. */
class CollegeController extends Controller
{
    public function __construct(private readonly Batches $batches) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['classes' => $this->batches->forStudent($request->user())]);
    }

    /** Sprint 10B: tests the student's lecturers set (upcoming, open now, recently closed). */
    public function tests(Request $request, BatchTests $tests): JsonResponse
    {
        return response()->json(['tests' => $tests->forStudent($request->user())]);
    }

    /** Sprint 14A: join a lab test with the lecturer's code, then wait for Start. */
    public function joinLab(Request $request, BatchTests $tests): JsonResponse
    {
        $d = $request->validate(['code' => ['required', 'string', 'max:12']]);

        return response()->json(['test' => $tests->summary($tests->joinLab($request->user(), $d['code']), $request->user())]);
    }

    public function showTest(Request $request, BatchTest $test, BatchTests $tests): JsonResponse
    {
        abort_unless(BatchStudent::query()->where('student_id', $request->user()->id)->where('batch_id', $test->batch_id)->where('status', 'active')->exists(), 404);

        return response()->json(['test' => $tests->summary($test->load('batch:id,name'), $request->user())]);
    }

    public function startTest(Request $request, BatchTest $test, BatchTests $tests, Tests $papers): JsonResponse
    {
        return response()->json(['test' => $papers->paper($tests->start($request->user(), $test))]);
    }

    public function act(Request $request, BatchStudent $member): JsonResponse
    {
        $d = $request->validate(['action' => ['required', 'in:agree,decline,leave']]);
        abort_unless($member->student_id === $request->user()->id, 404);
        match ($d['action']) {
            'agree' => $this->batches->agree($request->user(), $member),
            'decline' => $this->batches->decline($request->user(), $member),
            'leave' => $this->batches->leave($request->user(), $member),
        };

        return response()->json(['classes' => $this->batches->forStudent($request->user())]);
    }

    /** Sprint 10C: the student's mentor and what they sent (cheers, notes, goals). */
    public function mentor(Request $request, Mentors $mentors): JsonResponse
    {
        return response()->json($mentors->forStudent($request->user()));
    }

    public function goal(Request $request, MentorMessage $message, Mentors $mentors): JsonResponse
    {
        $d = $request->validate(['answer' => ['required', 'in:accept,change'], 'target' => ['required_if:answer,change', 'nullable', 'integer', 'between:1,14']]);
        $mentors->answerGoal($request->user(), $message, $d['answer'], $d['target'] ?? null);

        return response()->json($mentors->forStudent($request->user()));
    }

    /** Sprint 10F: ask for an MVA mentor. */
    public function requestMentor(Request $request, Mentors $mentors): JsonResponse
    {
        $mentors->request($request->user());

        return response()->json($mentors->forStudent($request->user()));
    }

    /** Sprint 11E: who sponsors the student's plan, and the optional thank-you card. */
    public function sponsor(Request $request): JsonResponse
    {
        $s = Sponsorships::coveringFor($request->user());
        $sent = $s ? DB::table('sponsor_thanks')->where('sponsorship_id', $s->id)->where('student_id', $request->user()->id)->value('card') : null;

        return response()->json(['sponsor' => $s ? ['name' => $s->sponsor->name, 'college' => $s->college?->name, 'sent' => $sent] : null,
            'cards' => Sponsorships::THANKS]);
    }

    public function thank(Request $request, Sponsorships $sponsorships): JsonResponse
    {
        $d = $request->validate(['card' => ['required', 'string', 'max:16']]);
        $sponsorships->thank($request->user(), $d['card']);

        return $this->sponsor($request);
    }
}
