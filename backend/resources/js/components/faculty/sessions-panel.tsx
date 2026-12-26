import { Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Focus = {
    weak: { unit_id: number; title: string; students: number }[];
    traps: { stem: string; chapter: string | null; tempting: string; wrong: number; tried: number }[];
};
export type SessionsData = {
    focus: Focus;
    students: { id: number; name: string }[];
    sessions: {
        id: number;
        kind: string;
        title: string;
        when: string;
        status: string;
        link: string | null;
        notes: string | null;
        student: string | null;
        focus: Focus | null;
        doubts: { id: number; student: string | null; text: string; answer: string | null }[];
    }[];
};

const KIND: Record<string, string> = { common: 'Common session', one_on_one: 'One-on-one', live_doubts: 'Live doubt session' };
const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

function DoubtAnswer({ id }: { id: number }) {
    const form = useForm({ answer: '' });
    return (
        <div className="mt-1 flex gap-2">
            <Input
                aria-label="Your answer"
                placeholder="Your answer"
                value={form.data.answer}
                onChange={(e) => form.setData('answer', e.target.value)}
            />
            <Button
                size="sm"
                disabled={!form.data.answer.trim() || form.processing}
                onClick={() => form.post(`/faculty/session-doubts/${id}`, { preserveScroll: true })}
            >
                Answer
            </Button>
        </div>
    );
}

/** Sprint 23B: the lecturer's own sessions for the batch, opening with what the batch is weak in. */
export function SessionsPanel({ batchId, data }: { batchId: number; data: SessionsData }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ kind: 'common', title: '', starts_at: '', minutes: 45, place: '', link: '', student_id: data.students[0]?.id ?? 0 });
    return (
        <Section
            title="College sessions"
            description="Your own sessions: a common session for the batch, a one-on-one, or a live doubt session on your own Meet or Zoom link. Each plan opens with the batch's weak chapters and traps. Students send doubts before, so each is answered and kept."
        >
            <div className="bg-muted/30 rounded-lg border p-3 text-sm">
                <p className="font-medium">Weak right now</p>
                {data.focus.weak.length ? (
                    <p>{data.focus.weak.map((w) => `${w.title} (${w.students} students)`).join(' · ')}</p>
                ) : (
                    <p className="text-muted-foreground">Nothing stands out yet.</p>
                )}
                {data.focus.traps.length ? (
                    <ul className="mt-1 list-disc pl-5">
                        {data.focus.traps.map((t) => (
                            <li key={t.stem}>
                                {t.stem}{' '}
                                <span className="text-muted-foreground">
                                    — {t.wrong} of {t.tried} chose “{t.tempting}”
                                </span>
                            </li>
                        ))}
                    </ul>
                ) : null}
            </div>
            <div className="mt-3">
                <Button size="sm" onClick={() => setOpen(!open)}>
                    {open ? 'Close' : 'Plan a session'}
                </Button>
            </div>
            {open ? (
                <div className="bg-muted/30 mt-3 grid gap-3 rounded-lg border p-3 sm:grid-cols-3">
                    <div className="grid gap-1">
                        <Label htmlFor="cs-kind">Kind</Label>
                        <select id="cs-kind" className={select} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                            {Object.entries(KIND).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1 sm:col-span-2">
                        <Label htmlFor="cs-title">Title</Label>
                        <Input id="cs-title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                    </div>
                    {form.data.kind === 'one_on_one' ? (
                        <div className="grid gap-1">
                            <Label htmlFor="cs-student">Student</Label>
                            <select
                                id="cs-student"
                                className={select}
                                value={form.data.student_id}
                                onChange={(e) => form.setData('student_id', Number(e.target.value))}
                            >
                                {data.students.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    ) : null}
                    <div className="grid gap-1">
                        <Label htmlFor="cs-at">Starts</Label>
                        <Input
                            id="cs-at"
                            type="datetime-local"
                            value={form.data.starts_at}
                            onChange={(e) => form.setData('starts_at', e.target.value)}
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="cs-min">Minutes</Label>
                        <Input
                            id="cs-min"
                            type="number"
                            value={form.data.minutes}
                            onChange={(e) => form.setData('minutes', Number(e.target.value))}
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="cs-place">Room (optional)</Label>
                        <Input id="cs-place" value={form.data.place} onChange={(e) => form.setData('place', e.target.value)} />
                    </div>
                    <div className="grid gap-1 sm:col-span-2">
                        <Label htmlFor="cs-link">Your Meet, Zoom or Teams link {form.data.kind === 'live_doubts' ? '(needed)' : '(optional)'}</Label>
                        <Input id="cs-link" value={form.data.link} onChange={(e) => form.setData('link', e.target.value)} />
                    </div>
                    {Object.values(form.errors).length ? (
                        <p className="text-destructive text-sm sm:col-span-3">{Object.values(form.errors).join(' ')}</p>
                    ) : null}
                    <div className="sm:col-span-3">
                        <Button
                            size="sm"
                            disabled={form.processing || !form.data.title || !form.data.starts_at}
                            onClick={() => {
                                form.transform((d) => ({
                                    ...d,
                                    place: d.place || null,
                                    link: d.link || null,
                                    student_id: d.kind === 'one_on_one' ? d.student_id : null,
                                }));
                                form.post(`/faculty/batches/${batchId}/sessions`, { preserveScroll: true, onSuccess: () => setOpen(false) });
                            }}
                        >
                            Plan and tell students
                        </Button>
                    </div>
                </div>
            ) : null}
            <div className="mt-3 grid gap-2">
                {data.sessions.map((s) => (
                    <div key={s.id} className="rounded-xl border p-3 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="secondary">{KIND[s.kind] ?? s.kind}</Badge>
                            <span className="font-medium">{s.title}</span>
                            <span className="text-muted-foreground">
                                {s.when}
                                {s.student ? ` · with ${s.student}` : ''}
                            </span>
                            <Badge variant="outline">{s.status}</Badge>
                            {s.link ? (
                                <a className="underline" href={s.link} target="_blank" rel="noreferrer">
                                    Your link
                                </a>
                            ) : null}
                            {s.status === 'scheduled' ? (
                                <span className="ml-auto flex gap-1">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(`/faculty/sessions/${s.id}/finish`, { status: 'done' }, { preserveScroll: true })}
                                    >
                                        Mark done
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            router.post(`/faculty/sessions/${s.id}/finish`, { status: 'cancelled' }, { preserveScroll: true })
                                        }
                                    >
                                        Cancel
                                    </Button>
                                </span>
                            ) : null}
                        </div>
                        {s.focus?.weak?.length ? (
                            <p className="text-muted-foreground mt-1">Planned for: {s.focus.weak.map((w) => w.title).join(', ')}</p>
                        ) : null}
                        {s.doubts.map((d) => (
                            <div key={d.id} className="mt-2 border-t pt-2">
                                <p>
                                    <span className="font-medium">{d.student}:</span> {d.text}
                                </p>
                                {d.answer ? <p className="text-muted-foreground">Your answer: {d.answer}</p> : <DoubtAnswer id={d.id} />}
                            </div>
                        ))}
                    </div>
                ))}
            </div>
        </Section>
    );
}
