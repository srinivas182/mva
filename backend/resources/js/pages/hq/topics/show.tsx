import { CoverageChip, Empty, LEVELS, Page, Section, StatusBadge, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Link, router, usePoll } from '@inertiajs/react';
import { AlertTriangle, Link2 } from 'lucide-react';

type Coverage = Record<string, { approved?: number; in_review?: number }>;
type Props = {
    topic: {
        id: number;
        title: string;
        exam: { id: number; name: string };
        subject: string;
        unit: { id: number; title: string };
        unit_text: string | null;
    };
    linked: { id: number; exam: string; unit: string; title: string }[];
    suggestions: { id: number; exam: string; unit: string; title: string; score: number }[];
    patterns: {
        id: number;
        code: string;
        name: string;
        description: string | null;
        example_stem: string | null;
        seen: boolean;
        frequency: number;
        coverage: Coverage;
    }[];
    pack: { id: number; type: string; label: string; status: string; version: number; checks: { readability?: { passed: boolean } } | null }[];
    questions: { id: number; level: number; pattern: string | null; stem: string; status: string; flagged: boolean }[];
    pastQuestions: { id: number; year: number; session: string; number: number; stem: string; pattern: string | null; difficulty: number | null }[];
    runs: {
        id: number;
        status: string;
        provider: string | null;
        jobs_total: number;
        jobs_done: number;
        questions_created: number;
        items_created: number;
        error: string | null;
        created_at: string;
    }[];
};

function Cell({ c }: { c?: { approved?: number; in_review?: number } }) {
    return <CoverageChip approved={c?.approved ?? 0} waiting={c?.in_review ?? 0} />;
}

export default function TopicShow({ topic, linked, suggestions, patterns, pack, questions, pastQuestions, runs }: Props) {
    const active = runs.some((r) => r.status === 'queued' || r.status === 'running');
    usePoll(4000, {}, { autoStart: active });

    const generate = () => router.post('/hq/generation', { topic_ids: [topic.id], include_pack: true, video_set: true }, { preserveScroll: true });
    // Sprint 18B: only the video chunks the topic does not have yet.
    const videoSet = () =>
        router.post(
            '/hq/generation',
            { topic_ids: [topic.id], include_pack: false, video_set: true, levels: [1], per_level: 1 },
            { preserveScroll: true },
        );
    const link = (id: number) => router.post(`/hq/topics/${topic.id}/link`, { target_id: id }, { preserveScroll: true });

    return (
        <Page
            title={topic.title}
            breadcrumbs={[
                { title: 'Exams', href: '/hq/exams' },
                { title: topic.exam.name, href: `/hq/exams/${topic.exam.id}` },
                { title: topic.unit.title, href: `/hq/exams/${topic.exam.id}` },
            ]}
            description={`${topic.exam.name} · ${topic.subject} · ${topic.unit.title}`}
            actions={
                <div className="flex gap-2">
                    <Button
                        variant="outline"
                        onClick={() => router.post(`/hq/topics/${topic.id}/concept-map`, {}, { preserveScroll: true })}
                        title="Sprint 19B: links between this chapter's topics, for the chapter pack"
                    >
                        Make the chapter's concept map
                    </Button>
                    <Button variant="outline" onClick={videoSet} disabled={active}>
                        Make the video set
                    </Button>
                    <Button onClick={generate} disabled={active}>
                        {active ? 'Generating…' : patterns.length ? 'Generate more' : 'Generate content'}
                    </Button>
                </div>
            }
        >
            {runs.length > 0 && (
                <Section title="Generation runs">
                    <ul className="divide-y text-sm">
                        {runs.map((r) => (
                            <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span>
                                    {r.created_at} · {r.provider ?? '—'}
                                    {r.error && <span className="ml-2 text-rose-600">{r.error}</span>}
                                </span>
                                <span className="flex items-center gap-3">
                                    <span className="text-muted-foreground">
                                        {r.jobs_done}/{r.jobs_total} steps · {r.questions_created} questions · {r.items_created} lesson items
                                    </span>
                                    <StatusBadge status={r.status} />
                                </span>
                            </li>
                        ))}
                    </ul>
                </Section>
            )}

            <Section
                title="Question patterns and coverage"
                description="Every kind of question the examiner can ask on this topic. Teal shows approved questions, the amber tag shows ones waiting for review, and red marks a level with none yet."
            >
                {patterns.length === 0 ? (
                    <Empty>No patterns yet. Generate content to create them from the syllabus and past papers.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b">
                                    <th className={th}>Pattern</th>
                                    <th className={th}>Past papers</th>
                                    {[1, 2, 3, 4, 5].map((l) => (
                                        <th key={l} className={`${th} text-center`}>
                                            {LEVELS[l]}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {patterns.map((p) => (
                                    <tr key={p.id} className="border-b last:border-0">
                                        <td className={td}>
                                            <div className="font-medium">{p.name}</div>
                                            <div className="text-muted-foreground text-xs">{p.description}</div>
                                        </td>
                                        <td className={td}>
                                            {p.frequency > 0 ? (
                                                <Badge variant="secondary">asked {p.frequency}×</Badge>
                                            ) : p.seen ? (
                                                <Badge variant="secondary">seen</Badge>
                                            ) : (
                                                <Badge variant="outline">not asked yet</Badge>
                                            )}
                                        </td>
                                        {[1, 2, 3, 4, 5].map((l) => (
                                            <td key={l} className={`${td} text-center`}>
                                                <Cell c={p.coverage[l]} />
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>

            <div className="grid gap-6 md:grid-cols-2">
                <Section title="Lesson pack" description={linked.length ? 'Shared with the linked topics below.' : undefined}>
                    {pack.length === 0 ? (
                        <Empty>Not generated yet.</Empty>
                    ) : (
                        <ul className="divide-y text-sm">
                            {pack.map((i) => (
                                <li key={i.id} className="flex items-center justify-between gap-2 py-2">
                                    <Link href={`/review/items/${i.id}`} className="hover:underline">
                                        {i.label} <span className="text-muted-foreground">v{i.version}</span>
                                    </Link>
                                    <span className="flex items-center gap-2">
                                        {i.checks?.readability && !i.checks.readability.passed && (
                                            <AlertTriangle className="size-4 text-amber-600" aria-label="Hard to read" />
                                        )}
                                        <StatusBadge status={i.status} />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>

                <Section title="Shared lessons with other exams">
                    {linked.length > 0 ? (
                        <ul className="space-y-2 text-sm">
                            {linked.map((l) => (
                                <li key={l.id} className="flex items-center gap-2">
                                    <Link2 className="size-4" />
                                    <Link href={`/hq/topics/${l.id}`} className="hover:underline">
                                        {l.exam} › {l.unit} › {l.title}
                                    </Link>
                                </li>
                            ))}
                            <li>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => router.post(`/hq/topics/${topic.id}/unlink`, {}, { preserveScroll: true })}
                                >
                                    Unlink this topic
                                </Button>
                            </li>
                        </ul>
                    ) : (
                        <p className="text-muted-foreground text-sm">Not linked. Link it if another exam teaches the same thing.</p>
                    )}
                    {suggestions.length > 0 && (
                        <div className="mt-4">
                            <div className="text-muted-foreground mb-2 text-xs font-medium uppercase">Possible matches</div>
                            <ul className="space-y-1 text-sm">
                                {suggestions
                                    .filter((s) => !linked.some((l) => l.id === s.id))
                                    .slice(0, 5)
                                    .map((s) => (
                                        <li key={s.id} className="flex items-center justify-between gap-2">
                                            <span>
                                                {s.exam} › {s.unit} › {s.title}{' '}
                                                <span className="text-muted-foreground">({Math.round(s.score * 100)}%)</span>
                                            </span>
                                            <Button size="sm" variant="outline" onClick={() => link(s.id)}>
                                                Link
                                            </Button>
                                        </li>
                                    ))}
                            </ul>
                        </div>
                    )}
                </Section>
            </div>

            <Section title={`Questions (${questions.length})`}>
                {questions.length === 0 ? (
                    <Empty>No questions yet.</Empty>
                ) : (
                    <ul className="divide-y text-sm">
                        {questions.map((q) => (
                            <li key={q.id} className="flex items-start justify-between gap-3 py-2">
                                <Link href={`/review/questions/${q.id}`} className="flex-1 hover:underline">
                                    <span className="text-muted-foreground mr-2 text-xs">{LEVELS[q.level]}</span>
                                    {q.stem.length > 160 ? `${q.stem.slice(0, 160)}…` : q.stem}
                                </Link>
                                <span className="flex items-center gap-2">
                                    {q.flagged && <AlertTriangle className="size-4 text-rose-600" aria-label="Flagged by checks" />}
                                    <StatusBadge status={q.status} />
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </Section>

            <Section
                title={`Past paper questions on this topic (${pastQuestions.length})`}
                description="Used to learn what the examiner asks. Never shown to students as MVA content."
            >
                {pastQuestions.length === 0 ? (
                    <Empty>None tagged yet.</Empty>
                ) : (
                    <ul className="divide-y text-sm">
                        {pastQuestions.map((q) => (
                            <li key={q.id} className="py-2">
                                <span className="text-muted-foreground mr-2 text-xs">
                                    {q.year} {q.session} · Q{q.number} · {q.pattern ?? 'untagged'} {q.difficulty ? `· L${q.difficulty}` : ''}
                                </span>
                                {q.stem}
                            </li>
                        ))}
                    </ul>
                )}
            </Section>
        </Page>
    );
}
