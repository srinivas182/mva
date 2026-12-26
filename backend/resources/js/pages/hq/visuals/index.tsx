import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Row = {
    topic_id: number;
    title: string;
    chapter: string | null;
    subject: string | null;
    auto: number;
    score: number;
    reviewed: boolean;
    missing: string[];
    leader_sample: string | null;
    need_kind: string | null;
    needs: string | null;
    traffic: number;
    priority: number;
};

const NEED_LABEL: Record<string, string> = {
    model: 'Needs a model (free or own AI first)',
    rebuild: 'Rebuild in the scene engine',
    buy_later: 'Buy after go-live if still weak',
    none: 'Nothing needed',
};

function tone(score: number): 'default' | 'secondary' | 'destructive' {
    return score >= 9 ? 'default' : score >= 6 ? 'secondary' : 'destructive';
}

function ReviewForm({ row, needKinds, onDone }: { row: Row; needKinds: string[]; onDone: () => void }) {
    const form = useForm({
        review_score: row.reviewed ? row.score : ('' as number | ''),
        leader_sample: row.leader_sample ?? '',
        need_kind: row.need_kind ?? '',
        needs: row.needs ?? '',
    });
    return (
        <form
            className="bg-muted/30 grid gap-3 rounded-lg border p-3 sm:grid-cols-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({ ...d, review_score: d.review_score === '' ? null : d.review_score, need_kind: d.need_kind || null }));
                form.post(`/hq/visuals/${row.topic_id}`, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <div className="grid gap-1">
                <Label htmlFor={`s-${row.topic_id}`}>Reviewer score (0–10)</Label>
                <Input
                    id={`s-${row.topic_id}`}
                    type="number"
                    min={0}
                    max={10}
                    value={form.data.review_score}
                    onChange={(e) => form.setData('review_score', e.target.value === '' ? '' : Number(e.target.value))}
                />
            </div>
            <div className="grid gap-1 sm:col-span-3">
                <Label htmlFor={`l-${row.topic_id}`}>Compared with (leader sample)</Label>
                <Input
                    id={`l-${row.topic_id}`}
                    placeholder="e.g. PW Lakshya, Human heart lecture, 12 min"
                    value={form.data.leader_sample}
                    onChange={(e) => form.setData('leader_sample', e.target.value)}
                />
            </div>
            <div className="grid gap-1">
                <Label htmlFor={`k-${row.topic_id}`}>Model needs</Label>
                <select
                    id={`k-${row.topic_id}`}
                    className="bg-background h-9 rounded-md border px-2 text-sm"
                    value={form.data.need_kind}
                    onChange={(e) => form.setData('need_kind', e.target.value)}
                >
                    <option value="">Not decided</option>
                    {needKinds.map((k) => (
                        <option key={k} value={k}>
                            {NEED_LABEL[k] ?? k}
                        </option>
                    ))}
                </select>
            </div>
            <div className="grid gap-1 sm:col-span-3">
                <Label htmlFor={`n-${row.topic_id}`}>What is needed</Label>
                <Input
                    id={`n-${row.topic_id}`}
                    placeholder="e.g. nephron with separate loop of Henle; glass burette with readable marks"
                    value={form.data.needs}
                    onChange={(e) => form.setData('needs', e.target.value)}
                />
            </div>
            <div className="sm:col-span-4">
                <Button type="submit" size="sm" disabled={form.processing}>
                    Save review
                </Button>
            </div>
        </form>
    );
}

export default function Visuals({
    rows,
    subject,
    summary,
    needKinds,
}: {
    rows: Row[];
    subject: string | null;
    summary: { topics: number; at_standard: number; average: number; needs: number };
    needKinds: string[];
}) {
    const [open, setOpen] = useState<number | null>(null);
    return (
        <Page
            title="Visual scores"
            breadcrumbs={[{ title: 'Visual scores', href: '/hq/visuals' }]}
            description="How good each topic looks, out of 10. The automatic score counts what the topic has; a reviewer's score, compared side by side with a named leader sample, replaces it. Below 9 is redone. Models are free first; buy only for weak topics with high traffic, after go-live."
        >
            <Section title="Summary">
                <div className="flex flex-wrap gap-2 text-sm">
                    <Badge variant="secondary">{summary.topics} topics</Badge>
                    <Badge variant="secondary">Average {summary.average} / 10</Badge>
                    <Badge variant={summary.at_standard === summary.topics ? 'default' : 'secondary'}>{summary.at_standard} at 9 or above</Badge>
                    <Badge variant="secondary">{summary.needs} with model needs</Badge>
                </div>
                <div className="mt-3 flex flex-wrap gap-2">
                    {['All', 'Physics', 'Chemistry', 'Biology', 'Mathematics'].map((s) => (
                        <Button
                            key={s}
                            size="sm"
                            variant={(subject ?? 'All') === s ? 'default' : 'outline'}
                            onClick={() => router.get('/hq/visuals', s === 'All' ? {} : { subject: s }, { preserveScroll: true })}
                        >
                            {s}
                        </Button>
                    ))}
                </div>
            </Section>
            <Section title="Topics, weakest high-traffic first" description="Priority = (10 − score) × practice answers in the last 30 days.">
                <div className="grid gap-2">
                    {rows.map((r) => (
                        <div key={r.topic_id} className="rounded-xl border p-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge variant={tone(r.score)}>{r.score} / 10</Badge>
                                {r.reviewed ? <Badge variant="outline">Reviewed (auto {r.auto})</Badge> : <Badge variant="outline">Automatic</Badge>}
                                <span className="font-medium">{r.title}</span>
                                <span className="text-muted-foreground text-sm">
                                    {r.subject} · {r.chapter} · {r.traffic} answers in 30 days
                                </span>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    className="ml-auto"
                                    onClick={() => setOpen(open === r.topic_id ? null : r.topic_id)}
                                >
                                    {open === r.topic_id ? 'Close' : 'Review'}
                                </Button>
                            </div>
                            {r.missing.length ? <p className="text-muted-foreground mt-1 text-sm">Missing: {r.missing.join(' · ')}</p> : null}
                            {r.need_kind && r.need_kind !== 'none' ? (
                                <p className="mt-1 text-sm">
                                    <span className="font-medium">{NEED_LABEL[r.need_kind]}</span>
                                    {r.needs ? `: ${r.needs}` : ''}
                                </p>
                            ) : null}
                            {open === r.topic_id ? (
                                <div className="mt-2">
                                    <ReviewForm row={r} needKinds={needKinds} onDone={() => setOpen(null)} />
                                </div>
                            ) : null}
                        </div>
                    ))}
                </div>
            </Section>
        </Page>
    );
}
