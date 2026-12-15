import { Empty, Page, Section } from '@/components/content/ui';
import { PilotFeedback, type PilotAsk } from '@/components/pilot-feedback';
import { Link } from '@inertiajs/react';

export default function FacultyIndex({
    batches,
    pilotFeedback,
}: {
    batches: { id: number; name: string; students: number }[];
    pilotFeedback: PilotAsk[];
}) {
    return (
        <Page
            title="Your batches"
            breadcrumbs={[{ title: 'Your batches', href: '/faculty' }]}
            description="The classes you teach. Open one to see how it is learning."
        >
            <PilotFeedback asks={pilotFeedback} />
            <Section title="Batches">
                {batches.length === 0 ? (
                    <Empty>No batches yet. Your college adds you to a batch under Batches.</Empty>
                ) : (
                    <div className="grid gap-2">
                        {batches.map((b) => (
                            <Link key={b.id} href={`/faculty/batches/${b.id}`} className="hover:bg-muted/50 rounded-xl border p-4">
                                <span className="font-semibold">{b.name}</span>
                                <span className="text-muted-foreground ml-2 text-sm">{b.students} students</span>
                            </Link>
                        ))}
                    </div>
                )}
            </Section>
        </Page>
    );
}
