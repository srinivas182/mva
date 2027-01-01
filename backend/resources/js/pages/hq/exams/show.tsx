import { AiBanner, type AiStatus, Empty, LEVELS, Page, Section, StatusBadge } from '@/components/content/ui';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, useForm, usePoll } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Link2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';

type TopicRow = { id: number; title: string; linked: { id: number; exam: string; title: string }[]; questions: Record<string, number> };
type UnitRow = { id: number; label: string; title: string; section: string | null; topics: TopicRow[] };
type SubjectRow = { id: number; name: string; units: UnitRow[] };
type Props = {
    exam: { id: number; code: string; name: string; answer_types: string[] };
    ai: AiStatus;
    imports: { id: number; name: string; status: string; error: string | null; created_at: string; confirmed_at: string | null }[];
    subjects: SubjectRow[];
};

export default function ExamShow({ exam, ai, imports, subjects }: Props) {
    const reading = imports.some((i) => i.status === 'uploaded');
    usePoll(3000, { only: ['imports'] }, { autoStart: reading });

    const upload = useForm<{ file: File | null }>({ file: null });
    const [open, setOpen] = useState<Record<number, boolean>>({});
    const [selected, setSelected] = useState<number[]>([]);
    const [levels, setLevels] = useState<number[]>([1, 2, 3, 4, 5, 6, 7]);
    const [perLevel, setPerLevel] = useState(2);
    const [videoSet, setVideoSet] = useState(true);
    const [busy, setBusy] = useState(false);

    const toggle = (ids: number[], on: boolean) => setSelected((s) => (on ? [...new Set([...s, ...ids])] : s.filter((x) => !ids.includes(x))));
    const totalTopics = subjects.reduce((n, s) => n + s.units.reduce((m, u) => m + u.topics.length, 0), 0);

    const submitUpload = (e: FormEvent) => {
        e.preventDefault();
        upload.post(`/hq/exams/${exam.id}/syllabus`, { forceFormData: true });
    };

    const generate = () => {
        setBusy(true);
        router.post(
            '/hq/generation',
            { topic_ids: selected, levels, per_level: perLevel, include_pack: true, video_set: videoSet },
            { preserveScroll: true, onFinish: () => setBusy(false), onSuccess: () => setSelected([]) },
        );
    };

    return (
        <Page
            title={exam.name}
            breadcrumbs={[
                { title: 'Exams', href: '/hq/exams' },
                { title: exam.name, href: `/hq/exams/${exam.id}` },
            ]}
            description={`${subjects.length} subjects · ${totalTopics} topics`}
            actions={
                <>
                    <Button variant="outline" asChild>
                        <Link href={`/hq/exams/${exam.id}/patterns`}>Pattern catalogue</Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={`/hq/exams/${exam.id}/papers`}>Past papers</Link>
                    </Button>
                </>
            }
        >
            <AiBanner ai={ai} />

            <Section
                title="Syllabus"
                description="Upload the official syllabus PDF. You check and correct the topic list before anything is generated from it."
            >
                <form onSubmit={submitUpload} className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-2">
                        <Label htmlFor="file">Syllabus PDF</Label>
                        <Input id="file" type="file" accept="application/pdf" onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)} />
                        <InputError message={upload.errors.file} />
                    </div>
                    <Button disabled={!upload.data.file || upload.processing}>Upload and read</Button>
                </form>
                {imports.length > 0 && (
                    <ul className="mt-4 divide-y text-sm">
                        {imports.map((i) => (
                            <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div>
                                    <span className="font-medium">{i.name}</span>
                                    <span className="text-muted-foreground ml-2">{i.confirmed_at ?? i.created_at}</span>
                                    {i.error && <div className="text-rose-600">{i.error}</div>}
                                </div>
                                <div className="flex items-center gap-2">
                                    <StatusBadge status={i.status} />
                                    {i.status !== 'uploaded' && (
                                        <Button size="sm" variant={i.status === 'parsed' ? 'default' : 'ghost'} asChild>
                                            <Link href={`/hq/syllabus-imports/${i.id}`}>{i.status === 'parsed' ? 'Check and confirm' : 'View'}</Link>
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Section>

            <Section
                title="Curriculum"
                description="Tick topics to generate. Linked topics share lessons with another exam; each exam gets its own questions."
                actions={
                    selected.length > 0 && (
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <div className="flex flex-wrap gap-2">
                                {[1, 2, 3, 4, 5, 6, 7].map((l) => (
                                    <label key={l} className="flex items-center gap-1">
                                        <Checkbox
                                            checked={levels.includes(l)}
                                            onCheckedChange={(on) => setLevels(on ? [...levels, l].sort() : levels.filter((x) => x !== l))}
                                        />
                                        {LEVELS[l]}
                                    </label>
                                ))}
                            </div>
                            <label className="flex items-center gap-1">
                                Per pattern & level
                                <Input
                                    type="number"
                                    min={1}
                                    max={5}
                                    className="h-8 w-16"
                                    value={perLevel}
                                    onChange={(e) => setPerLevel(Number(e.target.value))}
                                />
                            </label>
                            <label className="flex items-center gap-1">
                                <input type="checkbox" checked={videoSet} onChange={(e) => setVideoSet(e.target.checked)} />
                                Video set (6 short chunks)
                            </label>
                            <Button onClick={generate} disabled={busy || levels.length === 0}>
                                Generate for {selected.length} topic{selected.length > 1 ? 's' : ''}
                            </Button>
                        </div>
                    )
                }
            >
                {subjects.length === 0 && <Empty>No curriculum yet. Upload and confirm the syllabus first.</Empty>}
                <div className="space-y-6">
                    {subjects.map((s) => (
                        <div key={s.id}>
                            <h3 className="mb-2 font-semibold">{s.name}</h3>
                            <div className="divide-y rounded-lg border">
                                {s.units.map((u) => {
                                    const ids = u.topics.map((t) => t.id);
                                    const all = ids.every((id) => selected.includes(id));
                                    const isOpen = open[u.id];
                                    return (
                                        <div key={u.id}>
                                            <div className="flex items-center gap-3 px-3 py-2">
                                                <Checkbox
                                                    checked={all}
                                                    onCheckedChange={(on) => toggle(ids, !!on)}
                                                    aria-label={`Select all topics in ${u.title}`}
                                                />
                                                <button
                                                    type="button"
                                                    className="flex flex-1 items-center gap-2 text-left"
                                                    onClick={() => setOpen({ ...open, [u.id]: !isOpen })}
                                                >
                                                    {isOpen ? <ChevronDown className="size-4" /> : <ChevronRight className="size-4" />}
                                                    <span className="text-muted-foreground w-8 text-xs">{u.label}</span>
                                                    <span className="font-medium">{u.title}</span>
                                                    {u.section && <span className="text-muted-foreground text-xs">· {u.section}</span>}
                                                </button>
                                                <span className="text-muted-foreground text-xs">{u.topics.length} topics</span>
                                            </div>
                                            {isOpen && (
                                                <ul className="bg-muted/30 border-t">
                                                    {u.topics.map((t) => (
                                                        <li key={t.id} className="flex items-start gap-3 px-3 py-2 pl-10 text-sm">
                                                            <Checkbox
                                                                checked={selected.includes(t.id)}
                                                                onCheckedChange={(on) => toggle([t.id], !!on)}
                                                            />
                                                            <div className="flex-1">
                                                                <Link href={`/hq/topics/${t.id}`} className="hover:underline">
                                                                    {t.title}
                                                                </Link>
                                                                {t.linked.length > 0 && (
                                                                    <div className="text-muted-foreground mt-0.5 flex items-center gap-1 text-xs">
                                                                        <Link2 className="size-3" /> Shares lessons with{' '}
                                                                        {t.linked.map((l) => l.exam).join(', ')}
                                                                    </div>
                                                                )}
                                                            </div>
                                                            <span className="text-muted-foreground text-xs whitespace-nowrap">
                                                                {(t.questions.in_review ?? 0) + (t.questions.changes_requested ?? 0)} in review ·{' '}
                                                                {t.questions.approved ?? 0} approved
                                                            </span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </div>
            </Section>
        </Page>
    );
}
