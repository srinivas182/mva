import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';

type Props = {
    batch: { id: number; name: string; code: string; active: boolean; exam_choice: string; exam_year: number };
    members: { id: number; name: string; phone: string; status: string; via: string; since: string }[];
    lecturers: { id: number; name: string }[];
    subjects: { id: number; name: string; exam: string | null }[];
    faculty: { user_id: number; subject_id: number | null }[];
    sees: string[];
    never: string;
};

const status: Record<string, [string, string]> = {
    active: ['In class', 'bg-emerald-100 text-emerald-900'],
    invited: ['Asked, not agreed yet', 'bg-amber-100 text-amber-900'],
    waiting_parent: ['Waiting for a parent', 'bg-sky-100 text-sky-900'],
    declined: ['Said no', 'bg-muted'],
    parent_declined: ['Parent said no', 'bg-muted'],
    left: ['Left', 'bg-muted'],
};
const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

export default function BatchPage({ batch, members, lecturers, subjects, faculty, sees, never }: Props) {
    const form = useForm({ name: batch.name, active: batch.active, faculty });
    const add = useForm({ lines: '' });
    const setRow = (i: number, k: 'user_id' | 'subject_id', v: number | null) =>
        form.setData(
            'faculty',
            form.data.faculty.map((r, j) => (j === i ? { ...r, [k]: v } : r)),
        );
    return (
        <Page
            title={batch.name}
            breadcrumbs={[
                { title: 'Batches', href: '/partner/batches' },
                { title: batch.name, href: `/partner/batches/${batch.id}` },
            ]}
            description={`Class code ${batch.code}: students enter it in the app under Me → Have a code?`}
        >
            <Section title="Batch and lecturers">
                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-1">
                        <Label htmlFor="name">Name</Label>
                        <Input id="name" className="w-64" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} /> Open (students
                        can join)
                    </label>
                </div>
                <div className="grid gap-2">
                    {form.data.faculty.map((r, i) => (
                        <div key={i} className="flex flex-wrap items-center gap-2">
                            <select
                                className={select}
                                value={r.user_id}
                                onChange={(e) => setRow(i, 'user_id', Number(e.target.value))}
                                aria-label="Lecturer"
                            >
                                {lecturers.map((l) => (
                                    <option key={l.id} value={l.id}>
                                        {l.name}
                                    </option>
                                ))}
                            </select>
                            <select
                                className={select}
                                value={r.subject_id ?? ''}
                                onChange={(e) => setRow(i, 'subject_id', e.target.value ? Number(e.target.value) : null)}
                                aria-label="Subject"
                            >
                                <option value="">All subjects (class teacher)</option>
                                {subjects.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                        {s.exam ? ` (${s.exam.toUpperCase()})` : ''}
                                    </option>
                                ))}
                            </select>
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    form.setData(
                                        'faculty',
                                        form.data.faculty.filter((_, j) => j !== i),
                                    )
                                }
                            >
                                Remove
                            </Button>
                        </div>
                    ))}
                    {lecturers.length ? (
                        <div>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => form.setData('faculty', [...form.data.faculty, { user_id: lecturers[0].id, subject_id: null }])}
                            >
                                Add a lecturer
                            </Button>
                        </div>
                    ) : (
                        <p className="text-muted-foreground text-sm">Add lecturers first under Team (role: Lecturer).</p>
                    )}
                </div>
                {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
                <div>
                    <Button size="sm" disabled={form.processing} onClick={() => form.put(`/partner/batches/${batch.id}`, { preserveScroll: true })}>
                        Save
                    </Button>
                </div>
            </Section>
            <Section title="What lecturers and the mentor see" description="Students and parents see exactly this before agreeing.">
                <ul className="list-disc pl-5 text-sm">
                    {sees.map((s) => (
                        <li key={s}>{s}</li>
                    ))}
                </ul>
                <p className="text-muted-foreground text-sm">{never}</p>
            </Section>
            <Section
                title="Add students by mobile number"
                description="One per line. Students already on MVA are asked in the app; others are asked when they sign up."
            >
                <textarea
                    className="border-input bg-background min-h-28 w-full rounded-md border px-3 py-2 font-mono text-sm"
                    value={add.data.lines}
                    onChange={(e) => add.setData('lines', e.target.value)}
                    aria-label="Mobile numbers"
                />
                <div>
                    <Button
                        size="sm"
                        disabled={!add.data.lines || add.processing}
                        onClick={() => add.post(`/partner/batches/${batch.id}/students`, { preserveScroll: true, onSuccess: () => add.reset() })}
                    >
                        Ask them to join
                    </Button>
                </div>
            </Section>
            <Section title={`Students (${members.filter((m) => m.status === 'active').length} in class)`}>
                <div className="grid gap-1">
                    {members.map((m) => (
                        <div key={m.id} className="flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm">
                            <span className="font-medium">{m.name}</span>
                            <span className="text-muted-foreground text-xs">{m.phone}</span>
                            <Badge className={status[m.status]?.[1]}>{status[m.status]?.[0] ?? m.status}</Badge>
                            <span className="text-muted-foreground text-xs">
                                {m.via === 'code' ? 'class code' : m.via === 'seat' ? 'seat' : 'added by you'} · {m.since}
                            </span>
                            {m.status !== 'left' ? (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    className="ml-auto"
                                    onClick={() => router.delete(`/partner/batches/${batch.id}/students/${m.id}`, { preserveScroll: true })}
                                >
                                    Remove
                                </Button>
                            ) : null}
                        </div>
                    ))}
                </div>
            </Section>
        </Page>
    );
}
