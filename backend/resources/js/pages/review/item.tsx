import { type History, HistoryList, ReviewActions } from '@/components/content/review-actions';
import { type Check, CheckList, Page, Section, StatusBadge, Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Link, router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

type Flashcard = { front: string; back: string };
type Trap = { trap: string; why_students_fall: string; how_to_avoid: string };
type Scene = { order: number; narration: string; visual: string; models_needed: string[]; checkpoint_question: string | null };
type Body = {
    markdown?: string;
    items?: (string | Trap)[];
    cards?: Flashcard[];
    scenes?: Scene[];
    what_gets_asked?: string[];
    common_traps?: string[];
    time_savers?: string[];
};
type Props = {
    item: {
        id: number;
        type: string;
        label: string;
        body: Body;
        status: string;
        version: number;
        checks: Record<string, Check> | null;
        provider: string | null;
        subject: string;
        topic: string;
        shared_with: string[];
    };
    history: History;
    next: number | null;
};

const lines = (v?: string[]) => (v ?? []).join('\n');
const split = (v: string) =>
    v
        .split('\n')
        .map((x) => x.trim())
        .filter(Boolean);

function View({ type, body }: { type: string; body: Body }) {
    switch (type) {
        case 'notes':
            return <div className="text-sm leading-relaxed whitespace-pre-wrap">{body.markdown}</div>;
        case 'flashcards':
            return (
                <div className="grid gap-3 sm:grid-cols-2">
                    {(body.cards ?? []).map((c, i) => (
                        <div key={i} className="rounded-lg border p-3 text-sm">
                            <div className="font-medium">{c.front}</div>
                            <div className="text-muted-foreground mt-2 border-t pt-2">{c.back}</div>
                        </div>
                    ))}
                </div>
            );
        case 'traps':
            return (
                <ul className="space-y-3 text-sm">
                    {(body.items as Trap[]).map((t, i) => (
                        <li key={i} className="rounded-lg border p-3">
                            <div className="font-medium">{t.trap}</div>
                            <div className="text-muted-foreground">Why: {t.why_students_fall}</div>
                            <div>Avoid it: {t.how_to_avoid}</div>
                        </li>
                    ))}
                </ul>
            );
        case 'examiner_card':
            return (
                <div className="grid gap-4 text-sm sm:grid-cols-3">
                    {(['what_gets_asked', 'common_traps', 'time_savers'] as const).map((k) => (
                        <div key={k}>
                            <div className="mb-1 font-medium">
                                {{ what_gets_asked: 'What gets asked', common_traps: 'Common traps', time_savers: 'Time savers' }[k]}
                            </div>
                            <ul className="list-disc space-y-1 pl-5">
                                {(body[k] ?? []).map((x, i) => (
                                    <li key={i}>{x}</li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
            );
        case 'lesson_script':
            return (
                <ol className="space-y-3 text-sm">
                    {(body.scenes ?? []).map((s, i) => (
                        <li key={i} className="rounded-lg border p-3">
                            <div className="text-muted-foreground text-xs">Scene {s.order}</div>
                            <div className="mt-1">{s.narration}</div>
                            <div className="text-muted-foreground mt-1">On screen: {s.visual}</div>
                            {s.models_needed?.length > 0 && <div className="text-muted-foreground">3D models: {s.models_needed.join(', ')}</div>}
                            {s.checkpoint_question && <div className="mt-1">Checkpoint: {s.checkpoint_question}</div>}
                        </li>
                    ))}
                </ol>
            );
        default:
            return <ul className="list-disc space-y-1 pl-5 text-sm">{(body.items as string[] | undefined)?.map((x, i) => <li key={i}>{x}</li>)}</ul>;
    }
}

function Editor({ type, body, onChange }: { type: string; body: Body; onChange: (b: Body) => void }) {
    if (type === 'notes')
        return <Textarea rows={18} value={body.markdown ?? ''} onChange={(e) => onChange({ markdown: e.target.value })} aria-label="Notes" />;
    if (type === 'flashcards')
        return (
            <div className="space-y-2">
                {(body.cards ?? []).map((c, i) => (
                    <div key={i} className="flex gap-2">
                        <Input
                            value={c.front}
                            placeholder="Front"
                            onChange={(e) => onChange({ cards: body.cards!.map((x, j) => (j === i ? { ...x, front: e.target.value } : x)) })}
                        />
                        <Input
                            value={c.back}
                            placeholder="Back"
                            onChange={(e) => onChange({ cards: body.cards!.map((x, j) => (j === i ? { ...x, back: e.target.value } : x)) })}
                        />
                        <Button
                            size="icon"
                            variant="ghost"
                            onClick={() => onChange({ cards: body.cards!.filter((_, j) => j !== i) })}
                            aria-label="Remove card"
                        >
                            <Trash2 className="size-4" />
                        </Button>
                    </div>
                ))}
                <Button size="sm" variant="ghost" onClick={() => onChange({ cards: [...(body.cards ?? []), { front: '', back: '' }] })}>
                    <Plus className="size-4" /> Add card
                </Button>
            </div>
        );
    if (type === 'traps') {
        const traps = (body.items ?? []) as Trap[];
        const set = (i: number, patch: Partial<Trap>) => onChange({ items: traps.map((t, j) => (j === i ? { ...t, ...patch } : t)) });
        return (
            <div className="space-y-3">
                {traps.map((t, i) => (
                    <div key={i} className="grid gap-2 rounded-lg border p-3">
                        <Input value={t.trap} placeholder="Trap" onChange={(e) => set(i, { trap: e.target.value })} />
                        <Input
                            value={t.why_students_fall}
                            placeholder="Why students fall for it"
                            onChange={(e) => set(i, { why_students_fall: e.target.value })}
                        />
                        <Input value={t.how_to_avoid} placeholder="How to avoid it" onChange={(e) => set(i, { how_to_avoid: e.target.value })} />
                    </div>
                ))}
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => onChange({ items: [...traps, { trap: '', why_students_fall: '', how_to_avoid: '' }] })}
                >
                    <Plus className="size-4" /> Add trap
                </Button>
            </div>
        );
    }
    if (type === 'examiner_card')
        return (
            <div className="grid gap-3">
                {(['what_gets_asked', 'common_traps', 'time_savers'] as const).map((k) => (
                    <label key={k} className="grid gap-1 text-sm">
                        {{ what_gets_asked: 'What gets asked', common_traps: 'Common traps', time_savers: 'Time savers' }[k]} (one per line)
                        <Textarea value={lines(body[k])} onChange={(e) => onChange({ ...body, [k]: split(e.target.value) })} />
                    </label>
                ))}
            </div>
        );
    if (type === 'lesson_script') {
        const scenes = body.scenes ?? [];
        const set = (i: number, patch: Partial<Scene>) => onChange({ scenes: scenes.map((s, j) => (j === i ? { ...s, ...patch } : s)) });
        return (
            <div className="space-y-3">
                {scenes.map((s, i) => (
                    <div key={i} className="grid gap-2 rounded-lg border p-3">
                        <div className="text-muted-foreground text-xs">Scene {i + 1}</div>
                        <Textarea value={s.narration} onChange={(e) => set(i, { narration: e.target.value })} aria-label="Narration" />
                        <Input value={s.visual} placeholder="What is on screen" onChange={(e) => set(i, { visual: e.target.value })} />
                        <Input
                            value={(s.models_needed ?? []).join(', ')}
                            placeholder="3D models (comma separated)"
                            onChange={(e) =>
                                set(i, {
                                    models_needed: e.target.value
                                        .split(',')
                                        .map((x) => x.trim())
                                        .filter(Boolean),
                                })
                            }
                        />
                        <Input
                            value={s.checkpoint_question ?? ''}
                            placeholder="Checkpoint question (optional)"
                            onChange={(e) => set(i, { checkpoint_question: e.target.value || null })}
                        />
                    </div>
                ))}
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() =>
                        onChange({
                            scenes: [
                                ...scenes,
                                { order: scenes.length + 1, narration: '', visual: '', models_needed: [], checkpoint_question: null },
                            ],
                        })
                    }
                >
                    <Plus className="size-4" /> Add scene
                </Button>
            </div>
        );
    }
    return (
        <Textarea
            rows={8}
            value={lines(body.items as string[])}
            onChange={(e) => onChange({ items: split(e.target.value) })}
            aria-label="Items, one per line"
        />
    );
}

export default function ReviewItem({ item, history, next }: Props) {
    const [editing, setEditing] = useState(false);
    const [body, setBody] = useState<Body>(item.body);
    const [note, setNote] = useState('');

    const save = (approve: boolean) =>
        router.put(
            `/review/items/${item.id}`,
            { body: { ...body, scenes: body.scenes?.map((s, i) => ({ ...s, order: i + 1 })) }, note, approve },
            { preserveScroll: true, onSuccess: () => setEditing(false) },
        );

    return (
        <Page
            title={`${item.label} — ${item.topic}`}
            breadcrumbs={[
                { title: 'Review queue', href: '/review' },
                { title: item.label, href: `/review/items/${item.id}` },
            ]}
            description={
                <span className="flex flex-wrap items-center gap-2">
                    {item.subject} · v{item.version} <StatusBadge status={item.status} />
                </span>
            }
            actions={
                <>
                    <Button variant="outline" onClick={() => setEditing(!editing)}>
                        {editing ? 'Cancel edit' : 'Edit'}
                    </Button>
                    {next && (
                        <Button variant="ghost" asChild>
                            <Link href={`/review/items/${next}`}>Skip</Link>
                        </Button>
                    )}
                </>
            }
        >
            <div className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                <Section
                    title={editing ? 'Edit' : item.label}
                    description={item.shared_with.length > 1 ? `Shared by: ${item.shared_with.join(' · ')}` : undefined}
                >
                    {editing ? (
                        <div className="space-y-4">
                            <Editor type={item.type} body={body} onChange={(b) => setBody({ ...body, ...b })} />
                            <Input placeholder="What did you change?" value={note} onChange={(e) => setNote(e.target.value)} />
                            <div className="flex gap-2">
                                <Button onClick={() => save(true)} className="bg-emerald-600 hover:bg-emerald-700">
                                    Save and approve
                                </Button>
                                <Button variant="outline" onClick={() => save(false)}>
                                    Save for another review
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <View type={item.type} body={item.body} />
                    )}
                </Section>
                <div className="space-y-6">
                    {item.checks && (
                        <Section title="Automatic checks">
                            <CheckList checks={item.checks} />
                        </Section>
                    )}
                    {!editing && (
                        <Section title="Your decision">
                            <ReviewActions url={`/review/items/${item.id}/decision`} flagged={false} hasNext={!!next} />
                        </Section>
                    )}
                    <Section title="History">
                        <HistoryList history={history} />
                    </Section>
                    {item.provider && <p className="text-muted-foreground text-xs">Generated by {item.provider}</p>}
                </div>
            </div>
        </Page>
    );
}
