import { Empty, Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Props = {
    on: boolean;
    caseload: number;
    link: { name: string; url: string } | null;
    mentors: {
        id: number;
        name: string;
        email: string;
        students: number;
        alumni: { district: string; now_studying: string; exam: string; exam_year: number; verified: boolean; active: boolean } | null;
    }[];
    requests: { id: number; name: string; exam: string | null; state: string | null; at: string }[];
};

export default function HqMentors({ on, caseload, link, mentors, requests }: Props) {
    const form = useForm({
        name: '',
        email: '',
        alumni: false as boolean,
        district: '',
        now_studying: '',
        exam: 'neet',
        exam_year: new Date().getFullYear() - 1,
        story: '',
    });
    const [pick, setPick] = useState<Record<number, number>>({});
    const free = mentors.filter((m) => m.students < caseload);
    return (
        <Page
            title="MVA mentors"
            breadcrumbs={[{ title: 'MVA mentors', href: '/hq/mentors' }]}
            description={`MVA's own mentors look after students without a college mentor who asked for one (up to ${caseload} each). ${on ? '' : 'Asking for a mentor is switched off in Colleges, mentors and groups.'}`}
        >
            {link ? (
                <div className="rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm">
                    <p className="font-semibold">Set-password link for {link.name}</p>
                    <p className="mt-1 font-mono text-xs break-all">{link.url}</p>
                    <p className="text-muted-foreground mt-2 text-xs">Send it to them directly. It works once, for 60 minutes.</p>
                </div>
            ) : null}
            <Section title={`Students asking for a mentor (${requests.length})`}>
                {requests.length === 0 ? (
                    <Empty>No one is waiting.</Empty>
                ) : (
                    <div className="grid gap-1">
                        {requests.map((r) => (
                            <div key={r.id} className="flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm">
                                <span className="font-medium">{r.name}</span>
                                <span className="text-muted-foreground">
                                    {[r.exam?.toUpperCase(), r.state, `asked ${r.at}`].filter(Boolean).join(', ')}
                                </span>
                                <select
                                    className="border-input bg-background ml-auto h-8 rounded-md border px-2 text-sm"
                                    aria-label={`Mentor for ${r.name}`}
                                    value={pick[r.id] ?? ''}
                                    onChange={(e) => setPick({ ...pick, [r.id]: Number(e.target.value) })}
                                >
                                    <option value="">Choose a mentor</option>
                                    {free.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name} ({m.students})
                                        </option>
                                    ))}
                                </select>
                                <Button
                                    size="sm"
                                    disabled={!pick[r.id]}
                                    onClick={() => router.post(`/hq/mentors/requests/${r.id}`, { mentor_id: pick[r.id] }, { preserveScroll: true })}
                                >
                                    Assign
                                </Button>
                            </div>
                        ))}
                    </div>
                )}
            </Section>
            <Section title="Mentors">
                {mentors.length === 0 ? <Empty>No MVA mentors yet.</Empty> : null}
                {mentors.map((m) => (
                    <div key={m.id} className="flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm">
                        <span className="font-medium">{m.name}</span>
                        <span className="text-muted-foreground">{m.email}</span>
                        <span>
                            {m.students} of {caseload}
                        </span>
                        {m.alumni ? (
                            <>
                                <span className="text-muted-foreground">
                                    Alumni · {m.alumni.district} · {m.alumni.exam.toUpperCase()} {m.alumni.exam_year} · {m.alumni.now_studying}
                                </span>
                                <Button
                                    size="sm"
                                    variant={m.alumni.verified ? 'outline' : 'default'}
                                    onClick={() =>
                                        router.post(
                                            `/hq/mentors/${m.id}/alumni`,
                                            { verified: !m.alumni?.verified, active: true },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {m.alumni.verified ? 'Checked: hide' : 'Mark checked and show to students'}
                                </Button>
                            </>
                        ) : null}
                        <Button
                            size="sm"
                            variant="ghost"
                            className="ml-auto text-red-700"
                            onClick={() =>
                                window.confirm(`Remove ${m.name}? Their students go back to the queue.`) &&
                                router.delete(`/hq/mentors/${m.id}`, { preserveScroll: true })
                            }
                        >
                            Remove
                        </Button>
                    </div>
                ))}
                <div className="flex flex-wrap gap-2">
                    <Input className="w-56" placeholder="Name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <Input className="w-64" placeholder="Email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={form.data.alumni} onChange={(e) => form.setData('alumni', e.target.checked)} /> Alumni mentor
                        (a past MVA student)
                    </label>
                    <Button
                        disabled={form.processing}
                        onClick={() => form.post('/hq/mentors', { preserveScroll: true, onSuccess: () => form.reset() })}
                    >
                        Add MVA mentor
                    </Button>
                </div>
                {form.data.alumni ? (
                    <div className="grid gap-2 sm:grid-cols-3">
                        <Input placeholder="District" value={form.data.district} onChange={(e) => form.setData('district', e.target.value)} />
                        <Input
                            placeholder="Now studying (course, college)"
                            value={form.data.now_studying}
                            onChange={(e) => form.setData('now_studying', e.target.value)}
                        />
                        <select
                            aria-label="Exam"
                            className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                            value={form.data.exam}
                            onChange={(e) => form.setData('exam', e.target.value)}
                        >
                            <option value="neet">NEET</option>
                            <option value="jee">JEE</option>
                        </select>
                        <Input
                            type="number"
                            placeholder="Exam year"
                            value={form.data.exam_year}
                            onChange={(e) => form.setData('exam_year', Number(e.target.value))}
                        />
                        <Input
                            className="sm:col-span-2"
                            placeholder="A short note in their own words (optional)"
                            value={form.data.story}
                            onChange={(e) => form.setData('story', e.target.value)}
                        />
                        <p className="text-muted-foreground text-xs sm:col-span-3">
                            Students see alumni only after you check who they are and their past MVA account. Their notes are screened: no phone
                            numbers or links.
                        </p>
                    </div>
                ) : null}
                {form.errors.email ? <p className="text-sm text-red-600">{form.errors.email}</p> : null}
            </Section>
        </Page>
    );
}
