import { Empty, Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';

type Props = {
    caseload: number;
    mentors: { id: number; name: string; students: number }[];
    students: { id: number; name: string; mentor_id: number | null }[];
};

export default function PartnerMentors({ caseload, mentors, students }: Props) {
    const without = students.filter((s) => !s.mentor_id).length;
    return (
        <Page
            title="Mentors"
            breadcrumbs={[{ title: 'Mentors', href: '/partner/mentors' }]}
            description={`Each mentor looks after up to ${caseload} students from your batches. Mentors see learning only; their notes and check-ins stay with mentors. Add mentors under Team.`}
        >
            <Section title="Mentors">
                {mentors.length === 0 ? (
                    <Empty>No mentors yet. Add one under Team (a lecturer can also be a mentor).</Empty>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        {mentors.map((m) => (
                            <span key={m.id} className="rounded-xl border px-3 py-2 text-sm">
                                <b>{m.name}</b> · {m.students} of {caseload}
                            </span>
                        ))}
                    </div>
                )}
                {without && mentors.length ? (
                    <div>
                        <Button onClick={() => router.post('/partner/mentors/share-out', {}, { preserveScroll: true })}>
                            Give the {without} students without a mentor one
                        </Button>
                    </div>
                ) : null}
            </Section>
            <Section title="Students in your batches" description="Only students who agreed to join a batch.">
                {students.length === 0 ? (
                    <Empty>No students have joined a batch yet.</Empty>
                ) : (
                    <div className="grid gap-1">
                        {students.map((s) => (
                            <div key={s.id} className="flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm">
                                <span className="min-w-40 font-medium">{s.name}</span>
                                <select
                                    className="border-input bg-background h-8 rounded-md border px-2 text-sm"
                                    aria-label={`Mentor for ${s.name}`}
                                    value={s.mentor_id ?? ''}
                                    onChange={(e) =>
                                        router.post(
                                            '/partner/mentors/assign',
                                            { student_id: s.id, mentor_id: e.target.value ? Number(e.target.value) : null },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <option value="">No mentor</option>
                                    {mentors.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        ))}
                    </div>
                )}
            </Section>
        </Page>
    );
}
