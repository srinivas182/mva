import { LEVELS, Page, Section, StatusBadge, Textarea } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Option = { label: string; text: string; is_correct: boolean; why_tempting?: string | null };
type Trap = { trap: string; why_students_fall: string; how_to_avoid: string };
type Card = { front: string; back: string };
type Payload = {
    stem?: string;
    answer_type?: 'single' | 'multiple' | 'numerical' | 'integer';
    options?: Option[];
    numerical_answer?: number | null;
    tolerance?: number | null;
    hints?: string[];
    solution_steps?: string[];
    has_figure?: boolean;
    own_confirmed?: boolean;
    notes_markdown?: string;
    traps?: Trap[];
    flashcards?: Card[];
    year?: number;
    session?: string;
    name?: string;
};
type Item = {
    id: number;
    position: number;
    kind: 'question' | 'note' | 'past_paper' | 'model';
    status: string;
    topic_id: number | null;
    pattern_id: number | null;
    level: number | null;
    payload: Payload;
    figure: boolean;
    hq_note: string | null;
    problems: string[];
    quality: {
        added?: string[];
        level_estimate?: number;
        copy?: { likely_copied: boolean; reason: string };
        clarity?: string[];
        error?: string;
    } | null;
};

const editable = (s: string) => s === 'draft' || s === 'changes_requested';

export default function ContributeShow({
    contribution,
    items,
    topics,
    patterns,
}: {
    contribution: { id: number; title: string; kind: string; status: string; error: string | null; exam: string | null; declared_own: boolean };
    items: Item[];
    topics: { id: number; unit_id: number; label: string }[];
    patterns: { id: number; topic_id: number; name: string }[];
}) {
    const [own, setOwn] = useState(false);
    const ready = items.filter((i) => editable(i.status));
    const blocked = ready.filter((i) => i.problems.length > 0);

    return (
        <Page
            title={contribution.title}
            breadcrumbs={[
                { title: 'Contribute', href: '/contribute' },
                { title: contribution.title, href: `/contribute/${contribution.id}` },
            ]}
            description="Check each item exactly as students will see it. We read it from your upload and never guess an answer; fix anything we read wrongly, then send."
            actions={<StatusBadge status={contribution.status} />}
        >
            {contribution.status === 'processing' ? (
                <Section>
                    <p className="text-sm">
                        Reading your upload…{' '}
                        <button className="underline" onClick={() => router.reload()}>
                            Refresh
                        </button>
                    </p>
                </Section>
            ) : null}
            {contribution.error ? (
                <div role="alert" className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                    {contribution.error}
                </div>
            ) : null}

            {items.map((item) => (
                <ItemCard key={item.id} item={item} topics={topics} patterns={patterns} />
            ))}

            {ready.length > 0 ? (
                <Section
                    title="Send to MVA"
                    description="Each item gets a quality report: a second solve of your answer, a duplicate and syllabus check, and the hints, solution and “why not B?” notes you did not write. You will see the result here."
                >
                    <label className="flex items-start gap-2 text-sm">
                        <input type="checkbox" className="mt-1 size-4" checked={own} onChange={(e) => setOwn(e.target.checked)} />
                        <span>
                            This is my own work, or material I am allowed to share. It is not copied from a coaching institute&apos;s books, modules
                            or DPPs.
                        </span>
                    </label>
                    {blocked.length ? (
                        <p className="mt-3 text-sm text-amber-800">Fix item {blocked.map((b) => b.position).join(', ')} first.</p>
                    ) : null}
                    <Button
                        className="mt-4"
                        disabled={!own || blocked.length > 0}
                        onClick={() => router.post(`/contribute/${contribution.id}/submit`, { declared_own: own }, { preserveScroll: true })}
                    >
                        Send {ready.length} item{ready.length === 1 ? '' : 's'}
                    </Button>
                </Section>
            ) : null}
        </Page>
    );
}

function lines(v: string): string[] {
    return v
        .split('\n')
        .map((l) => l.trim())
        .filter(Boolean);
}

function ItemCard({
    item,
    topics,
    patterns,
}: {
    item: Item;
    topics: { id: number; label: string }[];
    patterns: { id: number; topic_id: number; name: string }[];
}) {
    const p = item.payload;
    const form = useForm<{ topic_id: number | null; pattern_id: number | null; level: number | null; payload: Payload; figure: File | null }>({
        topic_id: item.topic_id,
        pattern_id: item.pattern_id,
        level: item.level,
        payload: p,
        figure: null,
    });
    const can = editable(item.status);
    const q = form.data.payload;
    const setP = (patch: Partial<Payload>) => form.setData('payload', { ...form.data.payload, ...patch });
    const choice = (q.answer_type ?? 'single') === 'single' || q.answer_type === 'multiple';
    const types = patterns.filter((x) => x.topic_id === form.data.topic_id);
    const save = () => form.post(`/contribute/items/${item.id}`, { preserveScroll: true, forceFormData: !!form.data.figure });

    return (
        <Section
            title={`${item.position}. ${item.kind === 'question' ? 'Question' : item.kind === 'note' ? 'Notes' : item.kind === 'past_paper' ? 'Past paper' : '3D model'}`}
            actions={<StatusBadge status={item.status} />}
        >
            {item.hq_note ? (
                <div className="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">From MVA: {item.hq_note}</div>
            ) : null}
            {item.quality?.error ? <p className="mb-3 text-sm text-amber-800">{item.quality.error}</p> : null}
            {item.quality?.added?.length ? (
                <p className="text-muted-foreground mb-3 text-xs">
                    The quality report added: {item.quality.added.join(', ')}. HQ sees exactly what was added.
                </p>
            ) : null}
            {item.quality?.clarity?.length ? <p className="mb-3 text-xs text-amber-800">Could be clearer: {item.quality.clarity.join(' ')}</p> : null}

            <fieldset disabled={!can} className="grid gap-4">
                {item.kind === 'question' || item.kind === 'note' ? (
                    <div className="grid gap-3 md:grid-cols-3">
                        <div className="grid gap-1.5 md:col-span-3">
                            <Label>Chapter and topic</Label>
                            <select
                                className="rounded-md border px-3 py-2 text-sm"
                                value={form.data.topic_id ?? ''}
                                onChange={(e) =>
                                    form.setData((d) => ({ ...d, topic_id: e.target.value ? Number(e.target.value) : null, pattern_id: null }))
                                }
                            >
                                <option value="">Choose</option>
                                {topics.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        {item.kind === 'question' ? (
                            <>
                                <div className="grid gap-1.5 md:col-span-2">
                                    <Label>Question type</Label>
                                    <select
                                        className="rounded-md border px-3 py-2 text-sm"
                                        value={form.data.pattern_id ?? ''}
                                        onChange={(e) => form.setData('pattern_id', e.target.value ? Number(e.target.value) : null)}
                                    >
                                        <option value="">
                                            {(p as { pattern_name?: string }).pattern_name
                                                ? `New type: ${(p as { pattern_name?: string }).pattern_name}`
                                                : 'Let HQ choose'}
                                        </option>
                                        {types.map((t) => (
                                            <option key={t.id} value={t.id}>
                                                {t.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="grid gap-1.5">
                                    <Label>Level</Label>
                                    <select
                                        className="rounded-md border px-3 py-2 text-sm"
                                        value={form.data.level ?? ''}
                                        onChange={(e) => form.setData('level', e.target.value ? Number(e.target.value) : null)}
                                    >
                                        <option value="">Choose</option>
                                        {[1, 2, 3, 4, 5].map((l) => (
                                            <option key={l} value={l}>
                                                {LEVELS[l]}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            </>
                        ) : null}
                    </div>
                ) : null}

                {item.kind === 'question' ? (
                    <>
                        <div className="grid gap-1.5">
                            <Label>Question</Label>
                            <Textarea rows={3} value={q.stem ?? ''} onChange={(e) => setP({ stem: e.target.value })} />
                        </div>
                        <div className="grid gap-1.5 sm:w-64">
                            <Label>Answer format</Label>
                            <select
                                className="rounded-md border px-3 py-2 text-sm"
                                value={q.answer_type ?? 'single'}
                                onChange={(e) => setP({ answer_type: e.target.value as Payload['answer_type'] })}
                            >
                                <option value="single">One correct option</option>
                                <option value="multiple">More than one correct</option>
                                <option value="numerical">Numerical answer</option>
                                <option value="integer">Integer answer</option>
                            </select>
                        </div>
                        {choice ? (
                            <div className="grid gap-2">
                                <Label>Options (tick the correct one{q.answer_type === 'multiple' ? 's' : ''})</Label>
                                {(q.options ?? []).map((o, i) => (
                                    <div key={i} className="grid gap-2 rounded-lg border p-2 md:grid-cols-[auto_1fr_1fr]">
                                        <label className="flex items-center gap-2 text-sm font-semibold">
                                            <input
                                                type="checkbox"
                                                className="size-4"
                                                checked={o.is_correct}
                                                onChange={(e) =>
                                                    setP({
                                                        options: (q.options ?? []).map((x, j) =>
                                                            j === i
                                                                ? { ...x, is_correct: e.target.checked }
                                                                : q.answer_type === 'multiple'
                                                                  ? x
                                                                  : { ...x, is_correct: false },
                                                        ),
                                                    })
                                                }
                                            />
                                            {String.fromCharCode(65 + i)}
                                        </label>
                                        <Input
                                            aria-label={`Option ${String.fromCharCode(65 + i)}`}
                                            value={o.text}
                                            onChange={(e) =>
                                                setP({ options: (q.options ?? []).map((x, j) => (j === i ? { ...x, text: e.target.value } : x)) })
                                            }
                                        />
                                        <Input
                                            aria-label={`Why option ${String.fromCharCode(65 + i)} tempts`}
                                            placeholder={o.is_correct ? 'Correct' : 'Why it tempts (optional — AI fills it)'}
                                            disabled={o.is_correct}
                                            value={o.why_tempting ?? ''}
                                            onChange={(e) =>
                                                setP({
                                                    options: (q.options ?? []).map((x, j) => (j === i ? { ...x, why_tempting: e.target.value } : x)),
                                                })
                                            }
                                        />
                                    </div>
                                ))}
                                {(q.options ?? []).length < 6 ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="w-fit"
                                        onClick={() => setP({ options: [...(q.options ?? []), { label: '', text: '', is_correct: false }] })}
                                    >
                                        Add option
                                    </Button>
                                ) : null}
                            </div>
                        ) : (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="grid gap-1.5">
                                    <Label>Answer</Label>
                                    <Input
                                        inputMode="decimal"
                                        value={q.numerical_answer ?? ''}
                                        onChange={(e) => setP({ numerical_answer: e.target.value === '' ? null : Number(e.target.value) })}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label>Accepted ± (optional)</Label>
                                    <Input
                                        inputMode="decimal"
                                        value={q.tolerance ?? ''}
                                        onChange={(e) => setP({ tolerance: e.target.value === '' ? null : Number(e.target.value) })}
                                    />
                                </div>
                            </div>
                        )}
                        <div className="grid gap-3 md:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label>Hints (one per line, optional)</Label>
                                <Textarea rows={3} value={(q.hints ?? []).join('\n')} onChange={(e) => setP({ hints: lines(e.target.value) })} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label>Worked solution (one step per line, optional)</Label>
                                <Textarea
                                    rows={3}
                                    value={(q.solution_steps ?? []).join('\n')}
                                    onChange={(e) => setP({ solution_steps: lines(e.target.value) })}
                                />
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center gap-4 text-sm">
                            <label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={!!q.has_figure}
                                    onChange={(e) => setP({ has_figure: e.target.checked })}
                                />
                                Needs a figure
                            </label>
                            {q.has_figure ? (
                                <span className="flex items-center gap-2">
                                    {item.figure ? (
                                        <Badge variant="secondary">Figure attached</Badge>
                                    ) : (
                                        <Badge variant="destructive">Attach the figure</Badge>
                                    )}
                                    <Input
                                        type="file"
                                        accept="image/*"
                                        className="w-60"
                                        onChange={(e) => form.setData('figure', e.target.files?.[0] ?? null)}
                                    />
                                </span>
                            ) : null}
                            {item.quality?.copy?.likely_copied ? (
                                <label className="flex items-center gap-2 text-amber-900">
                                    <input
                                        type="checkbox"
                                        className="size-4"
                                        checked={!!q.own_confirmed}
                                        onChange={(e) => setP({ own_confirmed: e.target.checked })}
                                    />
                                    This is my own question
                                </label>
                            ) : null}
                        </div>
                    </>
                ) : null}

                {item.kind === 'note' ? (
                    <>
                        <div className="grid gap-1.5">
                            <Label>Traps ({(q.traps ?? []).length}) — they feed night tips and the examiner card</Label>
                            {(q.traps ?? []).map((t, i) => (
                                <div key={i} className="grid gap-2 md:grid-cols-3">
                                    {(['trap', 'why_students_fall', 'how_to_avoid'] as const).map((k) => (
                                        <Input
                                            key={k}
                                            aria-label={k.replaceAll('_', ' ')}
                                            placeholder={
                                                k === 'trap' ? 'Trap' : k === 'why_students_fall' ? 'Why students fall for it' : 'How to avoid it'
                                            }
                                            value={t[k]}
                                            onChange={(e) =>
                                                setP({ traps: (q.traps ?? []).map((x, j) => (j === i ? { ...x, [k]: e.target.value } : x)) })
                                            }
                                        />
                                    ))}
                                </div>
                            ))}
                        </div>
                        <p className="text-muted-foreground text-sm">{(q.flashcards ?? []).length} flashcards found.</p>
                        <div className="grid gap-1.5">
                            <Label>Notes</Label>
                            <Textarea rows={6} value={q.notes_markdown ?? ''} onChange={(e) => setP({ notes_markdown: e.target.value })} />
                        </div>
                    </>
                ) : null}

                {item.kind === 'past_paper' ? (
                    <p className="text-sm">
                        {p.year} {p.session}. After approval it is read into questions and tagged.
                    </p>
                ) : null}
                {item.kind === 'model' ? <p className="text-sm">{p.name}. After approval it goes through the 3D library checks.</p> : null}

                {item.problems.length && can ? (
                    <ul className="list-inside list-disc text-sm text-amber-800">
                        {item.problems.map((x) => (
                            <li key={x}>{x}</li>
                        ))}
                    </ul>
                ) : null}
                {Object.values(form.errors).length ? <p className="text-destructive text-xs">{Object.values(form.errors).join(' ')}</p> : null}
                {can ? (
                    <div className="flex gap-2">
                        {['question', 'note'].includes(item.kind) ? (
                            <Button type="button" onClick={save} disabled={form.processing}>
                                Save
                            </Button>
                        ) : null}
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => router.post(`/contribute/items/${item.id}/remove`, {}, { preserveScroll: true })}
                        >
                            Remove
                        </Button>
                    </div>
                ) : null}
            </fieldset>
        </Section>
    );
}
