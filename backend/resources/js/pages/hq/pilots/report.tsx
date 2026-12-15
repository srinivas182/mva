import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Group = {
    students: number;
    baseline: number;
    endline: number;
    both: number;
    baseline_median: number | null;
    endline_median: number | null;
    median_gain: number | null;
};
type Criterion = { key: string; label: string; target: number; unit: string; actual: number | null; met: boolean | null };
type Report = {
    pilot: { name: string; exam: string; demo: boolean; starts_on: string; until: string; weeks: number; locked_at: string | null; status: string };
    learning: { pilot: Group; comparison: Group; difference: number | null };
    dose: { thirds: { label: string; students: number; hours_a_week: number; median_gain: number | null }[]; note: string | null };
    criteria: Criterion[];
    stopped: { count: number; of: number; by_week: Record<string, number> };
    contamination: number;
    feedback: {
        by_role: Record<string, { answers: number; questions: { text: string; average: number | null }[] }>;
        comments: { role: string; text: string }[];
    };
    problems: { by_kind: Record<string, { problems: number; times: number }>; top: { kind: string; title: string; count: number }[] };
};
type Gate = { items: { title: string; ok: boolean | null; why: string }[]; passed: boolean; rehearsal: boolean };

const fmt = (v: number | null, unit = '') => (v === null ? '–' : `${v}${unit}`);
const ROLE: Record<string, string> = { student: 'Students', parent: 'Parents', lecturer: 'Lecturers' };
const unitOf = (c: Criterion) => (c.unit === '%' ? '%' : ` ${c.unit}`);

function Mark({ ok }: { ok: boolean | null }) {
    if (ok === null) return <Badge variant="outline">Not measured</Badge>;
    return <Badge variant={ok ? 'default' : 'destructive'}>{ok ? 'Met' : 'Not met'}</Badge>;
}

/** Sprint 15D: the pilot analysis, with the Gate 3 checklist. */
export default function PilotReport({ id, report, gate }: { id: number; report: Report; gate: Gate }) {
    const p = report.pilot;
    const L = report.learning;
    return (
        <Page
            title={`Report: ${p.name}`}
            breadcrumbs={[
                { title: 'Pilots', href: '/hq/pilots' },
                { title: p.name, href: `/hq/pilots/${id}` },
                { title: 'Report', href: `/hq/pilots/${id}/report` },
            ]}
            description={`${p.exam}. From ${p.starts_on} to ${p.until}${p.status === 'running' ? ' (still running)' : ''}. Success criteria locked ${p.locked_at ?? '–'}. No student is named in this report.`}
            actions={
                <div className="flex items-center gap-2">
                    {p.demo ? <Badge variant="secondary">Demo: sample data</Badge> : null}
                    <Button variant="outline" asChild>
                        <a href={`/hq/pilots/${id}/report.pdf`}>Download PDF</a>
                    </Button>
                </div>
            }
        >
            <Section
                title="Did students learn?"
                description="Score as a percent of full marks on the starting check and the same-blueprint check at the end (different questions). Median of students who took both."
            >
                <table className="w-full text-sm">
                    <thead>
                        <tr>
                            <th className={th}>Group</th>
                            <th className={th}>Students</th>
                            <th className={th}>Took both</th>
                            <th className={th}>Starting check</th>
                            <th className={th}>{p.weeks}-week check</th>
                            <th className={th}>Median gain</th>
                        </tr>
                    </thead>
                    <tbody>
                        {(['pilot', 'comparison'] as const).map((g) => (
                            <tr key={g} className="border-b last:border-0">
                                <td className={td}>{g === 'pilot' ? 'Pilot (used MVA)' : 'Comparison'}</td>
                                <td className={td}>{L[g].students}</td>
                                <td className={td}>{L[g].both}</td>
                                <td className={td}>{fmt(L[g].baseline_median, '%')}</td>
                                <td className={td}>{fmt(L[g].endline_median, '%')}</td>
                                <td className={td}>
                                    <b>{fmt(L[g].median_gain, ' points')}</b>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {L.difference !== null ? (
                    <p className="mt-3 text-sm">
                        Pilot students gained <b>{L.difference} points</b> more than the comparison group (median). With groups this size this is a
                        sign, not proof.
                        {report.contamination > 0
                            ? ` ${report.contamination} comparison students used MVA anyway, which narrows the difference.`
                            : ''}
                    </p>
                ) : (
                    <p className="text-muted-foreground mt-3 text-sm">No comparison group, or too few students took both checks.</p>
                )}
            </Section>

            <Section
                title="Did more time go with more learning?"
                description="Pilot students in thirds by time on MVA. In the Mindspark evaluations, gains followed time on the platform."
            >
                {report.dose.thirds.length === 0 ? (
                    <Empty>{report.dose.note}</Empty>
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Third</th>
                                <th className={th}>Students</th>
                                <th className={th}>Hours a week (median)</th>
                                <th className={th}>Median gain</th>
                            </tr>
                        </thead>
                        <tbody>
                            {report.dose.thirds.map((t) => (
                                <tr key={t.label} className="border-b last:border-0">
                                    <td className={td}>{t.label}</td>
                                    <td className={td}>{t.students}</td>
                                    <td className={td}>{t.hours_a_week}</td>
                                    <td className={td}>{fmt(t.median_gain, ' points')}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>

            <Section title="Success criteria (locked before the start)">
                <table className="w-full text-sm">
                    <thead>
                        <tr>
                            <th className={th}>Criterion</th>
                            <th className={th}>Target</th>
                            <th className={th}>Result</th>
                            <th className={th} />
                        </tr>
                    </thead>
                    <tbody>
                        {report.criteria.map((c) => (
                            <tr key={c.key} className="border-b last:border-0">
                                <td className={td}>{c.label}</td>
                                <td className={td}>
                                    {c.target}
                                    {unitOf(c)}
                                </td>
                                <td className={td}>{c.actual === null ? '–' : `${c.actual}${unitOf(c)}`}</td>
                                <td className={td}>
                                    <Mark ok={c.met} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Section>

            <Section title="Who stopped, and when" description="Pilot students with no study in the last two weeks, by the week they last studied.">
                <p className="text-sm">
                    {report.stopped.count} of {report.stopped.of} pilot students.
                </p>
                <div className="mt-2 flex flex-wrap gap-2">
                    {Object.entries(report.stopped.by_week).map(([w, n]) => (
                        <Badge key={w} variant="outline">
                            {w}: {n}
                        </Badge>
                    ))}
                </div>
            </Section>

            <Section title="What people said" description="Averages from 1 (not at all) to 5 (very much).">
                <div className="grid gap-4 md:grid-cols-3">
                    {Object.entries(report.feedback.by_role).map(([role, f]) => (
                        <div key={role} className="rounded-lg border p-4">
                            <div className="font-medium">
                                {ROLE[role]} <span className="text-muted-foreground text-sm">({f.answers} answers)</span>
                            </div>
                            <ul className="mt-2 grid gap-1 text-sm">
                                {f.questions.map((q) => (
                                    <li key={q.text} className="flex justify-between gap-2">
                                        <span>{q.text}</span>
                                        <b>{fmt(q.average)}</b>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
                {report.feedback.comments.length ? (
                    <ul className="mt-4 grid gap-1 text-sm">
                        {report.feedback.comments.map((c, i) => (
                            <li key={i}>
                                <span className="text-muted-foreground">{ROLE[c.role]}:</span> “{c.text}”
                            </li>
                        ))}
                    </ul>
                ) : null}
            </Section>

            <Section title="Technical problems in the period" description="Across MVA, from HQ → System health.">
                <div className="flex flex-wrap gap-2 text-sm">
                    {Object.entries(report.problems.by_kind).length === 0 ? <span className="text-muted-foreground">None recorded.</span> : null}
                    {Object.entries(report.problems.by_kind).map(([k, v]) => (
                        <Badge key={k} variant="outline">
                            {k}: {v.problems} problems, {v.times} times
                        </Badge>
                    ))}
                </div>
            </Section>

            <Section
                title={gate.rehearsal ? 'Gate 3 checklist (rehearsal on the demo pilot)' : 'Gate 3 checklist'}
                description="Gate 3 is passed on the first real pilot after deployment (decided 15 Dec 2026)."
            >
                <ul className="grid gap-2">
                    {gate.items.map((i) => (
                        <li key={i.title} className="flex flex-wrap items-start justify-between gap-2 rounded-lg border p-3 text-sm">
                            <span>
                                <span className="font-medium">{i.title}</span>
                                <span className="text-muted-foreground block">{i.why}</span>
                            </span>
                            <Badge variant={i.ok === null ? 'outline' : i.ok ? 'default' : 'destructive'}>
                                {i.ok === null ? 'Not measured' : i.ok ? 'Yes' : 'No'}
                            </Badge>
                        </li>
                    ))}
                </ul>
                <p className="mt-3 font-medium">
                    {gate.passed ? 'Every Gate 3 item holds.' : 'Gate 3 is not passed yet: see the items marked No or Not measured.'}
                </p>
            </Section>
        </Page>
    );
}
