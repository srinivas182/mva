import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';

type PartMarking = { right: number; wrong: number; blank?: number; partial?: string | null };
type Part = { label: string; types: string[]; count: number; marking?: PartMarking; instructions?: string };
type Blueprint = {
    name: string;
    minutes: number;
    marking: { right: number; wrong: number; blank: number };
    sections: { subject: string; parts: Part[] }[];
};
type Plan = {
    chapter: { questions: number; minutes: number };
    weekly: { questions: number; minutes: number; day: number };
    mini_mock: { scale: number };
    late_grace_minutes: number;
    level_mix: Record<string, number>;
};
type Mastery = { overall: number; tough: number; min_days: number; min_answers: number; refresh_days: number };
type CoveragePart = { label: string; need: number; have: number };
type Coverage = {
    exam: { id: number; code: string; name: string };
    papers: { kind: string; paper?: number | null; ready: boolean; parts: CoveragePart[] }[];
    chapters: { unit_id: number; subject: string; title: string; ready: boolean; need: number; have: number }[];
    chapters_ready: number;
};

const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
const PAPER: Record<string, string> = { mini_mock: 'Mini mock', mock: 'Full mock' };

function NumberField({
    id,
    label,
    value,
    onChange,
    help,
    step,
}: {
    id: string;
    label: string;
    value: number;
    onChange: (n: number) => void;
    help?: string;
    step?: string;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <Input id={id} type="number" step={step} value={value} onChange={(e) => onChange(Number(e.target.value))} />
            {help ? <p className="text-muted-foreground text-xs">{help}</p> : null}
        </div>
    );
}

function PlanForm({ plan }: { plan: Plan }) {
    const form = useForm<Plan>(plan);
    const d = form.data;
    const mixTotal = Object.values(d.level_mix).reduce((a, b) => a + Number(b), 0);
    return (
        <form
            className="grid gap-5 sm:grid-cols-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/hq/tests/plan', { preserveScroll: true });
            }}
        >
            <NumberField
                id="cq"
                label="Chapter test: questions"
                value={d.chapter.questions}
                onChange={(n) => form.setData('chapter', { ...d.chapter, questions: n })}
            />
            <NumberField
                id="cm"
                label="Chapter test: minutes"
                value={d.chapter.minutes}
                onChange={(n) => form.setData('chapter', { ...d.chapter, minutes: n })}
            />
            <NumberField
                id="mm"
                label="Mini mock: share of the full paper"
                step="0.05"
                value={d.mini_mock.scale}
                onChange={(n) => form.setData('mini_mock', { scale: n })}
                help="0.25 is a quarter of the questions and of the time."
            />
            <NumberField
                id="wq"
                label="Weekly test: questions"
                value={d.weekly.questions}
                onChange={(n) => form.setData('weekly', { ...d.weekly, questions: n })}
            />
            <NumberField
                id="wm"
                label="Weekly test: minutes"
                value={d.weekly.minutes}
                onChange={(n) => form.setData('weekly', { ...d.weekly, minutes: n })}
            />
            <div className="grid gap-1.5">
                <Label htmlFor="wd">Weekly test day</Label>
                <select
                    id="wd"
                    className="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                    value={d.weekly.day}
                    onChange={(e) => form.setData('weekly', { ...d.weekly, day: Number(e.target.value) })}
                >
                    {DAYS.map((name, i) => (
                        <option key={name} value={i}>
                            {name}
                        </option>
                    ))}
                </select>
            </div>
            <div className="grid gap-1.5 sm:col-span-3">
                <Label>Level mix in mocks and weekly tests (%)</Label>
                <div className="grid grid-cols-5 gap-2">
                    {[1, 2, 3, 4, 5].map((l) => (
                        <div key={l} className="grid gap-1">
                            <span className="text-muted-foreground text-xs">L{l}</span>
                            <Input
                                aria-label={`Level ${l} per cent`}
                                type="number"
                                value={d.level_mix[l] ?? 0}
                                onChange={(e) => form.setData('level_mix', { ...d.level_mix, [l]: Number(e.target.value) })}
                            />
                        </div>
                    ))}
                </div>
                <p className={`text-xs ${mixTotal === 100 ? 'text-muted-foreground' : 'text-destructive'}`}>Total {mixTotal}% (must be 100).</p>
                {form.errors.level_mix ? <p className="text-destructive text-xs">{form.errors.level_mix}</p> : null}
            </div>
            <NumberField
                id="grace"
                label="Late paper grace (minutes)"
                value={d.late_grace_minutes}
                onChange={(n) => form.setData('late_grace_minutes', n)}
                help="A paper sent later (offline) is still marked, and noted as late."
            />
            <div className="sm:col-span-3">
                <Button type="submit" disabled={form.processing}>
                    Save test settings
                </Button>
            </div>
        </form>
    );
}

function BlueprintForm({ code, blueprint }: { code: string; blueprint: Blueprint }) {
    const form = useForm({
        minutes: blueprint.minutes,
        marking: { right: blueprint.marking.right, wrong: blueprint.marking.wrong },
        counts: blueprint.sections.map((s) => s.parts.map((p) => p.count)),
        // Sprint 21B: each part's own marking (JEE Advanced changes it every year).
        part_marking: blueprint.sections.map((s) =>
            s.parts.map((p) => ({
                right: p.marking?.right ?? blueprint.marking.right,
                wrong: p.marking?.wrong ?? blueprint.marking.wrong,
                partial: p.marking?.partial === 'jee-advanced',
            })),
        ),
    });
    const perPart = blueprint.sections.some((s) => s.parts.some((p) => p.marking));
    const total = form.data.counts.flat().reduce((a, b) => a + Number(b), 0);
    const marks = perPart
        ? form.data.counts.reduce((sum, row, si) => sum + row.reduce((a, c, pi) => a + Number(c) * form.data.part_marking[si][pi].right, 0), 0)
        : total * form.data.marking.right;
    const setPart = (si: number, pi: number, patch: Partial<{ right: number; wrong: number; partial: boolean }>) =>
        form.setData(
            'part_marking',
            form.data.part_marking.map((row, i) => (i === si ? row.map((m, j) => (j === pi ? { ...m, ...patch } : m)) : row)),
        );
    return (
        <form
            className="grid gap-4 rounded-xl border p-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => (perPart ? d : { ...d, part_marking: null }));
                form.post(`/hq/tests/blueprints/${code}`, { preserveScroll: true });
            }}
        >
            <div className="flex flex-wrap items-center gap-2">
                <h3 className="font-medium">{blueprint.name}</h3>
                <Badge variant="secondary">
                    {total} questions · {marks} marks
                </Badge>
            </div>
            <div className="grid gap-4 sm:grid-cols-3">
                <NumberField id={`${code}-min`} label="Minutes" value={form.data.minutes} onChange={(n) => form.setData('minutes', n)} />
                <NumberField
                    id={`${code}-r`}
                    label="Marks if right"
                    value={form.data.marking.right}
                    onChange={(n) => form.setData('marking', { ...form.data.marking, right: n })}
                />
                <NumberField
                    id={`${code}-w`}
                    label="Marks if wrong"
                    value={form.data.marking.wrong}
                    onChange={(n) => form.setData('marking', { ...form.data.marking, wrong: n })}
                />
            </div>
            <div className="grid gap-3 sm:grid-cols-3">
                {blueprint.sections.map((s, si) =>
                    s.parts.map((p, pi) => (
                        <div key={`${si}-${pi}`} className="grid gap-2 rounded-lg border p-2">
                            <NumberField
                                id={`${code}-${si}-${pi}`}
                                label={`${p.label} (${p.types.join(' / ')})`}
                                value={form.data.counts[si][pi]}
                                onChange={(n) =>
                                    form.setData(
                                        'counts',
                                        form.data.counts.map((row, i) => (i === si ? row.map((c, j) => (j === pi ? n : c)) : row)),
                                    )
                                }
                            />
                            {perPart ? (
                                <div className="grid grid-cols-2 gap-2">
                                    <NumberField
                                        id={`${code}-${si}-${pi}-r`}
                                        label="If right"
                                        value={form.data.part_marking[si][pi].right}
                                        onChange={(n) => setPart(si, pi, { right: n })}
                                    />
                                    <NumberField
                                        id={`${code}-${si}-${pi}-w`}
                                        label="If wrong"
                                        value={form.data.part_marking[si][pi].wrong}
                                        onChange={(n) => setPart(si, pi, { wrong: n })}
                                    />
                                    {p.types.includes('multiple') ? (
                                        <label className="col-span-2 flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={form.data.part_marking[si][pi].partial}
                                                onChange={(e) => setPart(si, pi, { partial: e.target.checked })}
                                            />
                                            IIT partial marking (+3 / +2 / +1 for only right ticks)
                                        </label>
                                    ) : null}
                                </div>
                            ) : null}
                        </div>
                    )),
                )}
            </div>
            <div>
                <Button type="submit" variant="outline" disabled={form.processing}>
                    Save {blueprint.name} pattern
                </Button>
            </div>
        </form>
    );
}

function MasteryForm({ rules }: { rules: Mastery }) {
    const form = useForm<Mastery>(rules);
    return (
        <form
            className="grid gap-5 sm:grid-cols-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/hq/tests/mastery', { preserveScroll: true });
            }}
        >
            <NumberField
                id="ov"
                label="Right overall (share)"
                step="0.05"
                value={form.data.overall}
                onChange={(n) => form.setData('overall', n)}
                help="Decided: 0.8 (80%)."
            />
            <NumberField
                id="to"
                label="Right at levels 4–5 (share)"
                step="0.05"
                value={form.data.tough}
                onChange={(n) => form.setData('tough', n)}
                help="Decided: 0.6 (60%)."
            />
            <NumberField id="md" label="Days between the two sittings" value={form.data.min_days} onChange={(n) => form.setData('min_days', n)} />
            <NumberField id="ma" label="Answers needed in a sitting" value={form.data.min_answers} onChange={(n) => form.setData('min_answers', n)} />
            <NumberField
                id="rd"
                label="Needs a refresh after (days)"
                value={form.data.refresh_days}
                onChange={(n) => form.setData('refresh_days', n)}
                help="A strong or mastered chapter not practised for this long."
            />
            <div className="sm:col-span-3">
                <Button type="submit" disabled={form.processing}>
                    Save mastery rules
                </Button>
            </div>
        </form>
    );
}

export default function TestSettings({
    plan,
    blueprints,
    mastery,
    coverage,
}: {
    plan: Plan;
    blueprints: Record<string, Blueprint>;
    mastery: Mastery;
    coverage: Coverage[];
}) {
    return (
        <Page
            title="Tests and mastery"
            breadcrumbs={[{ title: 'Tests and mastery', href: '/hq/tests' }]}
            description="Chapter tests, weekly tests and mocks in the real exam pattern. A paper is only built when the live question bank covers it (coverage gate); this page shows exactly what is short. Students see marks compared with their own past, never a rank."
        >
            <Section
                title="Coverage"
                description="Live questions only (passed the checks, not hidden by reports). Green means students can take it now."
            >
                <div className="grid gap-4">
                    {coverage.map((c) => (
                        <div key={c.exam.code} className="rounded-xl border p-4">
                            <h3 className="font-medium">{c.exam.name}</h3>
                            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                {c.papers.map((p) => (
                                    <div key={p.kind} className="rounded-lg border p-3">
                                        <div className="flex items-center gap-2">
                                            <span className="font-medium">
                                                {PAPER[p.kind]}
                                                {p.paper ? ` · Paper ${p.paper}` : ''}
                                            </span>
                                            <Badge variant={p.ready ? 'default' : 'destructive'}>{p.ready ? 'Ready' : 'Short'}</Badge>
                                        </div>
                                        <ul className="mt-2 grid gap-1 text-sm">
                                            {p.parts.map((part) => (
                                                <li key={part.label} className="flex justify-between gap-2">
                                                    <span>{part.label}</span>
                                                    <span
                                                        className={part.have >= part.need ? 'text-muted-foreground' : 'text-destructive font-medium'}
                                                    >
                                                        {part.have} of {part.need}
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                ))}
                            </div>
                            <p className="text-muted-foreground mt-3 text-sm">
                                Chapter tests ready in {c.chapters_ready} of {c.chapters.length} chapters.
                            </p>
                            <ul className="mt-2 grid gap-1 gap-x-10 text-sm sm:grid-cols-2">
                                {c.chapters
                                    .filter((ch) => !ch.ready)
                                    .slice(0, 40)
                                    .map((ch) => (
                                        <li key={ch.unit_id} className="flex justify-between gap-2">
                                            <span>
                                                {ch.subject} · {ch.title}
                                            </span>
                                            <span className="text-destructive">
                                                {ch.have} of {ch.need}
                                            </span>
                                        </li>
                                    ))}
                            </ul>
                        </div>
                    ))}
                </div>
            </Section>
            <Section title="Test settings" description="Decided 13 Dec 2026: weekly test on Sunday, about 45 minutes.">
                <PlanForm plan={plan} />
            </Section>
            <Section
                title="Exam patterns"
                description="The official patterns (checked 13 Dec 2026). Change the numbers here if the exam body changes them; tests already started keep their paper."
            >
                <div className="grid gap-4">
                    {Object.entries(blueprints).map(([code, bp]) => (
                        <BlueprintForm key={code} code={code} blueprint={bp} />
                    ))}
                </div>
            </Section>
            <Section
                title="Mastery rules"
                description="A chapter is Mastered when every question type is met and two qualifying sittings, at least this many days apart, meet both shares."
            >
                <MasteryForm rules={mastery} />
            </Section>
        </Page>
    );
}
