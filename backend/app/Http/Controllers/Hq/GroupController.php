<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\GroupMember;
use App\Models\GroupReport;
use App\Models\StudyGroup;
use App\Services\College\Groups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 10D: HQ → Groups. Open groups, reports and hidden members. */
class GroupController extends Controller
{
    public function index(): Response
    {
        $reports = GroupReport::query()->with('group:id,name,kind', 'post', 'member:id,name')->where('status', 'open')->latest('id')->limit(200)->get();
        $members = GroupMember::query()->with('group:id,name,kind', 'student:id,name')->whereNotNull('hidden_at')->whereNull('left_at')->get();

        return Inertia::render('hq/groups', [
            'open' => StudyGroup::query()->where('kind', 'open')->withCount(['members as size' => fn ($q) => $q->whereNull('left_at')])->orderByDesc('active')->orderBy('name')->get()
                ->map(fn (StudyGroup $g) => ['id' => $g->id, 'name' => $g->name, 'active' => $g->active, 'size' => $g->size]),
            'totals' => ['college' => StudyGroup::query()->where('kind', 'college')->count(), 'friends' => StudyGroup::query()->where('kind', 'friends')->where('active', true)->count()],
            'max' => (int) Groups::setting('open_max'),
            'reports' => $reports->groupBy(fn ($r) => $r->group_post_id ? 'p'.$r->group_post_id : 'm'.$r->study_group_id.'-'.$r->member_id)->map(function ($rs) {
                $r = $rs->first();
                $who = GroupMember::query()->where('study_group_id', $r->study_group_id)->where('student_id', $r->member_id)->first();

                return ['id' => $r->id, 'ids' => $rs->pluck('id')->all(), 'group' => $r->group?->name, 'kind' => $r->group?->kind, 'count' => $rs->count(),
                    'reasons' => $rs->pluck('reason')->map(fn ($x) => Groups::REPORT_REASONS[$x] ?? $x)->unique()->values()->all(),
                    'member' => $r->member?->name.($who?->nickname ? " (\"{$who->nickname}\")" : ''),
                    'item' => $r->post ? ($r->post->kind === 'chat' ? $r->post->text : ($r->post->kind === 'preset' ? (Groups::PRESETS[$r->post->preset] ?? '') : 'Shared item')) : null,
                    'hidden' => (bool) ($r->post?->hidden_at ?? $who?->hidden_at)];
            })->values(),
            'hidden' => $members->map(fn (GroupMember $m) => ['id' => $m->id, 'group' => $m->group?->name, 'name' => $m->student?->name, 'nickname' => $m->nickname]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['exam_choice' => ['required', 'in:neet,jee'], 'exam_year' => ['required', 'integer', 'between:2025,2035'],
            'state' => ['nullable', 'string', 'max:40'], 'subject' => ['nullable', 'string', 'max:40']]);
        $name = implode(' · ', array_filter([strtoupper($d['exam_choice']).' '.$d['exam_year'], $d['state'] ?? null, $d['subject'] ?? null]));
        StudyGroup::query()->create($d + ['kind' => 'open', 'name' => $name, 'goal_kind' => 'questions']);

        return back()->with('success', "Open group \"{$name}\" created.");
    }

    public function update(Request $request, StudyGroup $group): RedirectResponse
    {
        abort_unless($group->kind === 'open', 404);
        $d = $request->validate(['active' => ['required', 'boolean']]);
        $group->update(['active' => $d['active']]);

        return back()->with('success', $d['active'] ? 'Group reopened.' : 'Group closed. Members no longer see it.');
    }

    /** Keep: the item or member shows again. Remove: the item is deleted, or the member leaves the group. */
    public function resolve(Request $request, GroupReport $report): RedirectResponse
    {
        $d = $request->validate(['action' => ['required', 'in:keep,remove']]);
        $all = GroupReport::query()->where('status', 'open')->where('study_group_id', $report->study_group_id)
            ->when($report->group_post_id, fn ($q) => $q->where('group_post_id', $report->group_post_id), fn ($q) => $q->where('member_id', $report->member_id)->whereNull('group_post_id'));
        $member = GroupMember::query()->where('study_group_id', $report->study_group_id)->where('student_id', $report->member_id)->first();
        if ($d['action'] === 'keep') {
            $report->post?->update(['hidden_at' => null]);
            if (! $report->group_post_id) {
                $member?->update(['hidden_at' => null]);
            }
        } elseif ($report->post) {
            $report->post->delete();
        } else {
            $member?->update(['left_at' => now()]);
        }
        $all->update(['status' => $d['action'] === 'keep' ? 'kept' : 'removed', 'handled_by' => $request->user()->id]);
        AuditLog::record('group.report_'.$d['action'], $report, [], 'user', $request->user()->id);

        return back()->with('success', $d['action'] === 'keep' ? 'Kept. It shows again.' : 'Removed.');
    }

    public function unhide(Request $request, GroupMember $member): RedirectResponse
    {
        $member->update(['hidden_at' => null]);
        GroupReport::query()->where('study_group_id', $member->study_group_id)->where('member_id', $member->student_id)->where('status', 'open')
            ->update(['status' => 'kept', 'handled_by' => $request->user()->id]);

        return back()->with('success', 'The member shows again in the group.');
    }
}
