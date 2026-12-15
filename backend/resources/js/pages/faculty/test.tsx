import { Empty, Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Confirm = { position: number; answer_type: string; read: string | string[] | null; marked: string[]; doubt: string | null };
type Sheet = { id: number; name: string | null; code: number; status: string; confirm: Confirm[] | null };
type Scan = { file: string; ok: boolean; name?: string; doubts?: number; problem?: string };

type Props = {
    sheets: Sheet[] | null;
    scan: Scan[] | null;
    batch: { id: number; name: string };
    test: { id: number; mode: string; state: string; joined: number | null; minutes: number | null; code: string | null };
    results: {
        title: string;
        state: string;
        taken: number;
        students: number;
        spread: Record<string, number>;
        questions: { stem: string; answered: number; right: number }[];
    };
};

export default function FacultyTest({ batch, test, results: r, sheets, scan }: Props) {
    const max = Math.max(1, ...Object.values(r.spread));
    const live = test.mode === 'lab' && (test.state === 'waiting' || test.state === 'open');
    // While a lab test is waiting or running, refresh who has joined and taken it.
    useEffect(() => {
        if (!live) return;
        const id = setInterval(() => router.reload({ only: ['test', 'results'] }), 5000);
        return () => clearInterval(id);
    }, [live]);
    return (
        <Page
            title={r.title}
            breadcrumbs={[
                { title: batch.name, href: `/faculty/batches/${batch.id}` },
                { title: r.title, href: '#' },
            ]}
            description={`${r.taken} of ${r.students} students took it. Each student's own score is on their page; this view has no names.`}
        >
            {test.mode === 'lab' && test.state !== 'closed' ? (
                <Section title="Computer lab">
                    <p className="text-sm">On each computer: sign in, open Tests → Lab test, and type</p>
                    <p className="my-3 font-mono text-5xl font-bold tracking-[0.3em] text-[var(--brand-ink)]" aria-label={`Code ${test.code}`}>
                        {test.code}
                    </p>
                    <p className="text-sm">
                        {test.joined} student{test.joined === 1 ? '' : 's'} waiting · {test.minutes} minutes once started
                    </p>
                    {test.state === 'waiting' ? (
                        <Button
                            className="mt-4"
                            onClick={() => router.post(`/faculty/batches/${batch.id}/tests/${test.id}/start`, {}, { preserveScroll: true })}
                        >
                            Start for everyone
                        </Button>
                    ) : (
                        <p className="mt-4 text-sm font-medium">Started. Results appear here as students submit.</p>
                    )}
                </Section>
            ) : null}
            {sheets ? <PaperSheets batchId={batch.id} testId={test.id} sheets={sheets} scan={scan} /> : null}
            <Section title="How the batch scored">
                <div className="grid gap-2">
                    {Object.entries(r.spread).map(([band, n]) => (
                        <div key={band} className="grid grid-cols-[6rem_1fr_3rem] items-center gap-2 text-sm">
                            <span>{band}</span>
                            <div className="bg-muted h-4 rounded">
                                <div className="h-4 rounded" style={{ width: `${(100 * n) / max}%`, background: '#0E6B73' }} />
                            </div>
                            <span className="tabular-nums">{n}</span>
                        </div>
                    ))}
                </div>
            </Section>
            <Section title="Question by question (hardest first)">
                {r.questions.length === 0 ? (
                    <Empty>No answers yet.</Empty>
                ) : (
                    <div className="grid gap-1 text-sm">
                        {r.questions.map((q, i) => {
                            const pct = Math.round((100 * q.right) / q.answered);
                            return (
                                <div key={i} className="grid grid-cols-[3.5rem_1fr] items-center gap-3 rounded-lg border p-2">
                                    <span
                                        className="rounded px-2 py-1 text-center text-xs font-semibold text-white"
                                        style={{ background: pct < 40 ? '#B42318' : pct < 70 ? '#C27A0E' : '#0E6B73' }}
                                    >
                                        {pct}%
                                    </span>
                                    <span>{q.stem}</span>
                                </div>
                            );
                        })}
                    </div>
                )}
            </Section>
        </Page>
    );
}

const DOUBT: Record<string, string> = { two_marks: 'Two bubbles filled', faint: 'A faint mark', type_number: 'Numerical: type the answer' };

/** Sprint 14B: print, photograph and confirm a class paper test. */
function PaperSheets({ batchId, testId, sheets, scan }: { batchId: number; testId: number; sheets: Sheet[]; scan: Scan[] | null }) {
    const upload = useForm<{ photos: File[] }>({ photos: [] });
    const base = `/faculty/batches/${batchId}/tests/${testId}`;
    const left = sheets.filter((s) => s.status === 'printed').length;
    return (
        <Section
            title="Paper test"
            description="1. Print the question paper and the answer sheets (each sheet has a student's name and its own code). 2. After the test, photograph each sheet flat, with all four black corners in the picture. 3. Check anything doubtful and confirm."
        >
            <div className="flex flex-wrap gap-2">
                <Button variant="outline" asChild>
                    <a href={`${base}/paper.pdf`} target="_blank" rel="noreferrer">
                        Question paper (PDF)
                    </a>
                </Button>
                <Button variant="outline" asChild>
                    <a href={`${base}/sheets.pdf`} target="_blank" rel="noreferrer">
                        Answer sheets (PDF)
                    </a>
                </Button>
            </div>
            <form
                className="mt-4 flex flex-wrap items-center gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    upload.post(`${base}/scan`, { forceFormData: true, preserveScroll: true, onSuccess: () => upload.reset() });
                }}
            >
                <label className="text-sm font-medium" htmlFor="photos">
                    Photos of the filled sheets
                </label>
                <input
                    id="photos"
                    type="file"
                    accept="image/*"
                    capture="environment"
                    multiple
                    onChange={(e) => upload.setData('photos', Array.from(e.target.files ?? []))}
                    className="text-sm"
                />
                <Button type="submit" disabled={upload.processing || upload.data.photos.length === 0}>
                    Read {upload.data.photos.length || ''} sheet{upload.data.photos.length === 1 ? '' : 's'}
                </Button>
                {Object.values(upload.errors).length ? <p className="text-destructive w-full text-xs">{Object.values(upload.errors)[0]}</p> : null}
            </form>
            {scan?.length ? (
                <ul className="mt-3 grid gap-1 text-sm">
                    {scan.map((x) => (
                        <li key={x.file} className={x.ok ? 'text-emerald-800' : 'text-rose-700'}>
                            {x.file}: {x.ok ? `${x.name}${x.doubts ? `, ${x.doubts} to check` : ''}` : x.problem}
                        </li>
                    ))}
                </ul>
            ) : null}
            <p className="text-muted-foreground mt-4 text-xs">
                {left} sheet{left === 1 ? '' : 's'} not photographed yet.
            </p>
            <div className="mt-2 grid gap-3">
                {sheets
                    .filter((s) => s.status === 'read')
                    .map((s) => (
                        <ConfirmSheet key={s.id} url={`${base}/sheets/${s.id}`} sheet={s} />
                    ))}
                {sheets
                    .filter((s) => s.status === 'done')
                    .map((s) => (
                        <p key={s.id} className="text-sm">
                            ✓ {s.name}: marked
                        </p>
                    ))}
            </div>
        </Section>
    );
}

function ConfirmSheet({ url, sheet }: { url: string; sheet: Sheet }) {
    const rows = sheet.confirm ?? [];
    const [answers, setAnswers] = useState<Record<number, string | string[] | null>>(() => Object.fromEntries(rows.map((c) => [c.position, c.read])));
    const doubts = rows.filter((c) => c.doubt);
    return (
        <div className="rounded-lg border p-3">
            <p className="font-medium">{sheet.name}</p>
            <p className="text-muted-foreground text-xs">
                {rows.length - doubts.length} answers read clearly. {doubts.length ? `${doubts.length} need a look:` : 'Nothing doubtful.'}
            </p>
            <div className="mt-2 grid gap-2">
                {doubts.map((c) => (
                    <div key={c.position} className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="w-10 font-semibold">Q{c.position}</span>
                        <span className="text-amber-800">
                            {DOUBT[c.doubt ?? ''] ?? c.doubt}
                            {c.marked.length ? ` (${c.marked.join(', ')})` : ''}
                        </span>
                        {c.doubt === 'type_number' ? (
                            <input
                                aria-label={`Answer to question ${c.position}`}
                                className="w-28 rounded border px-2 py-1"
                                inputMode="decimal"
                                value={(answers[c.position] as string) ?? ''}
                                onChange={(e) => setAnswers({ ...answers, [c.position]: e.target.value || null })}
                            />
                        ) : (
                            <select
                                aria-label={`Answer to question ${c.position}`}
                                className="rounded border px-2 py-1"
                                value={(answers[c.position] as string) ?? ''}
                                onChange={(e) => setAnswers({ ...answers, [c.position]: e.target.value || null })}
                            >
                                <option value="">Left blank</option>
                                {['A', 'B', 'C', 'D'].map((l) => (
                                    <option key={l} value={l}>
                                        {l}
                                    </option>
                                ))}
                            </select>
                        )}
                    </div>
                ))}
            </div>
            <Button size="sm" className="mt-3" onClick={() => router.post(url, { answers }, { preserveScroll: true })}>
                Confirm and mark
            </Button>
        </div>
    );
}
