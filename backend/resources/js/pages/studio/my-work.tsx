import { Empty, Page, Section } from '@/components/content/ui';
import { Chip } from '@/components/studio/ui';
import { Button } from '@/components/ui/button';
import { Link } from '@inertiajs/react';

type TopicRef = { id: number; title: string; chapter: string; subject: string };
type Props = {
    assigned: {
        id: number;
        topic: TopicRef;
        asset: string;
        asset_label: string;
        text: string;
        anchor: string | null;
        by: string | null;
        due_on: string | null;
        mine: boolean;
        overdue: boolean;
    }[];
    redrafts: { id: number; topic: TopicRef; asset_label: string; summary: string }[];
    needs: { topic: TopicRef; asset: string; asset_label: string; because: string | null }[];
    waiting: { questions: number; items: number };
    isHq: boolean;
};

const where = (t: TopicRef) => `${t.subject}, ${t.chapter}`;

/** Sprint 28B: one person's work queue across the Content Studio. */
export default function MyWork({ assigned, redrafts, needs, waiting, isHq }: Props) {
    return (
        <Page
            title="My work"
            breadcrumbs={[
                { title: 'Content Studio', href: '/studio' },
                { title: 'My work', href: '/studio/my-work' },
            ]}
            description={
                isHq
                    ? 'Feedback for you or for nobody yet, redrafts to decide, and parts that need an update.'
                    : 'Feedback for you, redrafts to decide and parts that need an update in your subjects.'
            }
        >
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {[
                    ['Feedback to fix', assigned.length],
                    ['Redrafts to decide', redrafts.length],
                    ['Parts that need an update', needs.length],
                    ['Waiting for review', waiting.questions + waiting.items],
                ].map(([label, n]) => (
                    <div key={label} className="bg-card rounded-xl border p-4">
                        <div className="text-muted-foreground text-xs font-semibold">{label}</div>
                        <div className="mt-1 text-2xl font-bold text-[var(--brand-ink)] tabular-nums">{n}</div>
                    </div>
                ))}
            </div>

            <Section title="Feedback to fix">
                {assigned.length === 0 ? (
                    <Empty>Nothing assigned. Well done.</Empty>
                ) : (
                    <ul className="divide-y text-sm">
                        {assigned.map((f) => (
                            <li key={f.id} className="flex flex-wrap items-start justify-between gap-3 py-3">
                                <div className="min-w-0 flex-1">
                                    <div className="text-muted-foreground text-xs">
                                        {where(f.topic)}, {f.topic.title}, {f.asset_label}
                                        {f.anchor ? `, ${f.anchor}` : ''}
                                        {f.by ? `, from ${f.by}` : ''}
                                    </div>
                                    <div className="mt-0.5">{f.text}</div>
                                    <div className="mt-1 flex gap-1.5">
                                        {f.due_on && (
                                            <Chip tone={f.overdue ? 'orange' : 'grey'}>
                                                {f.overdue ? `Overdue since ${f.due_on}` : `Due ${f.due_on}`}
                                            </Chip>
                                        )}
                                        {!f.mine && <Chip tone="indigo">Not assigned yet</Chip>}
                                    </div>
                                </div>
                                <Button size="sm" asChild>
                                    <Link href={`/studio/topics/${f.topic.id}?asset=${f.asset}`}>Open</Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </Section>

            <div className="grid gap-5 lg:grid-cols-2">
                <Section title="Redrafts to decide">
                    {redrafts.length === 0 ? (
                        <Empty>No redrafts waiting.</Empty>
                    ) : (
                        <ul className="divide-y text-sm">
                            {redrafts.map((r) => (
                                <li key={r.id} className="py-3">
                                    <Link href={`/studio/redrafts/${r.id}`} className="font-medium text-[var(--brand-ink)] hover:underline">
                                        {r.topic.title}: {r.asset_label}
                                    </Link>
                                    <div className="text-muted-foreground text-xs">{r.summary || where(r.topic)}</div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
                <Section title="Parts that need an update">
                    {needs.length === 0 ? (
                        <Empty>Everything is up to date.</Empty>
                    ) : (
                        <ul className="divide-y text-sm">
                            {needs.map((n) => (
                                <li key={`${n.topic.id}-${n.asset}`} className="py-3">
                                    <Link
                                        href={`/studio/topics/${n.topic.id}?asset=${n.asset}`}
                                        className="font-medium text-[var(--brand-ink)] hover:underline"
                                    >
                                        {n.topic.title}: {n.asset_label}
                                    </Link>
                                    <div className="text-muted-foreground text-xs">
                                        {where(n.topic)}
                                        {n.because ? `. Built from ${n.because}, which changed.` : ''}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
            </div>

            <Section title="Waiting for review" description="Questions and topic material in your subjects that an expert has not approved yet.">
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    <span>
                        {waiting.questions} questions and {waiting.items} topic-pack items
                    </span>
                    <Button size="sm" variant="outline" asChild>
                        <Link href="/review">Open the review queue</Link>
                    </Button>
                </div>
            </Section>
        </Page>
    );
}
