import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { ReferBox } from '../mentor/student';
import { stateColour, stateLabel, type State } from './shared';

type Props = {
    batch: { id: number; name: string };
    reasons: Record<string, string>;
    student: {
        id: number;
        name: string;
        chapters: { title: string; subject: string | null; state: State; level: number | null }[];
        tests: { title: string; score: number | null; max: number | null; on: string | null; batch: boolean }[];
        mistakes: Record<string, number>;
        study_days_14: number | null;
    };
};

const cause: Record<string, string> = {
    concept: 'Concept not clear',
    calculation: 'Calculation slip',
    reading: 'Misread the question',
    time: 'Ran out of time',
    guess: 'Guessed',
    not_sorted: 'Not sorted yet',
};

export default function FacultyStudent({ batch, student, reasons }: Props) {
    return (
        <Page
            title={student.name}
            breadcrumbs={[
                { title: batch.name, href: `/faculty/batches/${batch.id}` },
                { title: student.name, href: '#' },
            ]}
            description="This student's own learning. There is no comparison with classmates, and nothing about how they feel."
        >
            {student.study_days_14 !== null ? <p className="text-sm">Studied on {student.study_days_14} of the last 14 days.</p> : null}
            <Section title="Chapters">
                {student.chapters.length === 0 ? (
                    <Empty>Not shared.</Empty>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        {student.chapters.map((c) => (
                            <span key={c.title} className="flex items-center gap-1 rounded-full border px-3 py-1 text-xs">
                                <span className="inline-block h-2.5 w-2.5 rounded-full" style={{ background: stateColour[c.state] }} />
                                {c.title}: {stateLabel[c.state]}
                                {c.level ? ` · level ${c.level}` : ''}
                            </span>
                        ))}
                    </div>
                )}
            </Section>
            <Section title="Recent tests">
                {student.tests.length === 0 ? (
                    <Empty>No tests yet.</Empty>
                ) : (
                    <div className="grid gap-1 text-sm">
                        {student.tests.map((t, i) => (
                            <p key={i}>
                                {t.on} · {t.title}
                                {t.batch ? (
                                    <Badge className="ml-2" variant="outline">
                                        Class test
                                    </Badge>
                                ) : null}{' '}
                                · {t.score ?? 0} of {t.max ?? 0}
                            </p>
                        ))}
                    </div>
                )}
            </Section>
            <Section title="Open mistakes in your chapters, by type">
                {Object.keys(student.mistakes).length === 0 ? (
                    <Empty>None open.</Empty>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(student.mistakes).map(([k, n]) => (
                            <Badge key={k} variant="secondary">
                                {cause[k] ?? k}: {n}
                            </Badge>
                        ))}
                    </div>
                )}
            </Section>
            <ReferBox url={`/faculty/batches/${batch.id}/students/${student.id}/refer`} reasons={reasons} referred={false} />
        </Page>
    );
}
