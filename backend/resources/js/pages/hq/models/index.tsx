import { bytes, ModelStatus, QuotaPill } from '@/components/content/models';
import { Empty, Page, Section, td, th } from '@/components/content/ui';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, useForm, usePoll } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { type FormEvent, useState } from 'react';

type Row = {
    id: number;
    name: string;
    subject: string | null;
    source: string;
    status: string;
    high_risk: boolean;
    triangles: number | null;
    max_texture: number | null;
    original_bytes: number;
    optimised_bytes: number | null;
};
type Props = {
    filters: { status?: string; subject?: string };
    models: Row[];
    subjects: string[];
    counts: Record<string, number>;
    quota: { used: number; limit: number };
    canUpload: boolean;
    requests: { id: number; name: string; subject: string | null }[];
};

const select = 'border-input h-9 rounded-md border bg-transparent px-2 text-sm';
const TABS = [
    ['', 'All'],
    ['checked', 'Ready to approve'],
    ['needs_fix', 'Too heavy'],
    ['approved', 'Approved'],
    ['rejected', 'Rejected'],
];

export default function Models({ filters, models, subjects, counts, quota, canUpload, requests }: Props) {
    usePoll(3000, { only: ['models', 'counts'] }, { autoStart: models.some((m) => m.status === 'processing') });
    const [open, setOpen] = useState(false);
    const form = useForm<{
        file: File | null;
        name: string;
        subject: string;
        tags: string;
        source: string;
        high_risk: boolean;
        request_id: string;
        licence: string;
        credit: string;
        source_url: string;
    }>({
        file: null,
        name: '',
        subject: '',
        tags: '',
        source: 'cgtrader_ai',
        licence: '',
        credit: '',
        source_url: '',
        high_risk: false,
        request_id: '',
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/models', { forceFormData: true });
    };
    const filter = (patch: Record<string, string>) => router.get('/models', { ...filters, ...patch }, { preserveState: true, preserveScroll: true });

    return (
        <Page
            title="3D model library"
            breadcrumbs={[{ title: '3D models', href: '/models' }]}
            description="Every model is checked and shrunk to run on low-cost phones, labelled “AI-generated 3D illustration”, and approved before lessons can use it."
            actions={
                canUpload && (
                    <>
                        <QuotaPill {...quota} />
                        <Button variant="outline" asChild>
                            <Link href="/hq/model-shopping">Shopping list</Link>
                        </Button>
                        <Button onClick={() => setOpen(!open)}>{open ? 'Close' : 'Upload model'}</Button>
                    </>
                )
            }
        >
            {open && (
                <Section
                    title="Upload a model"
                    description="Export the model from CGTrader as GLB. Choose its shopping-list line so the prompt and lessons stay linked."
                >
                    <form onSubmit={submit} className="grid gap-4 md:grid-cols-3">
                        <div className="grid gap-2 md:col-span-3">
                            <Label htmlFor="file">GLB file</Label>
                            <Input
                                id="file"
                                type="file"
                                accept=".glb,model/gltf-binary"
                                onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={form.errors.file} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="req">Shopping-list line</Label>
                            <select
                                id="req"
                                className={select}
                                value={form.data.request_id}
                                onChange={(e) => form.setData('request_id', e.target.value)}
                            >
                                <option value="">Not on the list</option>
                                {requests.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.name} {r.subject ? `(${r.subject})` : ''}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="name">Name</Label>
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder="From the list, or type one"
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="subject">Subject</Label>
                            <Input
                                id="subject"
                                value={form.data.subject}
                                onChange={(e) => form.setData('subject', e.target.value)}
                                placeholder="Physics"
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="source">Source</Label>
                            <select id="source" className={select} value={form.data.source} onChange={(e) => form.setData('source', e.target.value)}>
                                <option value="cgtrader_ai">CGTrader AI (counts towards the monthly allowance)</option>
                                <option value="cgtrader_library">CGTrader library download</option>
                                <option value="open_library">Free library (NIH 3D, Smithsonian, NASA, Sketchfab CC0 / CC BY)</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        {form.data.source === 'open_library' || form.data.source === 'other' ? (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="licence">Licence</Label>
                                    <select
                                        id="licence"
                                        className={select}
                                        value={form.data.licence}
                                        onChange={(e) => form.setData('licence', e.target.value)}
                                    >
                                        <option value="">Choose…</option>
                                        <option value="cc0">CC0</option>
                                        <option value="public_domain">Public domain</option>
                                        <option value="cc_by_4">CC BY 4.0</option>
                                        <option value="cc_by_3">CC BY 3.0</option>
                                        <option value="own">Made by MVA</option>
                                    </select>
                                    <p className="text-muted-foreground text-xs">
                                        NonCommercial, NoDerivatives and ShareAlike models cannot be used.
                                    </p>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="credit">Author</Label>
                                    <Input id="credit" value={form.data.credit} onChange={(e) => form.setData('credit', e.target.value)} />
                                    <InputError message={form.errors.credit} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="source_url">Page it came from</Label>
                                    <Input
                                        id="source_url"
                                        value={form.data.source_url}
                                        onChange={(e) => form.setData('source_url', e.target.value)}
                                        placeholder="https://"
                                    />
                                    <InputError message={form.errors.source_url} />
                                </div>
                            </>
                        ) : null}
                        <div className="grid gap-2">
                            <Label htmlFor="tags">Tags</Label>
                            <Input
                                id="tags"
                                value={form.data.tags}
                                onChange={(e) => form.setData('tags', e.target.value)}
                                placeholder="optics, lens"
                            />
                        </div>
                        <label className="flex items-center gap-2 self-end pb-2 text-sm">
                            <Checkbox checked={form.data.high_risk} onCheckedChange={(v) => form.setData('high_risk', !!v)} /> Anatomy or other detail
                            an expert must check
                        </label>
                        <div className="md:col-span-3">
                            <Button disabled={!form.data.file || form.processing}>Upload and check</Button>
                        </div>
                    </form>
                </Section>
            )}

            <div className="flex flex-wrap items-center gap-2">
                {TABS.map(([value, label]) => (
                    <Button
                        key={value}
                        size="sm"
                        variant={(filters.status ?? '') === value ? 'default' : 'outline'}
                        onClick={() => filter({ status: value })}
                    >
                        {label}
                        {value && counts[value] ? <span className="ml-1 tabular-nums opacity-70">{counts[value]}</span> : null}
                    </Button>
                ))}
                {subjects.length > 1 && (
                    <select
                        className={select}
                        value={filters.subject ?? ''}
                        onChange={(e) => filter({ subject: e.target.value })}
                        aria-label="Subject"
                    >
                        <option value="">All subjects</option>
                        {subjects.map((s) => (
                            <option key={s}>{s}</option>
                        ))}
                    </select>
                )}
            </div>

            <Section>
                {models.length === 0 ? (
                    <Empty>No models here yet.{canUpload && ' Build the shopping list, generate models on CGTrader, then upload them.'}</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className={th}>Model</th>
                                    <th className={th}>Triangles</th>
                                    <th className={th}>Texture</th>
                                    <th className={th}>File size</th>
                                    <th className={th}>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {models.map((m) => (
                                    <tr key={m.id} className="hover:bg-muted/40 border-b last:border-0">
                                        <td className={td}>
                                            <Link href={`/models/${m.id}`} className="font-semibold hover:underline">
                                                {m.name}
                                            </Link>
                                            <div className="text-muted-foreground flex items-center gap-1 text-xs">
                                                {m.subject ?? 'No subject'}
                                                {m.high_risk && (
                                                    <span className="ml-1 inline-flex items-center gap-1 text-amber-700">
                                                        <AlertTriangle className="size-3" /> expert check
                                                    </span>
                                                )}
                                            </div>
                                        </td>
                                        <td className={`${td} tabular-nums`}>{m.triangles?.toLocaleString('en-IN') ?? '—'}</td>
                                        <td className={`${td} tabular-nums`}>{m.max_texture ? `${m.max_texture}px` : '—'}</td>
                                        <td className={`${td} tabular-nums`}>
                                            {bytes(m.optimised_bytes ?? m.original_bytes)}
                                            {m.optimised_bytes && (
                                                <span className="text-muted-foreground text-xs"> (was {bytes(m.original_bytes)})</span>
                                            )}
                                        </td>
                                        <td className={td}>
                                            <ModelStatus status={m.status} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>
        </Page>
    );
}
