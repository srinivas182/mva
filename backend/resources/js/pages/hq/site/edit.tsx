import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { postJson } from '@/lib/post-json';
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';

type Field =
    | { type: 'text' | 'textarea'; label: string; max: number }
    | { type: 'url' | 'image' | 'svg'; label: string }
    | { type: 'choice'; label: string; options: Record<string, string> }
    | { type: 'list'; label: string; fixed?: number; min?: number; max?: number; item: Record<string, Field> };
type BlockDef = { label: string; designed: boolean; fields: Record<string, Field> };
type Value = string | null | Value[] | { [k: string]: Value };
type Data = Record<string, Value>;
type Block = { type: string; data: Data };
type Draft = {
    id: number;
    number: number;
    title: string;
    description: string;
    theme: string;
    blocks: Block[];
    status: 'draft' | 'pending';
    note: string | null;
    author: string | null;
    mine: boolean;
};
type Version = { id: number; number: number; status: string; note: string | null; by: string | null; approved_by: string | null; at: string | null };
type Props = {
    page: { slug: string; live: boolean; url: string };
    draft: Draft;
    versions: Version[];
    blockTypes: Record<string, BlockDef>;
    themes: Record<string, { label: string; about: string }>;
    second_approver: boolean;
    preview: string;
};

const area = 'border-input bg-background w-full rounded-md border px-3 py-2 text-sm';
const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

function empty(fields: Record<string, Field>): Data {
    const out: Data = {};
    for (const [k, f] of Object.entries(fields)) {
        if (f.type === 'list') out[k] = Array.from({ length: f.fixed ?? f.min ?? 1 }, () => empty(f.item));
        else if (f.type === 'choice') out[k] = Object.keys(f.options)[0];
        else out[k] = f.type === 'image' || f.type === 'svg' ? null : '';
    }
    return out;
}

function FieldEditor({ id, field, value, onChange }: { id: string; field: Field; value: Value; onChange: (v: Value) => void }) {
    const [busy, setBusy] = useState(false);
    if (field.type === 'list') {
        const items = (Array.isArray(value) ? value : []) as Data[];
        const fixed = field.fixed !== undefined;
        return (
            <fieldset className="grid gap-2 rounded-lg border p-3">
                <legend className="px-1 text-sm font-semibold">{field.label}</legend>
                {items.map((it, i) => (
                    <div key={i} className="bg-muted/40 grid gap-2 rounded-md p-2">
                        {Object.entries(field.item).map(([k, f]) => (
                            <FieldEditor
                                key={k}
                                id={`${id}-${i}-${k}`}
                                field={f}
                                value={it[k] ?? null}
                                onChange={(v) => onChange(items.map((x, j) => (j === i ? { ...x, [k]: v } : x)))}
                            />
                        ))}
                        {!fixed && items.length > (field.min ?? 0) ? (
                            <button
                                type="button"
                                className="justify-self-start text-xs text-red-700 underline"
                                onClick={() => onChange(items.filter((_, j) => j !== i))}
                            >
                                Remove
                            </button>
                        ) : null}
                    </div>
                ))}
                {!fixed && items.length < (field.max ?? 100) ? (
                    <button
                        type="button"
                        className="text-primary justify-self-start text-sm underline"
                        onClick={() => onChange([...items, empty(field.item)])}
                    >
                        Add {field.label.toLowerCase().replace(/s$/, '')}
                    </button>
                ) : null}
            </fieldset>
        );
    }
    const v = typeof value === 'string' ? value : '';
    if (field.type === 'choice') {
        return (
            <div className="grid gap-1">
                <Label htmlFor={id}>{field.label}</Label>
                <select id={id} className={select} value={v} onChange={(e) => onChange(e.target.value)}>
                    {Object.entries(field.options).map(([k, l]) => (
                        <option key={k} value={k}>
                            {l}
                        </option>
                    ))}
                </select>
            </div>
        );
    }
    if (field.type === 'image') {
        return (
            <div className="grid gap-1">
                <Label htmlFor={id}>{field.label}</Label>
                {v ? <img src={v} alt="" className="max-h-32 justify-self-start rounded-md border" /> : null}
                <input
                    id={id}
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="text-sm"
                    disabled={busy}
                    onChange={async (e) => {
                        const file = e.target.files?.[0];
                        if (!file) return;
                        setBusy(true);
                        const fd = new FormData();
                        fd.append('image', file);
                        const token = decodeURIComponent(
                            document.cookie
                                .split('; ')
                                .find((c) => c.startsWith('XSRF-TOKEN='))
                                ?.split('=')[1] ?? '',
                        );
                        const r = await fetch('/hq/site/images', {
                            method: 'POST',
                            body: fd,
                            headers: { 'X-XSRF-TOKEN': token, Accept: 'application/json' },
                            credentials: 'same-origin',
                        });
                        setBusy(false);
                        if (r.ok) onChange(((await r.json()) as { path: string }).path);
                        else window.alert('Use a JPEG, PNG or WebP picture up to 2 MB.');
                    }}
                />
                {v ? (
                    <button type="button" className="justify-self-start text-xs text-red-700 underline" onClick={() => onChange(null)}>
                        Remove picture
                    </button>
                ) : null}
            </div>
        );
    }
    if (field.type === 'svg') {
        return <Illustration id={id} label={field.label} value={v} onChange={onChange} />;
    }
    const max = 'max' in field ? field.max : 300;
    const over = v.length > max;
    return (
        <div className="grid gap-1">
            <Label htmlFor={id}>
                {field.label}{' '}
                <span className={`text-xs ${over ? 'text-red-600' : 'text-muted-foreground'}`}>
                    {field.type !== 'url' ? `${v.length}/${max}` : ''}
                </span>
            </Label>
            {field.type === 'textarea' ? (
                <textarea
                    id={id}
                    className={area}
                    rows={Math.min(8, Math.max(2, Math.ceil(v.length / 90)))}
                    value={v}
                    onChange={(e) => onChange(e.target.value)}
                />
            ) : (
                <Input id={id} value={v} onChange={(e) => onChange(e.target.value)} />
            )}
        </div>
    );
}

function Illustration({ id, label, value, onChange }: { id: string; label: string; value: string; onChange: (v: Value) => void }) {
    const [idea, setIdea] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    return (
        <div className="grid gap-1">
            <Label htmlFor={id}>{label}</Label>
            {/* nosemgrep: react-dangerous-html -- the SVG is cleaned on the server (Site\Svg::clean) when drafted and when saved */}
            {value ? <div className="max-w-xs rounded-md border bg-white p-2" dangerouslySetInnerHTML={{ __html: value }} /> : null}
            <div className="flex gap-2">
                <Input
                    id={id}
                    placeholder="Describe the picture, e.g. a student studying under a tree at dawn"
                    value={idea}
                    onChange={(e) => setIdea(e.target.value)}
                />
                <Button
                    size="sm"
                    variant="outline"
                    disabled={busy || idea.trim().length < 3}
                    onClick={async () => {
                        setBusy(true);
                        setError(null);
                        try {
                            onChange((await postJson<{ svg: string }>('/hq/site/draft', { kind: 'illustration', idea })).svg);
                        } catch {
                            setError('Could not draw it right now.');
                        }
                        setBusy(false);
                    }}
                >
                    {busy ? 'Drawing…' : 'Draw with AI'}
                </Button>
            </div>
            {value ? (
                <button type="button" className="justify-self-start text-xs text-red-700 underline" onClick={() => onChange(null)}>
                    Remove illustration
                </button>
            ) : null}
            {error ? <p className="text-xs text-red-600">{error}</p> : null}
        </div>
    );
}

function BlockCard({
    index,
    block,
    def,
    count,
    pageTitle,
    onChange,
    onMove,
    onRemove,
}: {
    index: number;
    block: Block;
    def: BlockDef;
    count: number;
    pageTitle: string;
    onChange: (d: Data) => void;
    onMove: (dir: -1 | 1) => void;
    onRemove: () => void;
}) {
    const [idea, setIdea] = useState('');
    const [busy, setBusy] = useState(false);
    const [proposal, setProposal] = useState<{ data: Data; note: string } | null>(null);
    const [error, setError] = useState<string | null>(null);
    const ask = async () => {
        setBusy(true);
        setError(null);
        try {
            setProposal(
                await postJson<{ data: Data; note: string }>('/hq/site/draft', {
                    kind: 'block',
                    type: block.type,
                    idea,
                    current: block.data,
                    page_title: pageTitle,
                }),
            );
        } catch {
            setError('The AI could not draft this right now.');
        }
        setBusy(false);
    };
    return (
        <details className="rounded-xl border" open={index === 0 && count === 1}>
            <summary className="flex cursor-pointer flex-wrap items-center gap-2 p-3">
                <span className="font-semibold">
                    {index + 1}. {def.label}
                </span>
                {def.designed ? <Badge variant="outline">Locked design</Badge> : null}
                <span className="ml-auto flex gap-1" onClick={(e) => e.preventDefault()}>
                    <Button size="sm" variant="ghost" disabled={index === 0} onClick={() => onMove(-1)} aria-label="Move up">
                        ↑
                    </Button>
                    <Button size="sm" variant="ghost" disabled={index === count - 1} onClick={() => onMove(1)} aria-label="Move down">
                        ↓
                    </Button>
                    <Button size="sm" variant="ghost" onClick={() => window.confirm(`Remove "${def.label}" from this draft?`) && onRemove()}>
                        Remove
                    </Button>
                </span>
            </summary>
            <div className="grid gap-3 border-t p-3">
                <div className="rounded-lg bg-[var(--brand-mist,#EEF3F4)] p-3">
                    <Label htmlFor={`idea-${index}`}>Draft this block with AI from an idea</Label>
                    <div className="mt-1 flex gap-2">
                        <Input
                            id={`idea-${index}`}
                            placeholder="e.g. Speak to parents in Karnataka villages about safety and cost"
                            value={idea}
                            onChange={(e) => setIdea(e.target.value)}
                        />
                        <Button size="sm" onClick={ask} disabled={busy || idea.trim().length < 3}>
                            {busy ? 'Drafting…' : 'Draft'}
                        </Button>
                    </div>
                    {error ? <p className="mt-1 text-xs text-red-600">{error}</p> : null}
                    {proposal ? (
                        <div className="mt-3 grid gap-2 rounded-md border bg-white p-3 text-sm">
                            <p className="text-muted-foreground text-xs">{proposal.note || 'AI draft'}: check every word before you use it.</p>
                            <pre className="max-h-64 overflow-auto text-xs whitespace-pre-wrap">{JSON.stringify(proposal.data, null, 1)}</pre>
                            <div className="flex gap-2">
                                <Button
                                    size="sm"
                                    onClick={() => {
                                        onChange(proposal.data);
                                        setProposal(null);
                                    }}
                                >
                                    Use this draft
                                </Button>
                                <Button size="sm" variant="outline" onClick={() => setProposal(null)}>
                                    Discard
                                </Button>
                            </div>
                        </div>
                    ) : null}
                </div>
                {Object.entries(def.fields).map(([k, f]) => (
                    <FieldEditor
                        key={k}
                        id={`b${index}-${k}`}
                        field={f}
                        value={block.data[k] ?? null}
                        onChange={(v) => onChange({ ...block.data, [k]: v })}
                    />
                ))}
            </div>
        </details>
    );
}

export default function SiteEdit({ page, draft, versions, blockTypes, themes, second_approver, preview }: Props) {
    const [title, setTitle] = useState(draft.title);
    const [description, setDescription] = useState(draft.description);
    const [theme, setTheme] = useState(draft.theme);
    const [blocks, setBlocks] = useState<Block[]>(draft.blocks);
    const [dirty, setDirty] = useState(false);
    const [adding, setAdding] = useState('');
    const [width, setWidth] = useState<390 | 1280>(390);
    const [themeIdea, setThemeIdea] = useState('');
    const [themeNote, setThemeNote] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const frame = useRef<HTMLIFrameElement>(null);
    const change = (f: () => void) => {
        f();
        setDirty(true);
    };

    const save = (then?: () => void) =>
        router.post(
            `/hq/site/versions/${draft.id}`,
            { title, description, theme, blocks },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setDirty(false);
                    setErrors({});
                    frame.current?.contentWindow?.location.reload();
                    then?.();
                },
                onError: (e) => setErrors(e as Record<string, string>),
            },
        );
    const act = (path: string, data: Record<string, string> = {}) =>
        router.post(`/hq/site/versions/${draft.id}/${path}`, data, { preserveScroll: true });
    const canApprove = draft.status === 'pending' && !(second_approver && draft.mine);

    return (
        <Page
            title={`Website: ${draft.title}`}
            breadcrumbs={[
                { title: 'Website', href: '/hq/site' },
                { title: draft.title, href: `/hq/site/${page.slug}` },
            ]}
            description={`Draft version ${draft.number}${draft.author ? ` by ${draft.author}` : ''}. The live page changes only when a version is approved and published.`}
        >
            <div className="sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 rounded-lg border bg-white/95 p-3 backdrop-blur">
                {draft.status === 'pending' ? (
                    <Badge className="bg-amber-100 text-amber-900">Waiting for approval</Badge>
                ) : (
                    <Badge variant="outline">Draft</Badge>
                )}
                {dirty ? <span className="text-xs text-amber-700">Unsaved changes</span> : null}
                {draft.note ? <span className="text-xs">Note: {draft.note}</span> : null}
                <span className="ml-auto flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" onClick={() => save()}>
                        Save draft
                    </Button>
                    {draft.status === 'draft' ? (
                        <Button size="sm" onClick={() => (dirty ? save(() => act('submit')) : act('submit'))}>
                            Ask for approval
                        </Button>
                    ) : null}
                    {draft.status === 'pending' ? (
                        <>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                    const note = window.prompt('What should change?');
                                    if (note) act('send-back', { note });
                                }}
                            >
                                Send back
                            </Button>
                            <Button
                                size="sm"
                                disabled={!canApprove || dirty}
                                title={!canApprove ? 'Another HQ person must approve this' : undefined}
                                onClick={() => window.confirm('Publish this version to the live website?') && act('approve')}
                            >
                                Approve and publish
                            </Button>
                        </>
                    ) : null}
                </span>
            </div>
            {Object.keys(errors).length ? <p className="text-sm text-red-600">{Object.values(errors)[0]}</p> : null}

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <div className="grid content-start gap-6">
                    <Section title="Page">
                        <div className="grid gap-3">
                            <div className="grid gap-1">
                                <Label htmlFor="ptitle">Title (browser tab and search results)</Label>
                                <Input id="ptitle" value={title} onChange={(e) => change(() => setTitle(e.target.value))} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="pdesc">
                                    Description for search results <span className="text-muted-foreground text-xs">{description.length}/300</span>
                                </Label>
                                <textarea
                                    id="pdesc"
                                    className={area}
                                    rows={2}
                                    value={description}
                                    onChange={(e) => change(() => setDescription(e.target.value))}
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="theme">Theme</Label>
                                <select id="theme" className={select} value={theme} onChange={(e) => change(() => setTheme(e.target.value))}>
                                    {Object.entries(themes).map(([k, t]) => (
                                        <option key={k} value={k}>
                                            {t.label}: {t.about}
                                        </option>
                                    ))}
                                </select>
                                <div className="flex gap-2">
                                    <Input
                                        aria-label="Theme idea"
                                        placeholder="Or describe the mood, e.g. a festival scholarship offer"
                                        value={themeIdea}
                                        onChange={(e) => setThemeIdea(e.target.value)}
                                    />
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={themeIdea.trim().length < 3}
                                        onClick={async () => {
                                            try {
                                                const r = await postJson<{ theme: string; note: string }>('/hq/site/draft', {
                                                    kind: 'theme',
                                                    idea: themeIdea,
                                                    page_title: title,
                                                });
                                                change(() => setTheme(r.theme));
                                                setThemeNote(r.note);
                                            } catch {
                                                setThemeNote('The AI could not suggest a theme right now.');
                                            }
                                        }}
                                    >
                                        Suggest with AI
                                    </Button>
                                </div>
                                {themeNote ? <p className="text-muted-foreground text-xs">{themeNote}</p> : null}
                            </div>
                        </div>
                    </Section>

                    <Section
                        title="Blocks"
                        description="Open a block to edit it. Locked-design blocks keep their artwork and number of items; their words are yours to change."
                    >
                        <div className="grid gap-3">
                            {blocks.map((b, i) => (
                                <BlockCard
                                    key={`${i}-${b.type}`}
                                    index={i}
                                    block={b}
                                    def={blockTypes[b.type]}
                                    count={blocks.length}
                                    pageTitle={title}
                                    onChange={(d) => change(() => setBlocks(blocks.map((x, j) => (j === i ? { ...x, data: d } : x))))}
                                    onMove={(dir) =>
                                        change(() => {
                                            const next = [...blocks];
                                            [next[i], next[i + dir]] = [next[i + dir], next[i]];
                                            setBlocks(next);
                                        })
                                    }
                                    onRemove={() => change(() => setBlocks(blocks.filter((_, j) => j !== i)))}
                                />
                            ))}
                            <div className="flex gap-2">
                                <select aria-label="Block to add" className={select} value={adding} onChange={(e) => setAdding(e.target.value)}>
                                    <option value="">Add a block…</option>
                                    {Object.entries(blockTypes).map(([k, d]) => (
                                        <option key={k} value={k}>
                                            {d.label}
                                            {d.designed ? ' (locked design)' : ''}
                                        </option>
                                    ))}
                                </select>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={!adding}
                                    onClick={() => {
                                        change(() => setBlocks([...blocks, { type: adding, data: empty(blockTypes[adding].fields) }]));
                                        setAdding('');
                                    }}
                                >
                                    Add
                                </Button>
                            </div>
                        </div>
                    </Section>

                    <Section title="Published versions" description="Every published version is kept. Reverting publishes it again straight away.">
                        {versions.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Nothing published from the builder yet.</p>
                        ) : (
                            <div className="grid gap-2">
                                {versions.map((v) => (
                                    <div key={v.id} className="flex flex-wrap items-center gap-2 rounded-md border p-2 text-sm">
                                        <span className="font-semibold">Version {v.number}</span>
                                        {v.status === 'published' ? <Badge variant="secondary">Live</Badge> : null}
                                        <span className="text-muted-foreground text-xs">
                                            {v.at} · {v.by ?? '—'}
                                            {v.approved_by && v.approved_by !== v.by ? `, approved by ${v.approved_by}` : ''}
                                            {v.note ? ` · ${v.note}` : ''}
                                        </span>
                                        {v.status !== 'published' ? (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                className="ml-auto"
                                                onClick={() =>
                                                    window.confirm(`Make version ${v.number} live again?`) &&
                                                    router.post(`/hq/site/versions/${v.id}/revert`, {}, { preserveScroll: true })
                                                }
                                            >
                                                Revert to this
                                            </Button>
                                        ) : null}
                                    </div>
                                ))}
                            </div>
                        )}
                        {page.live && page.slug !== 'home' ? (
                            <Button
                                size="sm"
                                variant="ghost"
                                className="mt-3 text-red-700"
                                onClick={() =>
                                    window.confirm('Take this page off the website? Its history is kept.') &&
                                    router.post(`/hq/site/${page.slug}/unpublish`)
                                }
                            >
                                Take off the website
                            </Button>
                        ) : null}
                    </Section>
                </div>

                <div className="xl:sticky xl:top-20 xl:self-start">
                    <div className="mb-2 flex items-center gap-2 text-sm">
                        <span className="font-semibold">Preview of the saved draft</span>
                        <Button size="sm" variant={width === 390 ? 'default' : 'outline'} onClick={() => setWidth(390)}>
                            Phone
                        </Button>
                        <Button size="sm" variant={width === 1280 ? 'default' : 'outline'} onClick={() => setWidth(1280)}>
                            Desktop
                        </Button>
                        {dirty ? <span className="text-xs text-amber-700">Save to see your changes</span> : null}
                    </div>
                    <div className="overflow-hidden rounded-xl border bg-white" style={{ height: 760 }}>
                        <div
                            style={{
                                width,
                                transform: `scale(${width === 1280 ? 0.5 : 1})`,
                                transformOrigin: 'top left',
                                height: width === 1280 ? 1520 : 760,
                            }}
                        >
                            <iframe ref={frame} title="Preview" src={preview} style={{ width, height: '100%', border: 0 }} />
                        </div>
                    </div>
                </div>
            </div>
        </Page>
    );
}
