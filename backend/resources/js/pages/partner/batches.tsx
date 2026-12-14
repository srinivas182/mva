import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, useForm } from '@inertiajs/react';

type Row = {
    id: number;
    name: string;
    exam_choice: string;
    exam_year: number;
    code: string;
    active: boolean;
    students: number;
    waiting: number;
    faculty: { name: string; subject: string | null }[];
};

const exam: Record<string, string> = { neet: 'NEET', jee: 'JEE', both: 'NEET + JEE' };
const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

export default function Batches({ batches }: { batches: Row[] }) {
    const form = useForm({ name: '', exam_choice: 'neet', exam_year: new Date().getFullYear() + 1 });
    return (
        <Page
            title="Batches"
            breadcrumbs={[{ title: 'Batches', href: '/partner/batches' }]}
            description="Your classes. Students join with the class code, a seat given for the class, or when you add their number. Every student sees what lecturers will see and agrees first; a parent agrees too for under-18s."
        >
            <Section title="Your batches">
                {batches.length === 0 ? (
                    <Empty>No batches yet. Make one below.</Empty>
                ) : (
                    <div className="grid gap-2">
                        {batches.map((b) => (
                            <Link
                                key={b.id}
                                href={`/partner/batches/${b.id}`}
                                className="hover:bg-muted/50 flex flex-wrap items-center gap-3 rounded-xl border p-3 text-sm"
                            >
                                <span className="font-semibold">{b.name}</span>
                                <Badge variant="outline">
                                    {exam[b.exam_choice]} {b.exam_year}
                                </Badge>
                                {!b.active ? <Badge variant="secondary">Closed</Badge> : null}
                                <span className="font-mono text-xs">{b.code}</span>
                                <span>
                                    {b.students} in class{b.waiting ? `, ${b.waiting} waiting to agree` : ''}
                                </span>
                                <span className="text-muted-foreground ml-auto text-xs">
                                    {b.faculty.length
                                        ? b.faculty.map((f) => `${f.name}${f.subject ? ` (${f.subject})` : ''}`).join(', ')
                                        : 'No lecturers yet'}
                                </span>
                            </Link>
                        ))}
                    </div>
                )}
            </Section>
            <Section title="New batch">
                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-1">
                        <Label htmlFor="bname">Name</Label>
                        <Input
                            id="bname"
                            className="w-64"
                            placeholder="12 Science A"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="bexam">Exam</Label>
                        <select
                            id="bexam"
                            className={select}
                            value={form.data.exam_choice}
                            onChange={(e) => form.setData('exam_choice', e.target.value)}
                        >
                            <option value="neet">NEET</option>
                            <option value="jee">JEE</option>
                            <option value="both">NEET + JEE</option>
                        </select>
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="byear">Exam year</Label>
                        <Input
                            id="byear"
                            type="number"
                            className="w-28"
                            value={form.data.exam_year}
                            onChange={(e) => form.setData('exam_year', Number(e.target.value))}
                        />
                    </div>
                    <Button disabled={form.processing || !form.data.name} onClick={() => form.post('/partner/batches')}>
                        Make batch
                    </Button>
                </div>
                {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
            </Section>
        </Page>
    );
}
