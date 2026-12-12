<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Jobs\ParseSyllabus;
use App\Models\Exam;
use App\Models\SyllabusImport;
use App\Services\Content\SyllabusImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: upload a syllabus PDF, review and edit the parsed tree, confirm it. */
class SyllabusImportController extends Controller
{
    public function store(Request $request, Exam $exam): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimetypes:application/pdf', 'max:30720']]);
        $file = $request->file('file');
        $import = $exam->syllabusImports()->create([
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'file_path' => $file->store("syllabi/{$exam->code}", 'local'),
            'status' => SyllabusImport::STATUS_UPLOADED,
            'uploaded_by' => $request->user()->id,
        ]);
        ParseSyllabus::dispatch($import);

        return to_route('hq.syllabus-imports.show', $import)->with('success', 'Syllabus uploaded. Reading it now.');
    }

    public function show(SyllabusImport $syllabusImport): Response
    {
        $syllabusImport->load('exam');

        return Inertia::render('hq/syllabus/review', [
            'import' => [
                'id' => $syllabusImport->id, 'name' => $syllabusImport->original_name, 'status' => $syllabusImport->status,
                'style' => $syllabusImport->style, 'title' => $syllabusImport->title, 'tree' => $syllabusImport->tree,
                'warnings' => $syllabusImport->warnings ?? [], 'removed_lines' => $syllabusImport->removed_lines,
                'error' => $syllabusImport->error, 'editable' => $syllabusImport->isEditable(),
            ],
            'exam' => ['id' => $syllabusImport->exam->id, 'name' => $syllabusImport->exam->name,
                'has_curriculum' => $syllabusImport->exam->hasCurriculum()],
        ]);
    }

    public function update(Request $request, SyllabusImport $syllabusImport, SyllabusImporter $importer): RedirectResponse
    {
        abort_unless($syllabusImport->isEditable(), 422, 'This syllabus can no longer be edited.');
        $request->validate(['tree' => ['required', 'array'], 'tree.subjects' => ['required', 'array', 'max:10']]);
        $syllabusImport->update(['tree' => $importer->normaliseTree($request->input('tree'))]);

        return back()->with('success', 'Changes saved.');
    }

    public function confirm(Request $request, SyllabusImport $syllabusImport, SyllabusImporter $importer): RedirectResponse
    {
        $result = $importer->confirm($syllabusImport, $request->user());
        $changed = count($result['units_changed']);
        $message = "Syllabus confirmed: {$result['units_added']} units and {$result['topics_added']} topics added, "
            ."{$result['topics_linked']} topics linked to other exams".($changed ? ", {$changed} existing units changed" : '').'.';

        return to_route('hq.exams.show', $syllabusImport->exam_id)->with('success', $message);
    }
}
