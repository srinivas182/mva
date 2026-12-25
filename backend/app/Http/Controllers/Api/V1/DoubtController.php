<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContentItem;
use App\Models\Doubt;
use App\Services\Learning\AskMayura;
use App\Services\Learning\Doubts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    /** Ask Mayura: typed, spoken (speech already turned into text on the phone) or a photo of a question. */
    public function mayura(Request $request, AskMayura $mayura): JsonResponse
    {
        $data = $request->validate([
            'question' => ['nullable', 'string', 'max:1000', 'required_without:photo'],
            'via' => ['nullable', 'in:text,voice'],
            'photo' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096'],
        ]);
        $question = trim((string) ($data['question'] ?? ''));
        if ($question !== '' && mb_strlen($question) < 3 && ! $request->hasFile('photo')) {
            return response()->json(['message' => 'Tell Mayura a little more.', 'errors' => ['question' => ['Tell Mayura a little more.']]], 422);
        }

        return response()->json(['doubt' => $mayura->ask($request->user(), $question, $data['via'] ?? 'text', $request->file('photo'))->toApi()]);
    }

    /** Who Mayura can pass a question to: the student's subjects and AI teachers. */
    public function teachers(Request $request, AskMayura $mayura): JsonResponse
    {
        return response()->json(['teachers' => $mayura->teachers($request->user())]);
    }

    /** The student's own photo of a question. */
    public function photo(Request $request, Doubt $doubt): StreamedResponse
    {
        abort_unless($doubt->student_id === $request->user()->id && $doubt->photo_path, 404);

        return Storage::disk('local')->response($doubt->photo_path);
    }

    public function index(Request $request): JsonResponse
    {
        $q = Doubt::query()->with('expert:id,name')->where('student_id', $request->user()->id)->latest('id');
        if ($request->filled('lesson')) {
            $q->where('content_item_id', (int) $request->input('lesson'));
        }
        if ($request->input('source') === 'mayura') {
            $q->where('source', 'mayura');
        }

        return response()->json(['doubts' => $q->limit(50)->get()->map->toApi()->all()]);
    }
}
