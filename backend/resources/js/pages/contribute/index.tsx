import { Empty, LEVELS, Page, Section, StatusBadge, Textarea, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, useForm } from '@inertiajs/react';
import { useMemo } from 'react';

type Cell = {
    topic_id: number;
    pattern_id: number;
    level: number;
    exam: string;
    subject: string;
    unit: string;
    topic: string;
    type: string;
    description: string | null;
    in_past_papers: boolean;
    times_asked: number;
    live: number;
    in_progress: number;
    needed: number;
};
type Upload = { id: number; title: string; kind: string; status: string; error: string | null; items: number; at: string };
type Unit = { id: number; exam_id: number; subject: string; title: string };
type Summary = {
    sent: number;
    approved: number;
    live: number;
    waiting: number;
    sent_back: number;
    students: number;
    trusted: boolean;
    trust_after: number;
};

const KINDS: Record<string, { label: string; files: string; help: string }> = {
    questions: {
        label: 'Questions',
        files: '.pdf,.docx,.csv,.txt,.jpg,.jpeg,.png,.webp',
        help: 'Paste them, or attach Word, PDF, a CSV (columns: question, a, b, c, d, answer, hint, solution, level) or a clear photo. Number each question, put options as (A) (B) (C) (D) and add "Answer: B". We never guess an answer you did not give.',
    },
    notes: {
        label: 'Notes and traps',
        files: '.pdf,.docx,.txt,.jpg,.jpeg,.png,.webp',
        help: 'Your class notes. Lines like "Trap: sign of u | students measure from the object | measure from the lens" become traps for night tips; "Q: … / A: …" lines become flashcards.',
    },
    past_paper: { label: 'Past paper', files: '.pdf', help: 'An official paper as a PDF, with its official answer key if you have it.' },
    model: { label: '3D model', files: '.glb', help: 'A .glb file. It goes through the same size and look checks as every model.' },
};

export default function ContributeIndex({
    wanted,
    exams,
    exam,
    units,
    uploads,
    summary,
    paused,
    settings,
}: {
    wanted: Cell[];
    exams: { id: number; name: string }[];
    exam: number | null;
    units: Unit[];
    uploads: Upload[];
    summary: Summary;
    paused: boolean;
    settings: { target_per_cell: number; trust_after: number };
}) {
    const form = useForm<{
        kind: string;
        title: string;
        text: string;
        file: File | null;
        answer_key: File | null;
        exam_id: string;
        unit_id: string;
        year: string;
        session: string;
        model_name: string;
        subject: string;
        made_with_ai: boolean;
        wanted: { topic_id: number; pattern_id: number; level: number } | null;
    }>({
        kind: 'questions',
        title: '',
        text: '',
        file: null,
        answer_key: null,
        exam_id: exam ? String(exam) : '',
        unit_id: '',
        year: '',
        session: '',
        model_name: '',
        subject: '',
        made_with_ai: false,
        wanted: null,
    });
    const shownUnits = useMemo(() => units.filter((u) => !form.data.exam_id || String(u.exam_id) === form.data.exam_id), [units, form.data.exam_id]);
    const kind = KINDS[form.data.kind];
    const target = wanted.find((c) => form.data.wanted && c.pattern_id === form.data.wanted.pattern_id && c.level === form.data.wanted.level);

    return (
        <Page
            title="Contribute"
            breadcrumbs={[{ title: 'Contribute', href: '/contribute' }]}
            description="Send your best questions, notes, past papers and 3D models. Each item gets an automatic quality report; HQ approves it, and it reaches students with your credit. Start with what the wanted board needs most."
            actions={
                <Button variant="outline" asChild>
                    <Link href="/contribute/me">My contributions</Link>
                </Button>
            }
        >
            {paused ? (
                <div role="alert" className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                    Uploads are paused for your account. Please contact MVA HQ.
                </div>
            ) : null}

            <div className="grid gap-3 sm:grid-cols-4">
                {[
                    ['Sent', summary.sent],
                    ['Live for students', summary.live],
                    ['Waiting for HQ', summary.waiting],
                    ['Students who answered', summary.students],
                ].map(([label, n]) => (
                    <div key={String(label)} className="rounded-xl border p-4">
                        <div className="text-2xl font-bold text-[var(--brand-ink)]">{n}</div>
                        <div className="text-muted-foreground text-xs">{label}</div>
                    </div>
                ))}
            </div>
            <p className="text-muted-foreground text-xs">
                {summary.trusted
                    ? 'Your questions that pass every check go live at once; HQ still approves them.'
                    : `Your first ${summary.trust_after} approved items are checked by HQ before students see them. After that, questions that pass every check go live at once.`}
            </p>

            <Section
                title="Wanted board"
                description={`Where students need more questions: each type and level needs ${settings.target_per_cell} live questions. Types asked most in past papers come first.`}
                actions={
                    <select
                        aria-label="Exam"
                        className="rounded-md border px-2 py-1.5 text-sm"
                        value={exam ?? ''}
                        onChange={(e) => router.get('/contribute', e.target.value ? { exam: e.target.value } : {}, { preserveScroll: true })}
                    >
                        <option value="">All exams</option>
                        {exams.map((x) => (
                            <option key={x.id} value={x.id}>
                                {x.name}
                            </option>
                        ))}
                    </select>
                }
            >
                {wanted.length === 0 ? (
                    <Empty>Nothing is short right now in your subjects. Thank you — any strong question is still welcome below.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className={th}>Where</th>
                                    <th className={th}>Question type</th>
                                    <th className={th}>Level</th>
                                    <th className={th}>Needed</th>
                                    <th className={th} />
                                </tr>
                            </thead>
                            <tbody>
                                {wanted.map((c) => (
                                    <tr key={`${c.pattern_id}-${c.level}`} className="border-b last:border-0">
                                        <td className={td}>
                                            <div className="font-medium">{c.topic}</div>
                                            <div className="text-muted-foreground text-xs">
                                                {c.exam} · {c.subject} · {c.unit}
                                            </div>
                                        </td>
                                        <td className={td}>
                                            <div>{c.type}</div>
                                            {c.in_past_papers ? (
                                                <Badge variant="secondary" className="mt-1">
                                                    Asked {c.times_asked}× in past papers
                                                </Badge>
                                            ) : null}
                                        </td>
                                        <td className={td}>{LEVELS[c.level]}</td>
                                        <td className={td}>
                                            <span className="font-semibold">{c.needed}</span>
                                            <span className="text-muted-foreground text-xs">
                                                {' '}
                                                ({c.live} live{c.in_progress ? `, ${c.in_progress} on the way` : ''})
                                            </span>
                                        </td>
                                        <td className={td}>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={paused}
                                                onClick={() => {
                                                    form.setData((d) => ({
                                                        ...d,
                                                        kind: 'questions',
                                                        title: `${c.topic}: ${c.type} (L${c.level})`,
                                                        wanted: { topic_id: c.topic_id, pattern_id: c.pattern_id, level: c.level },
                                                    }));
                                                    document.getElementById('upload')?.scrollIntoView({ behavior: 'smooth' });
                                                }}
                                            >
                                                Send for this
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>

            <Section title="Send something" description={kind.help}>
                <form
                    id="upload"
                    className="grid gap-4 md:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/contribute', { forceFormData: true });
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="kind">What are you sending?</Label>
                        <select
                            id="kind"
                            className="rounded-md border px-3 py-2 text-sm"
                            value={form.data.kind}
                            onChange={(e) =>
                                form.setData((d) => ({ ...d, kind: e.target.value, wanted: e.target.value === 'questions' ? d.wanted : null }))
                            }
                        >
                            {Object.entries(KINDS).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="title">Title</Label>
                        <Input
                            id="title"
                            value={form.data.title}
                            onChange={(e) => form.setData('title', e.target.value)}
                            placeholder="e.g. Thin lens practice set"
                        />
                        {form.errors.title ? <p className="text-destructive text-xs">{form.errors.title}</p> : null}
                    </div>
                    {target ? (
                        <div className="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 md:col-span-2">
                            For the wanted board: {target.topic} · {target.type} · {LEVELS[target.level]}.{' '}
                            <button type="button" className="underline" onClick={() => form.setData('wanted', null)}>
                                Clear
                            </button>
                        </div>
                    ) : null}
                    {['questions', 'notes', 'past_paper'].includes(form.data.kind) && !target ? (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor="exam">Exam</Label>
                                <select
                                    id="exam"
                                    className="rounded-md border px-3 py-2 text-sm"
                                    value={form.data.exam_id}
                                    onChange={(e) => form.setData('exam_id', e.target.value)}
                                >
                                    <option value="">{form.data.kind === 'past_paper' ? 'Choose' : 'Any'}</option>
                                    {exams.map((x) => (
                                        <option key={x.id} value={x.id}>
                                            {x.name}
                                        </option>
                                    ))}
                                </select>
                                {form.errors.exam_id ? <p className="text-destructive text-xs">{form.errors.exam_id}</p> : null}
                            </div>
                            {form.data.kind !== 'past_paper' ? (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="unit">Chapter (optional — we tag each item for you)</Label>
                                    <select
                                        id="unit"
                                        className="rounded-md border px-3 py-2 text-sm"
                                        value={form.data.unit_id}
                                        onChange={(e) => form.setData('unit_id', e.target.value)}
                                    >
                                        <option value="">Let the AI find it</option>
                                        {shownUnits.map((u) => (
                                            <option key={u.id} value={u.id}>
                                                {u.subject} · {u.title}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            ) : null}
                        </>
                    ) : null}
                    {form.data.kind === 'past_paper' ? (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor="year">Year</Label>
                                <Input id="year" inputMode="numeric" value={form.data.year} onChange={(e) => form.setData('year', e.target.value)} />
                                {form.errors.year ? <p className="text-destructive text-xs">{form.errors.year}</p> : null}
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="session">Session</Label>
                                <Input
                                    id="session"
                                    value={form.data.session}
                                    onChange={(e) => form.setData('session', e.target.value)}
                                    placeholder="e.g. May, Shift 1"
                                />
                            </div>
                            <div className="grid gap-1.5 md:col-span-2">
                                <Label htmlFor="key">Official answer key (PDF, optional)</Label>
                                <Input id="key" type="file" accept=".pdf" onChange={(e) => form.setData('answer_key', e.target.files?.[0] ?? null)} />
                            </div>
                        </>
                    ) : null}
                    {form.data.kind === 'model' ? (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor="mname">Model name</Label>
                                <Input id="mname" value={form.data.model_name} onChange={(e) => form.setData('model_name', e.target.value)} />
                                {form.errors.model_name ? <p className="text-destructive text-xs">{form.errors.model_name}</p> : null}
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="msubject">Subject</Label>
                                <Input id="msubject" value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} />
                            </div>
                            <label className="flex items-center gap-2 text-sm md:col-span-2">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={form.data.made_with_ai}
                                    onChange={(e) => form.setData('made_with_ai', e.target.checked)}
                                />
                                Made with an AI tool (students will see "AI-generated 3D illustration")
                            </label>
                        </>
                    ) : null}
                    {['questions', 'notes'].includes(form.data.kind) ? (
                        <div className="grid gap-1.5 md:col-span-2">
                            <Label htmlFor="text">Paste here</Label>
                            <Textarea
                                id="text"
                                rows={8}
                                value={form.data.text}
                                onChange={(e) => form.setData('text', e.target.value)}
                                placeholder={
                                    '1. An object is 30 cm from a convex lens of focal length 10 cm. Where is the image?\n(A) 15 cm (B) 20 cm (C) 30 cm (D) 60 cm\nAnswer: A\nHint: Use the lens formula with signs.'
                                }
                            />
                            {form.errors.text ? <p className="text-destructive text-xs">{form.errors.text}</p> : null}
                        </div>
                    ) : null}
                    <div className="grid gap-1.5 md:col-span-2">
                        <Label htmlFor="file">{['questions', 'notes'].includes(form.data.kind) ? 'Or attach a file' : 'File'}</Label>
                        <Input id="file" type="file" accept={kind.files} onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                        {form.errors.file ? <p className="text-destructive text-xs">{form.errors.file}</p> : null}
                    </div>
                    {form.errors.kind ? <p className="text-destructive text-xs md:col-span-2">{form.errors.kind}</p> : null}
                    <div className="md:col-span-2">
                        <Button type="submit" disabled={form.processing || paused}>
                            Upload and read it
                        </Button>
                    </div>
                </form>
            </Section>

            <Section title="Your uploads">
                {uploads.length === 0 ? (
                    <Empty>Nothing sent yet.</Empty>
                ) : (
                    <ul className="divide-y">
                        {uploads.map((u) => (
                            <li key={u.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div>
                                    <Link href={`/contribute/${u.id}`} className="font-medium underline-offset-2 hover:underline">
                                        {u.title}
                                    </Link>
                                    <div className="text-muted-foreground text-xs">
                                        {KINDS[u.kind]?.label} · {u.items} item{u.items === 1 ? '' : 's'} · {u.at}
                                    </div>
                                    {u.error ? <div className="text-xs text-rose-700">{u.error}</div> : null}
                                </div>
                                <StatusBadge status={u.status} />
                            </li>
                        ))}
                    </ul>
                )}
            </Section>
        </Page>
    );
}
