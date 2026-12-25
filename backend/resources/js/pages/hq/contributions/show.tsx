import { CheckList, LEVELS, Page, Section, StatusBadge, Textarea, type Check } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';

type Option = { label: string; text: string; is_correct: boolean; why_tempting?: string | null };
type Quality = {
    checks?: Record<string, Check>;
    added?: string[];
    level_estimate?: number;
    copy?: { likely_copied: boolean; reason: string; confirmed_own?: boolean };
    clarity?: string[];
    figure?: { needed: boolean; attached: boolean };
    readability?: { tips: string[] } | null;
    traps?: number;
    flashcards?: number;
    note?: string;
    error?: string;
};
type Item = {
    id: number;
    kind: string;
    status: string;
    by: string;
    credit: string;
    payload: {
        notes_markdown?: string;
        traps?: { trap: string; why_students_fall: string; how_to_avoid: string }[];
        flashcards?: { front: string; back: string }[];
    };
    quality: Quality | null;
    passed: boolean;
    fills_gap: boolean;
    level: number | null;
    pattern_id: number | null;
    hq_note: string | null;
    decided_by: string | null;
    where: string | null;
    upload: { title: string; exam: string | null; meta: Record<string, unknown> };
    question: {
        id: number;
        stem: string;
        answer_type: string;
        options: Option[];
        numerical_answer: number | null;
        hints: string[];
        solution_steps: string[];
        level: number;
        concept: string | null;
        status: string;
    } | null;
    figure_url: string | null;
    file_url: string | null;
};

const open = ['in_review', 'live'];

export default function ContributionShow({ item, patterns }: { item: Item; patterns: { id: number; name: string }[] }) {
    const q = item.question;
    const form = useForm({
        decision: 'approve',
        note: '',
        edits: q
            ? {
                  stem: q.stem,
                  options: q.options,
                  numerical_answer: q.numerical_answer,
                  hints: q.hints,
                  solution_steps: q.solution_steps,
                  level: item.level ?? q.level,
                  pattern_id: item.pattern_id,
              }
            : {},
    });
    const e = form.data.edits as NonNullable<Item['question']> & { pattern_id: number | null };
    const setE = (patch: Record<string, unknown>) => form.setData('edits', { ...form.data.edits, ...patch });
    const decide = (decision: 'approve' | 'send_back' | 'reject') => {
        form.transform((d) => ({ ...d, decision, edits: decision === 'approve' && q ? d.edits : undefined }));
        form.post(`/hq/contributions/${item.id}`, { preserveScroll: true });
    };
    const quality = item.quality;

    return (
        <Page
            title={q ? 'Contributed question' : item.upload.title}
            breadcrumbs={[
                { title: 'Contributions', href: '/hq/contributions' },
                { title: `#${item.id}`, href: `/hq/contributions/${item.id}` },
            ]}
            description={
                <>
                    From {item.by} (credit “{item.credit}”) · {item.where ?? item.upload.exam ?? ''}
                </>
            }
            actions={<StatusBadge status={item.status} />}
        >
            <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
                <div className="grid gap-6">
                    {q ? (
                        <Section
                            title="The question"
                            description="Correct anything here; your corrections are saved as a new version when you approve."
                        >
                            <fieldset disabled={!open.includes(item.status)} className="grid gap-4">
                                <Textarea rows={4} aria-label="Question" value={e.stem} onChange={(ev) => setE({ stem: ev.target.value })} />
                                {item.figure_url ? (
                                    <img src={item.figure_url} alt="Figure sent with the question" className="max-h-72 w-fit rounded border" />
                                ) : null}
                                {e.options?.length ? (
                                    <div className="grid gap-2">
                                        {e.options.map((o, i) => (
                                            <div key={i} className="grid gap-2 rounded-lg border p-2 md:grid-cols-[auto_1fr_1fr]">
                                                <label className="flex items-center gap-2 text-sm font-semibold">
                                                    <input
                                                        type="checkbox"
                                                        className="size-4"
                                                        checked={o.is_correct}
                                                        onChange={(ev) =>
                                                            setE({
                                                                options: e.options.map((x, j) =>
                                                                    j === i ? { ...x, is_correct: ev.target.checked } : x,
                                                                ),
                                                            })
                                                        }
                                                    />
                                                    {o.label}
                                                </label>
                                                <Input
                                                    value={o.text}
                                                    aria-label={`Option ${o.label}`}
                                                    onChange={(ev) =>
                                                        setE({ options: e.options.map((x, j) => (j === i ? { ...x, text: ev.target.value } : x)) })
                                                    }
                                                />
                                                <Input
                                                    value={o.why_tempting ?? ''}
                                                    aria-label={`Why ${o.label} tempts`}
                                                    disabled={o.is_correct}
                                                    placeholder={o.is_correct ? 'Correct' : 'Why it tempts'}
                                                    onChange={(ev) =>
                                                        setE({
                                                            options: e.options.map((x, j) => (j === i ? { ...x, why_tempting: ev.target.value } : x)),
                                                        })
                                                    }
                                                />
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="grid gap-1.5 sm:w-48">
                                        <Label>Answer</Label>
                                        <Input
                                            value={e.numerical_answer ?? ''}
                                            onChange={(ev) => setE({ numerical_answer: ev.target.value === '' ? null : Number(ev.target.value) })}
                                        />
                                    </div>
                                )}
                                <div className="grid gap-3 md:grid-cols-2">
                                    <div className="grid gap-1.5">
                                        <Label>Hints</Label>
                                        <Textarea
                                            rows={3}
                                            value={(e.hints ?? []).join('\n')}
                                            onChange={(ev) => setE({ hints: ev.target.value.split('\n').filter((l) => l.trim()) })}
                                        />
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label>Worked solution</Label>
                                        <Textarea
                                            rows={3}
                                            value={(e.solution_steps ?? []).join('\n')}
                                            onChange={(ev) => setE({ solution_steps: ev.target.value.split('\n').filter((l) => l.trim()) })}
                                        />
                                    </div>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="grid gap-1.5">
                                        <Label>Question type</Label>
                                        <select
                                            className="rounded-md border px-3 py-2 text-sm"
                                            value={e.pattern_id ?? ''}
                                            onChange={(ev) => setE({ pattern_id: ev.target.value ? Number(ev.target.value) : null })}
                                        >
                                            <option value="">Use the AI's suggestion</option>
                                            {patterns.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label>Level</Label>
                                        <select
                                            className="rounded-md border px-3 py-2 text-sm"
                                            value={e.level}
                                            onChange={(ev) => setE({ level: Number(ev.target.value) })}
                                        >
                                            {[1, 2, 3, 4, 5, 6, 7].map((l) => (
                                                <option key={l} value={l}>
                                                    {LEVELS[l]}
                                                    {quality?.level_estimate === l ? ' (AI estimate)' : ''}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                </div>
                            </fieldset>
                        </Section>
                    ) : null}

                    {item.kind === 'note' ? (
                        <Section
                            title="Notes"
                            description="Approving adds the traps to the chapter's traps (night tips, examiner card), the flashcards to its cards and the notes to its notes, credited."
                        >
                            <ul className="mb-4 grid gap-2 text-sm">
                                {(item.payload.traps ?? []).map((t, i) => (
                                    <li key={i} className="rounded-lg border p-2">
                                        <span className="font-medium">{t.trap}</span>
                                        <span className="text-muted-foreground">
                                            {' '}
                                            — {t.why_students_fall} → {t.how_to_avoid}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <p className="text-muted-foreground mb-2 text-sm">{(item.payload.flashcards ?? []).length} flashcards.</p>
                            <pre className="bg-muted max-h-80 overflow-auto rounded-lg p-3 text-xs whitespace-pre-wrap">
                                {item.payload.notes_markdown}
                            </pre>
                        </Section>
                    ) : null}

                    {item.file_url && item.kind !== 'note' ? (
                        <Section title="File">
                            <a href={item.file_url} className="underline">
                                Download what was sent
                            </a>
                            <pre className="text-muted-foreground mt-2 text-xs">{JSON.stringify(item.upload.meta)}</pre>
                        </Section>
                    ) : null}
                </div>

                <div className="grid content-start gap-6">
                    <Section title="Quality report">
                        <div className="mb-3 flex flex-wrap gap-1">
                            {item.fills_gap ? <Badge>Fills a gap</Badge> : null}
                            {item.passed ? <Badge variant="secondary">All checks passed</Badge> : <Badge variant="destructive">Needs a look</Badge>}
                        </div>
                        {quality?.error ? <p className="text-sm text-amber-800">{quality.error}</p> : null}
                        {quality?.checks ? <CheckList checks={quality.checks} /> : null}
                        {quality?.copy ? (
                            <p className={`mt-3 text-sm ${quality.copy.likely_copied ? 'text-rose-700' : 'text-muted-foreground'}`}>
                                Copying: {quality.copy.reason}
                                {quality.copy.confirmed_own ? ' — the contributor confirmed it is their own.' : ''}
                            </p>
                        ) : null}
                        {quality?.added?.length ? (
                            <p className="text-muted-foreground mt-2 text-sm">Added by the AI: {quality.added.join(', ')}.</p>
                        ) : null}
                        {quality?.clarity?.length ? <p className="mt-2 text-sm text-amber-800">Wording: {quality.clarity.join(' ')}</p> : null}
                        {quality?.figure?.needed ? (
                            <p className="mt-2 text-sm">{quality.figure.attached ? 'Figure attached.' : 'Needs a figure that was not attached.'}</p>
                        ) : null}
                        {quality?.note ? <p className="text-muted-foreground text-sm">{quality.note}</p> : null}
                        {open.includes(item.status) ? (
                            <Button
                                variant="outline"
                                size="sm"
                                className="mt-4"
                                onClick={() => router.post(`/hq/contributions/${item.id}/recheck`, {}, { preserveScroll: true })}
                            >
                                Check again
                            </Button>
                        ) : null}
                    </Section>

                    {open.includes(item.status) ? (
                        <Section title="Decision">
                            <Label htmlFor="note">Note to the contributor (needed to send back or reject)</Label>
                            <Textarea
                                id="note"
                                rows={3}
                                className="mt-1.5"
                                value={form.data.note}
                                onChange={(ev) => form.setData('note', ev.target.value)}
                            />
                            {Object.values(form.errors).length ? (
                                <p className="text-destructive mt-2 text-xs">{Object.values(form.errors).join(' ')}</p>
                            ) : null}
                            <div className="mt-4 flex flex-wrap gap-2">
                                <Button onClick={() => decide('approve')} disabled={form.processing}>
                                    Approve
                                </Button>
                                <Button variant="outline" onClick={() => decide('send_back')} disabled={form.processing}>
                                    Send back
                                </Button>
                                <Button variant="outline" onClick={() => decide('reject')} disabled={form.processing}>
                                    Reject
                                </Button>
                            </div>
                        </Section>
                    ) : (
                        <Section title="Decision">
                            <p className="text-sm">
                                {item.decided_by ? `By ${item.decided_by}. ` : ''}
                                {item.hq_note}
                            </p>
                        </Section>
                    )}
                </div>
            </div>
        </Page>
    );
}
