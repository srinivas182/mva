<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GlossaryTerm;
use App\Models\Student;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\Learning\ChapterPack;
use App\Services\Learning\Revision;
use App\Services\Learning\TopicPack;
use App\Services\Studio\StudyMaterial;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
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

    /** Sprint 19B: the chapter pack. */
    public function chapter(Request $request, Unit $unit, ChapterPack $chapters): JsonResponse
    {
        return response()->json($chapters->forUnit($unit, $request->user()));
    }

    public function cheatSheetPdf(Unit $unit, Student $student, ChapterPack $chapters): Response
    {
        $data = $chapters->pdfData($unit, $student);
        abort_unless($data['ready'], 404);
        File::ensureDirectoryExists(storage_path('fonts'));

        return Pdf::loadView('packs.cheatsheet', $data)->setPaper('a4')->setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true])
            ->download('MVA cheat sheet - '.Str::slug($unit->title).'.pdf');
    }

    /** Sprint 19D: approved English–Kannada science words, for a chapter or a search across chapters. */
    public function glossary(Request $request): JsonResponse
    {
        $d = $request->validate(['unit_id' => ['nullable', 'integer', 'exists:units,id'], 'q' => ['nullable', 'string', 'max:60']]);
        $terms = GlossaryTerm::query()->where('status', 'approved')
            ->when($d['unit_id'] ?? null, fn ($q, $u) => $q->where('unit_id', $u))
            ->when($d['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('term_en', 'like', "%{$t}%")->orWhere('term_kn', 'like', "%{$t}%")))
            ->with('unit:id,title')->orderBy('term_en')->limit(200)->get()
            ->map(fn (GlossaryTerm $g) => $g->only(['id', 'term_en', 'term_kn', 'meaning_en', 'meaning_kn', 'example']) + ['chapter' => $g->unit?->title]);

        return response()->json(['terms' => $terms]);
    }

    /**
     * Sprint 24B: every approved glossary word in one small list, so the app can mark them in
     * questions, notes and lessons for a tap-to-see Kannada meaning. Cached for 10 minutes.
     */
    public function terms(): JsonResponse
    {
        $terms = Cache::remember('glossary.terms.v1', 600, fn () => GlossaryTerm::query()->where('status', 'approved')
            ->whereNotNull('term_kn')->orderBy('term_en')->limit(5000)->get(['id', 'term_en', 'term_kn', 'meaning_en', 'meaning_kn'])
            ->map(fn (GlossaryTerm $g) => $g->only(['id', 'term_en', 'term_kn', 'meaning_en', 'meaning_kn']))->all());

        return response()->json(['terms' => $terms]);
    }

    /** Sprint 19C: the revision pack for the part of the syllabus this chapter belongs to. */
    public function revision(Request $request, Unit $unit, Revision $revision): JsonResponse
    {
        return response()->json($revision->forUnit($unit, $request->user()));
    }

    public function revisionPdf(Unit $unit, Student $student, Revision $revision): Response
    {
        $data = $revision->pdfData($unit, $student);
        abort_if($data['sheets'] === [], 404);
        File::ensureDirectoryExists(storage_path('fonts'));

        return Pdf::loadView('packs.revision', $data)->setPaper('a4')->setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true])
            ->download('MVA revision pack - '.Str::slug($data['title']).'.pdf');
    }

    /** Signed link (from the pack) so the phone's browser or downloader can fetch it without the app's token. */
    /** Sprint 28D: study notes to read on the phone or print (HTML, so Kannada prints correctly). */
    public function study(Request $request, Topic $topic, Student $student, StudyMaterial $study): View
    {
        $topic->loadMissing('unit.subject');
        $lang = $request->query('lang') === 'kn' ? 'kn' : 'en';
        $data = $study->topicNotes($topic, $lang);
        abort_if($data === null, 404);

        return view('study.print', ['mode' => 'topic', 'topic' => $data, 'lang' => $lang, 'watermark' => TopicPack::watermark($student),
            'crumb' => $topic->unit->subject->name.', '.$topic->unit->title, 'urls' => $this->packs->studyUrls($topic, $student)]);
    }

    /** Sprint 28D: the chapter booklet to read or print. */
    public function booklet(Request $request, Unit $unit, Student $student, StudyMaterial $study): View
    {
        $unit->loadMissing('subject');
        $lang = $request->query('lang') === 'kn' ? 'kn' : 'en';
        $urls = collect(['en', 'kn'])->mapWithKeys(fn ($l) => [$l => URL::temporarySignedRoute('units.booklet', now()->addDay(), ['unit' => $unit->id, 'student' => $student->id, 'lang' => $l])])->all();

        return view('study.print', ['mode' => 'booklet', 'booklet' => $study->booklet($unit, $lang), 'lang' => $lang, 'watermark' => TopicPack::watermark($student),
            'crumb' => $unit->subject->name.', '.$unit->title, 'urls' => $urls]);
    }

    public function notesPdf(Topic $topic, Student $student): Response
    {
        $data = $this->packs->pdfData($topic, $student);
        abort_unless($data, 404);
        File::ensureDirectoryExists(storage_path('fonts')); // dompdf caches the brand fonts here

        return Pdf::loadView('packs.notes', $data)->setPaper('a4')->setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true])
            ->download('MVA notes - '.Str::slug($topic->title).'.pdf');
    }
}
