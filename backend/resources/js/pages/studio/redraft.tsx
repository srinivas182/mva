import { ItemView, type ItemBody } from '@/components/content/item-view';
import { Page, Section, StatusBadge } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { router, usePage } from '@inertiajs/react';
import { Check, Sparkles, X } from 'lucide-react';
import { useState } from 'react';

type QuestionBody = {
    stem?: string;
    options?: { label: string; text: string; is_correct: boolean; why_tempting?: string | null }[] | null;
    numerical_answer?: number | null;
    solution_steps?: string[] | null;
    hints?: string[] | null;
    concept?: string | null;
};
type Props = {
    redraft: {
        id: number;
        asset: string;
        asset_label: string;
        type: string;
        current: Record<string, unknown>;
        proposed: Record<string, unknown>;
        summary: string | null;
        status: string;
        from_version: number;
        by: string | null;
        at: string | null;
    };
    topic: { id: number; title: string; unit: { id: number; title: string }; subject: string; subject_slug: string };
    changedKeys: string[];
};

function QuestionView({ q }: { q: QuestionBody }) {
    return (
        <div className="space-y-3 text-sm">
            <p className="font-medium">{q.stem}</p>
            {q.options && (
                <ul className="space-y-1">
                    {q.options.map((o) => (
                        <li key={o.label} className={cn('rounded border px-2 py-1', o.is_correct && 'border-emerald-300 bg-emerald-50')}>
                            <span className="font-semibold">{o.label}.</span> {o.text}
                            {o.why_tempting && <div className="text-muted-foreground text-xs">Tempting because: {o.why_tempting}</div>}
                        </li>
                    ))}
                </ul>
            )}
            {q.numerical_answer !== null && q.numerical_answer !== undefined && <p>Answer: {q.numerical_answer}</p>}
            {q.solution_steps && (
                <ol className="list-decimal space-y-1 pl-5">
                    {q.solution_steps.map((x, i) => (
                        <li key={i}>{x}</li>
                    ))}
                </ol>
            )}
            {q.concept && <p className="text-muted-foreground">Concept: {q.concept}</p>}
        </div>
    );
}

/** Sprint 28B: an AI redraft next to the current version; a person accepts or discards it. */
export default function StudioRedraft({ redraft, topic, changedKeys }: Props) {
    const [busy, setBusy] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const decide = (decision: 'accept' | 'accept_approve' | 'discard') => {
        setBusy(true);
        router.post(`/studio/redrafts/${redraft.id}`, { decision }, { onFinish: () => setBusy(false) });
    };
    const view = (body: Record<string, unknown>) =>
        redraft.type === 'question' ? <QuestionView q={body as QuestionBody} /> : <ItemView type={redraft.type} body={body as ItemBody} />;

    return (
        <Page
            title={`Redraft: ${redraft.asset_label}`}
            breadcrumbs={[
                { title: 'Content Studio', href: '/studio' },
                { title: topic.subject, href: `/studio/${topic.subject_slug}` },
                { title: topic.unit.title, href: `/studio/chapters/${topic.unit.id}` },
                { title: topic.title, href: `/studio/topics/${topic.id}?asset=${redraft.asset}` },
                { title: 'Redraft', href: `/studio/redrafts/${redraft.id}` },
            ]}
            description={`${topic.title}. Made by AI from the open feedback${redraft.by ? ` at ${redraft.by}'s request` : ''}${redraft.at ? `, ${redraft.at}` : ''}.`}
            actions={redraft.status !== 'pending' && <StatusBadge status={redraft.status === 'accepted' ? 'approved' : 'rejected'} />}
        >
            {redraft.summary && (
                <div className="flex items-start gap-3 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                    <Sparkles className="mt-0.5 size-4 shrink-0" />
                    <div>
                        <div className="font-semibold">What changed</div>
                        {redraft.summary}
                        {changedKeys.length === 0 && <div className="mt-1">The AI kept the content as it was.</div>}
                    </div>
                </div>
            )}
            {errors?.redraft && (
                <p role="alert" className="text-sm text-rose-700">
                    {errors.redraft}
                </p>
            )}
            <div className="grid gap-5 lg:grid-cols-2">
                <Section title={`Now (version ${redraft.from_version})`}>{view(redraft.current)}</Section>
                <Section title="Redraft" className="ring-2 ring-[#0e6b73]/30">
                    {view(redraft.proposed)}
                </Section>
            </div>
            {redraft.status === 'pending' && (
                <div className="bg-card sticky bottom-4 flex flex-wrap items-center gap-3 rounded-xl border p-4 shadow-sm">
                    <Button disabled={busy} onClick={() => decide('accept_approve')}>
                        <Check className="mr-1 size-4" /> Accept and approve
                    </Button>
                    <Button disabled={busy} variant="outline" onClick={() => decide('accept')}>
                        Accept, send for review
                    </Button>
                    <Button disabled={busy} variant="ghost" onClick={() => decide('discard')}>
                        <X className="mr-1 size-4" /> Discard
                    </Button>
                    <span className="text-muted-foreground text-xs">
                        Accepting saves a new version (the old one stays in History) and marks what is built from it as needing an update.
                    </span>
                </div>
            )}
        </Page>
    );
}
