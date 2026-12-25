import { type History, HistoryList, ReviewActions } from '@/components/content/review-actions';
import { type Check, CheckList, LEVELS, Page, Section, StatusBadge, Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

type Option = { label: string; text: string; is_correct: boolean; why_tempting: string | null };
type NcertRefRow = { id: number; book: string; chapter: number; page: number; line_from: number; line_to: number; status: string; source: string };
type Props = {
    question: {
        scene?: unknown;
        ncert?: NcertRefRow | null;
        ncert_books?: { code: string; label: string; subject: string }[];
        id: number;
        level: number;
        answer_type: string;
        stem: string;
        options: Option[] | null;
        numerical_answer: number | null;
        hints: string[] | null;
        solution_steps: string[] | null;
        concept: string | null;
        estimated_seconds: number;
        flagged: boolean;
        checks: Record<string, Check | string> | null;
        version: number;
        provider: string | null;
        status: string;
        exam: string;
        subject: string;
        unit: string;
        topic: string;
        pattern: { name: string; description: string | null } | null;
    };
    history: History;
    next: number | null;
};

const lines = (v: string[] | null) => (v ?? []).join('\n');
const split = (v: string) =>
    v
        .split('\n')
        .map((x) => x.trim())
        .filter(Boolean);

export default function ReviewQuestion({ question: q, history, next }: Props) {
    const [editing, setEditing] = useState(false);
    const [form, setForm] = useState({
        stem: q.stem,
        options: q.options ?? [],
        numerical_answer: q.numerical_answer ?? '',
        hints: lines(q.hints),
        solution_steps: lines(q.solution_steps),
        level: q.level,
        note: '',
    });
    const [error, setError] = useState<string | null>(null);
    const single = q.answer_type === 'single';

    const setOption = (i: number, patch: Partial<Option>) =>
        setForm((f) => ({
            ...f,
            options: f.options.map((o, j) => (j === i ? { ...o, ...patch } : single && patch.is_correct ? { ...o, is_correct: false } : o)),
        }));

    const save = (approve: boolean) =>
        router.put(
            `/review/questions/${q.id}`,
            {
                ...form,
                numerical_answer: form.numerical_answer === '' ? null : Number(form.numerical_answer),
                hints: split(form.hints),
                solution_steps: split(form.solution_steps),
                approve,
            },
            {
                preserveScroll: true,
                onSuccess: () => setEditing(false),
                onError: (e) => setError(Object.values(e)[0] ?? 'Could not save'),
            },
        );

    return (
        <Page
            title={`Question #${q.id}`}
            breadcrumbs={[
                { title: 'Review queue', href: '/review' },
                { title: `Question #${q.id}`, href: `/review/questions/${q.id}` },
            ]}
            description={
                <span className="flex flex-wrap items-center gap-2">
                    {q.exam} · {q.subject} · {q.unit} · {q.topic} · {LEVELS[q.level]} · v{q.version} <StatusBadge status={q.status} />
                </span>
            }
            actions={
                <>
                    <Button variant="outline" onClick={() => setEditing(!editing)}>
                        {editing ? 'Cancel edit' : 'Edit'}
                    </Button>
                    {['single', 'numerical'].includes(q.answer_type) ? (
                        <Button
                            variant="outline"
                            title="Turn this question into a template: same skill, new numbers every time"
                            onClick={() => router.post(`/review/questions/${q.id}/template`)}
                        >
                            Make a template
                        </Button>
                    ) : null}
                    {next && (
                        <Button variant="ghost" asChild>
                            <Link href={`/review/questions/${next}`}>Skip</Link>
                        </Button>
                    )}
                </>
            }
        >
            <div className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                <div className="space-y-6">
                    {!editing ? (
                        <>
                            <Section title={q.pattern?.name ?? 'Question'} description={q.pattern?.description ?? undefined}>
                                <p className="text-base leading-relaxed whitespace-pre-wrap">{q.stem}</p>
                                {(q.options ?? []).length > 0 && (
                                    <ul className="mt-4 space-y-2">
                                        {(q.options ?? []).map((o) => (
                                            <li
                                                key={o.label}
                                                className={`rounded-lg border p-3 text-sm ${o.is_correct ? 'border-emerald-400 bg-emerald-50 dark:bg-emerald-950' : ''}`}
                                            >
                                                <div className="flex items-start gap-2">
                                                    <span className="font-semibold">{o.label}.</span>
                                                    <span className="flex-1">{o.text}</span>
                                                    {o.is_correct && <CheckCircle2 className="size-4 text-emerald-600" aria-label="Correct answer" />}
                                                </div>
                                                {o.why_tempting && (
                                                    <div className="text-muted-foreground mt-1 pl-5 text-xs">
                                                        Why students pick it: {o.why_tempting}
                                                    </div>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {q.numerical_answer !== null && <p className="mt-4 text-sm">Answer: {q.numerical_answer}</p>}
                            </Section>
                            <Section title="Hints">
                                <ol className="list-decimal space-y-1 pl-5 text-sm">
                                    {(q.hints ?? []).map((h, i) => (
                                        <li key={i}>{h}</li>
                                    ))}
                                </ol>
                            </Section>
                            <Section
                                title="Step-by-step solution"
                                description={q.concept ? `Concept: ${q.concept} · about ${q.estimated_seconds}s` : undefined}
                            >
                                <ol className="list-decimal space-y-1 pl-5 text-sm">
                                    {(q.solution_steps ?? []).map((s, i) => (
                                        <li key={i}>{s}</li>
                                    ))}
                                </ol>
                            </Section>
                        </>
                    ) : (
                        <Section title="Edit question" description="Saving creates a new version and runs the automatic checks again.">
                            <div className="space-y-4">
                                <Textarea
                                    rows={4}
                                    value={form.stem}
                                    onChange={(e) => setForm({ ...form, stem: e.target.value })}
                                    aria-label="Question"
                                />
                                {form.options.map((o, i) => (
                                    <div key={i} className="grid gap-2 rounded-lg border p-3">
                                        <div className="flex items-center gap-2">
                                            <Input
                                                className="w-14"
                                                value={o.label}
                                                onChange={(e) => setOption(i, { label: e.target.value })}
                                                aria-label="Label"
                                            />
                                            <Input
                                                value={o.text}
                                                onChange={(e) => setOption(i, { text: e.target.value })}
                                                aria-label={`Option ${o.label}`}
                                            />
                                            <label className="flex items-center gap-1 text-sm whitespace-nowrap">
                                                <Checkbox checked={o.is_correct} onCheckedChange={(on) => setOption(i, { is_correct: !!on })} />{' '}
                                                Correct
                                            </label>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                onClick={() => setForm({ ...form, options: form.options.filter((_, j) => j !== i) })}
                                                aria-label="Remove option"
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                        {!o.is_correct && (
                                            <Input
                                                placeholder="Why students pick it (misconception)"
                                                value={o.why_tempting ?? ''}
                                                onChange={(e) => setOption(i, { why_tempting: e.target.value })}
                                            />
                                        )}
                                    </div>
                                ))}
                                {q.answer_type !== 'numerical' && q.answer_type !== 'integer' && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            setForm({
                                                ...form,
                                                options: [
                                                    ...form.options,
                                                    {
                                                        label: String.fromCharCode(65 + form.options.length),
                                                        text: '',
                                                        is_correct: false,
                                                        why_tempting: '',
                                                    },
                                                ],
                                            })
                                        }
                                    >
                                        <Plus className="size-4" /> Add option
                                    </Button>
                                )}
                                {(q.answer_type === 'numerical' || q.answer_type === 'integer') && (
                                    <Input
                                        type="number"
                                        value={form.numerical_answer}
                                        onChange={(e) => setForm({ ...form, numerical_answer: e.target.value })}
                                        aria-label="Answer"
                                    />
                                )}
                                <label className="grid gap-1 text-sm">
                                    Hints (one per line)
                                    <Textarea value={form.hints} onChange={(e) => setForm({ ...form, hints: e.target.value })} />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    Solution steps (one per line)
                                    <Textarea
                                        rows={5}
                                        value={form.solution_steps}
                                        onChange={(e) => setForm({ ...form, solution_steps: e.target.value })}
                                    />
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    Level
                                    <select
                                        className="border-input h-9 rounded-md border bg-transparent px-2"
                                        value={form.level}
                                        onChange={(e) => setForm({ ...form, level: Number(e.target.value) })}
                                    >
                                        {[1, 2, 3, 4, 5, 6, 7].map((l) => (
                                            <option key={l} value={l}>
                                                {LEVELS[l]}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <Input
                                    placeholder="What did you change?"
                                    value={form.note}
                                    onChange={(e) => setForm({ ...form, note: e.target.value })}
                                />
                                {error && <p className="text-sm text-rose-600">{error}</p>}
                                <div className="flex gap-2">
                                    <Button onClick={() => save(true)} className="bg-emerald-600 hover:bg-emerald-700">
                                        Save and approve
                                    </Button>
                                    <Button variant="outline" onClick={() => save(false)}>
                                        Save for another review
                                    </Button>
                                </div>
                            </div>
                        </Section>
                    )}
                </div>
                <div className="space-y-6">
                    <Section title="Automatic checks">
                        <CheckList checks={q.checks} />
                        {q.provider && <p className="text-muted-foreground mt-3 text-xs">Generated by {q.provider}</p>}
                    </Section>
                    {!editing && (
                        <Section title="Your decision">
                            <ReviewActions url={`/review/questions/${q.id}/decision`} flagged={q.flagged} hasNext={!!next} />
                        </Section>
                    )}
                    <NcertSection id={q.id} current={q.ncert ?? null} books={q.ncert_books ?? []} />
                    <ProblemScene id={q.id} scene={q.scene} />
                    <Section title="History">
                        <HistoryList history={history} />
                    </Section>
                </div>
            </div>
        </Page>
    );
}

/** Sprint 18D: a problem scene students can open before solving (rays, board, graph, equation, slide; no model files). */
function ProblemScene({ id, scene }: { id: number; scene?: unknown }) {
    const form = useForm({ scene: scene ? JSON.stringify(scene, null, 2) : '' });
    return (
        <Section
            title="Problem scene"
            description="Optional. Students tap “See it” to watch the situation before solving. Paste a scene (JSON) from the scene builder; leave empty to remove."
        >
            <form
                className="space-y-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(`/review/questions/${id}/scene`, { preserveScroll: true });
                }}
            >
                <Textarea aria-label="Problem scene JSON" rows={8} value={form.data.scene} onChange={(e) => form.setData('scene', e.target.value)} />
                {form.errors.scene && <p className="text-destructive text-sm">{form.errors.scene}</p>}
                <Button type="submit" size="sm" disabled={form.processing}>
                    Save scene
                </Button>
            </form>
        </Section>
    );
}

/** Sprint 19D: where in NCERT this question comes from. Page and lines only: never paste NCERT text. */
function NcertSection({ id, current, books }: { id: number; current: NcertRefRow | null; books: { code: string; label: string }[] }) {
    const form = useForm({
        book: current?.book ?? books[0]?.code ?? '',
        chapter: current?.chapter ?? 1,
        page: current?.page ?? 1,
        line_from: current?.line_from ?? 1,
        line_to: current?.line_to ?? 1,
    });
    const num = (k: 'chapter' | 'page' | 'line_from' | 'line_to', label: string) => (
        <label className="text-xs">
            {label}
            <Input type="number" value={form.data[k]} onChange={(e) => form.setData(k, Number(e.target.value))} />
        </label>
    );
    return (
        <Section
            title="NCERT reference"
            description="Book, chapter, page and lines in the student's own NCERT. Store the reference only: never paste NCERT text."
        >
            {current && (
                <p className="mb-2 text-sm">
                    {current.status === 'suggested' ? 'Suggested by AI: ' : 'Approved: '}
                    {books.find((b) => b.code === current.book)?.label}, chapter {current.chapter}, page {current.page}, lines {current.line_from}–
                    {current.line_to}
                    {current.status === 'suggested' && (
                        <Button
                            size="sm"
                            variant="outline"
                            className="ml-2"
                            onClick={() => router.post(`/review/ncert/${current.id}/approve`, {}, { preserveScroll: true })}
                        >
                            Approve
                        </Button>
                    )}
                </p>
            )}
            <form
                className="grid grid-cols-2 gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(`/review/questions/${id}/ncert`, { preserveScroll: true });
                }}
            >
                <label className="col-span-2 text-xs">
                    Book
                    <select
                        className="h-9 w-full rounded-md border px-2 text-sm"
                        value={form.data.book}
                        onChange={(e) => form.setData('book', e.target.value)}
                    >
                        {books.map((b) => (
                            <option key={b.code} value={b.code}>
                                {b.label}
                            </option>
                        ))}
                    </select>
                </label>
                {num('chapter', 'Chapter')}
                {num('page', 'Page')}
                {num('line_from', 'From line')}
                {num('line_to', 'To line')}
                {Object.values(form.errors)[0] && <p className="text-destructive col-span-2 text-sm">{Object.values(form.errors)[0]}</p>}
                <Button type="submit" size="sm" disabled={form.processing} className="col-span-2">
                    Save and approve
                </Button>
            </form>
        </Section>
    );
}
