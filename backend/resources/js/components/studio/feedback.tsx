import { Empty, Section } from '@/components/content/ui';
import { Link } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';

export type Feedback = {
    source: string;
    topic_id: number;
    topic: string;
    asset: string;
    where: string;
    text: string;
    link: string;
    at: string | null;
};

/** Sprint 28A: open feedback on a chapter or topic, each with a link to fix it. */
export function FeedbackList({ items, showTopic = false }: { items: Feedback[]; showTopic?: boolean }) {
    return (
        <Section title="Open feedback" description="Student reports and expert notes that are not resolved yet. Open one to fix it in its editor.">
            {items.length === 0 ? (
                <Empty>No open feedback. Well done.</Empty>
            ) : (
                <ul className="divide-y text-sm">
                    {items.map((f, i) => (
                        <li key={i} className="flex flex-wrap items-start justify-between gap-3 py-3">
                            <div className="min-w-0 flex-1">
                                <div className="text-muted-foreground text-xs">
                                    {f.source}
                                    {showTopic ? `, ${f.topic}` : ''}, {f.where}
                                    {f.at ? `, ${f.at}` : ''}
                                </div>
                                <div className="mt-0.5">{f.text || 'No details given.'}</div>
                            </div>
                            <Link href={f.link} className="inline-flex items-center gap-1 font-medium text-[#0e6b73] hover:underline">
                                Fix <ExternalLink className="size-3.5" />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}
