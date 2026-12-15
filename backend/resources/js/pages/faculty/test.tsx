import { Empty, Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';
import { useEffect } from 'react';

type Props = {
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

export default function FacultyTest({ batch, test, results: r }: Props) {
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
