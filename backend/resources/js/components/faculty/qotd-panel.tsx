import { Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';

export type Qotd = {
    suggestion: { id: number; stem: string; level: number; chapter: string | null } | null;
    recent: {
        id: number;
        day: string;
        send_at: string;
        reveal_at: string;
        status: string;
        stem: string;
        chapter: string | null;
        key: string;
        students: number;
        split: { answered: number; right: number; choices: Record<string, number> };
        tempting: string | null;
    }[];
    today: string;
};

/** Sprint 23A: the lecturer's question of the day for the batch: MVA's suggestion, setting it, and how the batch answered. */
export function QotdPanel({ batchId, qotd }: { batchId: number; qotd: Qotd }) {
    const form = useForm({ question_id: qotd.suggestion?.id ?? 0, day: qotd.today, send_at: '07:00', reveal_at: '19:00' });
    return (
        <Section
            title="Question of the day"
            description="One question for the batch. Students answer in the app or by replying A/B/C/D on WhatsApp; the answer and the trap come at the time you set. Every answer counts in their skill score. You see how the batch answered and the tempting wrong choice, ready for class."
        >
            {qotd.suggestion ? (
                <div className="bg-muted/30 grid gap-3 rounded-lg border p-3">
                    <p className="text-sm">
                        <span className="font-medium">Suggested from {qotd.suggestion.chapter ?? 'your chapters'}</span> (level{' '}
                        {qotd.suggestion.level}): {qotd.suggestion.stem.slice(0, 160)}
                    </p>
                    <div className="grid gap-3 sm:grid-cols-4">
                        <div className="grid gap-1">
                            <Label htmlFor="qd-q">Question ID</Label>
                            <Input
                                id="qd-q"
                                type="number"
                                value={form.data.question_id}
                                onChange={(e) => form.setData('question_id', Number(e.target.value))}
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="qd-day">Day</Label>
                            <Input id="qd-day" type="date" value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="qd-send">Send at</Label>
                            <Input id="qd-send" type="time" value={form.data.send_at} onChange={(e) => form.setData('send_at', e.target.value)} />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="qd-rev">Answer at</Label>
                            <Input id="qd-rev" type="time" value={form.data.reveal_at} onChange={(e) => form.setData('reveal_at', e.target.value)} />
                        </div>
                    </div>
                    {Object.values(form.errors).length ? <p className="text-destructive text-sm">{Object.values(form.errors).join(' ')}</p> : null}
                    <div>
                        <Button
                            size="sm"
                            disabled={form.processing}
                            onClick={() => form.post(`/faculty/batches/${batchId}/qotd`, { preserveScroll: true })}
                        >
                            Set question of the day
                        </Button>
                    </div>
                </div>
            ) : (
                <p className="text-muted-foreground text-sm">No unused question in your chapters right now.</p>
            )}
            <div className="mt-3 grid gap-2">
                {qotd.recent.map((r) => (
                    <div key={r.id} className="rounded-xl border p-3 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline">{r.day}</Badge>
                            <Badge variant="secondary">{r.status}</Badge>
                            <span className="text-muted-foreground">
                                {r.send_at} → {r.reveal_at} · {r.chapter}
                            </span>
                        </div>
                        <p className="mt-1">{r.stem.slice(0, 200)}</p>
                        <p className="text-muted-foreground mt-1">
                            {r.split.answered} of {r.students} answered · {r.split.right} right (answer {r.key})
                            {r.tempting ? ` · most tempting wrong choice: ${r.tempting}` : ''}
                        </p>
                        {r.split.answered ? (
                            <div className="mt-1 flex flex-wrap gap-2">
                                {Object.entries(r.split.choices).map(([c, n]) => (
                                    <Badge key={c} variant={c === r.key ? 'default' : 'outline'}>
                                        {c}: {n}
                                    </Badge>
                                ))}
                            </div>
                        ) : null}
                    </div>
                ))}
            </div>
        </Section>
    );
}
