import { Empty, LEVELS, Page, Section, StatusBadge, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';

type Summary = {
    sent: number;
    approved: number;
    live: number;
    waiting: number;
    sent_back: number;
    rejected: number;
    students: number;
    answers: number;
    right_percent: number | null;
    reports_open: number;
    reports_fixed: number;
    honorarium_owed: number;
    honorarium_paid: number;
};
type Row = {
    id: number;
    question_id: number;
    stem: string;
    level: number | null;
    status: string;
    hidden: boolean;
    answers: number;
    right_percent: number | null;
    reports: Record<string, number>;
    signals: { kind: string; text: string }[];
};

const rupees = (n: number) => `₹${n.toLocaleString('en-IN')}`;

export default function ContributeMe({
    summary,
    questions,
    profile,
}: {
    summary: Summary;
    questions: Row[];
    profile: { credit_name: string | null; public_credit: boolean };
}) {
    const form = useForm({ credit_name: profile.credit_name ?? '', public_credit: profile.public_credit });

    return (
        <Page
            title="My contributions"
            breadcrumbs={[
                { title: 'Contribute', href: '/contribute' },
                { title: 'My contributions', href: '/contribute/me' },
            ]}
            description="How students are doing on your questions, what they reported and what was fixed. Totals only: never a student's name or marks."
        >
            <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                {[
                    ['Approved', summary.approved],
                    ['Waiting for HQ', summary.waiting],
                    ['Sent back', summary.sent_back],
                    ['Students who answered', summary.students],
                    ['Answered right', summary.right_percent === null ? '—' : `${summary.right_percent}%`],
                    ['Reports fixed', `${summary.reports_fixed} of ${summary.reports_fixed + summary.reports_open}`],
                ].map(([label, n]) => (
                    <div key={String(label)} className="rounded-xl border p-4">
                        <div className="text-2xl font-bold text-[var(--brand-ink)]">{n}</div>
                        <div className="text-muted-foreground text-xs">{label}</div>
                    </div>
                ))}
            </div>
            {summary.honorarium_owed + summary.honorarium_paid > 0 ? (
                <p className="text-sm">
                    Honorarium: {rupees(summary.honorarium_owed)} to be paid, {rupees(summary.honorarium_paid)} paid.
                </p>
            ) : null}

            <Section title="Your questions" description="Signals come from at least 30 answers. They are hints for you to look at, not a mark.">
                {questions.length === 0 ? (
                    <Empty>Once HQ approves your questions they appear here.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className={th}>Question</th>
                                    <th className={th}>Level</th>
                                    <th className={th}>Answers</th>
                                    <th className={th}>Right</th>
                                    <th className={th}>Reports</th>
                                </tr>
                            </thead>
                            <tbody>
                                {questions.map((q) => (
                                    <tr key={q.id} className="border-b last:border-0">
                                        <td className={td}>
                                            <div className="line-clamp-2 max-w-xl">{q.stem}</div>
                                            <div className="mt-1 flex flex-wrap gap-1">
                                                <StatusBadge status={q.status} />
                                                {q.hidden ? <Badge variant="destructive">Hidden after reports</Badge> : null}
                                                {q.signals.map((s) => (
                                                    <Badge key={s.kind} variant="outline">
                                                        {s.text}
                                                    </Badge>
                                                ))}
                                            </div>
                                        </td>
                                        <td className={td}>{q.level ? LEVELS[q.level] : '—'}</td>
                                        <td className={td}>{q.answers}</td>
                                        <td className={td}>{q.right_percent === null ? '—' : `${q.right_percent}%`}</td>
                                        <td className={td}>
                                            {Object.keys(q.reports).length === 0
                                                ? '—'
                                                : Object.entries(q.reports)
                                                      .map(([s, n]) => `${n} ${s}`)
                                                      .join(', ')}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>

            <Section
                title="Credit"
                description="How your name appears to HQ and experts. If you choose, students also see it under the solution of your questions."
            >
                <form
                    className="grid gap-4 sm:max-w-lg"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/contribute/me', { preserveScroll: true });
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="credit">Credit name</Label>
                        <Input
                            id="credit"
                            value={form.data.credit_name}
                            onChange={(e) => form.setData('credit_name', e.target.value)}
                            placeholder="e.g. R. Lakshmi, Tumakuru"
                        />
                        {form.errors.credit_name ? <p className="text-destructive text-xs">{form.errors.credit_name}</p> : null}
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.public_credit}
                            onChange={(e) => form.setData('public_credit', e.target.checked)}
                        />
                        Show my credit to students
                    </label>
                    <Button type="submit" className="w-fit" disabled={form.processing}>
                        Save
                    </Button>
                </form>
            </Section>
        </Page>
    );
}
