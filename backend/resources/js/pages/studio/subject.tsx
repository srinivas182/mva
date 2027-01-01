import { Page } from '@/components/content/ui';
import { Count, ExamFilter, plural, Progress, SubjectIcon, type Exam } from '@/components/studio/ui';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useMemo, useState } from 'react';

type Chapter = {
    key: string;
    unit_id: number;
    label: string;
    title: string;
    section: string | null;
    class: number | null;
    exams: { unit_id: number; code: string; name: string }[];
    topics: number;
    progress: number;
    feedback: number;
    changes: number;
    needs_update: number;
    missing_kannada: number;
    low_visual: number;
};
type Group = { class: number | null; label: string; chapters: Chapter[] };
type Props = { subject: { name: string; slug: string }; groups: Group[]; exams: Exam[]; exam: string | null };

const FILTERS = {
    all: { label: 'All chapters', test: () => true },
    attention: { label: 'Needs attention', test: (c: Chapter) => c.feedback > 0 || c.changes > 0 || c.needs_update > 0 },
    update: { label: 'Needs update', test: (c: Chapter) => c.needs_update > 0 },
    feedback: { label: 'Has feedback', test: (c: Chapter) => c.feedback > 0 },
    kannada: { label: 'Kannada video missing', test: (c: Chapter) => c.missing_kannada > 0 },
    visual: { label: 'Visual score below 9', test: (c: Chapter) => c.low_visual > 0 },
    done: { label: 'Complete', test: (c: Chapter) => c.progress === 100 },
} as const;
type FilterKey = keyof typeof FILTERS;

/** Sprint 28A: one subject — chapters grouped by class, with progress and what needs attention. */
export default function StudioSubject({ subject, groups, exams, exam }: Props) {
    const [query, setQuery] = useState('');
    const [filter, setFilter] = useState<FilterKey>('all');
    const q = exam ? `?exam=${exam}` : '';
    const shown = useMemo(
        () =>
            groups
                .map((g) => ({
                    ...g,
                    chapters: g.chapters.filter(
                        (c) => FILTERS[filter].test(c) && (query === '' || `${c.label} ${c.title}`.toLowerCase().includes(query.toLowerCase())),
                    ),
                }))
                .filter((g) => g.chapters.length > 0),
        [groups, filter, query],
    );
    const total = groups.reduce((n, g) => n + g.chapters.length, 0);

    return (
        <Page
            title={subject.name}
            breadcrumbs={[
                { title: 'Content Studio', href: `/studio${q}` },
                { title: subject.name, href: `/studio/${subject.slug}${q}` },
            ]}
            description={`${plural(total, 'chapter')}. Open a chapter to see every topic and what each one still needs.`}
            actions={<ExamFilter exams={exams} exam={exam} base={`/studio/${subject.slug}`} />}
        >
            <div className="flex flex-wrap items-center gap-3">
                <div className="relative w-full max-w-xs">
                    <Search className="text-muted-foreground pointer-events-none absolute top-2.5 left-3 size-4" aria-hidden="true" />
                    <Input
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="Search chapters"
                        className="pl-9"
                        aria-label="Search chapters"
                    />
                </div>
                <div className="flex flex-wrap gap-1.5" role="group" aria-label="Show">
                    {(Object.keys(FILTERS) as FilterKey[]).map((k) => (
                        <button
                            key={k}
                            type="button"
                            onClick={() => setFilter(k)}
                            aria-pressed={filter === k}
                            className={cn(
                                'rounded-full border px-3 py-1 text-xs font-semibold transition-colors',
                                filter === k ? 'border-[#0e6b73] bg-[#0e6b73] text-white' : 'bg-card hover:border-[#0e6b73]',
                            )}
                        >
                            {FILTERS[k].label}
                        </button>
                    ))}
                </div>
            </div>

            {shown.length === 0 && (
                <p className="text-muted-foreground rounded-xl border border-dashed p-8 text-center text-sm">
                    No chapters match. Try another filter.
                </p>
            )}

            {shown.map((g) => (
                <section key={g.label} aria-labelledby={`class-${g.class ?? 'none'}`} className="space-y-3">
                    <h2 id={`class-${g.class ?? 'none'}`} className="flex items-baseline gap-2 text-lg font-bold text-[var(--brand-ink)]">
                        {g.label}
                        <span className="text-muted-foreground text-sm font-normal">{plural(g.chapters.length, 'chapter')}</span>
                    </h2>
                    {g.class === null && (
                        <p className="text-muted-foreground -mt-1 text-sm">
                            The class is read from the NCERT book tagged on a chapter's questions. Until then, HQ can set it on the chapter page.
                        </p>
                    )}
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {g.chapters.map((c) => (
                            <Link
                                key={c.key}
                                href={`/studio/chapters/${c.unit_id}`}
                                className="group bg-card flex flex-col gap-3 rounded-xl border p-4 transition-shadow hover:shadow-md focus-visible:ring-2 focus-visible:ring-[#0e6b73] focus-visible:outline-none"
                            >
                                <div className="flex items-start gap-3">
                                    <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-[#0e6b73]/10 text-sm font-bold text-[#0e6b73]">
                                        {c.label.replace(/^unit\s*/i, '') || <SubjectIcon name={subject.name} className="size-4" />}
                                    </span>
                                    <div className="min-w-0">
                                        <div className="leading-snug font-semibold text-[var(--brand-ink)] group-hover:underline">{c.title}</div>
                                        <div className="text-muted-foreground mt-0.5 text-xs">
                                            {plural(c.topics, 'topic')}
                                            {c.section ? `, ${c.section}` : ''}
                                        </div>
                                    </div>
                                </div>
                                <Progress value={c.progress} />
                                <div className="flex flex-wrap items-center gap-1.5">
                                    {c.exams.map((e) => (
                                        <span key={e.unit_id} className="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-700">
                                            {e.name}
                                        </span>
                                    ))}
                                    <Count n={c.feedback} label="feedback" tone="orange" />
                                    <Count n={c.changes} label="to fix" tone="orange" />
                                    <Count n={c.needs_update} label="need update" tone="indigo" />
                                </div>
                            </Link>
                        ))}
                    </div>
                </section>
            ))}
        </Page>
    );
}
