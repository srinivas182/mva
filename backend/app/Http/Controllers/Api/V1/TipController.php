<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PushToken;
use App\Models\Tip;
use App\Services\Learning\Planner;
use App\Services\Learning\Tips;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tips from Gargi (Sprint 7A): the feed, today's tip, and the phone's notification address. */
class TipController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tips = Tip::query()->where('student_id', $request->user()->id)->orderByDesc('day')->orderByDesc('id')->limit(28)->get();

        return response()->json(['tips' => $tips->map->toApi()->all(), 'unread' => $tips->whereNull('read_at')->count()]);
    }

    /** The latest tip for the Today screen. Before the first time of the day, yesterday's night tip. */
    public function latest(Request $request, Tips $tips): JsonResponse
    {
        $student = $request->user();
        $tip = Tip::query()->where('student_id', $student->id)->whereDate('day', '>=', Planner::today()->subDay()->toDateString())
            ->orderByDesc('day')->orderByDesc('id')->first();

        return response()->json(['tip' => $tip?->toApi()]);
    }

    public function read(Request $request, Tip $tip): JsonResponse
    {
        abort_unless($tip->student_id === $request->user()->id, 404);
        $tip->update(['read_at' => $tip->read_at ?? now()]);

        return response()->json(['ok' => true]);
    }

    public function token(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:200', 'regex:/^(ExponentPushToken|ExpoPushToken)\\[[A-Za-z0-9_\\-]+\\]$/'],
            'platform' => ['required', Rule::in(['android', 'ios'])],
        ]);
        PushToken::query()->updateOrCreate(['token' => $data['token']], ['student_id' => $request->user()->id, 'platform' => $data['platform'], 'last_seen_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function forget(Request $request): JsonResponse
    {
        PushToken::query()->where('student_id', $request->user()->id)->where('token', (string) $request->input('token'))->delete();

        return response()->json(['ok' => true]);
    }
}
