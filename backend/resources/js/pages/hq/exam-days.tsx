import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';

type Day = {
    id: number;
    title: string;
    exam: string;
    state: string;
    starts_at: string;
    join_minutes: number;
    minutes: number;
    started: number;
    submitted: number;
};

const STATE: Record<string, string> = {
    upcoming: 'Upcoming',
    soon: 'Within the hour',
    open: 'Start window open',
    running: 'Running',
    over: 'Over',
    cancelled: 'Cancelled',
};

/** Sprint 14C: HQ → Exam Day. */
export default function ExamDays({ days, exams }: { days: Day[]; exams: { id: number; name: string }[] }) {
    const form = useForm({ exam_id: exams[0]?.id ?? 0, starts_at: '', join_minutes: 30 });
    return (
        <Page
            title="Mayura Exam Day"
            breadcrumbs={[{ title: 'Exam Day', href: '/hq/exam-days' }]}
            description="A full mock once a month at the real exam's time (NEET 2:00 pm, JEE Main 9:00 am IST), on phone, computer or paper. No rank: every student gets a readiness report; colleges see totals. The first Sunday of each month is filled in automatically for three months ahead."
            actions={
                <Button variant="outline" onClick={() => router.post('/hq/exam-days/schedule', {}, { preserveScroll: true })}>
                    Fill the next three months
                </Button>
            }
        >
            <Section title="Days">
                {days.length === 0 ? (
                    <Empty>No Exam Days yet.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className={th}>Exam Day</th>
                                    <th className={th}>Starts (IST)</th>
                                    <th className={th}>Start window</th>
                                    <th className={th}>Started / submitted</th>
                                    <th className={th} />
                                </tr>
                            </thead>
                            <tbody>
                                {days.map((d) => (
                                    <tr key={d.id} className="border-b last:border-0">
                                        <td className={td}>
                                            <div className="font-medium">{d.title}</div>
                                            <Badge variant="outline">{STATE[d.state] ?? d.state}</Badge>
                                        </td>
                                        <td className={td}>{d.starts_at}</td>
                                        <td className={td}>
                                            {d.join_minutes} min · paper {d.minutes} min
                                        </td>
                                        <td className={td}>
                                            {d.started} / {d.submitted}
                                        </td>
                                        <td className={td}>
                                            {d.state === 'upcoming' ? (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => router.post(`/hq/exam-days/${d.id}/cancel`, {}, { preserveScroll: true })}
                                                >
                                                    Cancel
                                                </Button>
                                            ) : null}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>
            <Section title="Add an Exam Day" description="For example, an extra one a week before the real exam.">
                <form
                    className="grid gap-4 sm:grid-cols-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/hq/exam-days', { preserveScroll: true, onSuccess: () => form.reset('starts_at') });
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="exam">Exam</Label>
                        <select
                            id="exam"
                            className="rounded-md border px-3 py-2 text-sm"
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
                    <div className="grid gap-1.5">
                        <Label htmlFor="starts">Starts (India time)</Label>
                        <Input
                            id="starts"
                            type="datetime-local"
                            value={form.data.starts_at}
                            onChange={(e) => form.setData('starts_at', e.target.value)}
                        />
                        {form.errors.starts_at ? <p className="text-destructive text-xs">{form.errors.starts_at}</p> : null}
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="join">Start window (minutes)</Label>
                        <Input
                            id="join"
                            type="number"
                            min={5}
                            max={120}
                            value={form.data.join_minutes}
                            onChange={(e) => form.setData('join_minutes', Number(e.target.value))}
                        />
                    </div>
                    <div className="flex items-end">
                        <Button type="submit" disabled={form.processing}>
                            Add
                        </Button>
                    </div>
                </form>
            </Section>
        </Page>
    );
}
