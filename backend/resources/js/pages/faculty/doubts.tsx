import { Empty, Page, Section, Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { useForm } from '@inertiajs/react';

type Doubt = {
    id: number;
    student: string;
    batch: string | null;
    subject: string;
    question: string;
    ai_answer: string;
    reason: string | null;
    lesson: string | null;
    asked: string | null;
    waiting: boolean;
    experts_from: string | null;
    answer: string | null;
    answered_by: 'lecturer' | 'expert' | null;
};

const reasonText: Record<string, string> = {
    low_confidence: 'The AI teacher was not sure of its answer.',
    unhelpful: 'Your student said the AI answer did not help.',
};

function DoubtCard({ d }: { d: Doubt }) {
    const form = useForm({ answer: '' });
    return (
        <li className="rounded-xl border p-4">
            <div className="text-muted-foreground flex flex-wrap gap-x-3 text-xs">
                <span className="text-foreground font-semibold">{d.student}</span>
                {d.batch && <span>{d.batch}</span>}
                <span>{d.subject}</span>
                {d.lesson && <span>{d.lesson}</span>}
                {d.asked && <span>{d.asked}</span>}
            </div>
            <p className="mt-2 font-medium">{d.question}</p>
            <div className="bg-muted/40 mt-2 rounded-lg p-3 text-sm">
                <div className="text-muted-foreground mb-1 text-xs">AI teacher's answer</div>
                {d.ai_answer}
            </div>
            {d.reason && <p className="mt-1 text-xs text-amber-700">{reasonText[d.reason] ?? d.reason}</p>}
            {d.waiting ? (
                <form
                    className="mt-3 grid gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/faculty/doubts/${d.id}/answer`, { preserveScroll: true, onSuccess: () => form.reset() });
                    }}
                >
                    <Textarea
                        rows={3}
                        value={form.data.answer}
                        onChange={(e) => form.setData('answer', e.target.value)}
                        placeholder="Explain it the way you would in class. Your student sees your name."
                        aria-label={`Answer for ${d.student}`}
                    />
                    {form.errors.answer && <p className="text-destructive text-xs">{form.errors.answer}</p>}
                    <div className="flex items-center gap-3">
                        <Button type="submit" size="sm" disabled={form.processing}>
                            Send answer
                        </Button>
                        <span className="text-muted-foreground text-xs">
                            {d.experts_from === 'now' ? "MVA's experts can answer it now too." : `Goes to MVA's experts ${d.experts_from}.`}
                        </span>
                    </div>
                </form>
            ) : (
                <div className="mt-2 rounded-lg border border-teal-200 bg-teal-50 p-3 text-sm">
                    <div className="mb-1 text-xs text-teal-800">{d.answered_by === 'lecturer' ? 'Your answer' : "Answered by MVA's expert"}</div>
                    {d.answer}
                </div>
            )}
        </li>
    );
}

/** Sprint 20D: doubts from the lecturer's own students that the AI teacher could not settle. */
export default function FacultyDoubts({ doubts }: { doubts: Doubt[] }) {
    const waiting = doubts.filter((d) => d.waiting).length;
    return (
        <Page
            title="Student doubts"
            breadcrumbs={[
                { title: 'Your batches', href: '/faculty' },
                { title: 'Student doubts', href: '/faculty/doubts' },
            ]}
            description="Doubts your students asked the AI teacher that it was unsure of, or that did not help. Answer within 24 hours; after that MVA's subject experts answer. Wellbeing messages are never shown here."
        >
            <Section title={waiting ? `${waiting} waiting for you` : 'All answered'}>
                {doubts.length === 0 ? (
                    <Empty>No doubts yet. When the AI teacher is unsure, your students' doubts come here first.</Empty>
                ) : (
                    <ul className="grid gap-3">
                        {doubts.map((d) => (
                            <DoubtCard key={d.id} d={d} />
                        ))}
                    </ul>
                )}
            </Section>
        </Page>
    );
}
