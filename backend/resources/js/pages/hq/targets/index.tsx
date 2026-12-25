import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';

type Target = {
    id: number;
    exam_id: number;
    exam: string | null;
    name: string;
    category: string;
    closing_score: number;
    year: number;
    source_url: string;
    active: boolean;
};

/** Sprint 17B: HQ → Dream-college goals. */
export default function Targets({ exams, targets }: { exams: { id: number; name: string }[]; targets: Target[] }) {
    const form = useForm({
        exam_id: exams[0]?.id ?? 0,
        name: '',
        category: 'General',
        closing_score: 0,
        year: new Date().getFullYear() - 1,
        source_url: '',
    });

    return (
        <Page
            title="Dream-college goals"
            breadcrumbs={[{ title: 'Dream-college goals', href: '/hq/targets' }]}
            description="Last year's official closing scores. A student picks a goal, and their readiness shows how far they are in plain words, with the chapters worth the most marks. Use only official numbers (KEA, MCC, JoSAA or the exam body) and paste the page."
        >
            <Section title="Add a goal">
                <form
                    className="grid gap-3 sm:grid-cols-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/hq/targets', { preserveScroll: true, onSuccess: () => form.reset('name', 'closing_score', 'source_url') });
                    }}
                >
                    <div>
                        <Label htmlFor="exam">Exam</Label>
                        <select
                            id="exam"
                            className="h-9 w-full rounded-md border px-2 text-sm"
                            value={form.data.exam_id}
                            onChange={(e) => form.setData('exam_id', Number(e.target.value))}
                        >
                            {exams.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.name}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="sm:col-span-2">
                        <Label htmlFor="name">Seat</Label>
                        <Input
                            id="name"
                            placeholder="Govt MBBS, Karnataka state quota"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                        />
                    </div>
                    <div>
                        <Label htmlFor="cat">Category</Label>
                        <Input id="cat" value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} />
                    </div>
                    <div>
                        <Label htmlFor="score">Closing score</Label>
                        <Input
                            id="score"
                            type="number"
                            value={form.data.closing_score || ''}
                            onChange={(e) => form.setData('closing_score', Number(e.target.value))}
                        />
                    </div>
                    <div>
                        <Label htmlFor="year">Year</Label>
                        <Input id="year" type="number" value={form.data.year} onChange={(e) => form.setData('year', Number(e.target.value))} />
                    </div>
                    <div className="sm:col-span-3">
                        <Label htmlFor="src">Official page</Label>
                        <Input
                            id="src"
                            placeholder="https://cetonline.karnataka.gov.in/…"
                            value={form.data.source_url}
                            onChange={(e) => form.setData('source_url', e.target.value)}
                        />
                    </div>
                    {Object.values(form.errors)[0] ? <p className="text-destructive text-sm sm:col-span-3">{Object.values(form.errors)[0]}</p> : null}
                    <div className="sm:col-span-3">
                        <Button type="submit" disabled={form.processing}>
                            Add goal
                        </Button>
                    </div>
                </form>
            </Section>
            <Section title="Goals">
                {targets.length === 0 ? (
                    <Empty>No goals yet. Students see their readiness and score range without one.</Empty>
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Seat</th>
                                <th className={th}>Exam</th>
                                <th className={th}>Category</th>
                                <th className={th}>Closing score</th>
                                <th className={th}>Shown to students</th>
                            </tr>
                        </thead>
                        <tbody>
                            {targets.map((t) => (
                                <tr key={t.id} className="border-b last:border-0">
                                    <td className={td}>
                                        {t.name}
                                        <a
                                            href={t.source_url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="text-muted-foreground block text-xs underline"
                                        >
                                            Official page
                                        </a>
                                    </td>
                                    <td className={td}>{t.exam}</td>
                                    <td className={td}>{t.category}</td>
                                    <td className={td}>
                                        {t.closing_score} ({t.year})
                                    </td>
                                    <td className={td}>
                                        <input
                                            type="checkbox"
                                            aria-label={`Show ${t.name}`}
                                            checked={t.active}
                                            onChange={(e) =>
                                                router.put(`/hq/targets/${t.id}`, { ...t, active: e.target.checked }, { preserveScroll: true })
                                            }
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>
        </Page>
    );
}
