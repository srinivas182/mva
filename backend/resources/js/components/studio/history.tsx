import { Empty, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';
import { History, RotateCcw } from 'lucide-react';

export type Version = {
    id: number;
    topic_id: number;
    topic: string;
    asset: string;
    what: string;
    version: number;
    note: string | null;
    by: string;
    at: string | null;
    current: boolean;
};

/** Sprint 28B: every saved version, newest first; an earlier one can be brought back as a new version. */
export function VersionList({ items, showTopic = false }: { items: Version[]; showTopic?: boolean }) {
    const bringBack = (v: Version) => {
        if (window.confirm(`Bring back version ${v.version} of ${v.what}? It is saved as a new version and goes back to review.`)) {
            router.post(`/studio/versions/${v.id}/revert`, {}, { preserveScroll: true });
        }
    };
    return (
        <Section title="History" description="Every saved version. Nothing is lost: bringing one back saves it as a new version.">
            {items.length === 0 ? (
                <Empty>No saved versions yet.</Empty>
            ) : (
                <ol className="divide-y text-sm">
                    {items.map((v) => (
                        <li key={v.id} className="flex flex-wrap items-center justify-between gap-3 py-2.5">
                            <div className="flex min-w-0 items-start gap-3">
                                <History className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                <div className="min-w-0">
                                    <div className="font-medium">
                                        {v.what}, version {v.version}
                                        {v.current && (
                                            <span className="ml-2 rounded bg-emerald-50 px-1.5 py-0.5 text-[11px] font-semibold text-emerald-800">
                                                Current
                                            </span>
                                        )}
                                    </div>
                                    <div className="text-muted-foreground text-xs">
                                        {showTopic ? `${v.topic}, ` : ''}
                                        {v.note ?? 'Saved'}, by {v.by}
                                        {v.at ? `, ${v.at}` : ''}
                                    </div>
                                </div>
                            </div>
                            {!v.current && (
                                <Button size="sm" variant="outline" onClick={() => bringBack(v)}>
                                    <RotateCcw className="mr-1 size-3.5" /> Bring back
                                </Button>
                            )}
                        </li>
                    ))}
                </ol>
            )}
        </Section>
    );
}
