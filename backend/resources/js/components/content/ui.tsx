import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, CircleDashed, XCircle } from 'lucide-react';
import { type ReactNode, type TextareaHTMLAttributes } from 'react';

export type AiStatus = { provider: string; offline: boolean } | null;

const STATUS: Record<string, { label: string; className: string }> = {
    in_review: { label: 'In review', className: 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-100' },
    changes_requested: { label: 'Changes requested', className: 'bg-orange-100 text-orange-900 dark:bg-orange-900/40 dark:text-orange-100' },
    approved: { label: 'Approved', className: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-100' },
    rejected: { label: 'Rejected', className: 'bg-rose-100 text-rose-900 dark:bg-rose-900/40 dark:text-rose-100' },
    uploaded: { label: 'Reading…', className: 'bg-sky-100 text-sky-900' },
    parsed: { label: 'Ready to check', className: 'bg-amber-100 text-amber-900' },
    confirmed: { label: 'Confirmed', className: 'bg-emerald-100 text-emerald-900' },
    failed: { label: 'Failed', className: 'bg-rose-100 text-rose-900' },
    queued: { label: 'Queued', className: 'bg-sky-100 text-sky-900' },
    running: { label: 'Running', className: 'bg-sky-100 text-sky-900' },
    completed: { label: 'Completed', className: 'bg-emerald-100 text-emerald-900' },
    extracted: { label: 'Questions read', className: 'bg-sky-100 text-sky-900' },
    tagging: { label: 'Tagging…', className: 'bg-sky-100 text-sky-900' },
    tagged: { label: 'Tagged', className: 'bg-emerald-100 text-emerald-900' },
};

export function StatusBadge({ status }: { status: string }) {
    const s = STATUS[status] ?? { label: status, className: 'bg-muted' };
    return <Badge className={cn('border-0 font-medium', s.className)}>{s.label}</Badge>;
}

export const LEVELS: Record<number, string> = { 1: 'L1 Recall', 2: 'L2 Apply', 3: 'L3 Exam', 4: 'L4 Tough', 5: 'L5 Beyond' };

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
            <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                        {description && <div className="text-muted-foreground text-sm">{description}</div>}
                    </div>
                    {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
                </div>
                {flash?.success && (
                    <div
                        role="status"
                        className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100"
                    >
                        <CheckCircle2 className="size-4 shrink-0" /> {flash.success}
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
        <section className={cn('bg-card rounded-xl border p-4 md:p-5', className)}>
            {(title || actions) && (
                <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        {title && <h2 className="font-semibold">{title}</h2>}
                        {description && <p className="text-muted-foreground mt-0.5 text-sm">{description}</p>}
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
    readability: 'Easy to read',
};

export function CheckList({ checks }: { checks: Record<string, Check | string> | null }) {
    if (!checks) return <p className="text-muted-foreground text-sm">Checks have not run yet.</p>;
    const entries = Object.entries(checks).filter(([k, v]) => k !== 'checked_at' && typeof v === 'object') as [string, Check][];
    return (
        <ul className="space-y-2 text-sm">
            {entries.map(([key, c]) => (
                <li key={key} className="flex items-start gap-2">
                    {key === 'readability' && !c.passed && !c.error ? (
                        <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-600" />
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
    if (name === 'readability' && Array.isArray(check.issues) && check.issues.length)
        return <div className="text-muted-foreground">{(check.issues as string[]).join(' ')}</div>;
    return null;
}

export function Empty({ children }: { children: ReactNode }) {
    return <div className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">{children}</div>;
}

export const th = 'text-muted-foreground px-3 py-2 text-left text-xs font-medium uppercase tracking-wide';
export const td = 'px-3 py-2 align-top';
