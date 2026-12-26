import { Section } from '@/components/content/ui';

export type EffortRow = { id: number; name: string; solved: number; right: number; median_seconds: number | null; accuracy: number | null };
export type Challenge = {
    goal: number;
    week_of: string;
    batches: { id: number; name: string; students: number; per_student: number; percent: number }[];
    ahead: string | null;
    yours: number;
};

/** Sprint 23C: the lecturer's private view of effort this week, and the college's batch challenge. */
export function EffortPanel({ effort, challenge }: { effort: EffortRow[]; challenge: Challenge }) {
    return (
        <Section
            title="Effort this week (private to lecturers)"
            description={`Students never see each other's numbers. They see only opt-in shout-outs for the top few and the batch challenge: ${challenge.goal} questions per student this week.`}
        >
            <div className="grid gap-1">
                {challenge.batches.map((b) => (
                    <div key={b.id} className="grid grid-cols-[10rem_1fr_6rem] items-center gap-3 text-sm">
                        <span className={b.id === challenge.yours ? 'font-medium' : ''}>{b.name}</span>
                        <div className="bg-muted h-3 overflow-hidden rounded" role="img" aria-label={`${b.percent}% of the goal`}>
                            <div className="h-3 rounded bg-teal-600" style={{ width: `${b.percent}%` }} />
                        </div>
                        <span className="text-muted-foreground">{b.per_student} per student</span>
                    </div>
                ))}
            </div>
            <table className="mt-3 w-full text-sm">
                <thead>
                    <tr className="text-muted-foreground text-left">
                        <th className="py-1">Student</th>
                        <th>Solved</th>
                        <th>Right</th>
                        <th>Accuracy</th>
                        <th>Median seconds (right)</th>
                    </tr>
                </thead>
                <tbody>
                    {effort.map((e) => (
                        <tr key={e.id} className="border-t">
                            <td className="py-1">{e.name}</td>
                            <td>{e.solved}</td>
                            <td>{e.right}</td>
                            <td>{e.accuracy !== null ? `${e.accuracy}%` : '–'}</td>
                            <td>{e.median_seconds ?? '–'}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </Section>
    );
}
