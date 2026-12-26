import { CheckIn } from '@/components/check-in';
import { Empty, Page, Section } from '@/components/content/ui';
import { EffortPanel, type Challenge, type EffortRow } from '@/components/faculty/effort-panel';
import { QotdPanel, type Qotd } from '@/components/faculty/qotd-panel';
import { SessionsPanel, type SessionsData } from '@/components/faculty/sessions-panel';
import { PilotFeedback, type PilotAsk } from '@/components/pilot-feedback';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Legend, STATES, stateColour, stateLabel, type State } from './shared';

type Row = { unit_id: number; title: string; subject: string | null; states: Record<State, number> };
type Missed = {
    question_id: number;
    stem: string;
    chapter: string | null;
    tried: number;
    wrong: number;
    tempting: string | null;
    why: string | null;
};
type Props = {
    pilotFeedback: PilotAsk[];
    doubtsWaiting: number;
    alerts: { id: number; student_id: number; name: string; reason: string; since: string; detail: string | null }[];
    batch: { id: number; name: string; college: string };
    others: { id: number; name: string }[];
    home: {
        students: number;
        active_week: number;
        coverage: { covered: number; chapters: number };
        heatmap: Row[];
        missed: Missed[];
        nudge: { id: number; name: string; why: string[] }[];
    };
    units: { id: number; title: string; subject: string | null; exam_id: number | null }[];
    exams: { id: number; name: string }[];
    focus: { title: string | null; students: number } | null;
    trap: string | null;
    examDay: {
        title: string;
        state: string;
        taken: number;
        students: number;
        spread: Record<string, number>;
        common_fixes: { fix: string; students: number }[];
    } | null;
    tests: { id: number; title: string; mode: string; state: string; opens_at: string; closes_at: string; taken: number }[];
    sees: string[];
    qotd: Qotd;
    sessions: SessionsData;
    effort: EffortRow[];
    challenge: Challenge;
};

const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

function Heat({ r, total }: { r: Row; total: number }) {
    return (
        <div className="grid grid-cols-[minmax(10rem,16rem)_1fr] items-center gap-3 py-1 text-sm">
            <span className="truncate" title={r.title}>
                {r.title}
            </span>
            <div className="flex h-5 overflow-hidden rounded" role="img" aria-label={STATES.map((s) => `${stateLabel[s]} ${r.states[s]}`).join(', ')}>
                {STATES.map((s) =>
                    r.states[s] ? (
                        <div
                            key={s}
                            style={{ width: `${(100 * r.states[s]) / Math.max(1, total)}%`, background: stateColour[s] }}
                            title={`${stateLabel[s]}: ${r.states[s]}`}
                        />
                    ) : null,
                )}
            </div>
        </div>
    );
}

export default function FacultyBatch({
    batch,
    others,
    home,
    units,
    exams,
    focus,
    trap,
    tests,
    sees,
    examDay,
    alerts,
    pilotFeedback,
    doubtsWaiting,
    qotd,
    sessions,
    effort,
    challenge,
}: Props) {
    const focusForm = useForm({ unit_id: units[0]?.id ?? 0 });
    const trapForm = useForm({ question_id: 0, note: '' });
    const testForm = useForm({ kind: 'chapter', exam_id: exams[0]?.id ?? 0, unit_id: units[0]?.id ?? 0, title: '', opens_at: '', closes_at: '' });
    const [pick, setPick] = useState<Missed | null>(null);
    const subjects = [...new Set(home.heatmap.map((r) => r.subject ?? ''))];
    return (
        <Page
            title={batch.name}
            breadcrumbs={[
                { title: 'Your batches', href: '/faculty' },
                { title: batch.name, href: `/faculty/batches/${batch.id}` },
            ]}
            description={`${batch.college}. You see only students who agreed to join, and only: ${sees.join('; ').toLowerCase()}. Never anything about how they feel.`}
        >
            {others.length ? (
                <div className="flex flex-wrap gap-2 text-sm">
                    Other batches:
                    {others.map((o) => (
                        <Link key={o.id} className="text-primary underline" href={`/faculty/batches/${o.id}`}>
                            {o.name}
                        </Link>
                    ))}
                </div>
            ) : null}
            <div className="grid gap-3 sm:grid-cols-3">
                <div className="rounded-xl border p-4">
                    <p className="text-muted-foreground text-sm">Studied this week</p>
                    <p className="text-3xl font-bold">
                        {home.active_week}
                        <span className="text-muted-foreground text-base font-normal"> of {home.students}</span>
                    </p>
                </div>
                <div className="rounded-xl border p-4">
                    <p className="text-muted-foreground text-sm">Chapters most of the batch has begun</p>
                    <p className="text-3xl font-bold">
                        {home.coverage.covered}
                        <span className="text-muted-foreground text-base font-normal"> of {home.coverage.chapters}</span>
                    </p>
                </div>
                <div className="rounded-xl border p-4">
                    <p className="text-muted-foreground text-sm">This week</p>
                    <p className="text-sm">{focus?.title ? `Focus: ${focus.title} (in ${focus.students} plans)` : 'No focus chapter set'}</p>
                    <p className="text-sm">{trap ? `Trap: ${trap.slice(0, 80)}…` : 'No trap of the week yet'}</p>
                </div>
            </div>
            <Section
                title="Where the batch stands, chapter by chapter"
                description="Each bar is the whole batch. No names, no ranks: open a student below to see one person."
            >
                {home.heatmap.length === 0 ? (
                    <Empty>No chapters to show yet.</Empty>
                ) : (
                    <>
                        <Legend />
                        {subjects.map((sub) => (
                            <div key={sub}>
                                {sub ? <p className="mt-2 text-sm font-semibold">{sub}</p> : null}
                                {home.heatmap
                                    .filter((r) => (r.subject ?? '') === sub)
                                    .map((r) => (
                                        <Heat key={r.unit_id} r={r} total={home.students} />
                                    ))}
                            </div>
                        ))}
                    </>
                )}
            </Section>
            <Section
                title="Most-missed this week"
                description="Questions at least 40% of those who tried got wrong, with the option most of them chose. Pick one as the trap of the week: Gargi brings it up in the batch's night tip."
            >
                {home.missed.length === 0 ? (
                    <Empty>Nothing stands out this week.</Empty>
                ) : (
                    <div className="grid gap-2">
                        {home.missed.map((m) => (
                            <div key={m.question_id} className="grid gap-1 rounded-xl border p-3 text-sm">
                                <span className="text-muted-foreground text-xs">
                                    {m.chapter} · {m.wrong} of {m.tried} got it wrong
                                </span>
                                <span>{m.stem}</span>
                                {m.tempting ? <span className="text-amber-800">Tempting wrong option: {m.tempting}</span> : null}
                                {m.why ? <span className="text-muted-foreground">{m.why}</span> : null}
                                <div>
                                    <Button size="sm" variant="outline" onClick={() => (setPick(m), trapForm.setData('question_id', m.question_id))}>
                                        Make it the trap of the week
                                    </Button>
                                </div>
                                {pick?.question_id === m.question_id ? (
                                    <div className="flex flex-wrap gap-2">
                                        <Input
                                            className="w-96"
                                            placeholder="Your words on the trap (optional)"
                                            value={trapForm.data.note}
                                            onChange={(e) => trapForm.setData('note', e.target.value)}
                                        />
                                        <Button
                                            size="sm"
                                            onClick={() => trapForm.post(`/faculty/batches/${batch.id}/trap`, { preserveScroll: true })}
                                        >
                                            Set trap
                                        </Button>
                                    </div>
                                ) : null}
                            </div>
                        ))}
                    </div>
                )}
            </Section>
            <QotdPanel batchId={batch.id} qotd={qotd} />
            <SessionsPanel batchId={batch.id} data={sessions} />
            <EffortPanel effort={effort} challenge={challenge} />
            <PilotFeedback asks={pilotFeedback} />
            {doubtsWaiting > 0 ? (
                <Link href="/faculty/doubts" className="block rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                    <span className="font-semibold">
                        {doubtsWaiting} {doubtsWaiting === 1 ? 'doubt' : 'doubts'} from your students
                    </span>{' '}
                    the AI teacher was unsure of. Answer within 24 hours, or MVA's experts will.
                </Link>
            ) : null}
            {alerts.length > 0 ? (
                <CheckIn alerts={alerts} base={`/faculty/batches/${batch.id}`} link={(id) => `/faculty/batches/${batch.id}/students/${id}`} />
            ) : null}
            <Section title="Needs a nudge" description="Only students with a reason this week. Open one to see their own page.">
                {home.nudge.length === 0 ? (
                    <Empty>Everyone is moving. Nothing to chase this week.</Empty>
                ) : (
                    <div className="grid gap-1">
                        {home.nudge.map((n) => (
                            <Link
                                key={n.id}
                                href={`/faculty/batches/${batch.id}/students/${n.id}`}
                                className="hover:bg-muted/50 flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm"
                            >
                                <span className="font-medium">{n.name}</span>
                                {n.why.map((w) => (
                                    <Badge key={w} variant="outline">
                                        {w}
                                    </Badge>
                                ))}
                            </Link>
                        ))}
                    </div>
                )}
            </Section>
            <Section
                title="Focus chapter for the week"
                description='It goes into each student&apos;s plan in the next few days as "Your lecturer suggests", on the lightest day, without dropping their own plan.'
            >
                <div className="flex flex-wrap gap-2">
                    <select
                        className={select}
                        value={focusForm.data.unit_id}
                        onChange={(e) => focusForm.setData('unit_id', Number(e.target.value))}
                        aria-label="Chapter"
                    >
                        {units.map((u) => (
                            <option key={u.id} value={u.id}>
                                {u.title}
                                {u.subject ? ` (${u.subject})` : ''}
                            </option>
                        ))}
                    </select>
                    <Button
                        disabled={focusForm.processing || !units.length}
                        onClick={() => focusForm.post(`/faculty/batches/${batch.id}/focus`, { preserveScroll: true })}
                    >
                        Set focus
                    </Button>
                </div>
            </Section>
            {examDay ? (
                <Section
                    title={`Mayura Exam Day: ${examDay.title}`}
                    description="Totals for this batch only. No names, no ranks: each student has their own readiness report."
                >
                    <p className="text-sm">
                        {examDay.taken} of {examDay.students} students sat it.
                    </p>
                    <div className="mt-2 flex flex-wrap gap-2 text-sm">
                        {Object.entries(examDay.spread).map(([band, n]) => (
                            <Badge key={band} variant="outline">
                                {band}: {n}
                            </Badge>
                        ))}
                    </div>
                    {examDay.common_fixes.length ? (
                        <div className="mt-3 text-sm">
                            <p className="font-medium">Most common thing to fix in exam technique:</p>
                            <ul className="list-disc pl-5">
                                {examDay.common_fixes.map((f) => (
                                    <li key={f.fix}>
                                        {f.fix} ({f.students})
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ) : null}
                </Section>
            ) : null}
            <Section
                title="Class tests"
                description="Each student gets their own paper from the same rules, open only in your window, marked automatically."
            >
                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="grid gap-1">
                        <Label>Kind</Label>
                        <select className={select} value={testForm.data.kind} onChange={(e) => testForm.setData('kind', e.target.value)}>
                            <option value="chapter">Chapter test</option>
                            <option value="mini_mock">Mini mock</option>
                            <option value="mock">Full mock (lab only)</option>
                        </select>
                    </div>
                    {testForm.data.kind === 'chapter' ? (
                        <div className="grid gap-1">
                            <Label>Chapter</Label>
                            <select
                                className={select}
                                value={testForm.data.unit_id}
                                onChange={(e) => {
                                    const u = units.find((x) => x.id === Number(e.target.value));
                                    testForm.setData({
                                        ...testForm.data,
                                        unit_id: Number(e.target.value),
                                        exam_id: u?.exam_id ?? testForm.data.exam_id,
                                    });
                                }}
                            >
                                {units.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.title}
                                    </option>
                                ))}
                            </select>
                        </div>
                    ) : (
                        <div className="grid gap-1">
                            <Label>Exam</Label>
                            <select
                                className={select}
                                value={testForm.data.exam_id}
                                onChange={(e) => testForm.setData('exam_id', Number(e.target.value))}
                            >
                                {exams.map((x) => (
                                    <option key={x.id} value={x.id}>
                                        {x.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                    <div className="grid gap-1">
                        <Label>Title (optional)</Label>
                        <Input value={testForm.data.title} onChange={(e) => testForm.setData('title', e.target.value)} />
                    </div>
                    <div className="grid gap-1">
                        <Label>Opens</Label>
                        <Input type="datetime-local" value={testForm.data.opens_at} onChange={(e) => testForm.setData('opens_at', e.target.value)} />
                    </div>
                    <div className="grid gap-1">
                        <Label>Closes</Label>
                        <Input
                            type="datetime-local"
                            value={testForm.data.closes_at}
                            onChange={(e) => testForm.setData('closes_at', e.target.value)}
                        />
                    </div>
                </div>
                {Object.values(testForm.errors).length ? <p className="text-sm text-red-600">{Object.values(testForm.errors)[0]}</p> : null}
                <div className="flex flex-wrap gap-2">
                    <Button
                        disabled={testForm.processing}
                        onClick={() => testForm.post(`/faculty/batches/${batch.id}/tests`, { preserveScroll: true })}
                    >
                        Set class test
                    </Button>
                    <Button
                        variant="outline"
                        disabled={testForm.processing}
                        onClick={() => testForm.post(`/faculty/batches/${batch.id}/lab`, { preserveScroll: true })}
                    >
                        Run it now in the computer lab
                    </Button>
                    <Button
                        variant="outline"
                        disabled={testForm.processing}
                        onClick={() => testForm.post(`/faculty/batches/${batch.id}/paper`, { preserveScroll: true })}
                    >
                        Print it as a paper test (OMR)
                    </Button>
                </div>
                <p className="text-muted-foreground text-xs">
                    In the lab, students sign in on the computers, open Tests → Lab test and type the code you get. Everyone starts when you press
                    Start and finishes together, on the same screen as the real exam. The window times are not used.
                </p>
                <div className="grid gap-1">
                    {tests.map((t) => (
                        <Link
                            key={t.id}
                            href={`/faculty/batches/${batch.id}/tests/${t.id}`}
                            className="hover:bg-muted/50 flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm"
                        >
                            <span className="font-medium">{t.title}</span>
                            {t.mode === 'lab' ? <Badge>Lab</Badge> : t.mode === 'paper' ? <Badge>Paper</Badge> : null}
                            <Badge variant="outline">
                                {t.state === 'open'
                                    ? 'Open now'
                                    : t.state === 'upcoming'
                                      ? 'Upcoming'
                                      : t.state === 'waiting'
                                        ? 'Waiting to start'
                                        : 'Closed'}
                            </Badge>
                            <span className="text-muted-foreground text-xs">
                                {t.opens_at} to {t.closes_at} · {t.taken} taken
                            </span>
                        </Link>
                    ))}
                </div>
            </Section>
        </Page>
    );
}
