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

function Stat({ label, value, hint, tone }: { label: string; value: number; hint: string; tone?: string }) {
    return (
        <div className="px-5 py-4">
            <div className="text-muted-foreground text-sm font-medium">{label}</div>
            <div className={`mt-1 text-[32px] leading-none font-bold tabular-nums ${tone ?? 'text-[var(--brand-ink)]'}`}>{value}</div>
            <div className="text-muted-foreground mt-2 text-xs">{hint}</div>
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
                <div className="bg-card grid divide-y rounded-xl border sm:grid-cols-2 sm:divide-x lg:grid-cols-4 lg:divide-y-0">
                    <Stat label="Questions to review" value={stats.questions_waiting} hint="Waiting for a subject expert" />
                    <Stat
                        label="Flagged by checks"
                        value={stats.questions_flagged}
                        hint="Answer, copy or syllabus check failed"
                        tone={stats.questions_flagged ? 'text-rose-600' : undefined}
                    />
                    <Stat label="Lesson items to review" value={stats.items_waiting} hint="Notes, flashcards, scripts and more" />
                    <Stat label="Approved questions" value={stats.questions_approved} hint="Ready for students" tone="text-primary" />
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
