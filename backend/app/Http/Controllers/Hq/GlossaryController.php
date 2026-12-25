<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\GlossaryTerm;
use App\Models\Unit;
use App\Services\AiMediaClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 19D: HQ → Glossary. AI drafts English–Kannada terms per chapter; an expert edits and approves each. */
class GlossaryController extends Controller
{
    public function index(Request $request): Response
    {
        $units = Unit::query()->with('subject.exam:id,name')->orderBy('subject_id')->orderBy('position')->get();
        $unitId = (int) ($request->integer('unit') ?: $units->first()?->id);

        return Inertia::render('hq/glossary/index', [
            'units' => $units->map(fn (Unit $u) => ['id' => $u->id, 'title' => $u->title, 'subject' => $u->subject?->name, 'exam' => $u->subject?->exam?->name,
                'approved' => GlossaryTerm::query()->where('unit_id', $u->id)->where('status', 'approved')->count()]),
            'unitId' => $unitId,
            'terms' => GlossaryTerm::query()->where('unit_id', $unitId)->orderBy('status')->orderBy('term_en')->get(),
        ]);
    }

    public function draft(Unit $unit, AiMediaClient $ai): RedirectResponse
    {
        $out = $ai->glossary([
            'subject' => (string) $unit->subject?->name, 'chapter' => $unit->title, 'topics' => $unit->topics()->pluck('title')->all(),
            'avoid' => GlossaryTerm::query()->where('unit_id', $unit->id)->pluck('term_en')->all(), 'count' => 20,
        ]);
        $made = 0;
        foreach ($out['terms'] ?? [] as $t) {
            $term = GlossaryTerm::query()->firstOrCreate(['unit_id' => $unit->id, 'term_en' => mb_substr(trim($t['term_en']), 0, 120)], [
                'term_kn' => mb_substr((string) ($t['term_kn'] ?? ''), 0, 160), 'meaning_en' => mb_substr((string) $t['meaning_en'], 0, 300),
                'meaning_kn' => mb_substr((string) ($t['meaning_kn'] ?? ''), 0, 400), 'example' => mb_substr((string) ($t['example'] ?? ''), 0, 300),
                'status' => 'draft', 'source' => 'ai',
            ]);
            $made += $term->wasRecentlyCreated ? 1 : 0;
        }
        AuditLog::record('glossary.drafted', $unit, ['terms' => $made]);

        return back()->with('success', "{$made} draft terms added. Check each one, then approve.");
    }

    public function update(Request $request, GlossaryTerm $term): RedirectResponse
    {
        $d = $request->validate([
            'term_en' => ['required', 'string', 'max:120'], 'term_kn' => ['required', 'string', 'max:160'],
            'meaning_en' => ['required', 'string', 'max:300'], 'meaning_kn' => ['required', 'string', 'max:400'],
            'example' => ['nullable', 'string', 'max:300'], 'approve' => ['boolean'],
        ]);
        $approve = (bool) ($d['approve'] ?? false);
        unset($d['approve']);
        $term->update($d + ($approve ? ['status' => 'approved', 'approved_by' => $request->user()->id] : ['status' => 'draft']));
        AuditLog::record($approve ? 'glossary.approved' : 'glossary.edited', $term, [], 'user', $request->user()->id);

        return back()->with('success', $approve ? 'Approved. Students can see it now.' : 'Saved as a draft.');
    }

    public function destroy(GlossaryTerm $term): RedirectResponse
    {
        $term->delete();

        return back()->with('success', 'Term removed.');
    }
}
