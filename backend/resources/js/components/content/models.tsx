import { cn } from '@/lib/utils';

export const MODEL_STATUS: Record<string, { label: string; className: string }> = {
    processing: { label: 'Checking', className: 'bg-sky-50 text-sky-800 ring-sky-200' },
    checked: { label: 'Ready to approve', className: 'bg-amber-50 text-amber-800 ring-amber-200' },
    needs_fix: { label: 'Too heavy', className: 'bg-rose-50 text-rose-800 ring-rose-200' },
    approved: { label: 'Approved', className: 'bg-emerald-50 text-emerald-800 ring-emerald-200' },
    rejected: { label: 'Rejected', className: 'bg-slate-100 text-slate-700 ring-slate-200' },
    needed: { label: 'Needed', className: 'bg-slate-100 text-slate-700 ring-slate-200' },
    prompt_ready: { label: 'Prompt ready', className: 'bg-sky-50 text-sky-800 ring-sky-200' },
    generated: { label: 'Generated', className: 'bg-indigo-50 text-indigo-800 ring-indigo-200' },
    uploaded: { label: 'Uploaded', className: 'bg-amber-50 text-amber-800 ring-amber-200' },
};

export function ModelStatus({ status }: { status: string }) {
    const s = MODEL_STATUS[status] ?? { label: status, className: 'bg-muted' };
    return (
        <span className={cn('inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-inset', s.className)}>
            {s.label}
        </span>
    );
}

export function bytes(n: number | null | undefined): string {
    if (!n) return '—';
    return n > 1024 * 1024 ? `${(n / 1024 / 1024).toFixed(1)} MB` : `${Math.round(n / 1024)} KB`;
}

/** A thin meter: how much of the phone budget a model uses. */
export function BudgetMeter({ label, value, limit, format }: { label: string; value: number | null; limit: number; format?: (n: number) => string }) {
    const pct = value ? Math.min(100, Math.round((value / limit) * 100)) : 0;
    const over = (value ?? 0) > limit;
    return (
        <div className="space-y-1">
            <div className="flex justify-between text-xs">
                <span className="text-muted-foreground">{label}</span>
                <span className={cn('font-semibold tabular-nums', over && 'text-rose-700')}>
                    {value === null ? '—' : format ? format(value) : value.toLocaleString('en-IN')} /{' '}
                    {format ? format(limit) : limit.toLocaleString('en-IN')}
                </span>
            </div>
            <div className="bg-muted h-1.5 overflow-hidden rounded-full">
                <div className={cn('h-full rounded-full', over ? 'bg-rose-500' : 'bg-primary')} style={{ width: `${pct}%` }} />
            </div>
        </div>
    );
}

export function QuotaPill({ used, limit }: { used: number; limit: number }) {
    const left = Math.max(0, limit - used);
    return (
        <span className="inline-flex items-center gap-2 rounded-full bg-white px-3 py-1.5 text-sm ring-1 ring-[var(--border)]">
            <span className="font-semibold tabular-nums">{left}</span> of {limit} CGTrader AI generations left this month
        </span>
    );
}
