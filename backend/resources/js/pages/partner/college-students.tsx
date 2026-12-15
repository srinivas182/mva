import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { router, useForm } from '@inertiajs/react';

type Row = {
    id: number;
    name: string;
    class: string | null;
    phone: string | null;
    status: string;
    source: string;
    joined: boolean;
    covered: boolean;
};
type Props = {
    code: string;
    sponsor: { name: string; course: string; year: string; to: string; waiting: number } | null;
    students: Row[];
    counts: { confirmed: number; pending: number; joined: number };
};

export default function CollegeStudents({ code, sponsor, students, counts }: Props) {
    const form = useForm({ lines: '' });
    const act = (id: number, what: 'confirm' | 'remove') => router.post(`/partner/college-students/${id}/${what}`, {}, { preserveScroll: true });
    const pending = students.filter((s) => s.status === 'pending');
    const confirmed = students.filter((s) => s.status === 'confirmed');
    return (
        <Page
            title="College students"
            breadcrumbs={[{ title: 'College students', href: '/partner/college-students' }]}
            description="Confirm who studies at your college. When a sponsor pays for your college, every confirmed student learns free for the year."
        >
            {sponsor ? (
                <div className="rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm">
                    <b>{sponsor.name}</b> sponsors {sponsor.course} for your students, {sponsor.year}, until {sponsor.to}.
                    {sponsor.waiting ? ` ${sponsor.waiting} confirmed students are waiting for the sponsor to add places.` : ''}
                </div>
            ) : (
                <p className="text-muted-foreground text-sm">No sponsor for your college yet. Confirmed students are ready the day one starts.</p>
            )}
            <Section
                title="Add your students"
                description="One student per line: name, class (11 or 12), mobile number. You can paste from a spreadsheet. Students on this list are confirmed straight away."
            >
                <textarea
                    className="border-input bg-background min-h-36 w-full rounded-md border p-3 font-mono text-sm"
                    placeholder={'Asha Kumari, 12, 9811111111\nRavi Teja, 11, 9822222222'}
                    value={form.data.lines}
                    onChange={(e) => form.setData('lines', e.target.value)}
                    aria-label="Student list"
                />
                <div>
                    <Button
                        disabled={form.processing || !form.data.lines.trim()}
                        onClick={() => form.post('/partner/college-students', { preserveScroll: true, onSuccess: () => form.reset() })}
                    >
                        Confirm these students
                    </Button>
                </div>
                <p className="text-sm">
                    Or share your college code <b className="font-mono">{code}</b>: students type it in the app under “Have a code?”, and you approve
                    them below.
                </p>
            </Section>
            <Section title={`Waiting for you to confirm (${counts.pending})`}>
                {pending.length === 0 ? (
                    <Empty>No one is waiting.</Empty>
                ) : (
                    pending.map((s) => (
                        <div key={s.id} className="flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm">
                            <span className="font-medium">{s.name}</span>
                            <span className="text-muted-foreground">{s.phone}</span>
                            <span className="ml-auto flex gap-2">
                                <Button size="sm" onClick={() => act(s.id, 'confirm')}>
                                    Studies here
                                </Button>
                                <Button size="sm" variant="ghost" onClick={() => act(s.id, 'remove')}>
                                    Not our student
                                </Button>
                            </span>
                        </div>
                    ))
                )}
            </Section>
            <Section title={`Confirmed (${counts.confirmed}, ${counts.joined} on MVA)`}>
                {confirmed.length === 0 ? (
                    <Empty>No students confirmed yet.</Empty>
                ) : (
                    <div className="grid gap-1">
                        {confirmed.map((s) => (
                            <div key={s.id} className="flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm">
                                <span className="font-medium">{s.name}</span>
                                {s.class ? <span className="text-muted-foreground">Class {s.class}</span> : null}
                                <span className="text-muted-foreground">{s.phone}</span>
                                {s.covered ? (
                                    <Badge>Sponsored</Badge>
                                ) : s.joined ? (
                                    <Badge variant="outline">On MVA</Badge>
                                ) : (
                                    <Badge variant="outline">Not signed in yet</Badge>
                                )}
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    className="ml-auto"
                                    onClick={() => window.confirm(`Remove ${s.name}? If sponsored, their plan stops.`) && act(s.id, 'remove')}
                                >
                                    Remove
                                </Button>
                            </div>
                        ))}
                    </div>
                )}
            </Section>
        </Page>
    );
}
