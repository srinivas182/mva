import { Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';

type Criterion = { key: string; label: string; target: number; unit: string };
type Pilot = {
    id: number;
    name: string;
    exam: string;
    status: 'draft' | 'running' | 'ended';
    demo: boolean;
    weeks: number;
    window_days: number;
    criteria: Criterion[];
    locked_at: string | null;
    starts_on: string | null;
    endline_on: string | null;
    open_check: 'baseline' | 'endline' | null;
    feedback_open: boolean;
    papers: Record<string, { title: string; questions: number; minutes: number }>;
};
type BatchOption = { id: number; name: string; college: string; exam_choice: string; students: number };
type Progress = Record<'pilot' | 'comparison', { students: number; baseline: number; endline: number }> & { feedback: Record<string, number> };

/** Sprint 15C: one pilot, set up while in draft and locked once started. */
export default function PilotShow({
    pilot,
    groups,
    batches,
    progress,
}: {
    pilot: Pilot;
    groups: Record<number, string>;
    batches: BatchOption[];
    progress: Progress | null;
}) {
    const draft = pilot.status === 'draft';
    const form = useForm({
        name: pilot.name,
        weeks: pilot.weeks,
        criteria: pilot.criteria.map((c) => ({ key: c.key, target: c.target })),
        groups: Object.fromEntries(batches.map((b) => [b.id, groups[b.id] ?? ''])) as Record<number, string>,
    });

    return (
        <Page
            title={pilot.name}
            breadcrumbs={[
                { title: 'Pilots', href: '/hq/pilots' },
                { title: pilot.name, href: `/hq/pilots/${pilot.id}` },
            ]}
            description={`${pilot.exam}. ${draft ? 'Being set up: choose batches and check the success criteria, then start. Starting locks the criteria and fixes the two checks.' : `Started ${pilot.starts_on}; the ${pilot.weeks}-week check opens ${pilot.endline_on}.`}`}
            actions={<div className="flex gap-2">{pilot.demo ? <Badge variant="secondary">Demo pilot</Badge> : null}</div>}
        >
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(`/hq/pilots/${pilot.id}`, { preserveScroll: true });
                }}
            >
                <Section
                    title="Success criteria"
                    description={
                        pilot.locked_at
                            ? `Locked ${new Date(pilot.locked_at).toLocaleDateString('en-IN')}: these cannot change now.`
                            : 'Editable until the pilot starts.'
                    }
                >
                    <table className="w-full text-sm">
                        <tbody>
                            {pilot.criteria.map((c, i) => (
                                <tr key={c.key} className="border-b last:border-0">
                                    <td className={td}>{c.label}</td>
                                    <td className={`${td} w-40`}>
                                        {draft ? (
                                            <span className="flex items-center gap-1">
                                                <Input
                                                    aria-label={c.label}
                                                    type="number"
                                                    step="0.1"
                                                    value={form.data.criteria[i].target}
                                                    onChange={(e) =>
                                                        form.setData(
                                                            'criteria',
                                                            form.data.criteria.map((x, j) =>
                                                                j === i ? { ...x, target: Number(e.target.value) } : x,
                                                            ),
                                                        )
                                                    }
                                                />
                                                {c.unit}
                                            </span>
                                        ) : (
                                            <b>
                                                {c.target}
                                                {c.unit === '%' ? '%' : ` ${c.unit}`}
                                            </b>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Section>

                <Section
                    title="Batches"
                    description="Pilot batches use MVA. Comparison batches (optional, from the same colleges, joining later) take the same two checks only."
                >
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Batch</th>
                                <th className={th}>College</th>
                                <th className={th}>Students</th>
                                <th className={th}>Group</th>
                            </tr>
                        </thead>
                        <tbody>
                            {batches.map((b) => (
                                <tr key={b.id} className="border-b last:border-0">
                                    <td className={td}>{b.name}</td>
                                    <td className={td}>{b.college}</td>
                                    <td className={td}>{b.students}</td>
                                    <td className={td}>
                                        <select
                                            aria-label={`Group for ${b.name}`}
                                            disabled={!draft}
                                            className="border-input bg-background h-8 rounded-md border px-2 text-sm"
                                            value={form.data.groups[b.id]}
                                            onChange={(e) => form.setData('groups', { ...form.data.groups, [b.id]: e.target.value })}
                                        >
                                            <option value="">Not in this pilot</option>
                                            <option value="pilot">Pilot</option>
                                            <option value="comparison">Comparison</option>
                                        </select>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Section>

                {draft ? (
                    <div className="mt-4 flex flex-wrap items-end gap-3">
                        <div>
                            <Label htmlFor="weeks">Weeks to the endline check</Label>
                            <Input
                                id="weeks"
                                type="number"
                                min={4}
                                max={26}
                                value={form.data.weeks}
                                onChange={(e) => form.setData('weeks', Number(e.target.value))}
                            />
                        </div>
                        <Button type="submit" disabled={form.processing}>
                            Save
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={form.isDirty}
                            title={form.isDirty ? 'Save first' : undefined}
                            onClick={() => router.post(`/hq/pilots/${pilot.id}/start`, {}, { preserveScroll: true })}
                        >
                            Start the pilot today
                        </Button>
                        {form.errors && Object.values(form.errors)[0] ? (
                            <p className="text-destructive text-sm">{Object.values(form.errors)[0]}</p>
                        ) : null}
                    </div>
                ) : null}
            </form>

            {progress ? (
                <Section
                    title="Progress"
                    description={
                        pilot.open_check
                            ? `The ${pilot.open_check === 'baseline' ? 'starting' : `${pilot.weeks}-week`} check is open now.`
                            : undefined
                    }
                >
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Group</th>
                                <th className={th}>Students</th>
                                <th className={th}>Starting check</th>
                                <th className={th}>{pilot.weeks}-week check</th>
                            </tr>
                        </thead>
                        <tbody>
                            {(['pilot', 'comparison'] as const).map((g) => (
                                <tr key={g} className="border-b last:border-0">
                                    <td className={td}>{g === 'pilot' ? 'Pilot' : 'Comparison'}</td>
                                    <td className={td}>{progress[g].students}</td>
                                    <td className={td}>{progress[g].baseline}</td>
                                    <td className={td}>{progress[g].endline}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <p className="text-muted-foreground mt-2 text-sm">
                        Feedback: {progress.feedback.student ?? 0} students, {progress.feedback.parent ?? 0} parents,{' '}
                        {progress.feedback.lecturer ?? 0} lecturers
                        {pilot.feedback_open ? ' (open now)' : ''}.
                    </p>
                    {pilot.status === 'running' ? (
                        <Button
                            className="mt-3"
                            variant="outline"
                            onClick={() => router.post(`/hq/pilots/${pilot.id}/end`, {}, { preserveScroll: true })}
                        >
                            End the pilot
                        </Button>
                    ) : null}
                </Section>
            ) : null}
        </Page>
    );
}
