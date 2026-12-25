<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\Learning\TopicPack;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Sprint 19A: topic packs for students. */
class PackController extends Controller
{
    public function __construct(private readonly TopicPack $packs) {}

    public function unit(Request $request, Unit $unit): JsonResponse
    {
        return response()->json(['chapter' => $unit->title, 'topics' => $this->packs->forUnit($unit, $request->user())]);
    }

    public function show(Request $request, Topic $topic): JsonResponse
    {
        return response()->json($this->packs->forTopic($topic, $request->user()));
    }

    public function done(Request $request, Topic $topic): JsonResponse
    {
        $item = $request->validate(['item' => ['required', Rule::in(TopicPack::READ_ITEMS)]])['item'];
        $this->packs->markDone($request->user(), $topic, $item);

        return response()->json(['ok' => true, 'progress' => $this->packs->progress($topic, $request->user())]);
    }

    /** Signed link (from the pack) so the phone's browser or downloader can fetch it without the app's token. */
    public function notesPdf(Topic $topic, Student $student): Response
    {
        $data = $this->packs->pdfData($topic, $student);
        abort_unless($data, 404);
        File::ensureDirectoryExists(storage_path('fonts')); // dompdf caches the brand fonts here

        return Pdf::loadView('packs.notes', $data)->setPaper('a4')->setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true])
            ->download('MVA notes - '.Str::slug($topic->title).'.pdf');
    }
}
