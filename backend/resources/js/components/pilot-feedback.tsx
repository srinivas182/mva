import { Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { useForm } from '@inertiajs/react';

export type PilotAsk = { id: number; name: string; questions: Record<string, string> };

function Form({ ask }: { ask: PilotAsk }) {
    const form = useForm<{ scores: Record<string, number>; comment: string }>({ scores: {}, comment: '' });
    const keys = Object.keys(ask.questions);
    const ready = keys.every((k) => form.data.scores[k]);
    return (
        <form
            className="grid gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/faculty/pilots/${ask.id}/feedback`, { preserveScroll: true });
            }}
        >
            {keys.map((k) => (
                <fieldset key={k}>
                    <legend className="text-sm font-medium">{ask.questions[k]}</legend>
                    <div className="mt-2 flex gap-2" role="radiogroup">
                        {[1, 2, 3, 4, 5].map((n) => (
                            <Button
                                key={n}
                                type="button"
                                size="sm"
                                role="radio"
                                aria-checked={form.data.scores[k] === n}
                                variant={form.data.scores[k] === n ? 'default' : 'outline'}
                                onClick={() => form.setData('scores', { ...form.data.scores, [k]: n })}
                            >
                                {n}
                            </Button>
                        ))}
                    </div>
                </fieldset>
            ))}
            <textarea
                aria-label="Anything else (optional)"
                placeholder="Anything else? (optional)"
                className="border-input bg-background min-h-20 rounded-md border px-3 py-2 text-sm"
                maxLength={500}
                value={form.data.comment}
                onChange={(e) => form.setData('comment', e.target.value)}
            />
            <div>
                <Button type="submit" disabled={!ready || form.processing}>
                    Send feedback
                </Button>
            </div>
        </form>
    );
}

/** Sprint 15C: three questions for lecturers of pilot batches, near the end of the pilot. */
export function PilotFeedback({ asks }: { asks: PilotAsk[] }) {
    return (
        <>
            {asks.map((a) => (
                <Section
                    key={a.id}
                    title={`Your feedback: ${a.name}`}
                    description="Three quick questions, 1 (not at all) to 5 (very much). It helps decide what MVA improves next."
                >
                    <Form ask={a} />
                </Section>
            ))}
        </>
    );
}
