import { Empty, Page, Section, StatusBadge, Textarea } from '@/components/content/ui';
import { type PlayerHandle, VideoPlayer } from '@/components/content/video-player';
import { Button } from '@/components/ui/button';
import { Link, router, usePoll } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Circle, RefreshCw } from 'lucide-react';
import { useRef, useState } from 'react';

type Segment = {
    key: string;
    type: string;
    label: string;
    scene_index?: number;
    duration: number;
    start: number;
    state: string;
    scene_status?: string;
};
type Props = {
    video: {
        id: number;
        kind: string;
        title: string;
        status: string;
        version: number;
        sample: boolean;
        progress: { done: number; total: number; step: string } | null;
        error: string | null;
        built_at: string | null;
        costs: { last_build?: Record<string, number>; totals?: Record<string, number> } | null;
        subject: string;
        lesson_id: number;
        topic: string;
        plan: Segment[];
        output: { master: string; mp4: string; captions: string | null; duration: number; bytes: number; renditions: string[] } | null;
        notes: { id: number; at: number; segment: string | null; note: string; by: string; resolved: boolean }[];
        decisions: { decision: string; comment: string | null; by: string | null; at: string; version: number }[];
    };
    canEdit: boolean;
    canReview: boolean;
    mediaReady: { ffmpeg: boolean; renderer: boolean };
};

const STATUS: Record<string, string> = { building: 'running', ready: 'completed', draft: 'draft' };
const clock = (t: number) => `${Math.floor(t / 60)}:${String(Math.floor(t % 60)).padStart(2, '0')}`;
const mb = (b: number) => `${(b / 1024 / 1024).toFixed(1)} MB`;
const TYPE: Record<string, string> = { scene: '3D scene', presenter: 'Presenter', title: 'Title card' };

export default function VideoShow({ video, canEdit, canReview, mediaReady }: Props) {
    usePoll(4000, {}, { autoStart: video.status === 'building' });
    const player = useRef<PlayerHandle>(null);
    const [note, setNote] = useState('');
    const [comment, setComment] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const open = video.notes.filter((n) => !n.resolved);
    const segOf = (key: string | null) => video.plan.find((s) => s.key === key)?.label ?? '—';
    const last = video.costs?.last_build;

    const addNote = () =>
        router.post(
            `/videos/${video.id}/notes`,
            { at: Number((player.current?.time() ?? 0).toFixed(2)), note },
            { preserveScroll: true, onSuccess: () => setNote(''), onError: setErrors },
        );
    const decide = (decision: 'approve' | 'changes') =>
        router.post(
            `/videos/${video.id}/decision`,
            { decision, comment },
            { preserveScroll: true, onError: setErrors, onSuccess: () => setComment('') },
        );
    const rebuild = () =>
        video.kind === 'trap'
            ? router.post(`/lessons/${video.lesson_id}/trap-clips`, {}, { preserveScroll: true })
            : router.post(`/lessons/${video.lesson_id}/video`, {}, { preserveScroll: true, onError: setErrors });

    return (
        <Page
            title={video.kind === 'trap' ? video.title : `Lesson video — ${video.topic}`}
            breadcrumbs={[
                { title: 'Lessons', href: '/lessons' },
                { title: video.topic, href: `/lessons/${video.lesson_id}` },
                { title: video.kind === 'trap' ? 'Trap clip' : 'Video', href: `/videos/${video.id}` },
            ]}
            description={
                <span className="flex flex-wrap items-center gap-2">
                    {video.subject} <StatusBadge status={STATUS[video.status] ?? video.status} />
                    {video.version > 0 && <span>build {video.version}</span>}
                    {video.output && (
                        <span>
                            · {clock(video.output.duration)} · {video.output.renditions.join(', ')}
                        </span>
                    )}
                </span>
            }
            actions={
                canEdit && (
                    <>
                        <Button variant="outline" onClick={rebuild} disabled={video.status === 'building' || video.status === 'in_review'}>
                            <RefreshCw className="size-4" /> {video.version ? 'Rebuild changed parts' : 'Build'}
                        </Button>
                        {video.output && (video.status === 'ready' || video.status === 'changes_requested') && (
                            <Button onClick={() => router.post(`/videos/${video.id}/submit`, {}, { preserveScroll: true, onError: setErrors })}>
                                Send for expert review
                            </Button>
                        )}
                    </>
                )
            }
        >
            {video.sample && (
                <div className="flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0" /> Sample build: no voice is connected, so the narration is silent and the
                    captions show what will be said. Connect Sarvam (or Azure or Google) in HQ → Voice, then rebuild.
                </div>
            )}
            {(!mediaReady.ffmpeg || !mediaReady.renderer) && (
                <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                    The AI service cannot make videos yet ({!mediaReady.ffmpeg ? 'ffmpeg missing' : '3D renderer missing'}).
                </div>
            )}
            {(video.error || Object.keys(errors).length > 0) && (
                <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                    {video.error ?? Object.values(errors).join(' ')}
                </div>
            )}

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
                <div className="space-y-6">
                    {video.status === 'building' && video.progress && (
                        <Section title="Building" description={video.progress.step}>
                            <div className="bg-muted h-2 overflow-hidden rounded-full">
                                <div
                                    className="bg-primary h-full rounded-full transition-all"
                                    style={{ width: `${Math.round((video.progress.done / Math.max(1, video.progress.total)) * 100)}%` }}
                                />
                            </div>
                            <p className="text-muted-foreground mt-2 text-xs">This page updates by itself. Long lessons take a while to render.</p>
                        </Section>
                    )}
                    {video.output ? (
                        <VideoPlayer ref={player} master={video.output.master} captions={video.output.captions} mp4={video.output.mp4} />
                    ) : (
                        video.status !== 'building' && <Empty>Not built yet.</Empty>
                    )}

                    {video.plan.length > 0 && (
                        <Section
                            title="Parts"
                            description="Click a part to jump to it. On a rebuild, only parts whose scene, narration or voice changed are made again."
                        >
                            <ol className="divide-y">
                                {video.plan.map((s) => {
                                    const notes = open.filter((n) => n.segment === s.key).length;
                                    return (
                                        <li key={s.key}>
                                            <button
                                                type="button"
                                                onClick={() => player.current?.seek(s.start)}
                                                className="hover:bg-muted/50 grid w-full grid-cols-[56px_1fr_auto] items-center gap-3 px-2 py-2.5 text-left text-sm"
                                            >
                                                <span className="text-muted-foreground tabular-nums">{clock(s.start)}</span>
                                                <span>
                                                    <span className="font-medium">{s.label}</span>{' '}
                                                    <span className="text-muted-foreground">
                                                        · {TYPE[s.type] ?? s.type} · {s.duration.toFixed(1)}s
                                                    </span>
                                                    {s.scene_status && s.scene_status !== 'approved' && (
                                                        <span className="ml-2 text-xs text-amber-700">scene not approved</span>
                                                    )}
                                                </span>
                                                <span className="flex items-center gap-2 text-xs">
                                                    {notes > 0 && (
                                                        <span className="rounded-full bg-rose-100 px-2 py-0.5 font-semibold text-rose-800">
                                                            {notes} note{notes > 1 ? 's' : ''}
                                                        </span>
                                                    )}
                                                    <span className="text-muted-foreground">{s.state === 'reused' ? 'reused' : 'made'}</span>
                                                    {s.scene_index !== undefined && canEdit && (
                                                        <Link
                                                            href={`/lessons/${video.lesson_id}/scenes/${s.scene_index}`}
                                                            className="text-primary underline"
                                                            onClick={(e) => e.stopPropagation()}
                                                        >
                                                            Edit scene
                                                        </Link>
                                                    )}
                                                </span>
                                            </button>
                                        </li>
                                    );
                                })}
                            </ol>
                        </Section>
                    )}
                </div>

                <div className="space-y-6">
                    <Section title="Notes" description="Pause where something needs changing and add a note; it is tied to that part.">
                        {canReview && video.output && (
                            <div className="mb-4 space-y-2">
                                <Textarea placeholder="What should change at this moment?" value={note} onChange={(e) => setNote(e.target.value)} />
                                {errors.note && <p className="text-sm text-rose-600">{errors.note}</p>}
                                <Button size="sm" variant="outline" onClick={addNote} disabled={!note.trim()}>
                                    Add note at current time
                                </Button>
                            </div>
                        )}
                        {video.notes.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No notes.</p>
                        ) : (
                            <ul className="space-y-3 text-sm">
                                {video.notes.map((n) => (
                                    <li key={n.id} className="flex items-start gap-2">
                                        {n.resolved ? (
                                            <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                        ) : (
                                            <Circle className="mt-0.5 size-4 shrink-0 text-rose-600" />
                                        )}
                                        <div className="flex-1">
                                            <button
                                                type="button"
                                                className="text-primary font-medium tabular-nums underline"
                                                onClick={() => player.current?.seek(n.at)}
                                            >
                                                {clock(n.at)}
                                            </button>{' '}
                                            <span className="text-muted-foreground">
                                                · {segOf(n.segment)} · {n.by}
                                            </span>
                                            <div className={n.resolved ? 'text-muted-foreground line-through' : ''}>{n.note}</div>
                                        </div>
                                        {canEdit && !n.resolved && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => router.post(`/videos/${video.id}/notes/${n.id}/resolve`, {}, { preserveScroll: true })}
                                            >
                                                Done
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Section>

                    {canReview && video.status === 'in_review' && (
                        <Section
                            title="Your decision"
                            description="Approval needs a real voice, an approved script, approved scenes and no open notes."
                        >
                            <Textarea
                                placeholder="Comment (optional when you added notes)"
                                value={comment}
                                onChange={(e) => setComment(e.target.value)}
                            />
                            {(errors.video || errors.comment) && <p className="mt-2 text-sm text-rose-600">{errors.video ?? errors.comment}</p>}
                            <div className="mt-3 flex gap-2">
                                <Button className="bg-emerald-600 hover:bg-emerald-700" onClick={() => decide('approve')}>
                                    Approve video
                                </Button>
                                <Button variant="outline" onClick={() => decide('changes')}>
                                    Ask for changes
                                </Button>
                            </div>
                        </Section>
                    )}

                    {last && (
                        <Section title="Last build">
                            <dl className="grid grid-cols-2 gap-y-1 text-sm">
                                <dt className="text-muted-foreground">Parts made / reused</dt>
                                <dd className="text-right tabular-nums">
                                    {last.segments_made} / {last.segments_reused}
                                </dd>
                                <dt className="text-muted-foreground">Voice characters</dt>
                                <dd className="text-right tabular-nums">{(last.tts_characters ?? 0).toLocaleString('en-IN')}</dd>
                                <dt className="text-muted-foreground">Presenter seconds</dt>
                                <dd className="text-right tabular-nums">{Math.round(last.avatar_seconds ?? 0)}</dd>
                                <dt className="text-muted-foreground">Render time</dt>
                                <dd className="text-right tabular-nums">{Math.round((last.render_seconds ?? 0) / 6) / 10} min</dd>
                                <dt className="text-muted-foreground">Storage (all qualities)</dt>
                                <dd className="text-right tabular-nums">{mb(last.storage_bytes ?? 0)}</dd>
                            </dl>
                        </Section>
                    )}

                    {video.decisions.length > 0 && (
                        <Section title="History">
                            <ul className="space-y-1 text-sm">
                                {video.decisions.map((d, i) => (
                                    <li key={i}>
                                        <span className="font-medium">{d.decision.replace('_', ' ')}</span> · build {d.version} · {d.by} ·{' '}
                                        <span className="text-muted-foreground">{d.at}</span>
                                        {d.comment && <div className="text-muted-foreground">“{d.comment}”</div>}
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    )}
                </div>
            </div>
        </Page>
    );
}
