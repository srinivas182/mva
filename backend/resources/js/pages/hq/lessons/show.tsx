import { Page, Section, StatusBadge, Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Link, router, usePoll } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { useState } from 'react';

type Scene = {
    index: number;
    order: number;
    narration: string;
    visual: string;
    models_needed: string[];
    checkpoint_question: string | null;
    built: { status: string; version: number; duration: number; objects: number; drafted_by: string } | null;
};
type VideoRow = {
    id: number;
    title: string;
    status: string;
    version: number;
    sample: boolean;
    progress: { done: number; total: number; step: string } | null;
    duration: number | null;
    error: string | null;
};
type VideoSettings = { presenter: boolean; opening_line: string; closing_line: string; encouragement_line: string };
type Props = {
    lesson: { id: number; topic: string; subject: string; script_status: string };
    scenes: Scene[];
    canEdit: boolean;
    media: { video: (VideoRow & { settings: VideoSettings }) | null; traps: VideoRow[] };
    defaultVideoSettings: VideoSettings;
};
const VSTATUS: Record<string, string> = { building: 'running', ready: 'completed', draft: 'draft' };
const clock = (t: number) => `${Math.floor(t / 60)}:${String(Math.floor(t % 60)).padStart(2, '0')}`;
const STATUS: Record<string, string> = { draft: 'draft', in_review: 'in_review', changes_requested: 'changes_requested', approved: 'approved' };

function VideoPanel({
    lessonId,
    video,
    defaults,
    canEdit,
    allBuilt,
}: {
    lessonId: number;
    video: Props['media']['video'];
    defaults: VideoSettings;
    canEdit: boolean;
    allBuilt: boolean;
}) {
    const [settings, setSettings] = useState<VideoSettings>(video?.settings ?? defaults);
    const [error, setError] = useState<string | null>(null);
    const build = () => router.post(`/lessons/${lessonId}/video`, { ...settings }, { onError: (e) => setError(Object.values(e).join(' ')) });
    return (
        <Section
            title="Lesson video"
            description="Presenter opening → every scene with narration and captions → summary and encouragement. Rebuilds reuse parts that did not change."
            actions={
                video && (
                    <Button size="sm" variant="outline" asChild>
                        <Link href={`/videos/${video.id}`}>Open video</Link>
                    </Button>
                )
            }
        >
            {video && (
                <p className="mb-3 flex flex-wrap items-center gap-2 text-sm">
                    <StatusBadge status={VSTATUS[video.status] ?? video.status} />
                    {video.duration !== null && <span>{clock(video.duration)}</span>}
                    {video.sample && <span className="text-amber-700">sample voice</span>}
                    {video.progress && <span className="text-muted-foreground">{video.progress.step}</span>}
                    {video.error && <span className="text-rose-700">{video.error}</span>}
                </p>
            )}
            {canEdit && (
                <div className="grid gap-3">
                    <label className="grid gap-1 text-sm">
                        Opening line
                        <Textarea
                            rows={2}
                            value={settings.opening_line}
                            onChange={(e) => setSettings({ ...settings, opening_line: e.target.value })}
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        Summary line
                        <Textarea
                            rows={2}
                            value={settings.closing_line}
                            onChange={(e) => setSettings({ ...settings, closing_line: e.target.value })}
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        Encouragement line
                        <Textarea
                            rows={2}
                            value={settings.encouragement_line}
                            onChange={(e) => setSettings({ ...settings, encouragement_line: e.target.value })}
                        />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="accent-primary"
                            checked={settings.presenter}
                            onChange={(e) => setSettings({ ...settings, presenter: e.target.checked })}
                        />
                        Use the presenter for these lines (otherwise a title card with the voice)
                    </label>
                    {error && <p className="text-sm text-rose-700">{error}</p>}
                    <div>
                        <Button onClick={build} disabled={!allBuilt || video?.status === 'building' || video?.status === 'in_review'}>
                            {video?.version ? 'Rebuild video' : 'Build video'}
                        </Button>
                        <Button
                            variant="outline"
                            className="ml-2"
                            disabled={!allBuilt}
                            onClick={() =>
                                router.post(
                                    `/lessons/${lessonId}/video`,
                                    { language: 'kn' },
                                    { onError: (e) => setError(Object.values(e).join(' ')) },
                                )
                            }
                        >
                            Build Kannada video
                        </Button>
                        {!allBuilt && <span className="text-muted-foreground ml-3 text-sm">Build every scene first.</span>}
                    </div>
                </div>
            )}
        </Section>
    );
}

export default function LessonShow({ lesson, scenes, canEdit, media, defaultVideoSettings }: Props) {
    usePoll(5000, { only: ['media'] }, { autoStart: [media.video, ...media.traps].some((v) => v?.status === 'building') });
    const [busy, setBusy] = useState(false);
    const missing = scenes.filter((s) => !s.built).length;
    const draftAll = () => {
        setBusy(true);
        router.post(`/lessons/${lesson.id}/draft`, {}, { preserveScroll: true, onFinish: () => setBusy(false) });
    };
    const total = scenes.reduce((n, s) => n + (s.built?.duration ?? 0), 0);

    return (
        <Page
            title={lesson.topic}
            breadcrumbs={[
                { title: 'Lessons', href: '/lessons' },
                { title: lesson.topic, href: `/lessons/${lesson.id}` },
            ]}
            description={
                <span className="flex flex-wrap items-center gap-2">
                    {lesson.subject} · {scenes.length} scenes{total ? ` · about ${Math.round(total / 6) / 10} minutes` : ''} · script{' '}
                    <StatusBadge status={lesson.script_status} />
                </span>
            }
            actions={
                canEdit &&
                missing > 0 && (
                    <Button onClick={draftAll} disabled={busy}>
                        <Sparkles className="size-4" /> {busy ? 'Drafting…' : `Draft ${missing} scene${missing > 1 ? 's' : ''} with AI`}
                    </Button>
                )
            }
        >
            {lesson.script_status !== 'approved' && (
                <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    The lesson script is not approved yet. You can build scenes now, but the video is made only from an approved script.
                </div>
            )}
            <div className="grid gap-6 lg:grid-cols-2">
                <VideoPanel lessonId={lesson.id} video={media.video} defaults={defaultVideoSettings} canEdit={canEdit} allBuilt={missing === 0} />
                <Section
                    title="Trap clips"
                    description="20–30 second clips, one per trap of this topic. They feed the night tips."
                    actions={
                        canEdit && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => router.post(`/lessons/${lesson.id}/trap-clips`, {}, { preserveScroll: true })}
                            >
                                {media.traps.length ? 'Rebuild clips' : 'Make clips'}
                            </Button>
                        )
                    }
                >
                    {media.traps.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No clips yet.</p>
                    ) : (
                        <ul className="divide-y text-sm">
                            {media.traps.map((t) => (
                                <li key={t.id} className="flex items-center justify-between gap-2 py-2">
                                    <Link href={`/videos/${t.id}`} className="hover:underline">
                                        {t.title}
                                    </Link>
                                    <span className="flex items-center gap-2">
                                        {t.duration !== null && <span className="text-muted-foreground text-xs">{clock(t.duration)}</span>}
                                        <StatusBadge status={VSTATUS[t.status] ?? t.status} />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
            </div>

            <ol className="space-y-3">
                {scenes.map((s) => (
                    <li key={s.index}>
                        <Section className="p-0 md:p-0">
                            <div className="grid gap-4 p-5 md:grid-cols-[48px_1fr_auto] md:items-center">
                                <div className="bg-primary/10 text-primary flex size-10 items-center justify-center rounded-full font-bold">
                                    {s.order}
                                </div>
                                <div className="space-y-1">
                                    <p className="text-sm leading-relaxed">{s.narration}</p>
                                    <p className="text-muted-foreground text-xs">
                                        On screen: {s.visual || '—'}
                                        {s.models_needed.length > 0 && ` · Models: ${s.models_needed.join(', ')}`}
                                    </p>
                                </div>
                                <div className="flex items-center gap-3 md:flex-col md:items-end">
                                    {s.built ? (
                                        <>
                                            <StatusBadge status={STATUS[s.built.status] ?? s.built.status} />
                                            <span className="text-muted-foreground text-xs">
                                                v{s.built.version} · {s.built.objects} objects · {s.built.duration}s
                                            </span>
                                        </>
                                    ) : (
                                        <span className="text-muted-foreground text-xs">Not built</span>
                                    )}
                                    <Button size="sm" variant={s.built ? 'outline' : 'default'} asChild>
                                        <Link href={`/lessons/${lesson.id}/scenes/${s.index}`}>{s.built ? 'Open builder' : 'Build scene'}</Link>
                                    </Button>
                                </div>
                            </div>
                        </Section>
                    </li>
                ))}
            </ol>
        </Page>
    );
}
