import { Empty, LEVELS, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, useForm } from '@inertiajs/react';

type Item = {
    id: number;
    stem: string;
    level: number;
    level_before: number | null;
    suggested: number | null;
    answers: number;
    p_right: number;
    discrimination: number | null;
    seconds: number | null;
    options: Record<string, number> | null;
    flags: string[];
    held: boolean;
};
type Lesson = {
    id: number;
    title: string | null;
    subject: string | null;
    learners: number;
    completion: number | null;
    checkpoint_right: number | null;
    reports: number;
    score: number | null;
    notes: string[];
};
type Props = {
    rules: { min_answers: number; auto_relevel: number; window_days: number };
    summary: { measured: number; held: number; review: number; relevelled: number; checked: number };
    attention: Item[];
    relevelled: Item[];
    lessons: Lesson[];
    experts: { id: number; name: string | null; phone: string; checked: number }[];
};

const FLAG: Record<string, string> = {
    confusing: 'Stronger students get it wrong more often',
    key_doubt: 'A wrong option draws stronger students more than the key',
    relevel_review: 'Real difficulty is far from its level',
};
const pct = (v: number | null) => (v === null ? '–' : `${Math.round(v * 100)}%`);

/** Sprint 17A: HQ → Question quality. */
export default function Items({ rules, summary, attention, relevelled, lessons, experts }: Props) {
    const form = useForm(rules);
    const expert = useForm({ phone: '', name: '' });

    const table = (rows: Item[], restore: boolean) => (
        <table className="w-full text-sm">
            <thead>
                <tr>
                    <th className={th}>Question</th>
                    <th className={th}>Level</th>
                    <th className={th}>Answers</th>
                    <th className={th}>Right</th>
                    <th className={th}>Separates strong from weak</th>
                    <th className={th}>Options chosen</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((q) => (
                    <tr key={q.id} className="border-b align-top last:border-0">
                        <td className={td}>
                            <Link href={`/review/questions/${q.id}`} className="hover:underline">
                                {q.stem}
                            </Link>
                            <div className="mt-1 flex flex-wrap gap-1">
                                {q.held ? <Badge variant="destructive">Held for HQ</Badge> : null}
                                {q.flags.map((f) => (
                                    <Badge key={f} variant="outline">
                                        {FLAG[f] ?? f}
                                    </Badge>
                                ))}
                            </div>
                        </td>
                        <td className={td}>
                            {LEVELS[q.level]}
                            {q.level_before ? <div className="text-muted-foreground text-xs">was {LEVELS[q.level_before]}</div> : null}
                            {q.suggested && q.suggested !== q.level ? (
                                <div className="text-xs text-amber-700">plays like {LEVELS[q.suggested]}</div>
                            ) : null}
                            {restore && q.level_before ? (
                                <button
                                    type="button"
                                    className="text-xs underline"
                                    onClick={() => router.post(`/hq/items/${q.id}/restore`, {}, { preserveScroll: true })}
                                >
                                    Put back
                                </button>
                            ) : null}
                        </td>
                        <td className={td}>{q.answers}</td>
                        <td className={td}>{pct(q.p_right)}</td>
                        <td className={td}>{q.discrimination === null ? '–' : q.discrimination.toFixed(2)}</td>
                        <td className={td}>
                            {q.options
                                ? Object.entries(q.options)
                                      .map(([k, v]) => `${k} ${pct(v)}`)
                                      .join(' · ')
                                : '–'}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );

    return (
        <Page
            title="Question quality"
            breadcrumbs={[{ title: 'Question quality', href: '/hq/items' }]}
            description="How each question and lesson really works for students, every night at 2:40 am. Questions one level off are moved; questions that confuse stronger students are held for you; lessons get a quality score. Expert learners check content by using the student app."
            actions={
                <Button variant="outline" onClick={() => router.post('/hq/items/run', {}, { preserveScroll: true })}>
                    Analyse now
                </Button>
            }
        >
            <div className="grid gap-3 sm:grid-cols-5">
                {[
                    ['Questions measured', summary.measured],
                    ['Held for HQ', summary.held],
                    ['Level to decide', summary.review],
                    ['Re-levelled', summary.relevelled],
                    ['Marked "Looks right"', summary.checked],
                ].map(([label, value]) => (
                    <div key={label} className="rounded-xl border p-4">
                        <div className="text-2xl font-semibold">{value}</div>
                        <div className="text-muted-foreground text-sm">{label}</div>
                    </div>
                ))}
            </div>

            <Section title="Needs your attention" description="Fix the question (or its key), then approve it again from the review queue.">
                {attention.length ? table(attention, false) : <Empty>Nothing needs attention.</Empty>}
            </Section>

            <Section
                title="Re-levelled"
                description="Their real difficulty was one level away from where they were set. Put one back if it was moved wrongly."
            >
                {relevelled.length ? table(relevelled, true) : <Empty>No question has been re-levelled yet.</Empty>}
            </Section>

            <Section
                title="Lesson quality"
                description="From at least 10 learners: finishing the lesson, “now you try” answers and open reports. Lowest first."
            >
                {lessons.length === 0 ? (
                    <Empty>No lesson has enough learners yet.</Empty>
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Lesson</th>
                                <th className={th}>Learners</th>
                                <th className={th}>Finish</th>
                                <th className={th}>“Now you try” right</th>
                                <th className={th}>Reports</th>
                                <th className={th}>Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            {lessons.map((l) => (
                                <tr key={l.id} className="border-b align-top last:border-0">
                                    <td className={td}>
                                        {l.title}
                                        <div className="text-muted-foreground text-xs">{l.subject}</div>
                                        {l.notes.map((n) => (
                                            <div key={n} className="text-xs text-amber-700">
                                                {n}
                                            </div>
                                        ))}
                                    </td>
                                    <td className={td}>{l.learners}</td>
                                    <td className={td}>{pct(l.completion)}</td>
                                    <td className={td}>{pct(l.checkpoint_right)}</td>
                                    <td className={td}>{l.reports}</td>
                                    <td className={td}>{l.score ?? '–'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>

            <Section
                title="Expert learners"
                description="Experts sign in to the student app with their mobile number. They see every chapter, their reports come first and hide an item at once, they can mark items “Looks right”, and their answers never count in student numbers."
            >
                <form
                    className="mb-4 flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        expert.post('/hq/items/experts', { preserveScroll: true, onSuccess: () => expert.reset() });
                    }}
                >
                    <div>
                        <Label htmlFor="ephone">Mobile number</Label>
                        <Input
                            id="ephone"
                            value={expert.data.phone}
                            onChange={(e) => expert.setData('phone', e.target.value)}
                            placeholder="+91 98…"
                        />
                    </div>
                    <div>
                        <Label htmlFor="ename">Name</Label>
                        <Input id="ename" value={expert.data.name} onChange={(e) => expert.setData('name', e.target.value)} />
                    </div>
                    <Button type="submit" disabled={expert.processing}>
                        Add expert learner
                    </Button>
                </form>
                {experts.length === 0 ? (
                    <Empty>No expert learners yet.</Empty>
                ) : (
                    <ul className="space-y-2 text-sm">
                        {experts.map((x) => (
                            <li key={x.id} className="flex items-center justify-between rounded-lg border p-2">
                                <span>
                                    {x.name ?? 'Expert'} · {x.phone} · {x.checked} marked “Looks right”
                                </span>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => router.delete(`/hq/items/experts/${x.id}`, { preserveScroll: true })}
                                >
                                    Remove
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </Section>

            <Section title="Rules">
                <form
                    className="grid gap-4 sm:grid-cols-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/hq/items/rules', { preserveScroll: true });
                    }}
                >
                    <div>
                        <Label htmlFor="min">Answers needed before judging a question</Label>
                        <Input
                            id="min"
                            type="number"
                            value={form.data.min_answers}
                            onChange={(e) => form.setData('min_answers', Number(e.target.value))}
                        />
                    </div>
                    <div>
                        <Label htmlFor="win">Look back (days)</Label>
                        <Input
                            id="win"
                            type="number"
                            value={form.data.window_days}
                            onChange={(e) => form.setData('window_days', Number(e.target.value))}
                        />
                    </div>
                    <label className="flex items-center gap-2 self-end pb-2 text-sm">
                        <input
                            type="checkbox"
                            checked={!!form.data.auto_relevel}
                            onChange={(e) => form.setData('auto_relevel', e.target.checked ? 1 : 0)}
                        />
                        Move questions that are one level off
                    </label>
                    <div className="sm:col-span-3">
                        <Button type="submit" disabled={form.processing}>
                            Save rules
                        </Button>
                    </div>
                </form>
            </Section>
        </Page>
    );
}
