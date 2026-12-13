import { Empty, LEVELS, Page, Section, StatusBadge } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';

type Props = {
    filters: { kind?: string; exam?: number; status?: string; flagged?: boolean | number };
    exams: { id: number; name: string }[];
    statuses: { value: string; label: string }[];
    questions: {
        id: number;
        exam: string;
        subject: string;
        topic: string;
        pattern: string | null;
        level: number;
        stem: string;
        status: string;
        flagged: boolean;
        version: number;
    }[];
    items: { id: number; exam: string | null; subject: string; topic: string; type: string; status: string; version: number }[];
    counts: { questions: number; items: number; flagged: number };
    videos: { id: number; title: string; kind: string; subject: string; duration: number | null; version: number }[];
};

const select = 'border-input h-9 rounded-md border bg-transparent px-2 text-sm';

export default function ReviewIndex({ filters, exams, statuses, questions, items, counts, videos }: Props) {
    const apply = (patch: Record<string, string | number | undefined>) => {
        const next = { ...filters, ...patch };
        Object.keys(next).forEach(
            (k) => (next[k as keyof typeof next] === '' || next[k as keyof typeof next] === undefined) && delete next[k as keyof typeof next],
        );
        router.get('/review', next, { preserveState: true, preserveScroll: true });
    };

    return (
        <Page
            title="Review queue"
            breadcrumbs={[{ title: 'Review queue', href: '/review' }]}
            description={`${counts.questions} questions (${counts.flagged} flagged) and ${counts.items} lesson items. Nothing reaches students until it is approved here.`}
        >
            <div className="flex flex-wrap items-center gap-3">
                <select className={select} value={filters.kind ?? ''} onChange={(e) => apply({ kind: e.target.value })} aria-label="Kind">
                    <option value="">Questions and lessons</option>
                    <option value="questions">Questions only</option>
                    <option value="pack">Lesson items only</option>
                </select>
                <select className={select} value={filters.exam ?? ''} onChange={(e) => apply({ exam: e.target.value })} aria-label="Exam">
                    <option value="">All exams</option>
                    {exams.map((e) => (
                        <option key={e.id} value={e.id}>
                            {e.name}
                        </option>
                    ))}
                </select>
                <select className={select} value={filters.status ?? ''} onChange={(e) => apply({ status: e.target.value })} aria-label="Status">
                    <option value="">Waiting for review</option>
                    {statuses.map((s) => (
                        <option key={s.value} value={s.value}>
                            {s.label}
                        </option>
                    ))}
                </select>
                <Button
                    variant={filters.flagged ? 'default' : 'outline'}
                    size="sm"
                    onClick={() => apply({ flagged: filters.flagged ? undefined : 1 })}
                >
                    <AlertTriangle className="size-4" /> Flagged only
                </Button>
            </div>

            {videos.length > 0 && (
                <Section title="Videos to watch">
                    <ul className="divide-y">
                        {videos.map((v) => (
                            <li key={v.id}>
                                <Link
                                    href={`/videos/${v.id}`}
                                    className="hover:bg-muted/50 flex items-center justify-between gap-3 rounded px-2 py-3 text-sm"
                                >
                                    <span>
                                        <span className="font-medium">{v.title}</span>
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {v.kind === 'trap' ? 'Trap clip' : 'Lesson video'} · {v.subject} · build {v.version}
                                        </span>
                                    </span>
                                    <StatusBadge status="in_review" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Section>
            )}
            {questions.length > 0 && (
                <Section title="Questions">
                    <ul className="divide-y">
                        {questions.map((q) => (
                            <li key={q.id}>
                                <Link href={`/review/questions/${q.id}`} className="hover:bg-muted/50 flex items-start gap-3 rounded px-2 py-3">
                                    {q.flagged ? (
                                        <AlertTriangle className="mt-0.5 size-4 shrink-0 text-rose-600" aria-label="Flagged" />
                                    ) : (
                                        <span className="size-4 shrink-0" />
                                    )}
                                    <div className="flex-1 text-sm">
                                        <div className="text-muted-foreground text-xs">
                                            {q.exam} · {q.subject} · {q.topic} · {q.pattern ?? '—'} · {LEVELS[q.level]} · v{q.version}
                                        </div>
                                        {q.stem.length > 200 ? `${q.stem.slice(0, 200)}…` : q.stem}
                                    </div>
                                    <StatusBadge status={q.status} />
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Section>
            )}
            {items.length > 0 && (
                <Section title="Lesson items">
                    <ul className="divide-y">
                        {items.map((i) => (
                            <li key={i.id}>
                                <Link href={`/review/items/${i.id}`} className="hover:bg-muted/50 flex items-center gap-3 rounded px-2 py-3 text-sm">
                                    <span className="flex-1">
                                        <span className="font-medium">{i.type}</span>
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {i.subject} · {i.topic} · v{i.version}
                                        </span>
                                    </span>
                                    <StatusBadge status={i.status} />
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Section>
            )}
            {questions.length === 0 && items.length === 0 && videos.length === 0 && <Empty>Nothing to review here. Well done.</Empty>}
        </Page>
    );
}
