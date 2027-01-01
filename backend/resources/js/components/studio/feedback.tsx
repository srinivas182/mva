import { Empty, Section, Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Link, router, useForm } from '@inertiajs/react';
import { Check, ExternalLink, X } from 'lucide-react';
import { type FormEvent } from 'react';

export type Feedback = {
    kind?: 'staff' | 'report' | 'note';
    id?: number;
    source: string;
    topic_id: number;
    topic: string;
    asset: string;
    where: string;
    text: string;
    link: string;
    at: string | null;
    target_id?: number | null;
    assignee?: string | null;
    due_on?: string | null;
};

/** Sprint 28A/28B: open feedback on a chapter or topic. Staff feedback can be marked fixed or dismissed here. */
export function FeedbackList({
    items,
    showTopic = false,
    title = 'Open feedback',
    actions,
}: {
    items: Feedback[];
    showTopic?: boolean;
    title?: string;
    actions?: React.ReactNode;
}) {
    const close = (f: Feedback, status: 'resolved' | 'dismissed') => router.put(`/studio/feedback/${f.id}`, { status }, { preserveScroll: true });
    return (
        <Section
            title={title}
            description="Feedback from staff, student reports and expert notes on videos that are not resolved yet."
            actions={actions}
        >
            {items.length === 0 ? (
                <Empty>No open feedback.</Empty>
            ) : (
                <ul className="divide-y text-sm">
                    {items.map((f) => (
                        <li key={`${f.kind}-${f.id}-${f.at}`} className="flex flex-wrap items-start justify-between gap-3 py-3">
                            <div className="min-w-0 flex-1">
                                <div className="text-muted-foreground text-xs">
                                    {f.source}
                                    {showTopic ? `, ${f.topic}` : ''}, {f.where}
                                    {f.at ? `, ${f.at}` : ''}
                                </div>
                                <div className="mt-0.5">{f.text || 'No details given.'}</div>
                                {(f.assignee || f.due_on) && (
                                    <div className="text-muted-foreground mt-1 text-xs">
                                        {f.assignee ? `For ${f.assignee}` : ''}
                                        {f.assignee && f.due_on ? ', ' : ''}
                                        {f.due_on ? `due ${f.due_on}` : ''}
                                    </div>
                                )}
                            </div>
                            <div className="flex items-center gap-2">
                                {f.kind === 'staff' && f.id ? (
                                    <>
                                        <Button size="sm" variant="outline" onClick={() => close(f, 'resolved')}>
                                            <Check className="mr-1 size-3.5" /> Fixed
                                        </Button>
                                        <Button size="sm" variant="ghost" onClick={() => close(f, 'dismissed')} aria-label="Dismiss">
                                            <X className="size-3.5" />
                                        </Button>
                                    </>
                                ) : (
                                    <Link href={f.link} className="inline-flex items-center gap-1 font-medium text-[#0e6b73] hover:underline">
                                        Fix <ExternalLink className="size-3.5" />
                                    </Link>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

/** Sprint 28B: add feedback to one asset (optionally one question), assign it and set a due date. */
export function FeedbackForm({
    topicId,
    asset,
    staff,
    questions,
    onDone,
}: {
    topicId: number;
    asset: string;
    staff: { id: number; name: string }[];
    questions?: { id: number; level: number; stem: string }[];
    onDone: () => void;
}) {
    const form = useForm<{ asset: string; text: string; anchor: string; question_id: string; assigned_to: string; due_on: string }>({
        asset,
        text: '',
        anchor: '',
        question_id: '',
        assigned_to: '',
        due_on: '',
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, asset, question_id: d.question_id || null, assigned_to: d.assigned_to || null, due_on: d.due_on || null }));
        form.post(`/studio/topics/${topicId}/feedback`, { preserveScroll: true, onSuccess: () => (form.reset(), onDone()) });
    };
    const select = 'border-input bg-background h-9 w-full rounded-md border px-2 text-sm';
    return (
        <form onSubmit={submit} className="bg-muted/40 grid gap-3 rounded-lg border p-4">
            <label className="grid gap-1 text-sm font-medium">
                What needs to change?
                <Textarea rows={3} value={form.data.text} onChange={(e) => form.setData('text', e.target.value)} required maxLength={2000} />
                {form.errors.text && <span className="text-xs text-rose-600">{form.errors.text}</span>}
            </label>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {questions && questions.length > 0 ? (
                    <label className="grid gap-1 text-sm font-medium sm:col-span-2">
                        Question
                        <select className={select} value={form.data.question_id} onChange={(e) => form.setData('question_id', e.target.value)}>
                            <option value="">All questions of this topic</option>
                            {questions.map((q) => (
                                <option key={q.id} value={q.id}>
                                    L{q.level}: {q.stem.slice(0, 70)}
                                </option>
                            ))}
                        </select>
                    </label>
                ) : (
                    <label className="grid gap-1 text-sm font-medium sm:col-span-2">
                        Where (optional)
                        <Input
                            value={form.data.anchor}
                            onChange={(e) => form.setData('anchor', e.target.value)}
                            placeholder="for example Scene 3, card 2, second paragraph"
                            maxLength={200}
                        />
                    </label>
                )}
                <label className="grid gap-1 text-sm font-medium">
                    For
                    <select className={select} value={form.data.assigned_to} onChange={(e) => form.setData('assigned_to', e.target.value)}>
                        <option value="">Anyone (HQ picks it up)</option>
                        {staff.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="grid gap-1 text-sm font-medium">
                    Due (optional)
                    <Input type="date" value={form.data.due_on} onChange={(e) => form.setData('due_on', e.target.value)} />
                </label>
            </div>
            <div className="flex gap-2">
                <Button disabled={form.processing || form.data.text.trim() === ''}>Add feedback</Button>
                <Button type="button" variant="ghost" onClick={onDone}>
                    Cancel
                </Button>
            </div>
        </form>
    );
}
