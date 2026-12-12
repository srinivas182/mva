import { AiBanner, type AiStatus, Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Link } from '@inertiajs/react';

type Props = {
    role: string | null;
    expertSubjects: string[];
    canManage: boolean;
    canReview: boolean;
    stats: { questions_waiting: number; questions_flagged: number; items_waiting: number; questions_approved: number } | null;
    exams: { id: number; name: string }[];
    ai: AiStatus;
};

function Stat({ label, value, tone }: { label: string; value: number; tone?: string }) {
    return (
        <div className="bg-card rounded-xl border p-4">
            <div className="text-muted-foreground text-sm">{label}</div>
            <div className={`mt-1 text-3xl font-semibold tabular-nums ${tone ?? ''}`}>{value}</div>
        </div>
    );
}

export default function Dashboard({ role, expertSubjects, canManage, canReview, stats, exams, ai }: Props) {
    return (
        <Page
            title="Dashboard"
            breadcrumbs={[{ title: 'Dashboard', href: '/dashboard' }]}
            description={role ? `${role}${expertSubjects.length ? ` · ${expertSubjects.join(', ')}` : ''}` : undefined}
        >
            {canManage && <AiBanner ai={ai} />}
            {!canManage && !canReview && (
                <Section title="Welcome to Mayura Virtual Academy">
                    <p className="text-muted-foreground text-sm">Your account does not have a portal role yet. Ask HQ to give you access.</p>
                </Section>
            )}
            {stats && (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Stat label="Questions to review" value={stats.questions_waiting} />
                    <Stat label="Flagged by checks" value={stats.questions_flagged} tone={stats.questions_flagged ? 'text-rose-600' : ''} />
                    <Stat label="Lesson items to review" value={stats.items_waiting} />
                    <Stat label="Questions approved" value={stats.questions_approved} tone="text-emerald-600" />
                </div>
            )}
            <div className="grid gap-4 md:grid-cols-2">
                {canReview && (
                    <Section title="Review queue" description="Flagged questions come first. Nothing reaches students until an expert approves it.">
                        <Button asChild>
                            <Link href="/review">Start reviewing</Link>
                        </Button>
                    </Section>
                )}
                {canManage && (
                    <Section title="Exams" description="Syllabus, past papers, patterns and generation.">
                        <div className="flex flex-wrap gap-2">
                            {exams.map((e) => (
                                <Button key={e.id} variant="outline" asChild>
                                    <Link href={`/hq/exams/${e.id}`}>{e.name}</Link>
                                </Button>
                            ))}
                            <Button variant="ghost" asChild>
                                <Link href="/hq/exams">All exams</Link>
                            </Button>
                        </div>
                    </Section>
                )}
            </div>
        </Page>
    );
}
