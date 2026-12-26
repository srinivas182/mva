import { SceneView } from '@/components/content/scene-view';
import { Page, Section, StatusBadge, Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Link, router } from '@inertiajs/react';
import {
    emptyScene,
    validateScene,
    type CameraPreset,
    type EventAction,
    type SceneDoc,
    type SceneEvent,
    type SceneObject,
    type SpecimenPreset,
    type Vec3,
} from '@mva/scene-engine';
import { ChevronLeft, ChevronRight, Pause, Play, Plus, Sparkles, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

type LibraryModel = { id: number; name: string; parts: string[]; status: string; url: string };
type Props = {
    lesson: { id: number; topic: string; subject: string; scene_count: number };
    index: number;
    script: {
        order: number;
        narration: string;
        visual: string;
        models_needed: string[];
        checkpoint_question: string | null;
        suggested_duration: number;
    };
    scene: {
        id: number;
        doc: SceneDoc;
        status: string;
        version: number;
        drafted_by: string;
        decisions: { decision: string; comment: string | null; by: string | null; at: string }[];
    } | null;
    library: LibraryModel[];
    canEdit: boolean;
    canReview: boolean;
};

const CAMERAS: CameraPreset[] = ['front', 'side', 'top', 'three_quarter', 'close_up', 'orbit'];
const ACTIONS: EventAction[] = ['show', 'hide', 'move', 'rotate', 'highlight', 'explode', 'camera', 'set'];
const select = 'border-input h-8 rounded-md border bg-white px-2 text-sm';
const num = 'h-8 w-full rounded-md border border-input bg-white px-2 text-sm tabular-nums';
const STATUS: Record<string, string> = { draft: 'draft', in_review: 'in_review', changes_requested: 'changes_requested', approved: 'approved' };
const uid = (p: string, doc: SceneDoc) => {
    let i = 1;
    while (doc.objects.some((o) => o.id === `${p}-${i}`)) i++;
    return `${p}-${i}`;
};
const nameOf = (o: SceneObject) =>
    o.name ??
    (o.kind === 'label' || o.kind === 'text'
        ? o.text
        : o.kind === 'rays'
          ? 'Ray diagram'
          : o.kind === 'board' || o.kind === 'slide'
            ? (o.title ?? o.kind)
            : o.kind === 'equation'
              ? o.tex
              : o.kind === 'graph'
                ? `Graph: y = ${o.expr}`
                : o.kind === 'specimen'
                  ? (SPECIMENS.find((x) => x.preset === o.preset)?.label ?? o.preset)
                  : o.id);

/** Sprint 21E: exact specimens built by MVA in the engine (named parts can be labelled and highlighted). */
const SPECIMENS: { preset: SpecimenPreset; label: string; value?: number; focalLength?: number }[] = [
    { preset: 'blood_cells', label: 'Blood cells' },
    { preset: 'mitochondrion', label: 'Mitochondrion (cut open)' },
    { preset: 'stomata', label: 'Stoma (set 0 closed – 1 open)', value: 1 },
    { preset: 'root_dicot', label: 'Dicot root section' },
    { preset: 'root_monocot', label: 'Monocot root section' },
    { preset: 'stem_dicot', label: 'Dicot stem section' },
    { preset: 'stem_monocot', label: 'Monocot stem section' },
    { preset: 'meter_bridge', label: 'Meter bridge (set the jockey in cm)', value: 50 },
    { preset: 'optical_bench', label: 'Optical bench (set the object distance in cm)', value: 45, focalLength: 15 },
    // Sprint 22F: set 2
    { preset: 'eye', label: 'Human eye (set the object distance in cm: the lens focuses)', value: 1000 },
    { preset: 'ear', label: 'Human ear (set 0–1: the sound pulse moves along its path)', value: 0 },
    { preset: 'chromosome', label: 'Chromosome (set 0 metacentric, 1 sub-, 2 acro-, 3 telocentric)', value: 0 },
    { preset: 'sperm', label: 'Human sperm (set 0–1: the tail beats)', value: 0 },
    { preset: 'ovum', label: 'Human ovum (secondary oocyte)' },
    { preset: 'blastocyst', label: 'Blastocyst' },
    { preset: 'bacterium', label: 'Bacterium (rod, with capsule, pili and flagellum)' },
    { preset: 'bacteriophage', label: 'Bacteriophage (set 0–1: the sheath contracts and injects DNA)', value: 0 },
    { preset: 'hiv', label: 'HIV' },
    // Sprint 23G: set 3
    { preset: 'endocrine', label: 'Endocrine glands map' },
    { preset: 'ovary_section', label: 'Ovary section (set 0–1: a follicle matures, ovulates, becomes the corpus luteum)', value: 0.5 },
    { preset: 'anther', label: 'Anther TS (four microsporangia, wall layers, pollen)' },
    { preset: 'ovule', label: 'Anatropous ovule (embryo sac: 7 cells, 8 nuclei)' },
    { preset: 'flower_ls', label: 'Flower LS' },
    { preset: 'maize_grain', label: 'Maize grain LS' },
    { preset: 'male_reproductive', label: 'Male reproductive system' },
    { preset: 'xylem_phloem', label: 'Xylem and phloem cells (set 0–1: water rises, food moves)', value: 0 },
    // Sprint 24G: set 4
    { preset: 'neuron', label: 'Neuron and synapse (set 0–1: the impulse travels, then crosses the synapse)', value: 0 },
    { preset: 'nephron', label: 'Nephron (set 0–1: filtrate moves from glomerulus to collecting duct)', value: 0 },
    { preset: 'heart_section', label: 'Heart section (chambers, valves, great vessels)' },
    { preset: 'alveoli', label: 'Alveoli with capillaries (gas exchange)' },
    { preset: 'sarcomere', label: 'Sarcomere (set 0–1: contracts; A band stays, I band and H zone shorten)', value: 0 },
    { preset: 'dna_replication', label: 'DNA replication fork (set 0–1: the fork opens)', value: 0 },
    { preset: 'transcription_translation', label: 'Transcription and translation (set 0–1)', value: 0 },
    { preset: 'cell_division', label: 'Mitosis (set 0–1: interphase to cytokinesis)', value: 0 },
    { preset: 'leaf_section', label: 'Leaf section with a chloroplast' },
    { preset: 'double_fertilisation', label: 'Double fertilisation (set 0–1: pollen tube grows, then fusion)', value: 0 },
];

/** Sprint 18A: board steps and slide bullets edited as lines "seconds | text". */
const toLines = (items: { t: number; text: string }[]) => items.map((x) => `${x.t} | ${x.text}`).join('\n');
const fromLines = (text: string) =>
    text
        .split('\n')
        .map((l) => l.trim())
        .filter(Boolean)
        .map((l) => {
            const [t, ...rest] = l.split('|');
            const body = rest.join('|').trim();
            return { t: Math.max(0, Number(t) || 0), text: body, math: /\\|\^|_/.test(body) || undefined };
        });

function Vec({ value, onChange, step = 0.1, disabled }: { value: Vec3; onChange: (v: Vec3) => void; step?: number; disabled?: boolean }) {
    return (
        <div className="grid grid-cols-3 gap-1">
            {value.map((n, i) => (
                <input
                    key={i}
                    type="number"
                    step={step}
                    disabled={disabled}
                    className={num}
                    aria-label={['x', 'y', 'z'][i]}
                    value={Number(n.toFixed(3))}
                    onChange={(e) => onChange(value.map((x, j) => (j === i ? Number(e.target.value) : x)) as Vec3)}
                />
            ))}
        </div>
    );
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <label className="grid gap-1 text-xs font-medium text-[var(--brand-ink)]">
            {label}
            {children}
        </label>
    );
}

export default function Builder({ lesson, index, script, scene, library, canEdit, canReview }: Props) {
    const initial = useMemo(() => scene?.doc ?? emptyScene(script.suggested_duration), [scene, script.suggested_duration]);
    const [doc, setDoc] = useState<SceneDoc>(initial);
    const [dirty, setDirty] = useState(false);
    const [time, setTime] = useState(0);
    const [playing, setPlaying] = useState(false);
    const [selected, setSelected] = useState<string | null>(null);
    const [free, setFree] = useState(false);
    const [serverErrors, setServerErrors] = useState<string[]>([]);
    const [comment, setComment] = useState('');
    const last = useRef<number | null>(null);
    const editable = canEdit && scene?.status !== 'in_review';

    useEffect(() => {
        setDoc(initial);
        setDirty(false);
        setTime(0);
    }, [initial]);

    useEffect(() => {
        if (!playing) return;
        let frame = 0;
        const tick = (now: number) => {
            if (last.current !== null) {
                setTime((t) => {
                    const next = t + (now - (last.current as number)) / 1000;
                    if (next >= doc.duration) {
                        setPlaying(false);
                        return doc.duration;
                    }
                    return next;
                });
            }
            last.current = now;
            frame = requestAnimationFrame(tick);
        };
        frame = requestAnimationFrame(tick);
        return () => {
            cancelAnimationFrame(frame);
            last.current = null;
        };
    }, [playing, doc.duration]);

    const change = (next: SceneDoc) => {
        setDoc(next);
        setDirty(true);
    };
    const updateObject = (id: string, patch: Partial<SceneObject>) =>
        change({ ...doc, objects: doc.objects.map((o) => (o.id === id ? ({ ...o, ...patch } as SceneObject) : o)) });
    const updateEvent = (i: number, patch: Partial<SceneEvent>) =>
        change({ ...doc, events: doc.events.map((e, j) => (j === i ? { ...e, ...patch } : e)) });
    const addObject = (o: SceneObject) => {
        change({ ...doc, objects: [...doc.objects, o], events: [...doc.events, { t: Number(time.toFixed(1)), action: 'show', target: o.id }] });
        setSelected(o.id);
    };
    const removeObject = (id: string) => {
        change({ ...doc, objects: doc.objects.filter((o) => o.id !== id), events: doc.events.filter((e) => e.target !== id) });
        setSelected(null);
    };

    const errors = validateScene(doc);
    const sel = doc.objects.find((o) => o.id === selected) ?? null;
    const modelUrl = (id: number) => library.find((m) => m.id === id)?.url ?? `/models/${id}/file`;
    const partsOf = (objectId?: string) => {
        const o = doc.objects.find((x) => x.id === objectId);
        return o?.kind === 'model' ? (library.find((m) => m.id === o.modelId)?.parts ?? []) : [];
    };
    const events = doc.events.map((e, i) => ({ e, i })).sort((a, b) => a.e.t - b.e.t);
    const base = `/lessons/${lesson.id}/scenes/${index}`;

    const save = () =>
        router.put(
            base,
            { doc: JSON.parse(JSON.stringify(doc)) as Record<string, never> },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirty(false);
                    setServerErrors([]);
                },
                onError: (e) => setServerErrors(Object.values(e)),
            },
        );
    const draft = () => router.post(`/lessons/${lesson.id}/draft`, { index, overwrite: true }, { preserveScroll: true });
    const submit = () => router.post(`${base}/submit`, {}, { preserveScroll: true });
    const decide = (decision: 'approve' | 'changes') =>
        router.post(
            `${base}/decision`,
            { decision, comment },
            { preserveScroll: true, onError: (e) => setServerErrors(Object.values(e)), onSuccess: () => setComment('') },
        );

    return (
        <Page
            title={`Scene ${index + 1} of ${lesson.scene_count} — ${lesson.topic}`}
            breadcrumbs={[
                { title: 'Lessons', href: '/lessons' },
                { title: lesson.topic, href: `/lessons/${lesson.id}` },
                { title: `Scene ${index + 1}`, href: base },
            ]}
            description={
                <span className="flex flex-wrap items-center gap-2">
                    {lesson.subject}
                    {scene ? <StatusBadge status={STATUS[scene.status] ?? scene.status} /> : 'Not built yet'}
                    {scene && (
                        <span>
                            v{scene.version}
                            {scene.drafted_by === 'ai' ? ' · AI draft' : ''}
                        </span>
                    )}
                    {dirty && <span className="font-semibold text-amber-700">Unsaved changes</span>}
                </span>
            }
            actions={
                <>
                    <Button variant="ghost" size="icon" disabled={index === 0} asChild={index > 0} aria-label="Previous scene">
                        {index > 0 ? (
                            <Link href={`/lessons/${lesson.id}/scenes/${index - 1}`}>
                                <ChevronLeft className="size-4" />
                            </Link>
                        ) : (
                            <ChevronLeft className="size-4" />
                        )}
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        disabled={index >= lesson.scene_count - 1}
                        asChild={index < lesson.scene_count - 1}
                        aria-label="Next scene"
                    >
                        {index < lesson.scene_count - 1 ? (
                            <Link href={`/lessons/${lesson.id}/scenes/${index + 1}`}>
                                <ChevronRight className="size-4" />
                            </Link>
                        ) : (
                            <ChevronRight className="size-4" />
                        )}
                    </Button>
                    {editable && (
                        <>
                            <Button variant="outline" onClick={draft}>
                                <Sparkles className="size-4" /> {scene ? 'Redraft with AI' : 'Draft with AI'}
                            </Button>
                            <Button onClick={save} disabled={!dirty || errors.length > 0}>
                                Save
                            </Button>
                            {scene && !dirty && (scene.status === 'draft' || scene.status === 'changes_requested') && (
                                <Button variant="outline" onClick={submit}>
                                    Send for expert review
                                </Button>
                            )}
                        </>
                    )}
                </>
            }
        >
            {(errors.length > 0 || serverErrors.length > 0) && (
                <div className="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">
                    {[...new Set([...errors, ...serverErrors.flat()])].map((e) => (
                        <div key={e}>{e}</div>
                    ))}
                </div>
            )}

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
                <div className="space-y-4">
                    <SceneView doc={doc} time={time} modelUrl={modelUrl} selected={selected} onPick={setSelected} freeCamera={free} />
                    <div className="bg-card flex flex-wrap items-center gap-3 rounded-xl border p-3">
                        <Button
                            size="icon"
                            onClick={() => {
                                if (time >= doc.duration) setTime(0);
                                setPlaying(!playing);
                            }}
                            aria-label={playing ? 'Pause' : 'Play'}
                        >
                            {playing ? <Pause className="size-4" /> : <Play className="size-4" />}
                        </Button>
                        <input
                            type="range"
                            min={0}
                            max={doc.duration}
                            step={0.05}
                            value={time}
                            onChange={(e) => {
                                setPlaying(false);
                                setTime(Number(e.target.value));
                            }}
                            className="accent-primary min-w-48 flex-1"
                            aria-label="Scene time"
                        />
                        <span className="w-24 text-right text-sm tabular-nums">
                            {time.toFixed(1)}s / {doc.duration}s
                        </span>
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={free} onChange={(e) => setFree(e.target.checked)} className="accent-primary" />
                            Free look
                        </label>
                    </div>

                    <Section
                        title="Timeline"
                        description="What happens when, in seconds from the start of the scene. New objects appear at the current time."
                        actions={
                            editable && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        change({
                                            ...doc,
                                            events: [
                                                ...doc.events,
                                                { t: Number(time.toFixed(1)), action: 'camera', preset: 'three_quarter', duration: 1.5 },
                                            ],
                                        })
                                    }
                                >
                                    <Plus className="size-4" /> Camera move here
                                </Button>
                            )
                        }
                    >
                        {events.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No events yet. Everything is visible from the start.</p>
                        ) : (
                            <ul className="divide-y">
                                {events.map(({ e, i }) => (
                                    <li key={i} className="grid grid-cols-[72px_120px_1fr_auto] items-center gap-2 py-2 text-sm">
                                        <input
                                            type="number"
                                            step={0.1}
                                            min={0}
                                            max={doc.duration}
                                            className={num}
                                            value={e.t}
                                            disabled={!editable}
                                            onChange={(ev) => updateEvent(i, { t: Number(ev.target.value) })}
                                            aria-label="Time"
                                        />
                                        <select
                                            className={select}
                                            value={e.action}
                                            disabled={!editable}
                                            onChange={(ev) => updateEvent(i, { action: ev.target.value as EventAction })}
                                            aria-label="Action"
                                        >
                                            {ACTIONS.map((a) => (
                                                <option key={a}>{a}</option>
                                            ))}
                                        </select>
                                        <div className="flex flex-wrap items-center gap-2">
                                            {e.action === 'camera' ? (
                                                <select
                                                    className={select}
                                                    value={e.preset ?? 'front'}
                                                    disabled={!editable}
                                                    onChange={(ev) => updateEvent(i, { preset: ev.target.value as CameraPreset })}
                                                    aria-label="Camera"
                                                >
                                                    {CAMERAS.map((c) => (
                                                        <option key={c} value={c}>
                                                            {c.replace('_', ' ')}
                                                        </option>
                                                    ))}
                                                </select>
                                            ) : (
                                                <select
                                                    className={select}
                                                    value={e.target ?? ''}
                                                    disabled={!editable}
                                                    onChange={(ev) => updateEvent(i, { target: ev.target.value })}
                                                    aria-label="Object"
                                                >
                                                    {doc.objects.map((o) => (
                                                        <option key={o.id} value={o.id}>
                                                            {nameOf(o)}
                                                        </option>
                                                    ))}
                                                </select>
                                            )}
                                            {e.action === 'highlight' && (
                                                <>
                                                    <select
                                                        className={select}
                                                        value={e.part ?? ''}
                                                        disabled={!editable}
                                                        onChange={(ev) => updateEvent(i, { part: ev.target.value || undefined })}
                                                        aria-label="Part"
                                                    >
                                                        <option value="">Whole object</option>
                                                        {partsOf(e.target).map((p) => (
                                                            <option key={p}>{p}</option>
                                                        ))}
                                                    </select>
                                                    <input
                                                        type="color"
                                                        value={e.color ?? '#f2b233'}
                                                        disabled={!editable}
                                                        onChange={(ev) => updateEvent(i, { color: ev.target.value })}
                                                        aria-label="Colour"
                                                    />
                                                </>
                                            )}
                                            {(e.action === 'move' || e.action === 'rotate') && (
                                                <div className="w-48">
                                                    <Vec
                                                        value={e.to ?? [0, 0, 0]}
                                                        step={e.action === 'rotate' ? 5 : 0.1}
                                                        disabled={!editable}
                                                        onChange={(to) => updateEvent(i, { to })}
                                                    />
                                                </div>
                                            )}
                                            {e.action === 'set' && (
                                                <input
                                                    type="number"
                                                    step="any"
                                                    className={num}
                                                    value={e.value ?? ''}
                                                    disabled={!editable}
                                                    onChange={(ev) => updateEvent(i, { value: Number(ev.target.value) })}
                                                    aria-label="Graph value"
                                                />
                                            )}
                                            {e.action === 'explode' && (
                                                <input
                                                    type="range"
                                                    min={0}
                                                    max={1}
                                                    step={0.05}
                                                    value={e.amount ?? 1}
                                                    disabled={!editable}
                                                    onChange={(ev) => updateEvent(i, { amount: Number(ev.target.value) })}
                                                    aria-label="Amount"
                                                />
                                            )}
                                            <button
                                                type="button"
                                                className="text-primary text-xs underline"
                                                onClick={() => {
                                                    setPlaying(false);
                                                    setTime(e.t);
                                                }}
                                            >
                                                Go to
                                            </button>
                                        </div>
                                        {editable && (
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                onClick={() => change({ ...doc, events: doc.events.filter((_, j) => j !== i) })}
                                                aria-label="Remove event"
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Section>
                </div>

                <div className="space-y-4">
                    <Section title={`Script — scene ${script.order}`}>
                        <p className="text-sm leading-relaxed">{script.narration}</p>
                        <dl className="text-muted-foreground mt-3 space-y-1 text-xs">
                            <div>
                                <dt className="inline font-semibold">On screen: </dt>
                                <dd className="inline">{script.visual || '—'}</dd>
                            </div>
                            <div>
                                <dt className="inline font-semibold">Models: </dt>
                                <dd className="inline">{script.models_needed.join(', ') || '—'}</dd>
                            </div>
                            {script.checkpoint_question && (
                                <div>
                                    <dt className="inline font-semibold">Checkpoint: </dt>
                                    <dd className="inline">{script.checkpoint_question}</dd>
                                </div>
                            )}
                        </dl>
                    </Section>

                    <Section title="Objects">
                        <ul className="mb-3 space-y-1">
                            {doc.objects.map((o) => (
                                <li key={o.id}>
                                    <button
                                        type="button"
                                        onClick={() => setSelected(o.id)}
                                        className={`flex w-full items-center justify-between rounded-md px-2 py-1.5 text-left text-sm ${selected === o.id ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'}`}
                                    >
                                        <span className="truncate">{nameOf(o)}</span>
                                        <span className="text-xs opacity-70">{o.kind}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                        {editable && (
                            <div className="grid grid-cols-2 gap-2">
                                <select
                                    className={`${select} col-span-2`}
                                    value=""
                                    onChange={(e) => {
                                        const m = library.find((x) => x.id === Number(e.target.value));
                                        if (m)
                                            addObject({
                                                id: uid('model', doc),
                                                kind: 'model',
                                                name: m.name,
                                                modelId: m.id,
                                                position: [0, 0, 0],
                                                rotation: [0, 0, 0],
                                                scale: 1,
                                            });
                                    }}
                                    aria-label="Add a library model"
                                >
                                    <option value="">Add a 3D model…</option>
                                    {library.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                            {m.status !== 'approved' ? ' (not approved yet)' : ''}
                                        </option>
                                    ))}
                                </select>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        addObject({
                                            id: uid('label', doc),
                                            kind: 'label',
                                            text: 'Label',
                                            position: [0, 1.8, 0],
                                            target: selected ? { object: selected } : undefined,
                                        })
                                    }
                                >
                                    Label
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        addObject({ id: uid('text', doc), kind: 'text', text: '1/v − 1/u = 1/f', position: [0, 2.6, 0], size: 1 })
                                    }
                                >
                                    Text or formula
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        addObject({ id: uid('arrow', doc), kind: 'arrow', from: [-1, 1, 0], to: [0, 0.3, 0], color: '#e11d48' })
                                    }
                                >
                                    Arrow
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        addObject({
                                            id: uid('rays', doc),
                                            kind: 'rays',
                                            name: 'Ray diagram',
                                            optic: 'convex_lens',
                                            focalLength: 10,
                                            objectDistance: 20,
                                            objectHeight: 3,
                                            position: [0, 0, 0],
                                        })
                                    }
                                >
                                    Ray diagram
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        addObject({
                                            id: uid('board', doc),
                                            kind: 'board',
                                            position: [-1.8, 1.4, 0],
                                            width: 3.5,
                                            title: 'Working',
                                            steps: [{ t: 1, text: 'Write the first step' }],
                                        })
                                    }
                                >
                                    Board
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        addObject({
                                            id: uid('slide', doc),
                                            kind: 'slide',
                                            position: [0, 1.4, 0],
                                            width: 4,
                                            title: 'Key idea',
                                            bullets: [{ t: 1, text: 'First point' }],
                                        })
                                    }
                                >
                                    Slide
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        addObject({
                                            id: uid('equation', doc),
                                            kind: 'equation',
                                            position: [0, 2.2, 0],
                                            tex: '\\frac{1}{v} - \\frac{1}{u} = \\frac{1}{f}',
                                            size: 1,
                                        })
                                    }
                                >
                                    Equation
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        addObject({
                                            id: uid('graph', doc),
                                            kind: 'graph',
                                            position: [1.8, 1, 0],
                                            width: 3,
                                            height: 2,
                                            x: [0, 5],
                                            y: [0, 25],
                                            expr: 'k*x^2',
                                            param: { name: 'k', value: 1 },
                                            xLabel: 'x',
                                            yLabel: 'y',
                                        })
                                    }
                                >
                                    Graph
                                </Button>
                                <select
                                    aria-label="Add a specimen"
                                    className="bg-background h-8 rounded-md border px-2 text-sm"
                                    value=""
                                    onChange={(e) => {
                                        const sp = SPECIMENS.find((x) => x.preset === e.target.value);
                                        if (!sp) return;
                                        addObject({
                                            id: uid('specimen', doc),
                                            kind: 'specimen',
                                            preset: sp.preset,
                                            position: [0, 0, 0],
                                            rotation: [0, 0, 0],
                                            scale: 1.6,
                                            ...(sp.value !== undefined ? { value: sp.value } : {}),
                                            ...(sp.focalLength ? { focalLength: sp.focalLength } : {}),
                                        });
                                    }}
                                >
                                    <option value="">Specimen…</option>
                                    {SPECIMENS.map((x) => (
                                        <option key={x.preset} value={x.preset}>
                                            {x.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}
                    </Section>

                    {sel && (
                        <Section
                            title={nameOf(sel)}
                            actions={
                                editable && (
                                    <Button size="sm" variant="ghost" className="text-rose-700" onClick={() => removeObject(sel.id)}>
                                        <Trash2 className="size-4" /> Remove
                                    </Button>
                                )
                            }
                        >
                            <div className="grid gap-3">
                                {(sel.kind === 'label' || sel.kind === 'text') && (
                                    <Field label="Text">
                                        <Input
                                            value={sel.text}
                                            disabled={!editable}
                                            onChange={(e) => updateObject(sel.id, { text: e.target.value })}
                                        />
                                    </Field>
                                )}
                                {'position' in sel && (
                                    <Field label="Position (x, y, z)">
                                        <Vec value={sel.position} disabled={!editable} onChange={(position) => updateObject(sel.id, { position })} />
                                    </Field>
                                )}
                                {sel.kind === 'model' && (
                                    <>
                                        <Field label="Rotation (degrees)">
                                            <Vec
                                                value={sel.rotation}
                                                step={5}
                                                disabled={!editable}
                                                onChange={(rotation) => updateObject(sel.id, { rotation })}
                                            />
                                        </Field>
                                        <Field label="Size">
                                            <input
                                                type="range"
                                                min={0.1}
                                                max={4}
                                                step={0.05}
                                                value={sel.scale}
                                                disabled={!editable}
                                                onChange={(e) => updateObject(sel.id, { scale: Number(e.target.value) })}
                                                className="accent-primary"
                                            />
                                        </Field>
                                        <p className="text-muted-foreground text-xs">Parts: {partsOf(sel.id).join(', ') || 'none named'}</p>
                                    </>
                                )}
                                {sel.kind === 'label' && (
                                    <Field label="Points at">
                                        <div className="grid grid-cols-2 gap-1">
                                            <select
                                                className={select}
                                                value={sel.target?.object ?? ''}
                                                disabled={!editable}
                                                onChange={(e) =>
                                                    updateObject(sel.id, { target: e.target.value ? { object: e.target.value } : undefined })
                                                }
                                            >
                                                <option value="">Nothing</option>
                                                {doc.objects
                                                    .filter((o) => o.id !== sel.id && o.kind === 'model')
                                                    .map((o) => (
                                                        <option key={o.id} value={o.id}>
                                                            {nameOf(o)}
                                                        </option>
                                                    ))}
                                            </select>
                                            <select
                                                className={select}
                                                value={sel.target?.part ?? ''}
                                                disabled={!editable || !sel.target}
                                                onChange={(e) =>
                                                    sel.target &&
                                                    updateObject(sel.id, { target: { object: sel.target.object, part: e.target.value || undefined } })
                                                }
                                            >
                                                <option value="">Whole model</option>
                                                {partsOf(sel.target?.object).map((p) => (
                                                    <option key={p}>{p}</option>
                                                ))}
                                            </select>
                                        </div>
                                    </Field>
                                )}
                                {sel.kind === 'text' && (
                                    <Field label="Size">
                                        <input
                                            type="range"
                                            min={0.5}
                                            max={2.5}
                                            step={0.1}
                                            value={sel.size}
                                            disabled={!editable}
                                            onChange={(e) => updateObject(sel.id, { size: Number(e.target.value) })}
                                            className="accent-primary"
                                        />
                                    </Field>
                                )}
                                {sel.kind === 'arrow' && (
                                    <>
                                        <Field label="From">
                                            <Vec value={sel.from} disabled={!editable} onChange={(from) => updateObject(sel.id, { from })} />
                                        </Field>
                                        <Field label="To">
                                            <Vec value={sel.to} disabled={!editable} onChange={(to) => updateObject(sel.id, { to })} />
                                        </Field>
                                        <Field label="Colour">
                                            <input
                                                type="color"
                                                value={sel.color}
                                                disabled={!editable}
                                                onChange={(e) => updateObject(sel.id, { color: e.target.value })}
                                            />
                                        </Field>
                                    </>
                                )}
                                {(sel.kind === 'board' || sel.kind === 'slide') && (
                                    <>
                                        <Field label="Title">
                                            <Input
                                                value={sel.title ?? ''}
                                                disabled={!editable}
                                                onChange={(e) => updateObject(sel.id, { title: e.target.value })}
                                            />
                                        </Field>
                                        <Field
                                            label={
                                                sel.kind === 'board'
                                                    ? 'Steps: one per line, "seconds | text" (x^2, v_0, \\frac{a}{b})'
                                                    : 'Bullets: one per line, "seconds | text"'
                                            }
                                        >
                                            <Textarea
                                                rows={6}
                                                disabled={!editable}
                                                defaultValue={toLines(sel.kind === 'board' ? sel.steps : sel.bullets)}
                                                onBlur={(e) =>
                                                    updateObject(
                                                        sel.id,
                                                        sel.kind === 'board'
                                                            ? { steps: fromLines(e.target.value) }
                                                            : { bullets: fromLines(e.target.value).map(({ t, text }) => ({ t, text })) },
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Field label="Width">
                                            <input
                                                type="number"
                                                min={1}
                                                step={0.5}
                                                className={num}
                                                value={sel.width}
                                                disabled={!editable}
                                                onChange={(e) => updateObject(sel.id, { width: Number(e.target.value) })}
                                            />
                                        </Field>
                                    </>
                                )}
                                {sel.kind === 'equation' && (
                                    <>
                                        <Field label="Formula (x^2, v_0, \\frac{a}{b}, \\lambda)">
                                            <Input
                                                value={sel.tex}
                                                disabled={!editable}
                                                onChange={(e) => updateObject(sel.id, { tex: e.target.value })}
                                            />
                                        </Field>
                                        <Field label="Size">
                                            <input
                                                type="number"
                                                min={0.3}
                                                step={0.1}
                                                className={num}
                                                value={sel.size}
                                                disabled={!editable}
                                                onChange={(e) => updateObject(sel.id, { size: Number(e.target.value) })}
                                            />
                                        </Field>
                                    </>
                                )}
                                {sel.kind === 'specimen' && (
                                    <div className="grid grid-cols-2 gap-2">
                                        <Field label="Scale">
                                            <input
                                                type="number"
                                                step={0.1}
                                                className={num}
                                                value={sel.scale}
                                                disabled={!editable}
                                                onChange={(e) => updateObject(sel.id, { scale: Number(e.target.value) })}
                                            />
                                        </Field>
                                        {sel.value !== undefined ? (
                                            <Field label="Starting value (a set event moves it)">
                                                <input
                                                    type="number"
                                                    step={0.05}
                                                    className={num}
                                                    value={sel.value}
                                                    disabled={!editable}
                                                    onChange={(e) => updateObject(sel.id, { value: Number(e.target.value) })}
                                                />
                                            </Field>
                                        ) : null}
                                    </div>
                                )}
                                {sel.kind === 'graph' && (
                                    <>
                                        <Field label="y = (in x and the parameter)">
                                            <Input
                                                value={sel.expr}
                                                disabled={!editable}
                                                onChange={(e) => updateObject(sel.id, { expr: e.target.value })}
                                            />
                                        </Field>
                                        <div className="grid grid-cols-4 gap-2">
                                            {(['x0', 'x1', 'y0', 'y1'] as const).map((k) => (
                                                <Field key={k} label={{ x0: 'x from', x1: 'x to', y0: 'y from', y1: 'y to' }[k]}>
                                                    <input
                                                        type="number"
                                                        className={num}
                                                        disabled={!editable}
                                                        value={k[0] === 'x' ? sel.x[Number(k[1])] : sel.y[Number(k[1])]}
                                                        onChange={(e) => {
                                                            const axis = k[0] === 'x' ? [...sel.x] : [...sel.y];
                                                            axis[Number(k[1])] = Number(e.target.value);
                                                            updateObject(sel.id, { [k[0]]: axis as [number, number] });
                                                        }}
                                                    />
                                                </Field>
                                            ))}
                                        </div>
                                        <div className="grid grid-cols-2 gap-2">
                                            <Field label="Parameter name">
                                                <Input
                                                    value={sel.param?.name ?? ''}
                                                    disabled={!editable}
                                                    onChange={(e) =>
                                                        updateObject(sel.id, {
                                                            param: e.target.value
                                                                ? { name: e.target.value, value: sel.param?.value ?? 1 }
                                                                : undefined,
                                                        })
                                                    }
                                                />
                                            </Field>
                                            <Field label="Starting value">
                                                <input
                                                    type="number"
                                                    step="any"
                                                    className={num}
                                                    disabled={!editable || !sel.param}
                                                    value={sel.param?.value ?? ''}
                                                    onChange={(e) =>
                                                        sel.param && updateObject(sel.id, { param: { ...sel.param, value: Number(e.target.value) } })
                                                    }
                                                />
                                            </Field>
                                        </div>
                                    </>
                                )}
                                {sel.kind === 'rays' && (
                                    <>
                                        <Field label="Lens or mirror">
                                            <select
                                                className={select}
                                                value={sel.optic}
                                                disabled={!editable}
                                                onChange={(e) => updateObject(sel.id, { optic: e.target.value as typeof sel.optic })}
                                            >
                                                <option value="convex_lens">Convex lens</option>
                                                <option value="concave_lens">Concave lens</option>
                                                <option value="concave_mirror">Concave mirror</option>
                                                <option value="convex_mirror">Convex mirror</option>
                                            </select>
                                        </Field>
                                        <div className="grid grid-cols-3 gap-2">
                                            <Field label="Focal length (cm)">
                                                <input
                                                    type="number"
                                                    min={1}
                                                    className={num}
                                                    value={sel.focalLength}
                                                    disabled={!editable}
                                                    onChange={(e) => updateObject(sel.id, { focalLength: Number(e.target.value) })}
                                                />
                                            </Field>
                                            <Field label="Object distance (cm)">
                                                <input
                                                    type="number"
                                                    min={1}
                                                    className={num}
                                                    value={sel.objectDistance}
                                                    disabled={!editable}
                                                    onChange={(e) => updateObject(sel.id, { objectDistance: Number(e.target.value) })}
                                                />
                                            </Field>
                                            <Field label="Object height (cm)">
                                                <input
                                                    type="number"
                                                    min={0.5}
                                                    step={0.5}
                                                    className={num}
                                                    value={sel.objectHeight}
                                                    disabled={!editable}
                                                    onChange={(e) => updateObject(sel.id, { objectHeight: Number(e.target.value) })}
                                                />
                                            </Field>
                                        </div>
                                        <p className="text-muted-foreground text-xs">
                                            The rays and the image are worked out from the lens or mirror formula.
                                        </p>
                                    </>
                                )}
                            </div>
                        </Section>
                    )}

                    <Section title="Scene">
                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Length (seconds)">
                                <input
                                    type="number"
                                    min={1}
                                    max={600}
                                    step={0.5}
                                    className={num}
                                    value={doc.duration}
                                    disabled={!editable}
                                    onChange={(e) => change({ ...doc, duration: Number(e.target.value) })}
                                />
                            </Field>
                            <Field label="Starting camera">
                                <select
                                    className={select}
                                    value={doc.camera}
                                    disabled={!editable}
                                    onChange={(e) => change({ ...doc, camera: e.target.value as CameraPreset })}
                                >
                                    {CAMERAS.map((c) => (
                                        <option key={c} value={c}>
                                            {c.replace('_', ' ')}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </div>
                        <p className="text-muted-foreground mt-2 text-xs">Suggested from the narration: {script.suggested_duration}s.</p>
                    </Section>

                    {scene && (canReview || scene.decisions.length > 0) && (
                        <Section title="Expert review">
                            {scene.decisions.length > 0 && (
                                <ul className="mb-3 space-y-1 text-sm">
                                    {scene.decisions.map((d, i) => (
                                        <li key={i}>
                                            <span className="font-medium">{d.decision.replace('_', ' ')}</span> · {d.by} ·{' '}
                                            <span className="text-muted-foreground">{d.at}</span>
                                            {d.comment && <div className="text-muted-foreground">“{d.comment}”</div>}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {canReview && scene.status === 'in_review' && (
                                <div className="space-y-2">
                                    <Textarea
                                        placeholder="What should change? (needed to ask for changes)"
                                        value={comment}
                                        onChange={(e) => setComment(e.target.value)}
                                    />
                                    <div className="flex gap-2">
                                        <Button className="bg-emerald-600 hover:bg-emerald-700" onClick={() => decide('approve')}>
                                            Approve scene
                                        </Button>
                                        <Button variant="outline" onClick={() => decide('changes')}>
                                            Ask for changes
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </Section>
                    )}
                </div>
            </div>
        </Page>
    );
}
