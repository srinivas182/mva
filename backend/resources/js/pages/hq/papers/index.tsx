import { Empty, Page, Section, StatusBadge, td, th } from '@/components/content/ui';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, useForm, usePoll } from '@inertiajs/react';
import { type FormEvent } from 'react';

type Paper = {
    id: number;
    year: number;
    session: string;
    source: string | null;
    status: string;
    has_key: boolean;
    questions: number;
    needs_review: number;
    tagged: number;
    error: string | null;
};

export default function Papers({ exam, papers }: { exam: { id: number; name: string; has_curriculum: boolean }; papers: Paper[] }) {
    usePoll(4000, { only: ['papers'] }, { autoStart: papers.some((p) => ['uploaded', 'extracted', 'tagging'].includes(p.status)) });
    const form = useForm<{ year: string; session: string; source: string; paper: File | null; answer_key: File | null }>({
        year: String(new Date().getFullYear() - 1),
        session: '',
        source: '',
        paper: null,
        answer_key: null,
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/hq/exams/${exam.id}/papers`, { forceFormData: true, onSuccess: () => form.reset('paper', 'answer_key', 'session') });
    };

    return (
        <Page
            title={`Past papers — ${exam.name}`}
            breadcrumbs={[
                { title: 'Exams', href: '/hq/exams' },
                { title: exam.name, href: `/hq/exams/${exam.id}` },
                { title: 'Past papers', href: `/hq/exams/${exam.id}/papers` },
            ]}
            description="Official papers with their final answer keys. MVA learns what the examiner asks from them; it never copies them."
        >
            {!exam.has_curriculum && <Empty>Confirm the syllabus first so questions can be tagged to topics.</Empty>}
            <Section title="Upload a paper">
                <form onSubmit={submit} className="grid gap-4 md:grid-cols-3">
                    <div className="grid gap-2">
                        <Label htmlFor="year">Year</Label>
                        <Input id="year" type="number" value={form.data.year} onChange={(e) => form.setData('year', e.target.value)} />
                        <InputError message={form.errors.year} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="session">Session or shift</Label>
                        <Input
                            id="session"
                            value={form.data.session}
                            onChange={(e) => form.setData('session', e.target.value)}
                            placeholder="Main, or 22 Jan Shift 1"
                        />
                        <InputError message={form.errors.session} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="source">Source</Label>
                        <Input id="source" value={form.data.source} onChange={(e) => form.setData('source', e.target.value)} placeholder="NTA" />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="paper">Question paper (PDF)</Label>
                        <Input id="paper" type="file" accept="application/pdf" onChange={(e) => form.setData('paper', e.target.files?.[0] ?? null)} />
                        <InputError message={form.errors.paper} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="key">Final answer key (PDF)</Label>
                        <Input
                            id="key"
                            type="file"
                            accept="application/pdf"
                            onChange={(e) => form.setData('answer_key', e.target.files?.[0] ?? null)}
                        />
                        <InputError message={form.errors.answer_key} />
                    </div>
                    <div className="flex items-end">
                        <Button disabled={!form.data.paper || form.processing || !exam.has_curriculum}>Upload</Button>
                    </div>
                </form>
            </Section>
            <Section>
                {papers.length === 0 ? (
                    <Empty>No papers yet.</Empty>
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b">
                                <th className={th}>Paper</th>
                                <th className={th}>Questions</th>
                                <th className={th}>Tagged</th>
                                <th className={th}>Need checking</th>
                                <th className={th}>Status</th>
                                <th className={th} />
                            </tr>
                        </thead>
                        <tbody>
                            {papers.map((p) => (
                                <tr key={p.id} className="border-b last:border-0">
                                    <td className={td}>
                                        <div className="font-medium">
                                            {p.year} · {p.session}
                                        </div>
                                        <div className="text-muted-foreground text-xs">
                                            {p.source ?? '—'} {p.has_key ? '· with answer key' : '· no answer key'}
                                        </div>
                                        {p.error && <div className="text-xs text-rose-600">{p.error}</div>}
                                    </td>
                                    <td className={td}>{p.questions}</td>
                                    <td className={td}>{p.tagged}</td>
                                    <td className={`${td} ${p.needs_review ? 'text-amber-700' : ''}`}>{p.needs_review}</td>
                                    <td className={td}>
                                        <StatusBadge status={p.status} />
                                    </td>
                                    <td className={`${td} text-right`}>
                                        <Button size="sm" variant="outline" asChild>
                                            <Link href={`/hq/papers/${p.id}`}>Open</Link>
                                        </Button>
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
