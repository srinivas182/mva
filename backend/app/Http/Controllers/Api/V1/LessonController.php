<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContentItem;
use App\Models\ModelAsset;
use App\Models\Unit;
use App\Services\Content\Publishing;
use App\Services\Costs\Usage;
use App\Services\Learning\LessonCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lessons for the student app: a chapter's lessons, the player payload, progress and model files. */
class LessonController extends Controller
{
    public function unit(Request $request, Unit $unit, LessonCatalog $catalog): JsonResponse
    {
        return response()->json(['unit' => ['id' => $unit->id, 'title' => $unit->title], 'lessons' => $catalog->forUnit($unit, $request->user())]);
    }

    public function show(Request $request, ContentItem $lesson, LessonCatalog $catalog): JsonResponse
    {
        $student = $request->user();
        $payload = $catalog->payload($lesson, $student);
        if ($request->boolean('download')) { // measured for the cost per student and the student's data view
            Usage::add('download', 'student', 'mva', 'gb', round($payload['download']['bytes'] / 1e9, 6), "lesson:{$lesson->id}", $student->id);
        }

        return response()->json(['lesson' => $payload]);
    }

    public function progress(Request $request, ContentItem $lesson, LessonCatalog $catalog): JsonResponse
    {
        $data = $request->validate([
            'scene_index' => ['required', 'integer', 'min:0', 'max:500'],
            'seconds' => ['nullable', 'integer', 'min:0', 'max:36000'],
            'try_level' => ['nullable', 'integer', 'between:1,5'],
            'try_right' => ['nullable', 'integer', 'min:0', 'max:500'],
            'try_wrong' => ['nullable', 'integer', 'min:0', 'max:500'],
            'completed' => ['nullable', 'boolean'],
            'offline' => ['nullable', 'boolean'],
            'client_id' => ['nullable', 'string', 'max:40'], // Sprint 15A: an offline update sent twice counts once
        ]);

        return response()->json(['progress' => $catalog->record($lesson, $request->user(), $data)]);
    }

    /** A 3D model for a lesson: live models only, through a short-lived signed link. */
    public function model(ModelAsset $model): StreamedResponse
    {
        abort_unless(Publishing::isLive($model), 404);

        return Storage::disk('local')->response($model->deliveryPath(), "{$model->id}.glb", [
            'Content-Type' => 'model/gltf-binary', 'Cache-Control' => 'private, max-age=43200',
        ]);
    }
}
