import { Page, Section, StatusBadge } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Link, router } from '@inertiajs/react';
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
type Props = { lesson: { id: number; topic: string; subject: string; script_status: string }; scenes: Scene[]; canEdit: boolean };
const STATUS: Record<string, string> = { draft: 'draft', in_review: 'in_review', changes_requested: 'changes_requested', approved: 'approved' };

export default function LessonShow({ lesson, scenes, canEdit }: Props) {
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
