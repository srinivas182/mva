import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, CircleDashed, Info, XCircle } from 'lucide-react';
import { type ReactNode, type TextareaHTMLAttributes } from 'react';

export type AiStatus = { provider: string; offline: boolean } | null;

const STATUS: Record<string, { label: string; tone: string }> = {
    draft: { label: 'Draft', tone: 'grey' },
    in_review: { label: 'In review', tone: 'amber' },
    changes_requested: { label: 'Changes requested', tone: 'orange' },
    approved: { label: 'Approved', tone: 'green' },
    rejected: { label: 'Rejected', tone: 'rose' },
    uploaded: { label: 'Reading', tone: 'blue' },
    parsed: { label: 'Ready to check', tone: 'amber' },
    confirmed: { label: 'Confirmed', tone: 'green' },
    failed: { label: 'Failed', tone: 'rose' },
    queued: { label: 'Queued', tone: 'blue' },
    running: { label: 'Running', tone: 'blue' },
    completed: { label: 'Completed', tone: 'green' },
    extracted: { label: 'Questions read', tone: 'blue' },
    tagging: { label: 'Tagging', tone: 'blue' },
    tagged: { label: 'Tagged', tone: 'green' },
    processing: { label: 'Reading', tone: 'blue' },
    ready: { label: 'Check and send', tone: 'amber' },
    submitted: { label: 'Sent', tone: 'blue' },
    checking: { label: 'Checking', tone: 'blue' },
    live: { label: 'Live, HQ to approve', tone: 'green' },
};

const TONES: Record<string, string> = {
    amber: 'bg-amber-50 text-amber-800 ring-amber-200 [--dot:#d97706]',
    orange: 'bg-orange-50 text-orange-800 ring-orange-200 [--dot:#ea580c]',
    green: 'bg-emerald-50 text-emerald-800 ring-emerald-200 [--dot:#16a34a]',
    rose: 'bg-rose-50 text-rose-800 ring-rose-200 [--dot:#e11d48]',
    blue: 'bg-sky-50 text-sky-800 ring-sky-200 [--dot:#0284c7]',
    grey: 'bg-slate-50 text-slate-700 ring-slate-200 [--dot:#64748b]',
};

export function StatusBadge({ status }: { status: string }) {
    const s = STATUS[status] ?? { label: status.replaceAll('_', ' '), tone: 'grey' };
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-inset',
                TONES[s.tone],
            )}
        >
            <span className="size-1.5 rounded-full bg-[var(--dot)]" aria-hidden="true" />
            {s.label}
        </span>
    );
}

// Sprint 28C: all seven levels of the depth ladder (L6–L7 are JEE).
export const LEVELS: Record<number, string> = {
    1: 'L1 Recall',
    2: 'L2 Apply',
    3: 'L3 Exam',
    4: 'L4 Tough',
    5: 'L5 Toughest NEET',
    6: 'L6 JEE Main',
    7: 'L7 JEE Advanced',
};

export function Page({
    title,
    breadcrumbs,
    actions,
    description,
    children,
}: {
    title: string;
    breadcrumbs: BreadcrumbItem[];
    actions?: ReactNode;
    description?: ReactNode;
    children: ReactNode;
}) {
    const { flash } = usePage<SharedData>().props;
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 pt-6 pb-12 md:px-8">
                <header className="flex flex-wrap items-end justify-between gap-4 border-b pb-5">
                    <div className="max-w-3xl space-y-1.5">
                        <h1 className="text-[26px] leading-tight font-bold text-[var(--brand-ink)]">{title}</h1>
                        {description && <div className="text-muted-foreground text-sm leading-relaxed">{description}</div>}
                    </div>
                    {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                </header>
                {flash?.success && (
                    <div
                        role="status"
                        className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100"
                    >
                        <CheckCircle2 className="size-4 shrink-0" /> {flash.success}
                    </div>
                )}
                {flash?.error && (
                    <div
                        role="alert"
                        className="flex items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-100"
                    >
                        <XCircle className="size-4 shrink-0" /> {flash.error}
                    </div>
                )}
                {children}
            </div>
        </AppLayout>
    );
}

export function Section({
    title,
    description,
    actions,
    children,
    className,
}: {
    title?: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={cn('bg-card rounded-xl border p-5 md:p-6', className)}>
            {(title || actions) && (
                <div className="mb-5 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        {title && <h2 className="text-[17px] font-bold text-[var(--brand-ink)]">{title}</h2>}
                        {description && <p className="text-muted-foreground mt-1 max-w-2xl text-sm leading-relaxed">{description}</p>}
                    </div>
                    {actions}
                </div>
            )}
            {children}
        </section>
    );
}

export function AiBanner({ ai }: { ai: AiStatus }) {
    if (!ai || !ai.offline) return null;
    return (
        <div className="flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
            <span>
                {ai.provider === 'unavailable'
                    ? 'The AI service is not reachable. Syllabus reading and generation will wait until it is back.'
                    : 'No AI provider is connected, so generation creates clearly marked sample content only. Add the AI key to the AI service to generate real content.'}
            </span>
        </div>
    );
}

export function Textarea({ className, ...props }: TextareaHTMLAttributes<HTMLTextAreaElement>) {
    return (
        <textarea
            className={cn(
                'border-input placeholder:text-muted-foreground focus-visible:ring-ring/50 flex min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-[3px] disabled:opacity-50',
                className,
            )}
            {...props}
        />
    );
}

export type Check = { passed: boolean; error?: string; [key: string]: unknown };

const CHECK_LABELS: Record<string, string> = {
    independent_solve: 'Independent solve',
    duplicate: 'Not a duplicate',
    syllabus: 'Inside syllabus',
    readability: 'Reading level',
};

export function CheckList({ checks }: { checks: Record<string, Check | string> | null }) {
    if (!checks) return <p className="text-muted-foreground text-sm">Checks have not run yet.</p>;
    const entries = Object.entries(checks).filter(([k, v]) => k !== 'checked_at' && typeof v === 'object') as [string, Check][];
    return (
        <ul className="space-y-2 text-sm">
            {entries.map(([key, c]) => (
                <li key={key} className="flex items-start gap-2">
                    {key === 'readability' ? (
                        <Info className="text-primary mt-0.5 size-4 shrink-0" />
                    ) : c.error ? (
                        <CircleDashed className="mt-0.5 size-4 shrink-0 text-amber-600" />
                    ) : c.passed ? (
                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                    ) : (
                        <XCircle className="mt-0.5 size-4 shrink-0 text-rose-600" />
                    )}
                    <div>
                        <div className="font-medium">{CHECK_LABELS[key] ?? key}</div>
                        <CheckDetail name={key} check={c} />
                    </div>
                </li>
            ))}
        </ul>
    );
}

function CheckDetail({ name, check }: { name: string; check: Check }) {
    if (check.error) return <div className="text-muted-foreground">Could not run: {check.error}</div>;
    if (name === 'independent_solve' && !check.passed)
        return (
            <div className="text-rose-700 dark:text-rose-300">
                A second solve got {String(check.answer)}, but the key says {String(check.expected)}. Check the answer before approving.
            </div>
        );
    if (name === 'duplicate' && check.similar_to) {
        const s = check.similar_to as { type: string; id: number; score: number };
        return (
            <div className="text-rose-700 dark:text-rose-300">
                {Math.round(s.score * 100)}% similar to {s.type === 'past_question' ? 'an official past question' : `question #${s.id}`}.
            </div>
        );
    }
    if (name === 'syllabus') return <div className="text-muted-foreground">{String(check.reason ?? '')}</div>;
    if (name === 'readability') {
        const tips = (check.tips ?? check.issues) as string[] | undefined;
        return <div className="text-muted-foreground">{tips?.length ? tips.join(' ') : 'Easy for students to read.'}</div>;
    }
    return null;
}

export function Empty({ children }: { children: ReactNode }) {
    return <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">{children}</div>;
}

export const th = 'text-muted-foreground bg-muted px-3 py-2.5 text-left text-xs font-semibold first:rounded-l-md last:rounded-r-md';
export const td = 'px-3 py-3 align-top';

/** Coverage chip: teal deepens with the number of approved questions; amber shows ones waiting; red is a gap. */
export function CoverageChip({ approved = 0, waiting = 0 }: { approved?: number; waiting?: number }) {
    const total = approved + waiting;
    if (!total)
        return (
            <span
                className="inline-flex h-7 min-w-11 items-center justify-center rounded-md bg-rose-50 text-xs font-semibold text-rose-700 ring-1 ring-rose-200 ring-inset"
                title="No questions yet"
            >
                0
            </span>
        );
    const shade =
        approved >= 6
            ? 'bg-[#0a5a61] text-white'
            : approved >= 3
              ? 'bg-[#0e6b73] text-white'
              : approved >= 1
                ? 'bg-[#cfe7e9] text-[#0a2e3f]'
                : 'bg-white text-[#0a2e3f] ring-1 ring-inset ring-[#cbd8dc]';
    return (
        <span
            className={`inline-flex h-7 min-w-11 items-center justify-center gap-1 rounded-md px-1.5 text-xs font-semibold tabular-nums ${shade}`}
            title={`${approved} approved, ${waiting} waiting for review`}
        >
            {approved}
            {waiting > 0 && <span className="rounded bg-amber-300 px-1 text-[10px] text-amber-950">+{waiting}</span>}
        </span>
    );
}
