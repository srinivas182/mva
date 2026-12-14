import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';

type Student = {
    id: number;
    name: string;
    phone: string;
    joined: string | null;
    started: boolean;
    paid: boolean;
    seat: boolean;
    shared: boolean;
    effort: { study_days_7: number; lessons_finished: number } | null;
};

export default function PartnerStudents({ students }: { students: Student[] }) {
    return (
        <Page
            title="Students"
            breadcrumbs={[{ title: 'Students', href: '/partner/students' }]}
            description="Students who joined with your code. Study days and lessons finished show only for students who chose to share them. Marks, ranks and wellbeing are never shown."
        >
            <Section title={`${students.length} ${students.length === 1 ? 'student' : 'students'}`}>
                {students.length === 0 ? (
                    <Empty>No students yet. Share your link or put your poster on the notice board.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className={th}>Student</th>
                                    <th className={th}>Joined</th>
                                    <th className={th}>Status</th>
                                    <th className={th}>Study days (last 7)</th>
                                    <th className={th}>Lessons finished</th>
                                </tr>
                            </thead>
                            <tbody>
                                {students.map((s) => (
                                    <tr key={s.id} className="border-b last:border-0">
                                        <td className={td}>
                                            <span className="font-medium">{s.name}</span>
                                            <span className="text-muted-foreground block text-xs">{s.phone}</span>
                                        </td>
                                        <td className={td}>{s.joined ?? '—'}</td>
                                        <td className={td}>
                                            <div className="flex flex-wrap gap-1">
                                                <Badge variant={s.started ? 'secondary' : 'outline'}>{s.started ? 'Started' : 'Not started'}</Badge>
                                                {s.paid ? <Badge className="bg-emerald-100 text-emerald-900">Paid plan</Badge> : null}
                                                {s.seat ? <Badge className="bg-sky-100 text-sky-900">Your seat</Badge> : null}
                                            </div>
                                        </td>
                                        <td className={td}>
                                            {s.effort ? s.effort.study_days_7 : <span className="text-muted-foreground">Not shared</span>}
                                        </td>
                                        <td className={td}>
                                            {s.effort ? s.effort.lessons_finished : <span className="text-muted-foreground">Not shared</span>}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>
        </Page>
    );
}
