import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';

type Copy = {
    date: string | null;
    exam_time: string;
    reporting: string;
    source: string;
    items: Record<string, string[]>;
    approved_at?: string;
    approved_by?: string;
};
type ExamRow = { code: string; name: string; draft: Copy; published: Copy | null };

const GROUP: Record<string, string> = {
    before: 'The days before',
    documents: 'Documents to carry',
    wear: 'What to wear',
    carry: 'Allowed to carry',
    leave: 'Leave at home',
    timing: 'Timing at the centre',
};

const same = (a: Copy, b: Copy | null) =>
    !!b &&
    a.date === b.date &&
    a.exam_time === b.exam_time &&
    a.reporting === b.reporting &&
    a.source === b.source &&
    JSON.stringify(a.items) === JSON.stringify(b.items);

function ExamChecklistForm({ exam, groups }: { exam: ExamRow; groups: string[] }) {
    const form = useForm({
        date: exam.draft.date ?? '',
        exam_time: exam.draft.exam_time,
        reporting: exam.draft.reporting,
        source: exam.draft.source,
        items: Object.fromEntries(groups.map((g) => [g, (exam.draft.items[g] ?? []).join('\n')])) as Record<string, string>,
    });
    const save = () =>
        form.transform((d) => ({
            ...d,
            date: d.date || null,
            items: Object.fromEntries(groups.map((g) => [g, d.items[g].split('\n')])),
        }));
    const live = exam.published;
    const approvedMatches = same(exam.draft, live);

    return (
        <Section title={exam.name}>
            <div className="mb-4 flex flex-wrap items-center gap-2 text-sm">
                {live ? (
                    <Badge variant={approvedMatches ? 'default' : 'secondary'}>
                        {approvedMatches ? 'Students see this' : 'Draft has changes students do not see yet'}
                    </Badge>
                ) : (
                    <Badge variant="secondary">Not approved: students see nothing yet</Badge>
                )}
                {live?.approved_at ? (
                    <span className="text-muted-foreground">
                        Approved {new Date(live.approved_at).toLocaleDateString('en-IN')} by {live.approved_by}, exam on {live.date}
                    </span>
                ) : null}
            </div>
            <form
                className="space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    save();
                    form.put(`/hq/exam-checklist/${exam.code}`, { preserveScroll: true });
                }}
            >
                <div className="grid gap-4 sm:grid-cols-4">
                    <div>
                        <Label htmlFor={`${exam.code}-date`}>Exam date (from NTA)</Label>
                        <Input id={`${exam.code}-date`} type="date" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} />
                        {form.errors.date ? <p className="text-destructive mt-1 text-sm">{form.errors.date}</p> : null}
                    </div>
                    <div>
                        <Label htmlFor={`${exam.code}-time`}>Paper starts (IST)</Label>
                        <Input
                            id={`${exam.code}-time`}
                            type="time"
                            value={form.data.exam_time}
                            onChange={(e) => form.setData('exam_time', e.target.value)}
                        />
                    </div>
                    <div>
                        <Label htmlFor={`${exam.code}-rep`}>Last reporting time</Label>
                        <Input
                            id={`${exam.code}-rep`}
                            type="time"
                            value={form.data.reporting}
                            onChange={(e) => form.setData('reporting', e.target.value)}
                        />
                    </div>
                    <div>
                        <Label htmlFor={`${exam.code}-src`}>Source</Label>
                        <Input id={`${exam.code}-src`} value={form.data.source} onChange={(e) => form.setData('source', e.target.value)} />
                    </div>
                </div>
                <p className="text-muted-foreground text-sm">
                    One item per line. Check every line against this year's NTA bulletin and admit card before approving.
                </p>
                <div className="grid gap-4 md:grid-cols-2">
                    {groups.map((g) => (
                        <div key={g}>
                            <Label htmlFor={`${exam.code}-${g}`}>{GROUP[g] ?? g}</Label>
                            <textarea
                                id={`${exam.code}-${g}`}
                                className="border-input bg-background mt-1 min-h-32 w-full rounded-md border px-3 py-2 text-sm"
                                value={form.data.items[g]}
                                onChange={(e) => form.setData('items', { ...form.data.items, [g]: e.target.value })}
                            />
                        </div>
                    ))}
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={form.processing}>
                        Save draft
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        disabled={form.isDirty || approvedMatches}
                        title={form.isDirty ? 'Save the draft first' : undefined}
                        onClick={() => router.post(`/hq/exam-checklist/${exam.code}/approve`, {}, { preserveScroll: true })}
                    >
                        Approve for students
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => router.post(`/hq/exam-checklist/${exam.code}/reset`, {}, { preserveScroll: true })}
                    >
                        Start again from the bulletin summary
                    </Button>
                </div>
            </form>
        </Section>
    );
}

/** Sprint 14D: HQ → Exam checklist. */
export default function ExamChecklist({ exams, groups }: { exams: ExamRow[]; groups: string[] }) {
    return (
        <Page
            title="Exam checklist"
            breadcrumbs={[{ title: 'Exam checklist', href: '/hq/exam-checklist' }]}
            description="The real exam date and the exam-day checklist for each exam. The first draft is a summary of NTA's bulletin; NTA changes details every year, so check each line and approve. Students see the countdown and the checklist only after approval, and the plan switches to revision only for the last seven days."
        >
            {exams.map((e) => (
                <ExamChecklistForm key={e.code} exam={e} groups={groups} />
            ))}
        </Page>
    );
}
