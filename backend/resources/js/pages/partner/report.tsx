import { Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';

type Report = {
    college: string;
    month: string;
    month_key: string;
    students: number;
    active: number;
    regular: number;
    weeks: { week_of: string; active: number; per_active: number }[];
    readiness: {
        exam: string;
        students: number;
        readiness: number;
        subjects: { subject: string; score10: number }[];
        weakest: { chapter: string; score10: number }[];
    }[];
    mocks: { taken: number; students: number };
    certificates: { class12: number; answered: number; all_ready: number };
    sessions: number;
    qotd: { days: number; answer_rate: number | null };
    batches: { name: string; students: number; per_student: number }[];
    never: string;
};

function Kpi({ value, label }: { value: string | number; label: string }) {
    return (
        <div className="rounded-xl border p-3">
            <div className="text-2xl font-semibold text-teal-700">{value}</div>
            <div className="text-muted-foreground text-sm">{label}</div>
        </div>
    );
}

/** Sprint 23D: the principal's dashboard: learning across the college, and a one-page monthly report to print. */
type Lab = { code: string | null; computers: number; week: number };

export default function PrincipalReport({ report: r, lab }: { report: Report; lab: Lab }) {
    const max = Math.max(1, ...r.weeks.map((w) => w.per_active));
    const shift = (n: number) => {
        const [y, m] = r.month_key.split('-').map(Number);
        const d = new Date(y, m - 1 + n, 1);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    };
    return (
        <Page title="Principal report" breadcrumbs={[{ title: 'Principal report', href: '/partner/report' }]} description={r.never}>
            <div className="flex flex-wrap items-center gap-2">
                <Button size="sm" variant="outline" onClick={() => router.get('/partner/report', { month: shift(-1) })}>
                    Previous month
                </Button>
                <span className="font-medium">{r.month}</span>
                <Button size="sm" variant="outline" onClick={() => router.get('/partner/report', { month: shift(1) })}>
                    Next month
                </Button>
                <Button size="sm" className="ml-auto" asChild>
                    <a href={`/partner/report/pdf?month=${r.month_key}`}>Download the monthly report (PDF)</a>
                </Button>
            </div>
            <div className="mt-4 grid gap-3 sm:grid-cols-4">
                <Kpi value={`${r.active} / ${r.students}`} label="students active this month" />
                <Kpi value={r.regular} label="studied on 12 days or more" />
                <Kpi value={r.mocks.taken} label={`mocks by ${r.mocks.students} students`} />
                <Kpi value={r.sessions} label="college sessions held" />
            </div>
            <Section title="Effort, week by week" description="Questions per active student.">
                <div className="grid gap-1">
                    {r.weeks.map((w) => (
                        <div key={w.week_of} className="grid grid-cols-[6rem_1fr_9rem] items-center gap-3 text-sm">
                            <span>{new Date(w.week_of).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' })}</span>
                            <div className="bg-muted h-3 rounded" role="img" aria-label={`${w.per_active} questions per active student`}>
                                <div className="h-3 rounded bg-teal-600" style={{ width: `${(100 * w.per_active) / max}%` }} />
                            </div>
                            <span className="text-muted-foreground">
                                {w.per_active} · {w.active} active
                            </span>
                        </div>
                    ))}
                </div>
            </Section>
            {r.readiness.map((x) => (
                <Section key={x.exam} title={`${x.exam}: readiness ${x.readiness} / 100`} description={`${x.students} students. Skill out of 10.`}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <table className="text-sm">
                            <tbody>
                                {x.subjects.map((s) => (
                                    <tr key={s.subject} className="border-t">
                                        <td className="py-1">{s.subject}</td>
                                        <td>{s.score10}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <div>
                            <p className="text-sm font-medium">Weakest chapters</p>
                            <ul className="text-sm">
                                {x.weakest.map((c) => (
                                    <li key={c.chapter}>
                                        {c.chapter}: {c.score10}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                </Section>
            ))}
            <Section title="Batches" description="Questions per student this month. Batches only: no student is ranked.">
                <table className="w-full text-sm">
                    <tbody>
                        {r.batches.map((b) => (
                            <tr key={b.name} className="border-t">
                                <td className="py-1">{b.name}</td>
                                <td>{b.students} students</td>
                                <td>{b.per_student} per student</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Section>
            <Section title="Admission and daily habits">
                <p className="text-sm">
                    Class 12 students with every admission certificate ready: {r.certificates.all_ready} of {r.certificates.answered} who answered (
                    {r.certificates.class12} in Class 12).
                </p>
                <p className="text-sm">
                    Question of the day: {r.qotd.days} days{r.qotd.answer_rate !== null ? `, ${r.qotd.answer_rate}% answered` : ''}.
                </p>
            </Section>
            <Section
                title="College lab computers"
                description="Students sign in on a lab computer with this code, their mobile number and the lab PIN they set in their own app (Me → College lab). Lab sign-ins end after 10 quiet minutes or 3 hours, never download, and never open wellbeing."
            >
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    <span className="rounded-md border px-3 py-1 font-mono text-base tracking-wider">{lab.code}</span>
                    <span>
                        {lab.computers} {lab.computers === 1 ? 'computer' : 'computers'} used · {lab.week} lab{' '}
                        {lab.week === 1 ? 'sign-in' : 'sign-ins'} this week
                    </span>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => {
                            if (window.confirm('Make a new lab code? The old code stops working at once.'))
                                router.post('/partner/report/lab-code', {}, { preserveScroll: true });
                        }}
                    >
                        Make a new code
                    </Button>
                </div>
            </Section>
        </Page>
    );
}
