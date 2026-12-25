import { Empty, LEVELS, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';

type Rules = { enabled: number; buffer: number; active_days: number; ai_budget_inr: number; inr_per_ai_question: number; max_cells: number };
type Cell = {
    key: string;
    exam: string | null;
    subject: string | null;
    chapter: string | null;
    level: number;
    pattern: string | null;
    published: number;
    active: number;
    unseen: number;
    thin: boolean;
    deficit: number;
    next_level: boolean;
};
type Props = {
    rules: Rules;
    defaults: Rules;
    summary: { cells: number; thin: number; active_cells: number };
    cells: Cell[];
    show: 'thin' | 'all';
    history: {
        runs: { at: string; cells: number; thin: number; templates: number; ai: number; estimate_inr: number }[];
        ai_runs: { status: string; runs: number; questions: number }[];
    };
};

const FIELDS: { key: Exclude<keyof Rules, 'enabled'>; label: string; help: string; step?: string }[] = [
    {
        key: 'buffer',
        label: 'Fresh questions to keep ready',
        help: 'Per chapter, level and question type, for a typical active student. Decided: 20.',
    },
    { key: 'active_days', label: 'Active student = practised in the last (days)', help: 'Only active students count towards what has been seen.' },
    { key: 'ai_budget_inr', label: 'AI budget per night (₹)', help: 'Template variants are free and always come first.', step: 'any' },
    {
        key: 'inr_per_ai_question',
        label: 'Estimated cost per AI question (₹)',
        help: 'Used to keep within the budget. HQ → Costs shows measured spend.',
        step: 'any',
    },
    { key: 'max_cells', label: 'Cells refilled per night', help: 'Thinnest first, and the level just above where students are.' },
];

/** Sprint 16C: HQ → Question supply. */
export default function Supply({ rules, defaults, summary, cells, show, history }: Props) {
    const form = useForm<Rules>(rules);

    return (
        <Page
            title="Question supply"
            breadcrumbs={[{ title: 'Question supply', href: '/hq/supply' }]}
            description="So students never run out of fresh questions. A cell is one chapter, level and question type. MVA counts how many live questions a typical active student has not seen yet; every night at 3:10 am the thinnest cells are refilled, first with template variants (free), then with AI questions within the budget. New questions go through the usual checks."
            actions={
                <Button variant="outline" onClick={() => router.post('/hq/supply/refill', {}, { preserveScroll: true })}>
                    Refill now
                </Button>
            }
        >
            <div className="grid gap-3 sm:grid-cols-3">
                {[
                    ['Cells', summary.cells],
                    ['Cells with active students', summary.active_cells],
                    ['Below the buffer', summary.thin],
                ].map(([label, value]) => (
                    <div key={label} className="rounded-xl border p-4">
                        <div className="text-2xl font-semibold">{value}</div>
                        <div className="text-muted-foreground text-sm">{label}</div>
                    </div>
                ))}
            </div>

            <Section
                title={show === 'thin' ? 'Cells below the buffer' : 'All cells'}
                description="Unseen = live questions a typical active student has not met yet (the median). With no active student, it is every live question."
            >
                <div className="mb-3 flex gap-2">
                    <Button size="sm" variant={show === 'thin' ? 'default' : 'outline'} onClick={() => router.get('/hq/supply')}>
                        Below the buffer
                    </Button>
                    <Button size="sm" variant={show === 'all' ? 'default' : 'outline'} onClick={() => router.get('/hq/supply', { show: 'all' })}>
                        All cells
                    </Button>
                </div>
                {cells.length === 0 ? (
                    <Empty>Every cell has at least {rules.buffer} fresh questions per active student.</Empty>
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Chapter</th>
                                <th className={th}>Level</th>
                                <th className={th}>Question type</th>
                                <th className={th}>Live</th>
                                <th className={th}>Active students</th>
                                <th className={th}>Unseen</th>
                            </tr>
                        </thead>
                        <tbody>
                            {cells.map((c) => (
                                <tr key={c.key} className="border-b last:border-0">
                                    <td className={td}>
                                        {c.chapter}
                                        <div className="text-muted-foreground text-xs">
                                            {c.exam} · {c.subject}
                                        </div>
                                    </td>
                                    <td className={td}>
                                        {LEVELS[c.level]}
                                        {c.next_level ? (
                                            <Badge variant="outline" className="ml-2">
                                                next level up
                                            </Badge>
                                        ) : null}
                                    </td>
                                    <td className={td}>{c.pattern ?? 'Any'}</td>
                                    <td className={td}>{c.published}</td>
                                    <td className={td}>{c.active}</td>
                                    <td className={td}>
                                        <span className={c.thin ? 'text-destructive font-semibold' : ''}>{c.unseen}</span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>

            <Section title="Last 14 nights">
                {history.runs.length === 0 ? (
                    <Empty>No refill yet. The first one runs tonight at 3:10 am.</Empty>
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Night</th>
                                <th className={th}>Below the buffer</th>
                                <th className={th}>Template variants</th>
                                <th className={th}>AI questions asked for</th>
                                <th className={th}>Estimate</th>
                            </tr>
                        </thead>
                        <tbody>
                            {history.runs.map((r) => (
                                <tr key={r.at} className="border-b last:border-0">
                                    <td className={td}>{new Date(r.at).toLocaleString('en-IN', { dateStyle: 'medium', timeStyle: 'short' })}</td>
                                    <td className={td}>
                                        {r.thin} of {r.cells}
                                    </td>
                                    <td className={td}>{r.templates}</td>
                                    <td className={td}>{r.ai}</td>
                                    <td className={td}>₹{r.estimate_inr.toFixed(2)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
                {history.ai_runs.length ? (
                    <p className="text-muted-foreground mt-3 text-sm">
                        AI runs from refills: {history.ai_runs.map((a) => `${a.runs} ${a.status} (${a.questions} questions)`).join(', ')}
                    </p>
                ) : null}
            </Section>

            <Section title="Rules">
                <form
                    className="grid gap-4 sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/hq/supply/rules', { preserveScroll: true });
                    }}
                >
                    <label className="flex items-center gap-2 text-sm sm:col-span-2">
                        <input type="checkbox" checked={!!form.data.enabled} onChange={(e) => form.setData('enabled', e.target.checked ? 1 : 0)} />
                        Use AI when templates are not enough
                    </label>
                    {FIELDS.map((f) => (
                        <div key={f.key}>
                            <Label htmlFor={f.key}>{f.label}</Label>
                            <Input
                                id={f.key}
                                type="number"
                                step={f.step}
                                value={form.data[f.key]}
                                onChange={(e) => form.setData(f.key, Number(e.target.value))}
                            />
                            <p className="text-muted-foreground mt-1 text-xs">
                                {f.help} Default {defaults[f.key]}.
                            </p>
                            {form.errors[f.key] ? <p className="text-destructive text-xs">{form.errors[f.key]}</p> : null}
                        </div>
                    ))}
                    <div className="sm:col-span-2">
                        <Button type="submit" disabled={form.processing}>
                            Save rules
                        </Button>
                    </div>
                </form>
            </Section>
        </Page>
    );
}
