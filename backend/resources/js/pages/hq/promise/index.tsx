import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

type Rules = { days_per_week: number; weeks: number; free_months: number; cooldown_days: number };
type Claim = {
    id: number;
    student: string;
    exam: string | null;
    readiness_before: number;
    readiness_now: number;
    weeks_on_plan: number;
    review_status: 'pending' | 'done';
    review_note: string | null;
    created_at: string;
    reviewed_at: string | null;
};

/** Sprint 18D: HQ → Improvement promise. */
export default function Promise({ rules, claims }: { rules: Rules; claims: Claim[] }) {
    const form = useForm(rules);
    const fields: [keyof Rules, string][] = [
        ['days_per_week', 'Days a week on plan'],
        ['weeks', 'Weeks in a row'],
        ['free_months', 'Free months'],
        ['cooldown_days', 'Days between claims'],
    ];
    return (
        <Page
            title="Improvement promise"
            breadcrumbs={[{ title: 'Improvement promise', href: '/hq/promise' }]}
            description="A student who follows the plan for the agreed weeks and whose readiness does not rise gets free months straight away, and a mentor reviews their plan with them. Write the review here; the student sees that it is done."
        >
            <Section title="Rules">
                <form
                    className="grid gap-3 sm:grid-cols-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/hq/promise/rules', { preserveScroll: true });
                    }}
                >
                    {fields.map(([k, label]) => (
                        <div key={k}>
                            <Label htmlFor={k}>{label}</Label>
                            <Input id={k} type="number" value={form.data[k]} onChange={(e) => form.setData(k, Number(e.target.value))} />
                        </div>
                    ))}
                    <div className="flex items-end">
                        <Button type="submit" disabled={form.processing}>
                            Save rules
                        </Button>
                    </div>
                </form>
            </Section>
            <Section title={`Claims (${claims.filter((c) => c.review_status === 'pending').length} waiting for a mentor review)`}>
                {claims.length === 0 ? (
                    <Empty>No claims yet.</Empty>
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Student</th>
                                <th className={th}>Exam</th>
                                <th className={th}>Readiness</th>
                                <th className={th}>Weeks on plan</th>
                                <th className={th}>Claimed</th>
                                <th className={th}>Mentor review</th>
                            </tr>
                        </thead>
                        <tbody>
                            {claims.map((c) => (
                                <tr key={c.id}>
                                    <td className={td}>{c.student}</td>
                                    <td className={td}>{c.exam ?? '—'}</td>
                                    <td className={td}>
                                        {c.readiness_before} then {c.readiness_now}
                                    </td>
                                    <td className={td}>{c.weeks_on_plan}</td>
                                    <td className={td}>{new Date(c.created_at).toLocaleDateString()}</td>
                                    <td className={td}>{c.review_status === 'done' ? c.review_note : <Review id={c.id} />}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>
        </Page>
    );
}

function Review({ id }: { id: number }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ note: '' });
    if (!open) {
        return (
            <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
                Write review
            </Button>
        );
    }
    return (
        <form
            className="flex gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/hq/promise/${id}/review`, { preserveScroll: true });
            }}
        >
            <Input
                aria-label="Review note"
                value={form.data.note}
                onChange={(e) => form.setData('note', e.target.value)}
                placeholder="What changes in the plan"
            />
            <Button size="sm" type="submit" disabled={form.processing || form.data.note.length < 3}>
                Save
            </Button>
        </form>
    );
}
