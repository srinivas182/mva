import { Empty, LEVELS, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Link } from '@inertiajs/react';

type Pattern = { id: number; name: string; seen: boolean; frequency: number; levels: Record<string, number> };
type Props = {
    exam: { id: number; name: string };
    subjects: { name: string; units: { id: number; title: string; topics: { id: number; title: string; patterns: Pattern[] }[] }[] }[];
};

export default function Patterns({ exam, subjects }: Props) {
    const all = subjects.flatMap((s) => s.units.flatMap((u) => u.topics.flatMap((t) => t.patterns)));
    const gaps = all.filter((p) => [1, 2, 3, 4, 5].some((l) => !p.levels[l])).length;
    const neverAsked = all.filter((p) => !p.seen).length;

    return (
        <Page
            title={`Pattern catalogue — ${exam.name}`}
            breadcrumbs={[
                { title: 'Exams', href: '/hq/exams' },
                { title: exam.name, href: `/hq/exams/${exam.id}` },
                { title: 'Patterns', href: `/hq/exams/${exam.id}/patterns` },
            ]}
            description={`${all.length} patterns · ${neverAsked} not asked in past papers yet · ${gaps} with a level still missing questions`}
        >
            {all.length === 0 && <Empty>No patterns yet. They are created when you generate content for a topic.</Empty>}
            {subjects
                .filter((s) => s.units.length)
                .map((s) => (
                    <Section key={s.name} title={s.name}>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className={th}>Topic › pattern</th>
                                        <th className={th}>Past papers</th>
                                        {[1, 2, 3, 4, 5].map((l) => (
                                            <th key={l} className={`${th} text-center`}>
                                                {LEVELS[l]}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {s.units.flatMap((u) =>
                                        u.topics.flatMap((t) =>
                                            t.patterns.map((p, i) => (
                                                <tr key={p.id} className="border-b last:border-0">
                                                    <td className={td}>
                                                        {i === 0 && (
                                                            <Link
                                                                href={`/hq/topics/${t.id}`}
                                                                className="text-muted-foreground block text-xs hover:underline"
                                                            >
                                                                {u.title} › {t.title}
                                                            </Link>
                                                        )}
                                                        {p.name}
                                                    </td>
                                                    <td className={td}>
                                                        {p.frequency > 0 ? (
                                                            <Badge variant="secondary">{p.frequency}×</Badge>
                                                        ) : p.seen ? (
                                                            <Badge variant="secondary">seen</Badge>
                                                        ) : (
                                                            <Badge variant="outline">never</Badge>
                                                        )}
                                                    </td>
                                                    {[1, 2, 3, 4, 5].map((l) => (
                                                        <td
                                                            key={l}
                                                            className={`${td} text-center tabular-nums ${p.levels[l] ? '' : 'text-rose-500'}`}
                                                        >
                                                            {p.levels[l] ?? 0}
                                                        </td>
                                                    ))}
                                                </tr>
                                            )),
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </Section>
                ))}
        </Page>
    );
}
