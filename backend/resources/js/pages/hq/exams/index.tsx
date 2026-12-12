import { AiBanner, type AiStatus, Page, Section, td, th } from '@/components/content/ui';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

type Exam = {
    id: number;
    code: string;
    name: string;
    description: string | null;
    answer_types: string[];
    subjects: number;
    topics: number;
    past_papers: number;
    questions: Record<string, number>;
};

const TYPE_LABEL: Record<string, string> = { single: 'Single correct', multiple: 'Multiple correct', numerical: 'Numerical', integer: 'Integer' };

export default function ExamsIndex({ exams, ai, answerTypes }: { exams: Exam[]; ai: AiStatus; answerTypes: string[] }) {
    const [open, setOpen] = useState(exams.length === 0);
    const form = useForm({ code: '', name: '', description: '', answer_types: ['single'] as string[], marks_correct: '4', marks_wrong: '-1' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/hq/exams');
    };

    return (
        <Page
            title="Exams"
            breadcrumbs={[{ title: 'Exams', href: '/hq/exams' }]}
            description="Each exam has its own syllabus, past papers and questions. Topics shared between exams share one set of lessons."
            actions={<Button onClick={() => setOpen(!open)}>{open ? 'Close' : 'Add exam'}</Button>}
        >
            <AiBanner ai={ai} />
            {open && (
                <Section title="Add an exam">
                    <form onSubmit={submit} className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="name">Name</Label>
                            <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="NEET UG" />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="code">Short code</Label>
                            <Input
                                id="code"
                                value={form.data.code}
                                onChange={(e) => form.setData('code', e.target.value.toLowerCase())}
                                placeholder="neet-ug"
                            />
                            <InputError message={form.errors.code} />
                        </div>
                        <div className="grid gap-2 md:col-span-2">
                            <Label>Answer types in this exam</Label>
                            <div className="flex flex-wrap gap-4">
                                {answerTypes.map((t) => (
                                    <label key={t} className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={form.data.answer_types.includes(t)}
                                            onCheckedChange={(on) =>
                                                form.setData(
                                                    'answer_types',
                                                    on ? [...form.data.answer_types, t] : form.data.answer_types.filter((x) => x !== t),
                                                )
                                            }
                                        />
                                        {TYPE_LABEL[t] ?? t}
                                    </label>
                                ))}
                            </div>
                            <InputError message={form.errors.answer_types} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="mc">Marks for a correct answer</Label>
                            <Input
                                id="mc"
                                type="number"
                                value={form.data.marks_correct}
                                onChange={(e) => form.setData('marks_correct', e.target.value)}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="mw">Marks for a wrong answer</Label>
                            <Input
                                id="mw"
                                type="number"
                                value={form.data.marks_wrong}
                                onChange={(e) => form.setData('marks_wrong', e.target.value)}
                            />
                        </div>
                        <div className="md:col-span-2">
                            <Button disabled={form.processing}>Create exam</Button>
                        </div>
                    </form>
                </Section>
            )}
            <Section>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b">
                                <th className={th}>Exam</th>
                                <th className={th}>Subjects</th>
                                <th className={th}>Topics</th>
                                <th className={th}>Past papers</th>
                                <th className={th}>Questions (review / approved)</th>
                                <th className={th} />
                            </tr>
                        </thead>
                        <tbody>
                            {exams.map((e) => (
                                <tr key={e.id} className="border-b last:border-0">
                                    <td className={td}>
                                        <div className="font-medium">{e.name}</div>
                                        <div className="text-muted-foreground text-xs">
                                            {e.answer_types.map((t) => TYPE_LABEL[t] ?? t).join(' · ')}
                                        </div>
                                    </td>
                                    <td className={td}>{e.subjects}</td>
                                    <td className={td}>{e.topics}</td>
                                    <td className={td}>{e.past_papers}</td>
                                    <td className={td}>
                                        {(e.questions.in_review ?? 0) + (e.questions.changes_requested ?? 0)} / {e.questions.approved ?? 0}
                                    </td>
                                    <td className={`${td} text-right`}>
                                        <Button size="sm" variant="outline" asChild>
                                            <Link href={`/hq/exams/${e.id}`}>Open</Link>
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Section>
        </Page>
    );
}
