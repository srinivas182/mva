import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { Atom, BookOpen, Dna, FlaskConical, Sigma } from 'lucide-react';

/** Sprint 28A: shared pieces of the Content Studio. */

export type AssetState = 'missing' | 'draft' | 'in_progress' | 'review' | 'changes' | 'approved' | 'needs_update';
export type Asset = {
    state: AssetState;
    note: string | null;
    link: string | null;
    id?: number;
    levels?: Record<number, { approved: number; waiting: number }>;
    top?: number;
    per_level?: number;
};
export type Summary = { assets: Record<string, Asset>; progress: number; feedback: number; changes: number };
export type Exam = { code: string; name: string };

export const STATES: Record<AssetState, { label: string; dot: string; chip: string }> = {
    missing: { label: 'Not made', dot: 'border-2 border-dashed border-slate-300 bg-transparent', chip: 'bg-slate-50 text-slate-600 ring-slate-200' },
    draft: { label: 'Draft', dot: 'bg-slate-400', chip: 'bg-slate-100 text-slate-700 ring-slate-200' },
    in_progress: { label: 'In progress', dot: 'bg-sky-500', chip: 'bg-sky-50 text-sky-800 ring-sky-200' },
    review: { label: 'Waiting for expert', dot: 'bg-amber-500', chip: 'bg-amber-50 text-amber-800 ring-amber-200' },
    changes: { label: 'Changes asked', dot: 'bg-orange-600', chip: 'bg-orange-50 text-orange-800 ring-orange-200' },
    approved: { label: 'Approved', dot: 'bg-emerald-600', chip: 'bg-emerald-50 text-emerald-800 ring-emerald-200' },
    needs_update: { label: 'Needs update', dot: 'bg-[#3b4cca]', chip: 'bg-indigo-50 text-indigo-800 ring-indigo-200' },
};

/** Short column names for the topic matrix; full names come from the server. */
export const SHORT: Record<string, string> = {
    script: 'Script',
    video_set: 'Set',
    scenes: 'Scenes',
    video_en: 'Video EN',
    video_kn: 'Video KN',
    notes: 'Notes',
    key_formulas: 'Formulas',
    flashcards: 'Cards',
    examiner_card: 'Examiner',
    tips: 'Tips',
    traps: 'Traps',
    mind_map: 'Map',
    questions: 'Questions',
};

export function StateDot({ state, title, className }: { state: AssetState; title?: string; className?: string }) {
    const s = STATES[state] ?? STATES.missing;
    return (
        <span
            className={cn('inline-block size-3 shrink-0 rounded-full', s.dot, className)}
            title={title ? `${title}: ${s.label}` : s.label}
            role="img"
            aria-label={title ? `${title}: ${s.label}` : s.label}
        />
    );
}

export function StateChip({ state }: { state: AssetState }) {
    const s = STATES[state] ?? STATES.missing;
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-inset',
                s.chip,
            )}
        >
            <StateDot state={state} className="size-2" /> {s.label}
        </span>
    );
}

export function Legend() {
    return (
        <div className="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
            {(Object.keys(STATES) as AssetState[]).map((k) => (
                <span key={k} className="inline-flex items-center gap-1.5">
                    <StateDot state={k} className="size-2.5" /> {STATES[k].label}
                </span>
            ))}
        </div>
    );
}

export function Progress({ value, className }: { value: number; className?: string }) {
    return (
        <div className={cn('flex items-center gap-2', className)}>
            <div
                className="bg-muted h-2 flex-1 overflow-hidden rounded-full"
                role="progressbar"
                aria-valuenow={value}
                aria-valuemin={0}
                aria-valuemax={100}
            >
                <div className="h-full rounded-full bg-[#0e6b73] transition-[width]" style={{ width: `${value}%` }} />
            </div>
            <span className="w-10 text-right text-xs font-semibold tabular-nums">{value}%</span>
        </div>
    );
}

/** All exams or one exam; keeps the rest of the address. */
export function ExamFilter({ exams, exam, base }: { exams: Exam[]; exam: string | null; base: string }) {
    const options = [{ code: null as string | null, name: 'All exams' }, ...exams];
    return (
        <nav aria-label="Exam" className="bg-muted inline-flex flex-wrap rounded-lg p-1 text-sm">
            {options.map((o) => (
                <Link
                    key={o.code ?? 'all'}
                    href={o.code ? `${base}?exam=${o.code}` : base}
                    preserveScroll
                    className={cn(
                        'rounded-md px-3 py-1.5 font-medium transition-colors',
                        exam === o.code ? 'bg-card text-[var(--brand-ink)] shadow-sm' : 'text-muted-foreground hover:text-foreground',
                    )}
                    aria-current={exam === o.code ? 'page' : undefined}
                >
                    {o.name}
                </Link>
            ))}
        </nav>
    );
}

export function SubjectIcon({ name, className }: { name: string; className?: string }) {
    const n = name.toLowerCase();
    const Icon = n.includes('phys')
        ? Atom
        : n.includes('chem')
          ? FlaskConical
          : n.includes('bio') || n.includes('bot') || n.includes('zoo')
            ? Dna
            : n.includes('math')
              ? Sigma
              : BookOpen;
    return <Icon className={className} aria-hidden="true" />;
}

export function Count({ n, label, tone = 'grey' }: { n: number; label: string; tone?: 'grey' | 'orange' | 'indigo' }) {
    if (!n) return null;
    const tones = { grey: 'bg-slate-100 text-slate-700', orange: 'bg-orange-50 text-orange-800', indigo: 'bg-indigo-50 text-indigo-800' };
    return (
        <span className={cn('rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap', tones[tone])}>
            {n} {label}
        </span>
    );
}

export const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;

/** "Chapter 9: Ray optics" when the label is a number, else "Unit 6: Ray optics". */
export const chapterName = (label: string, title: string) => `${/^\d+$/.test(label.trim()) ? `Chapter ${label.trim()}` : label}: ${title}`;

export function Chip({ children, tone = 'grey' }: { children: React.ReactNode; tone?: 'grey' | 'orange' | 'indigo' }) {
    const tones = { grey: 'bg-slate-100 text-slate-700', orange: 'bg-orange-50 text-orange-800', indigo: 'bg-indigo-50 text-indigo-800' };
    return <span className={cn('rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap', tones[tone])}>{children}</span>;
}
