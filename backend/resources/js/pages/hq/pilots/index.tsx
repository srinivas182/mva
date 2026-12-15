import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, useForm } from '@inertiajs/react';

type Row = { id: number; name: string; exam: string; status: string; demo: boolean; starts_on: string | null; students: number };
const STATUS: Record<string, string> = { draft: 'Being set up', running: 'Running', ended: 'Ended' };

/** Sprint 15C: HQ → Pilots. */
export default function Pilots({ pilots, exams, demo }: { pilots: Row[]; exams: { id: number; name: string }[]; demo: boolean }) {
    const form = useForm({ name: '', exam_id: exams[0]?.id ?? 0, weeks: 8 });
    return (
        <Page
            title="Pilots"
            breadcrumbs={[{ title: 'Pilots', href: '/hq/pilots' }]}
            description="A pilot is a set of batches with dates. Success criteria are written down and locked when it starts, everyone takes the same starting check and the same-blueprint check eight weeks later, and students, parents and lecturers answer three short questions."
        >
            <Section title="Pilots">
                {pilots.length === 0 ? (
                    <Empty>No pilots yet.</Empty>
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Pilot</th>
                                <th className={th}>Exam</th>
                                <th className={th}>Starts</th>
                                <th className={th}>Students</th>
                                <th className={th}>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {pilots.map((p) => (
                                <tr key={p.id} className="border-b last:border-0">
                                    <td className={td}>
                                        <Link href={`/hq/pilots/${p.id}`} className="font-medium hover:underline">
                                            {p.name}
                                        </Link>{' '}
                                        {p.demo ? <Badge variant="secondary">Demo</Badge> : null}
                                    </td>
                                    <td className={td}>{p.exam}</td>
                                    <td className={td}>{p.starts_on ?? '–'}</td>
                                    <td className={td}>{p.students}</td>
                                    <td className={td}>{STATUS[p.status] ?? p.status}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>
            <Section title="New pilot">
                <form
                    className="grid gap-4 sm:grid-cols-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/hq/pilots');
                    }}
                >
                    <div className="sm:col-span-2">
                        <Label htmlFor="name">Name</Label>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="Chikkaballapur colleges, NEET 2027"
                        />
                        {form.errors.name ? <p className="text-destructive mt-1 text-sm">{form.errors.name}</p> : null}
                    </div>
                    <div>
                        <Label htmlFor="exam">Exam</Label>
                        <select
                            id="exam"
                            className="border-input bg-background h-9 w-full rounded-md border px-2 text-sm"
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
                    <div>
                        <Label htmlFor="weeks">Weeks to the endline check</Label>
                        <Input
                            id="weeks"
                            type="number"
                            min={4}
                            max={26}
                            value={form.data.weeks}
                            onChange={(e) => form.setData('weeks', Number(e.target.value))}
                        />
                    </div>
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            Create pilot
                        </Button>
                    </div>
                </form>
            </Section>
            <Section
                title="Rehearse with a demo pilot"
                description="Creates a demo college with 60 sample students (40 pilot, 20 comparison), nine weeks of study, both checks and feedback, so you can see the report and the Gate 3 checklist before a real pilot. Sample students are kept out of Outcomes and can be removed at any time."
            >
                <div className="flex gap-2">
                    <Button variant="outline" onClick={() => router.post('/hq/pilots/demo')}>
                        {demo ? 'Make the demo pilot again' : 'Create the demo pilot'}
                    </Button>
                    {demo ? (
                        <Button variant="outline" onClick={() => router.post('/hq/pilots/demo', { remove: true })}>
                            Remove the demo pilot
                        </Button>
                    ) : null}
                </div>
            </Section>
        </Page>
    );
}
