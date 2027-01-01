import { Empty, Page, Section } from '@/components/content/ui';
import { type Feedback, FeedbackList } from '@/components/studio/feedback';
import { type Version, VersionList } from '@/components/studio/history';
import { Production, type ProductionData } from '@/components/studio/production';
import { Tabs, useTab } from '@/components/studio/tabs';
import { chapterName, Count, Legend, Progress, SHORT, StateDot, type Summary } from '@/components/studio/ui';
import { Link, router } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';

type Topic = { id: number; title: string; exams: string[] } & Summary;
type Props = {
    unit: {
        id: number;
        label: string;
        title: string;
        section: string | null;
        class: number | null;
        class_set: boolean;
        subject: string;
        subject_slug: string;
        exam: { code: string; name: string };
    };
    siblings: { unit_id: number; code: string; name: string }[];
    topics: Topic[];
    progress: number;
    feedback: Feedback[];
    history: Version[];
    material: { concept_map: string; cheat_sheet_topics: number; recap_topics: number; first_topic: number | null };
    assets: Record<string, string>;
    canManage: boolean;
    production?: ProductionData;
};

const TABS = ['overview', 'topics', 'chapter', 'feedback', 'history'] as const;
type Tab = (typeof TABS)[number];

/** Sprint 28A: one chapter — overview, topic matrix, chapter-level material and open feedback. */
export default function StudioChapter({ unit, siblings, topics, progress, feedback, history, material, assets, canManage, production }: Props) {
    const [tab, setTab] = useTab<Tab>(TABS, 'topics');
    const keys = Object.keys(assets);

    return (
        <Page
            title={unit.title}
            breadcrumbs={[
                { title: 'Content Studio', href: '/studio' },
                { title: unit.subject, href: `/studio/${unit.subject_slug}` },
                { title: unit.title, href: `/studio/chapters/${unit.id}` },
            ]}
            description={
                <div className="flex flex-wrap items-center gap-2">
                    <span>
                        {chapterName(unit.label, unit.title).split(':')[0]}, {unit.exam.name}
                        {unit.class ? `, Class ${unit.class}` : ''}
                        {unit.section ? `, ${unit.section}` : ''}
                    </span>
                    {siblings.map((s) => (
                        <Link
                            key={s.unit_id}
                            href={`/studio/chapters/${s.unit_id}`}
                            className="rounded bg-slate-100 px-2 py-0.5 text-xs font-medium hover:underline"
                        >
                            Also in {s.name}
                        </Link>
                    ))}
                </div>
            }
            actions={
                canManage && (
                    <label className="flex items-center gap-2 text-sm">
                        Class
                        <select
                            className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                            value={unit.class_set ? String(unit.class) : ''}
                            onChange={(e) =>
                                router.put(`/studio/chapters/${unit.id}/class`, { class_level: e.target.value || null }, { preserveScroll: true })
                            }
                        >
                            <option value="">{unit.class ? `From NCERT tags (${unit.class})` : 'Not set'}</option>
                            <option value="11">Class 11</option>
                            <option value="12">Class 12</option>
                        </select>
                    </label>
                )
            }
        >
            <Tabs
                value={tab}
                onChange={setTab}
                tabs={[
                    { key: 'overview', label: 'Overview' },
                    { key: 'topics', label: `Topics (${topics.length})` },
                    { key: 'chapter', label: 'Chapter material' },
                    { key: 'feedback', label: <>Feedback {feedback.length > 0 && <Count n={feedback.length} label="" tone="orange" />}</> },
                    { key: 'history', label: 'History' },
                ]}
            />

            {tab === 'overview' && (
                <>
                    <div className="grid gap-5 lg:grid-cols-3">
                        <Section title="Chapter progress" className="lg:col-span-1">
                            <Progress value={progress} />
                            <p className="text-muted-foreground mt-3 text-sm">
                                Share of all topic assets approved. A topic is complete when every asset is approved and every question level has
                                enough approved questions.
                            </p>
                        </Section>
                        <Section title="By asset" className="lg:col-span-2">
                            <ul className="grid gap-x-6 gap-y-2 sm:grid-cols-2">
                                {keys.map((k) => {
                                    const done = topics.filter((t) => t.assets[k]?.state === 'approved').length;
                                    return (
                                        <li key={k} className="flex items-center gap-3 text-sm">
                                            <span className="w-32 shrink-0">{assets[k]}</span>
                                            <Progress value={topics.length ? Math.round((done / topics.length) * 100) : 0} className="flex-1" />
                                            <span className="text-muted-foreground w-12 text-right text-xs tabular-nums">
                                                {done}/{topics.length}
                                            </span>
                                        </li>
                                    );
                                })}
                            </ul>
                        </Section>
                    </div>
                    {production && <Production unitId={unit.id} data={production} />}
                </>
            )}

            {tab === 'topics' && (
                <Section>
                    <div className="mb-4">
                        <Legend />
                    </div>
                    {topics.length === 0 ? (
                        <Empty>No topics in this chapter yet.</Empty>
                    ) : (
                        <div className="-mx-2 overflow-x-auto">
                            <table className="w-full min-w-[900px] text-sm">
                                <thead>
                                    <tr className="text-muted-foreground text-left text-xs">
                                        <th className="px-2 pb-2 font-semibold">Topic</th>
                                        {keys.map((k) => (
                                            <th key={k} className="px-1 pb-2 text-center font-semibold" title={assets[k]}>
                                                {SHORT[k] ?? assets[k]}
                                            </th>
                                        ))}
                                        <th className="px-2 pb-2 font-semibold">Progress</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {topics.map((t) => (
                                        <tr
                                            key={t.id}
                                            className="hover:bg-muted/40 cursor-pointer"
                                            onClick={() => router.visit(`/studio/topics/${t.id}`)}
                                        >
                                            <td className="px-2 py-2.5">
                                                <Link href={`/studio/topics/${t.id}`} className="font-medium text-[var(--brand-ink)] hover:underline">
                                                    {t.title}
                                                </Link>
                                                {siblings.length > 0 && <div className="text-muted-foreground text-[11px]">{t.exams.join(', ')}</div>}
                                                {t.feedback > 0 && (
                                                    <div className="mt-0.5">
                                                        <Count n={t.feedback} label="feedback" tone="orange" />
                                                    </div>
                                                )}
                                            </td>
                                            {keys.map((k) => (
                                                <td key={k} className="px-1 py-2.5 text-center">
                                                    <Link
                                                        href={`/studio/topics/${t.id}?asset=${k}`}
                                                        onClick={(e) => e.stopPropagation()}
                                                        className="inline-grid size-7 place-items-center rounded-md hover:bg-slate-100"
                                                    >
                                                        <StateDot state={t.assets[k]?.state ?? 'missing'} title={assets[k]} />
                                                    </Link>
                                                </td>
                                            ))}
                                            <td className="w-40 px-2 py-2.5">
                                                <Progress value={t.progress} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Section>
            )}

            {tab === 'chapter' && (
                <Section title="Chapter material" description="Built from the approved topic material of this chapter.">
                    <ul className="divide-y text-sm">
                        {(
                            [
                                [
                                    'Concept map',
                                    'How the topics of this chapter connect.',
                                    material.concept_map === 'missing' ? 'Not made' : 'Made',
                                    material.first_topic ? `/hq/topics/${material.first_topic}` : null,
                                ],
                                [
                                    'Cheat sheet (PDF)',
                                    'One page from the approved examiner cards and traps.',
                                    `${material.cheat_sheet_topics} of ${topics.length} topics ready`,
                                    null,
                                ],
                                [
                                    'Recap videos',
                                    'The 60-second recap part of each topic video set.',
                                    `${material.recap_topics} of ${topics.length} topics have a video set`,
                                    null,
                                ],
                                ['Revision pack and unit test', 'Students open these from the chapter in the app.', 'Automatic', null],
                                [
                                    'Chapter booklet',
                                    "Contents, chapter mind map, cheat sheet and every topic's notes, to print or read on a phone.",
                                    'Print view',
                                    `/studio/chapters/${unit.id}/booklet`,
                                ],
                                [
                                    'Cheat sheet (print view)',
                                    'One page: formulas, what gets asked, top traps and time savers.',
                                    'Print view',
                                    `/studio/chapters/${unit.id}/cheat-sheet`,
                                ],
                            ] as [string, string, string, string | null][]
                        ).map(([name, desc, state, link]) => (
                            <li key={name} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div>
                                    <div className="font-medium">{name}</div>
                                    <div className="text-muted-foreground">{desc}</div>
                                </div>
                                <div className="flex items-center gap-3">
                                    <span className="text-muted-foreground text-xs">{state}</span>
                                    {link && link.includes('/chapters/') ? (
                                        <>
                                            <a
                                                href={link}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex items-center gap-1 text-[#0e6b73] hover:underline"
                                            >
                                                English <ExternalLink className="size-3.5" />
                                            </a>
                                            <a
                                                href={`${link}?lang=kn`}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex items-center gap-1 text-[#0e6b73] hover:underline"
                                            >
                                                ಕನ್ನಡ <ExternalLink className="size-3.5" />
                                            </a>
                                        </>
                                    ) : (
                                        link && (
                                            <Link href={link} className="inline-flex items-center gap-1 text-[#0e6b73] hover:underline">
                                                Open <ExternalLink className="size-3.5" />
                                            </Link>
                                        )
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </Section>
            )}

            {tab === 'feedback' && <FeedbackList items={feedback} showTopic />}

            {tab === 'history' && <VersionList items={history} showTopic />}
        </Page>
    );
}
