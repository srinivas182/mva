<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContentItem;
use App\Models\Doubt;
use App\Services\Learning\Doubts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Ask Kanad": the student's doubts to the AI teachers, and their expert answers. */
class DoubtController extends Controller
{
    public function ask(Request $request, ContentItem $lesson, Doubts $doubts): JsonResponse
    {
        $data = $request->validate([
            'scene_index' => ['required', 'integer', 'min:0', 'max:500'],
            'question' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        return response()->json(['doubt' => $doubts->ask($request->user(), $lesson, (int) $data['scene_index'], trim($data['question']))->toApi()]);
    }

    public function feedback(Request $request, Doubt $doubt, Doubts $doubts): JsonResponse
    {
        abort_unless($doubt->student_id === $request->user()->id, 404);
        $helpful = (bool) $request->validate(['helpful' => ['required', 'boolean']])['helpful'];

        return response()->json(['doubt' => $doubts->feedback($doubt, $helpful)->toApi()]);
    }

    public function index(Request $request): JsonResponse
    {
        $q = Doubt::query()->where('student_id', $request->user()->id)->latest('id');
        if ($request->filled('lesson')) {
            $q->where('content_item_id', (int) $request->input('lesson'));
        }

        return response()->json(['doubts' => $q->limit(50)->get()->map->toApi()->all()]);
    }
}
