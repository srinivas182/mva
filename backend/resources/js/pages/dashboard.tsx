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
    videoCost: VideoCost | null;
};

type VideoCost = {
    provider: string | null;
    active_students: number;
    gb_month: number;
    month_inr: number | null;
    balance_inr: number | null;
    bundle_left_gb: number | null;
    runs_out_on: string | null;
    per_student_inr: number | null;
    warning: string | null;
    error: string | null;
    updated: string | null;
};

const inr = (n: number | null) => (n == null ? '—' : `₹${n.toLocaleString('en-IN')}`);

function VideoCostCard({ c }: { c: VideoCost }) {
    const name = c.provider === 'bunny' ? 'Bunny Stream' : c.provider === 'vdocipher' ? 'VdoCipher' : null;
    return (
        <Section
            title="Video cost this month"
            description={name ? `${name} · ${c.updated ?? ''}` : 'Connect the chosen video provider on Integrations to see live cost.'}
            actions={
                <Button variant="ghost" size="sm" asChild>
                    <Link href="/hq/economics">Cost per student</Link>
                </Button>
            }
        >
            {c.warning && <p className="mb-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{c.warning}</p>}
            {c.error && <p className="mb-4 rounded-md bg-rose-50 px-3 py-2 text-sm text-rose-900">Could not read the provider: {c.error}</p>}
            <dl className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div>
                    <dt className="text-muted-foreground text-xs">So far this month</dt>
                    <dd className="text-2xl font-bold tabular-nums">{inr(c.month_inr)}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground text-xs">{c.provider === 'vdocipher' ? 'Bundle left' : 'Balance'}</dt>
                    <dd className="text-2xl font-bold tabular-nums">
                        {c.provider === 'vdocipher'
                            ? c.bundle_left_gb == null
                                ? '—'
                                : `${c.bundle_left_gb.toLocaleString('en-IN')} GB`
                            : inr(c.balance_inr)}
                    </dd>
                    {c.runs_out_on && <dd className="text-muted-foreground text-xs">Runs out about {c.runs_out_on}</dd>}
                </div>
                <div>
                    <dt className="text-muted-foreground text-xs">Active students</dt>
                    <dd className="text-2xl font-bold tabular-nums">{c.active_students.toLocaleString('en-IN')}</dd>
                    <dd className="text-muted-foreground text-xs">{c.gb_month.toLocaleString('en-IN')} GB delivered</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground text-xs">Per active student</dt>
                    <dd className="text-2xl font-bold tabular-nums">{c.per_student_inr == null ? '—' : `₹${c.per_student_inr}`}</dd>
                </div>
            </dl>
        </Section>
    );
}

function Stat({ label, value, hint, tone }: { label: string; value: number; hint: string; tone?: string }) {
    return (
        <div className="px-5 py-4">
            <div className="text-muted-foreground text-sm font-medium">{label}</div>
            <div className={`mt-1 text-[32px] leading-none font-bold tabular-nums ${tone ?? 'text-[var(--brand-ink)]'}`}>{value}</div>
            <div className="text-muted-foreground mt-2 text-xs">{hint}</div>
        </div>
    );
}

export default function Dashboard({ role, expertSubjects, canManage, canReview, stats, exams, ai, videoCost }: Props) {
    return (
        <Page
            title="Dashboard"
            breadcrumbs={[{ title: 'Dashboard', href: '/dashboard' }]}
            description={role ? `${role}${expertSubjects.length ? ` · ${expertSubjects.join(', ')}` : ''}` : undefined}
        >
            {canManage && <AiBanner ai={ai} />}
            {videoCost && <VideoCostCard c={videoCost} />}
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
