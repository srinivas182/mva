import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { router } from '@inertiajs/react';

type Week = { week: string; active: number; four_plus_pct: number; median_minutes: number; median_minutes_active: number };
type Report = {
    students: number;
    weeks: Week[];
    latest: Week | null;
    ladder: { level: number; answers: number; accuracy: number; health: 'few' | 'easy' | 'hard' | 'ok' }[];
    mastery: { chapters: number; in_progress: number; reached_strong: number; reached_pct: number | null; students: number; sampled: boolean };
    readiness: { week: string; papers: number; avg_pct: number | null }[];
    comeback: { spells: number; back_within_week_pct: number | null; median_days: number | null };
    habits: {
        tips_sent: number;
        tips_read_pct: number | null;
        days_a_week_readers: number | null;
        days_a_week_others: number | null;
        checkin_pct: number | null;
    };
    alerts: number;
    period: { from: string; to: string };
};
type Option = { id: number; name: string };
type Filters = { exam?: string; partner?: number; sponsor?: number; cohort?: string; weeks?: number };

const HEALTH: Record<string, string> = { ok: 'Healthy', easy: 'Too easy', hard: 'Too hard', few: 'Too few answers' };
const hours = (m: number) => (m >= 60 ? `${Math.floor(m / 60)} h ${m % 60} m` : `${m} m`);

function Stat({ label, value, note }: { label: string; value: string; note?: string }) {
    return (
        <div className="rounded-lg border p-4">
            <div className="text-muted-foreground text-sm">{label}</div>
            <div className="mt-1 text-2xl font-semibold">{value}</div>
            {note ? <div className="text-muted-foreground mt-1 text-xs">{note}</div> : null}
        </div>
    );
}

function Bars({ rows, value, label, max }: { rows: { key: string; v: number | null }[]; value: (v: number) => string; label: string; max?: number }) {
    const top = max ?? Math.max(1, ...rows.map((r) => r.v ?? 0));
    return (
        <div role="img" aria-label={label} className="flex h-40 items-end gap-2">
            {rows.map((r) => (
                <div key={r.key} className="flex flex-1 flex-col items-center gap-1">
                    <span className="text-xs">{r.v === null ? '–' : value(r.v)}</span>
                    <div className="bg-primary/80 w-full rounded-t" style={{ height: `${Math.max(2, (100 * (r.v ?? 0)) / top)}%` }} />
                    <span className="text-muted-foreground text-xs">{r.key}</span>
                </div>
            ))}
        </div>
    );
}

/** Sprint 15B: HQ → Outcomes. */
export default function Outcomes({
    report,
    filters,
    options,
}: {
    report: Report;
    filters: Filters;
    options: { colleges: Option[]; sponsors: Option[]; cohorts: string[] };
}) {
    const set = (k: keyof Filters, v: string) =>
        router.get('/hq/outcomes', { ...filters, [k]: v || undefined }, { preserveState: true, preserveScroll: true });
    const select = 'border-input bg-background h-9 rounded-md border px-2 text-sm';
    const l = report.latest;
    const m = report.mastery;
    const h = report.habits;

    return (
        <Page
            title="Outcomes"
            breadcrumbs={[{ title: 'Outcomes', href: '/hq/outcomes' }]}
            description="Is MVA working for students? Time on task comes first: in the Mindspark evaluations in India, learning gains followed time on the platform. Groups only, never a ranking; from wellbeing, only whether students check in."
        >
            <div className="flex flex-wrap gap-2">
                <select aria-label="Exam" className={select} value={filters.exam ?? ''} onChange={(e) => set('exam', e.target.value)}>
                    <option value="">All exams</option>
                    <option value="neet">NEET</option>
                    <option value="jee">JEE</option>
                </select>
                <select aria-label="College" className={select} value={filters.partner ?? ''} onChange={(e) => set('partner', e.target.value)}>
                    <option value="">All colleges</option>
                    {options.colleges.map((o) => (
                        <option key={o.id} value={o.id}>
                            {o.name}
                        </option>
                    ))}
                </select>
                <select aria-label="Sponsor" className={select} value={filters.sponsor ?? ''} onChange={(e) => set('sponsor', e.target.value)}>
                    <option value="">All sponsors</option>
                    {options.sponsors.map((o) => (
                        <option key={o.id} value={o.id}>
                            {o.name}
                        </option>
                    ))}
                </select>
                <select aria-label="Joined in" className={select} value={filters.cohort ?? ''} onChange={(e) => set('cohort', e.target.value)}>
                    <option value="">Joined any month</option>
                    {options.cohorts.map((c) => (
                        <option key={c} value={c}>
                            Joined {c}
                        </option>
                    ))}
                </select>
                <select aria-label="Period" className={select} value={filters.weeks ?? 8} onChange={(e) => set('weeks', e.target.value)}>
                    {[4, 8, 12, 26].map((w) => (
                        <option key={w} value={w}>
                            Last {w} weeks
                        </option>
                    ))}
                </select>
            </div>

            {report.students === 0 ? (
                <Empty>No students match these filters yet.</Empty>
            ) : (
                <>
                    <Section title="This week" description={`${report.students} students, ${report.period.from} to ${report.period.to}.`}>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <Stat label="Studied this week" value={`${l?.active ?? 0}`} note={`of ${report.students} students`} />
                            <Stat label="Studied on 4+ days" value={`${l?.four_plus_pct ?? 0}%`} />
                            <Stat
                                label="Median time this week"
                                value={hours(l?.median_minutes ?? 0)}
                                note={`${hours(l?.median_minutes_active ?? 0)} among those who studied`}
                            />
                            <Stat label="Early warnings open" value={`${report.alerts}`} note="Mentors and lecturers are told each day" />
                        </div>
                    </Section>

                    <Section
                        title="Time on task, week by week"
                        description="Median minutes per student (everyone counted, including those who did not study)."
                    >
                        <Bars label="Median minutes per week" rows={report.weeks.map((w) => ({ key: w.week, v: w.median_minutes }))} value={hours} />
                    </Section>

                    <Section title="Studying on 4 or more days">
                        <Bars
                            label="Students studying on 4 or more days"
                            rows={report.weeks.map((w) => ({ key: w.week, v: w.four_plus_pct }))}
                            value={(v) => `${v}%`}
                            max={100}
                        />
                    </Section>

                    <Section
                        title="Chapters reaching strong"
                        description={`Chapters practised in the period that were not yet strong at its start${m.sampled ? `; worked out for a fixed sample of ${m.students} students` : ''}.`}
                    >
                        <div className="grid gap-3 sm:grid-cols-3">
                            <Stat label="Chapters in progress" value={`${m.in_progress}`} />
                            <Stat label="Reached strong" value={`${m.reached_strong}`} />
                            <Stat label="Share reaching strong" value={m.reached_pct === null ? '–' : `${m.reached_pct}%`} />
                        </div>
                    </Section>

                    <Section
                        title="Ladder health"
                        description="Accuracy at each level in practice. Healthy is roughly 55–85%: harder levels should still feel winnable."
                    >
                        {report.ladder.length === 0 ? (
                            <Empty>No practice in this period.</Empty>
                        ) : (
                            <table className="w-full text-sm">
                                <thead>
                                    <tr>
                                        <th className={th}>Level</th>
                                        <th className={th}>Answers</th>
                                        <th className={th}>Accuracy</th>
                                        <th className={th} />
                                    </tr>
                                </thead>
                                <tbody>
                                    {report.ladder.map((r) => (
                                        <tr key={r.level} className="border-b last:border-0">
                                            <td className={td}>L{r.level}</td>
                                            <td className={td}>{r.answers}</td>
                                            <td className={td}>{r.accuracy}%</td>
                                            <td className={td}>
                                                <Badge variant={r.health === 'ok' ? 'default' : 'secondary'}>{HEALTH[r.health]}</Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </Section>

                    <Section title="Readiness" description="Average mock and mini-mock score, percent of full marks.">
                        <Bars
                            label="Average mock score"
                            rows={report.readiness.map((w) => ({ key: w.week, v: w.avg_pct }))}
                            value={(v) => `${v}%`}
                            max={100}
                        />
                    </Section>

                    <Section title="Coming back and habits">
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <Stat
                                label="Back within a week"
                                value={report.comeback.back_within_week_pct === null ? '–' : `${report.comeback.back_within_week_pct}%`}
                                note={`${report.comeback.spells} quiet spells of 3+ days${report.comeback.median_days ? `; median ${report.comeback.median_days} days` : ''}`}
                            />
                            <Stat label="Tips opened" value={h.tips_read_pct === null ? '–' : `${h.tips_read_pct}%`} note={`${h.tips_sent} tips`} />
                            <Stat
                                label="Days a week: tip readers vs others"
                                value={`${h.days_a_week_readers ?? '–'} vs ${h.days_a_week_others ?? '–'}`}
                                note="Students who open at least half their tips"
                            />
                            <Stat
                                label="Checked in on wellbeing"
                                value={h.checkin_pct === null ? '–' : `${h.checkin_pct}%`}
                                note="Whether, never what"
                            />
                        </div>
                    </Section>
                </>
            )}
        </Page>
    );
}
