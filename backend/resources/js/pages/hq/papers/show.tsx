import { Page, Section, StatusBadge, Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { useState } from 'react';

type Q = {
    id: number;
    number: number;
    stem: string;
    options: string[] | null;
    answer: string | null;
    topic_id: number | null;
    topic: string | null;
    pattern: string | null;
    difficulty: number | null;
    needs_review: boolean;
    review_reason: string | null;
    tagged_by: string | null;
    solution_steps: string[] | null;
    solution_trap: string | null;
    solution_status: 'ready' | 'needs_review' | null;
};
type Props = {
    paper: { id: number; exam: string; exam_id: number; year: number; session: string; status: string; error: string | null };
    questions: Q[];
    topics: { id: number; label: string }[];
};

function QuestionRow({ q, topics }: { q: Q; topics: Props['topics'] }) {
    const [edit, setEdit] = useState(false);
    const [data, setData] = useState({
        stem: q.stem,
        options: q.options?.length ? q.options : ['', '', '', ''],
        answer: q.answer ?? '',
        topic_id: q.topic_id ? String(q.topic_id) : '',
        pattern_name: q.pattern ?? '',
        difficulty: q.difficulty ? String(q.difficulty) : '',
    });
    const save = () =>
        router.put(
            `/hq/past-questions/${q.id}`,
            { ...data, topic_id: data.topic_id ? Number(data.topic_id) : null, difficulty: data.difficulty ? Number(data.difficulty) : null },
            { preserveScroll: true, onSuccess: () => setEdit(false) },
        );

    return (
        <li className="py-3">
            <div className="flex items-start justify-between gap-3">
                <div className="flex-1 text-sm">
                    <span className="mr-2 font-semibold">Q{q.number}</span>
                    {q.stem}
                    {q.options && q.options.length > 0 && (
                        <ol className="text-muted-foreground mt-1 grid gap-x-6 sm:grid-cols-2">
                            {q.options.map((o, i) => (
                                <li key={i}>
                                    ({i + 1}) {o}
                                </li>
                            ))}
                        </ol>
                    )}
                    <div className="text-muted-foreground mt-1 text-xs">
                        Answer: {q.answer ?? '—'} · {q.topic ?? 'No topic'} · {q.pattern ?? 'No pattern'} {q.difficulty ? `· L${q.difficulty}` : ''}
                        {q.tagged_by && ` · tagged by ${q.tagged_by === 'hq' ? 'HQ' : 'AI'}`}
                    </div>
                    {q.needs_review && (
                        <div className="mt-1 flex items-center gap-1 text-xs text-amber-700">
                            <AlertTriangle className="size-3" /> {q.review_reason}
                        </div>
                    )}
                    <SolutionBox q={q} />
                </div>
                <Button size="sm" variant="ghost" onClick={() => setEdit(!edit)}>
                    {edit ? 'Close' : 'Edit'}
                </Button>
            </div>
            {edit && (
                <div className="bg-muted/40 mt-3 grid gap-3 rounded-lg p-3 md:grid-cols-2">
                    <Textarea
                        className="md:col-span-2"
                        value={data.stem}
                        onChange={(e) => setData({ ...data, stem: e.target.value })}
                        aria-label="Question text"
                    />
                    {data.options.map((o, i) => (
                        <Input
                            key={i}
                            value={o}
                            placeholder={`Option ${i + 1}`}
                            onChange={(e) => setData({ ...data, options: data.options.map((x, j) => (j === i ? e.target.value : x)) })}
                        />
                    ))}
                    <Input
                        value={data.answer}
                        placeholder="Answer (from the official key)"
                        onChange={(e) => setData({ ...data, answer: e.target.value })}
                    />
                    <select
                        className="border-input h-9 rounded-md border bg-transparent px-2 text-sm"
                        value={data.topic_id}
                        onChange={(e) => setData({ ...data, topic_id: e.target.value })}
                        aria-label="Topic"
                    >
                        <option value="">Choose topic…</option>
                        {topics.map((t) => (
                            <option key={t.id} value={t.id}>
                                {t.label}
                            </option>
                        ))}
                    </select>
                    <Input value={data.pattern_name} placeholder="Pattern" onChange={(e) => setData({ ...data, pattern_name: e.target.value })} />
                    <Input
                        type="number"
                        min={1}
                        max={5}
                        value={data.difficulty}
                        placeholder="Difficulty 1–5"
                        onChange={(e) => setData({ ...data, difficulty: e.target.value })}
                    />
                    <div className="md:col-span-2">
                        <Button size="sm" onClick={save}>
                            Save
                        </Button>
                    </div>
                </div>
            )}
        </li>
    );
}

/** Sprint 20C: MVA's own worked solution, shown to students as a solve-with-me board video once ready. */
function SolutionBox({ q }: { q: Q }) {
    const [open, setOpen] = useState(q.solution_status === 'needs_review');
    const [steps, setSteps] = useState((q.solution_steps ?? []).join('\n'));
    const [trap, setTrap] = useState(q.solution_trap ?? '');
    if (!q.solution_status) return null;
    const approve = () =>
        router.put(
            `/hq/past-questions/${q.id}/solution`,
            {
                steps: steps
                    .split('\n')
                    .map((s) => s.trim())
                    .filter(Boolean),
                trap: trap || null,
            },
            { preserveScroll: true },
        );
    return (
        <div className="mt-2 text-xs">
            <button type="button" className="font-medium underline" onClick={() => setOpen(!open)}>
                {q.solution_status === 'ready' ? 'Solution video ready' : 'Solution disagrees with the key: check it'}
            </button>
            {open && (
                <div className="bg-muted/40 mt-2 grid gap-2 rounded-lg p-3">
                    <label className="grid gap-1">
                        <span>Board lines (one step per line; the last gives the answer)</span>
                        <Textarea rows={5} value={steps} onChange={(e) => setSteps(e.target.value)} />
                    </label>
                    <label className="grid gap-1">
                        <span>The trap (one line)</span>
                        <Input value={trap} onChange={(e) => setTrap(e.target.value)} />
                    </label>
                    <div>
                        <Button size="sm" onClick={approve}>
                            Approve solution
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}

export default function PaperShow({ paper, questions, topics }: Props) {
    const [onlyReview, setOnlyReview] = useState(false);
    const shown = onlyReview ? questions.filter((q) => q.needs_review || !q.topic_id) : questions;
    return (
        <Page
            title={`${paper.exam} ${paper.year} · ${paper.session}`}
            breadcrumbs={[
                { title: 'Exams', href: '/hq/exams' },
                { title: paper.exam, href: `/hq/exams/${paper.exam_id}` },
                { title: 'Past papers', href: `/hq/exams/${paper.exam_id}/papers` },
                { title: `${paper.year} ${paper.session}`, href: `/hq/papers/${paper.id}` },
            ]}
            description={<StatusBadge status={paper.status} />}
            actions={
                <>
                    <Button variant="outline" onClick={() => setOnlyReview(!onlyReview)}>
                        {onlyReview ? 'Show all' : 'Show only ones to check'}
                    </Button>
                    <Button variant="outline" onClick={() => router.post(`/hq/papers/${paper.id}/retag`, {}, { preserveScroll: true })}>
                        Tag again
                    </Button>
                    <Button variant="outline" onClick={() => router.post(`/hq/papers/${paper.id}/solve`, {}, { preserveScroll: true })}>
                        Write MVA solutions
                    </Button>
                </>
            }
        >
            {paper.error && <div className="rounded-lg border border-rose-300 bg-rose-50 p-4 text-sm text-rose-900">{paper.error}</div>}
            <Section description="Questions with diagrams or equations as pictures cannot be read automatically — complete them here.">
                <ul className="divide-y">
                    {shown.map((q) => (
                        <QuestionRow key={q.id} q={q} topics={topics} />
                    ))}
                </ul>
            </Section>
        </Page>
    );
}
