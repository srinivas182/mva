import { type ItemBody, ItemView } from '@/components/content/item-view';
import { Empty, Page, Section, StatusBadge } from '@/components/content/ui';
import { type Feedback, FeedbackForm, FeedbackList } from '@/components/studio/feedback';
import { type Version, VersionList } from '@/components/studio/history';
import { type Asset, chapterName, Count, Progress, StateChip, StateDot, type Summary } from '@/components/studio/ui';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { Link, router, usePage } from '@inertiajs/react';
import { Check, ExternalLink, Languages, MessageSquarePlus, Network, RefreshCw, Sparkles, Wand2 } from 'lucide-react';
import { useState } from 'react';

type Item = { id: number; type: string; body: ItemBody; status: string; version: number; updated_at: string | null } | null;
type Chunk = { id: number; chunk: string; label: string; title: string | null; status: string; version: number; scenes: number };
type QuestionRow = { id: number; level: number; stem: string; status: string; answer_type: string; version: number; paused: boolean };
type Props = {
    topic: {
        id: number;
        title: string;
        unit: { id: number; label: string; title: string };
        subject: string;
        subject_slug: string;
        exam: string;
        top_level: number;
    };
    summary: Summary;
    detail: Record<string, Item> & { video_set: Chunk[]; questions: QuestionRow[] };
    feedback: Feedback[];
    history: Version[];
    redrafts: { id: number; asset: string; summary: string | null; at: string | null }[];
    staff: { id: number; name: string }[];
    kannada: 'none' | 'unchecked' | 'checked';
    assets: Record<string, string>;
    canManage: boolean;
};

/** Parts a text redraft can change (scenes and videos are fixed in their own editors). */
const REDRAFTABLE = ['script', 'notes', 'key_formulas', 'flashcards', 'examiner_card', 'tips', 'traps', 'mind_map', 'questions'];

const LEVEL_NAMES: Record<number, string> = {
    1: 'Recall',
    2: 'Apply',
    3: 'Exam standard',
    4: 'Tough',
    5: 'Toughest NEET',
    6: 'JEE Main toughest',
    7: 'JEE Advanced',
};

/** Sprint 28A: everything for one topic on one screen — pick an asset on the left, see it on the right. */
export default function StudioTopic({ topic, summary, detail, feedback, history, redrafts, staff, kannada, assets }: Props) {
    const keys = Object.keys(assets);
    const fromUrl = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('asset') : null;
    const [asset, setAssetState] = useState<string>(fromUrl && keys.includes(fromUrl) ? fromUrl : 'script');
    const setAsset = (k: string) => {
        setAssetState(k);
        const url = new URL(window.location.href);
        url.searchParams.set('asset', k);
        window.history.replaceState(window.history.state, '', url);
    };
    const current: Asset & { because?: string } = summary.assets[asset];
    const mine = feedback.filter((f) => f.asset === asset);
    const [adding, setAdding] = useState(false);
    const [questionId, setQuestionId] = useState<string>('');
    const errors = usePage().props.errors as Record<string, string>;
    const pending = redrafts.filter((r) => r.asset === asset);
    const canRedraft = REDRAFTABLE.includes(asset) && current?.state !== 'missing' && mine.some((f) => f.kind === 'staff' || f.kind === 'report');
    const redraft = () =>
        router.post(
            `/studio/topics/${topic.id}/redraft`,
            { asset, question_id: asset === 'questions' ? questionId || null : null },
            { preserveScroll: true },
        );

    return (
        <Page
            title={topic.title}
            breadcrumbs={[
                { title: 'Content Studio', href: '/studio' },
                { title: topic.subject, href: `/studio/${topic.subject_slug}` },
                { title: topic.unit.title, href: `/studio/chapters/${topic.unit.id}` },
                { title: topic.title, href: `/studio/topics/${topic.id}` },
            ]}
            description={`${chapterName(topic.unit.label, topic.unit.title)}. ${topic.exam}, questions up to level ${topic.top_level}.`}
            actions={
                <Button variant="outline" asChild>
                    <Link href={`/hq/topics/${topic.id}`}>Generate and patterns</Link>
                </Button>
            }
        >
            <div className="grid gap-5 lg:grid-cols-[260px_1fr]">
                <aside className="space-y-3">
                    <div className="bg-card rounded-xl border p-4">
                        <div className="text-muted-foreground mb-2 text-xs font-semibold">Topic progress</div>
                        <Progress value={summary.progress} />
                        {summary.feedback > 0 && (
                            <div className="mt-2">
                                <Count n={summary.feedback} label="open feedback" tone="orange" />
                            </div>
                        )}
                    </div>
                    <div className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <div className="text-muted-foreground text-xs font-semibold">Study material</div>
                        <div className="flex flex-wrap gap-2">
                            <a
                                className="font-medium text-[#0e6b73] hover:underline"
                                href={`/studio/topics/${topic.id}/print`}
                                target="_blank"
                                rel="noreferrer"
                            >
                                Notes to print (English)
                            </a>
                            <a
                                className="font-medium text-[#0e6b73] hover:underline"
                                href={`/studio/topics/${topic.id}/print?lang=kn`}
                                target="_blank"
                                rel="noreferrer"
                            >
                                ಕನ್ನಡ
                            </a>
                        </div>
                        <div className="text-muted-foreground text-xs">
                            Kannada copy:{' '}
                            {kannada === 'none' ? 'not made yet' : kannada === 'unchecked' ? 'drafted with AI, not checked' : 'checked by an expert'}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {kannada !== 'checked' && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => router.post(`/studio/topics/${topic.id}/kannada`, {}, { preserveScroll: true })}
                                >
                                    <Languages className="mr-1 size-3.5" /> {kannada === 'none' ? 'Make Kannada copy' : 'Redo Kannada copy'}
                                </Button>
                            )}
                            {kannada === 'unchecked' && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => router.post(`/studio/topics/${topic.id}/kannada`, { checked: true }, { preserveScroll: true })}
                                >
                                    <Check className="mr-1 size-3.5" /> Kannada checked
                                </Button>
                            )}
                        </div>
                        {(errors?.kannada || errors?.mind_map) && (
                            <p role="alert" className="text-xs text-rose-700">
                                {errors.kannada ?? errors.mind_map}
                            </p>
                        )}
                    </div>
                    <nav aria-label="Assets" className="bg-card rounded-xl border p-2">
                        <ul>
                            {keys.map((k) => {
                                const a = summary.assets[k];
                                return (
                                    <li key={k}>
                                        <button
                                            type="button"
                                            onClick={() => setAsset(k)}
                                            aria-current={asset === k ? 'true' : undefined}
                                            className={cn(
                                                'flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm transition-colors',
                                                asset === k ? 'bg-[#0e6b73]/10 font-semibold text-[var(--brand-ink)]' : 'hover:bg-muted',
                                            )}
                                        >
                                            <StateDot state={a?.state ?? 'missing'} title={assets[k]} />
                                            <span className="flex-1">{assets[k]}</span>
                                            {a?.note && <span className="text-muted-foreground text-[11px]">{a.note}</span>}
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>
                </aside>

                <div className="min-w-0 space-y-5">
                    <Section
                        title={assets[asset]}
                        description={<StateChip state={current?.state ?? 'missing'} />}
                        actions={
                            <div className="flex flex-wrap gap-2">
                                <Button variant="outline" onClick={() => setAdding(true)}>
                                    <MessageSquarePlus className="mr-1 size-4" /> Add feedback
                                </Button>
                                {asset === 'mind_map' && (
                                    <Button
                                        variant={current?.state === 'missing' ? 'default' : 'outline'}
                                        onClick={() => router.post(`/studio/topics/${topic.id}/mind-map`, {}, { preserveScroll: true })}
                                    >
                                        <Network className="mr-1 size-4" /> {current?.state === 'missing' ? 'Make mind map' : 'Remake from pack'}
                                    </Button>
                                )}
                                {current?.link && (
                                    <Button asChild>
                                        <Link href={current.link}>
                                            {current.state === 'missing' ? 'Make it' : 'Open editor'} <ExternalLink className="ml-1 size-4" />
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        }
                    >
                        {current?.state === 'needs_update' && (
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900">
                                <span className="flex items-center gap-2">
                                    <RefreshCw className="size-4 shrink-0" />
                                    Built from {current.because ?? 'something'} that changed. Update it
                                    {asset.startsWith('video') ? ' (a rebuild reuses every scene that did not change)' : ''}, or confirm it is still
                                    right.
                                </span>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => router.post(`/studio/topics/${topic.id}/up-to-date`, { asset }, { preserveScroll: true })}
                                >
                                    Still right
                                </Button>
                            </div>
                        )}
                        {pending.map((r) => (
                            <Link
                                key={r.id}
                                href={`/studio/redrafts/${r.id}`}
                                className="mb-4 flex items-center gap-2 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900 hover:underline"
                            >
                                <Sparkles className="size-4 shrink-0" /> A redraft is waiting for your decision: {r.summary ?? 'open it to compare'}
                            </Link>
                        ))}
                        {adding && (
                            <div className="mb-4">
                                <FeedbackForm
                                    topicId={topic.id}
                                    asset={asset}
                                    staff={staff}
                                    questions={asset === 'questions' ? detail.questions : undefined}
                                    onDone={() => setAdding(false)}
                                />
                            </div>
                        )}
                        <AssetPreview asset={asset} current={current} detail={detail} topLevel={topic.top_level} />
                    </Section>
                    <FeedbackList
                        items={mine}
                        actions={
                            REDRAFTABLE.includes(asset) && (
                                <div className="flex flex-wrap items-center gap-2">
                                    {asset === 'questions' && (
                                        <select
                                            aria-label="Question to redraft"
                                            className="border-input bg-background h-9 max-w-56 rounded-md border px-2 text-sm"
                                            value={questionId}
                                            onChange={(e) => setQuestionId(e.target.value)}
                                        >
                                            <option value="">Choose a question</option>
                                            {detail.questions.map((q) => (
                                                <option key={q.id} value={q.id}>
                                                    L{q.level}: {q.stem.slice(0, 50)}
                                                </option>
                                            ))}
                                        </select>
                                    )}
                                    <Button onClick={redraft} disabled={!canRedraft || (asset === 'questions' && !questionId)}>
                                        <Wand2 className="mr-1 size-4" /> Redraft with AI
                                    </Button>
                                </div>
                            )
                        }
                    />
                    {(errors?.feedback || errors?.asset || errors?.question_id) && (
                        <p role="alert" className="text-sm text-rose-700">
                            {errors.feedback ?? errors.asset ?? errors.question_id}
                        </p>
                    )}
                    <VersionList items={history.filter((v) => v.asset === asset)} />
                </div>
            </div>
        </Page>
    );
}

function AssetPreview({ asset, current, detail, topLevel }: { asset: string; current: Asset; detail: Props['detail']; topLevel: number }) {
    if (asset === 'questions') {
        const levels = current.levels ?? {};
        const per = current.per_level ?? 5;
        return (
            <div className="space-y-5">
                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    {Array.from({ length: 7 }, (_, i) => i + 1).map((l) => {
                        const v = levels[l] ?? { approved: 0, waiting: 0 };
                        const needed = l <= topLevel;
                        const full = v.approved >= per;
                        return (
                            <div key={l} className={cn('rounded-lg border p-3', !needed && 'opacity-60')}>
                                <div className="flex items-center justify-between text-xs font-semibold">
                                    <span>
                                        L{l} {LEVEL_NAMES[l]}
                                    </span>
                                    {needed ? (
                                        <StateDot state={full ? 'approved' : v.approved + v.waiting > 0 ? 'in_progress' : 'missing'} />
                                    ) : (
                                        <span>stretch</span>
                                    )}
                                </div>
                                <div className="mt-1 text-lg font-bold tabular-nums">
                                    {v.approved}
                                    <span className="text-muted-foreground text-sm font-normal"> / {per} approved</span>
                                </div>
                                {v.waiting > 0 && <div className="text-muted-foreground text-xs">{v.waiting} waiting for review</div>}
                            </div>
                        );
                    })}
                </div>
                {detail.questions.length === 0 ? (
                    <Empty>No questions yet.</Empty>
                ) : (
                    <ul className="divide-y text-sm">
                        {detail.questions.map((q) => (
                            <li key={q.id} className="flex items-start gap-3 py-2">
                                <span className="w-8 shrink-0 text-xs font-semibold text-[#0e6b73]">L{q.level}</span>
                                <Link href={`/review/questions/${q.id}`} className="flex-1 hover:underline">
                                    {q.stem}
                                </Link>
                                <StatusBadge status={q.status} />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        );
    }
    if (asset === 'video_set') {
        return detail.video_set.length === 0 ? (
            <Empty>No video set yet. Make it from Generate and patterns.</Empty>
        ) : (
            <ol className="divide-y text-sm">
                {detail.video_set.map((c) => (
                    <li key={c.id} className="flex flex-wrap items-center justify-between gap-3 py-2.5">
                        <div>
                            <div className="font-medium">{c.label}</div>
                            <div className="text-muted-foreground text-xs">
                                {c.title ? `${c.title}, ` : ''}
                                {c.scenes} scenes, v{c.version}
                            </div>
                        </div>
                        <div className="flex items-center gap-3">
                            <StatusBadge status={c.status} />
                            <Link href={`/lessons/${c.id}`} className="text-[#0e6b73] hover:underline">
                                Open
                            </Link>
                        </div>
                    </li>
                ))}
            </ol>
        );
    }
    if (asset === 'script') {
        const concept = detail.video_set.find((c) => c.chunk === 'concept');
        return concept ? (
            <p className="text-sm">
                The concept lesson has {concept.scenes} scenes (version {concept.version}). Open the editor to read the narration and what appears on
                screen in each scene.
            </p>
        ) : (
            <Empty>No lesson script yet.</Empty>
        );
    }
    if (asset === 'scenes' || asset === 'video_en' || asset === 'video_kn') {
        const text: Record<string, string> = {
            scenes: 'Each scene of the concept lesson is built in the 3D scene builder, then approved by the subject expert.',
            video_en: 'The English video is built from the approved scenes with the English narration voice.',
            video_kn: 'The Kannada video uses the Kannada narration and voice. It is built once Kannada videos are switched on in HQ → Voice.',
        };
        return (
            <p className="text-sm">
                {text[asset]} {current.note && <span className="text-muted-foreground">({current.note})</span>}
            </p>
        );
    }
    const item = detail[asset] as Item;
    if (!item) return <Empty>Not made yet. Use Generate and patterns to make the topic pack.</Empty>;
    return (
        <div className="space-y-3">
            <div className="text-muted-foreground text-xs">
                Version {item.version}
                {item.updated_at ? `, updated ${item.updated_at}` : ''}
            </div>
            <ItemView type={item.type} body={item.body} />
        </div>
    );
}
