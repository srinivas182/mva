import { Empty, Page, Section, Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { router, useForm } from '@inertiajs/react';

type Doubt = {
    id: number;
    subject: string;
    teacher: string;
    question: string;
    answer: string;
    confidence: number;
    reason: 'low_confidence' | 'unhelpful' | null;
    lesson: string | null;
    scene: number | null;
    source: string;
    photo: string | null;
    photo_text: string | null;
    asked: string | null;
};

const REASON = { low_confidence: 'The AI was not sure', unhelpful: 'The student said it did not help' } as const;

function DoubtCard({ d }: { d: Doubt }) {
    const form = useForm({ answer: '' });
    return (
        <div className="grid gap-3 rounded-xl border p-4">
            <div className="text-muted-foreground flex flex-wrap gap-x-3 text-xs">
                <span className="font-semibold text-[var(--brand-ink)]">{d.subject}</span>
                {d.lesson ? (
                    <span>
                        {d.lesson}
                        {d.scene ? `, scene ${d.scene}` : ''}
                    </span>
                ) : d.source === 'mayura' ? (
                    <span>Asked in Ask Mayura</span>
                ) : null}
                <span>{d.reason ? REASON[d.reason] : ''}</span>
                <span>{d.asked}</span>
            </div>
            {d.question !== '(photo)' ? <p className="text-base font-semibold">“{d.question}”</p> : null}
            {d.photo ? (
                <div className="flex flex-wrap items-start gap-3">
                    <a href={d.photo} target="_blank" rel="noreferrer">
                        <img src={d.photo} alt="The student's photo of the question" className="max-h-64 rounded-lg border" />
                    </a>
                    {d.photo_text ? (
                        <p className="max-w-md text-sm">
                            <span className="text-muted-foreground block text-xs font-semibold">The AI read the photo as</span>
                            {d.photo_text}
                        </p>
                    ) : null}
                </div>
            ) : null}
            <div className="bg-muted rounded-lg p-3 text-sm">
                <p className="text-muted-foreground mb-1 text-xs font-semibold">
                    {d.teacher} (AI) answered · confidence {Math.round(d.confidence * 100)}%
                </p>
                <p className="whitespace-pre-line">{d.answer}</p>
            </div>
            <form
                className="grid gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(`/review/doubts/${d.id}/answer`, { preserveScroll: true, onSuccess: () => form.reset() });
                }}
            >
                <Textarea
                    aria-label="Your answer to the student"
                    placeholder="Write the clear, correct answer the student will see, step by step."
                    value={form.data.answer}
                    onChange={(e) => form.setData('answer', e.target.value)}
                />
                {form.errors.answer ? <p className="text-destructive text-xs">{form.errors.answer}</p> : null}
                <div>
                    <Button type="submit" disabled={form.processing}>
                        Send answer
                    </Button>
                </div>
            </form>
        </div>
    );
}

export default function DoubtQueue({
    doubts,
    subjects,
    subject,
    answered,
}: {
    doubts: Doubt[];
    subjects: string[];
    subject: string;
    answered: number;
}) {
    return (
        <Page
            title="Doubts to check"
            breadcrumbs={[{ title: 'Doubts to check', href: '/review/doubts' }]}
            description="Students' questions to the AI teachers where the AI was not sure, or the student said the answer did not help. Your answer appears with the student's question. Students are never named here, and private wellbeing messages never appear."
        >
            <Section
                title={`${doubts.length} waiting`}
                description={`${answered} answered by experts so far.`}
                actions={
                    <div className="flex flex-wrap gap-2">
                        {['', ...subjects].map((s) => (
                            <Button
                                key={s || 'all'}
                                size="sm"
                                variant={s === subject ? 'default' : 'outline'}
                                onClick={() => router.get('/review/doubts', s ? { subject: s } : {})}
                            >
                                {s || 'All subjects'}
                            </Button>
                        ))}
                    </div>
                }
            >
                <div className="grid gap-4">
                    {doubts.length === 0 ? <Empty>Nothing to check. Every answer so far was clear.</Empty> : null}
                    {doubts.map((d) => (
                        <DoubtCard key={d.id} d={d} />
                    ))}
                </div>
            </Section>
        </Page>
    );
}
