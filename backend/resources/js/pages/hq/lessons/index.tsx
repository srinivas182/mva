import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Link } from '@inertiajs/react';

type Lesson = {
    id: number;
    topic: string;
    subject: string;
    script_status: string;
    exams: string[];
    scenes: number;
    built: number;
    in_review: number;
    approved: number;
};

function Progress({ done, total }: { done: number; total: number }) {
    const pct = total ? Math.round((done / total) * 100) : 0;
    return (
        <div className="flex items-center gap-2">
            <div className="bg-muted h-1.5 w-24 overflow-hidden rounded-full">
                <div className="bg-primary h-full rounded-full" style={{ width: `${pct}%` }} />
            </div>
            <span className="text-xs tabular-nums">
                {done}/{total}
            </span>
        </div>
    );
}

export default function Lessons({ lessons }: { lessons: Lesson[] }) {
    return (
        <Page
            title="Lessons"
            breadcrumbs={[{ title: 'Lessons', href: '/lessons' }]}
            description="Every lesson script with its 3D scenes. Build each scene (AI drafts it first), then send it to the subject expert."
        >
            <Section>
                {lessons.length === 0 ? (
                    <Empty>No lesson scripts yet. Generate content for a topic first.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className={th}>Lesson</th>
                                    <th className={th}>Scenes built</th>
                                    <th className={th}>Approved</th>
                                    <th className={th}>Waiting for expert</th>
                                </tr>
                            </thead>
                            <tbody>
                                {lessons.map((l) => (
                                    <tr key={l.id} className="hover:bg-muted/40 border-b last:border-0">
                                        <td className={td}>
                                            <Link href={`/lessons/${l.id}`} className="font-semibold hover:underline">
                                                {l.topic}
                                            </Link>
                                            <div className="text-muted-foreground text-xs">
                                                {l.subject} · {l.exams.join(', ')}
                                            </div>
                                        </td>
                                        <td className={td}>
                                            <Progress done={l.built} total={l.scenes} />
                                        </td>
                                        <td className={td}>
                                            <Progress done={l.approved} total={l.scenes} />
                                        </td>
                                        <td className={`${td} tabular-nums`}>{l.in_review || '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>
        </Page>
    );
}
