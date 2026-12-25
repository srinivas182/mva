import { ModelPreview } from '@/components/content/model-viewer';
import { BudgetMeter, bytes, ModelStatus } from '@/components/content/models';
import { Page, Section, Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm, usePoll } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { useState } from 'react';

type Violation = { rule: string; limit: number; actual: number };
type Props = {
    model: {
        id: number;
        name: string;
        subject: string | null;
        source: string;
        status: string;
        high_risk: boolean;
        label: string;
        triangles: number | null;
        max_texture: number | null;
        licence: string | null;
        credit: string | null;
        source_url: string | null;
        licence_problem: string | null;
        original_bytes: number;
        optimised_bytes: number | null;
        prompt: string | null;
        tags: string[];
        parts: string[];
        inspection: {
            delivered: { violations: Violation[]; textures: { name: string; width: number; height: number; mime: string }[] };
            original: { triangles: number; max_texture: number; bytes: number };
            optimised: boolean;
        } | null;
        error: string | null;
        review_note: string | null;
        reviewer: string | null;
        reviewed_at: string | null;
        used_in: string[];
        file_url: string;
        previews: Record<string, string>;
        look_check: { verdict: string; notes: string; issues: string[] } | null;
    };
    canReview: boolean;
};

const RULES: Record<string, string> = {
    triangles: 'Too many triangles for low-cost phones',
    texture: 'Texture larger than 1024 px',
    size: 'File larger than 3 MB',
    external_textures: 'Textures are separate files — export a single GLB',
};

const VERDICT: Record<string, { label: string; className: string }> = {
    looks_right: { label: 'Looks right', className: 'text-emerald-700' },
    doubtful: { label: 'Doubtful — check closely', className: 'text-amber-700' },
    wrong: { label: 'Looks wrong', className: 'text-rose-700' },
    not_checked: { label: 'Not checked', className: 'text-muted-foreground' },
};

export const LICENCES: Record<string, string> = {
    cc0: 'CC0 (public domain dedication)',
    public_domain: 'Public domain',
    cc_by_4: 'CC BY 4.0',
    cc_by_3: 'CC BY 3.0',
    purchased: 'Bought or generated under our licence (CGTrader)',
    own: 'Made by MVA',
};

/** Sprint 16D: where the model came from, its licence and the credit shown in lessons. */
function Licence({ model, canEdit }: { model: Props['model']; canEdit: boolean }) {
    const form = useForm({ licence: model.licence ?? '', credit: model.credit ?? '', source_url: model.source_url ?? '' });
    return (
        <Section
            title="Licence and credit"
            description="Only CC0, public domain, CC BY or our own CGTrader models. NonCommercial, NoDerivatives and ShareAlike models cannot be used. CC BY credits appear in every lesson that uses the model."
        >
            {model.licence_problem ? <p className="mb-3 text-sm text-amber-700">{model.licence_problem}</p> : null}
            <form
                className="grid gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(`/models/${model.id}/licence`, { preserveScroll: true });
                }}
            >
                <div className="grid gap-1">
                    <Label htmlFor="licence">Licence</Label>
                    <select
                        id="licence"
                        disabled={!canEdit}
                        className="h-9 rounded-md border px-2 text-sm"
                        value={form.data.licence}
                        onChange={(e) => form.setData('licence', e.target.value)}
                    >
                        <option value="">Choose…</option>
                        {Object.entries(LICENCES).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="credit">Author (as the source page shows it)</Label>
                    <Input id="credit" disabled={!canEdit} value={form.data.credit} onChange={(e) => form.setData('credit', e.target.value)} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="source_url">Page it came from</Label>
                    <Input
                        id="source_url"
                        disabled={!canEdit}
                        placeholder="https://sketchfab.com/3d-models/…"
                        value={form.data.source_url}
                        onChange={(e) => form.setData('source_url', e.target.value)}
                    />
                </div>
                {Object.values(form.errors)[0] ? <p className="text-sm text-rose-600">{Object.values(form.errors)[0]}</p> : null}
                {canEdit ? (
                    <div>
                        <Button type="submit" variant="outline" disabled={form.processing || !form.isDirty}>
                            Save licence
                        </Button>
                    </div>
                ) : null}
            </form>
        </Section>
    );
}

function LookCheck({ check }: { check: { verdict: string; notes: string; issues: string[] } }) {
    const v = VERDICT[check.verdict] ?? VERDICT.not_checked;
    return (
        <Section title="AI look-check" description="An AI compared the four views with what the model should be. The expert decides.">
            <p className={`font-semibold ${v.className}`}>{v.label}</p>
            <p className="text-muted-foreground mt-1 text-sm">{check.notes}</p>
            {check.issues.length > 0 && (
                <ul className="mt-2 list-disc space-y-1 pl-5 text-sm">
                    {check.issues.map((i) => (
                        <li key={i}>{i}</li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

export default function ModelShow({ model, canReview }: Props) {
    usePoll(2500, {}, { autoStart: model.status === 'processing' });
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const decide = (decision: 'approve' | 'reject') =>
        router.post(`/models/${model.id}/review`, { decision, note }, { preserveScroll: true, onError: setErrors, onSuccess: () => setNote('') });
    const violations = model.inspection?.delivered.violations ?? [];

    return (
        <Page
            title={model.name}
            breadcrumbs={[
                { title: '3D models', href: '/models' },
                { title: model.name, href: `/models/${model.id}` },
            ]}
            description={
                <span className="flex flex-wrap items-center gap-2">
                    {model.subject ?? 'No subject'} <ModelStatus status={model.status} />
                </span>
            }
        >
            <div className="grid gap-6 lg:grid-cols-[3fr_2fr]">
                <div className="space-y-6">
                    {model.status === 'processing' ? (
                        <div className="text-muted-foreground flex h-[420px] items-center justify-center rounded-xl border bg-white text-sm">
                            Checking and optimising the model…
                        </div>
                    ) : (
                        <ModelPreview src={model.file_url} alt={model.name} label={model.label} />
                    )}
                    {Object.keys(model.previews ?? {}).length > 0 && (
                        <Section title="Four views" description="Rendered automatically; these are what the AI look-check examined.">
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                {Object.entries(model.previews).map(([view, url]) => (
                                    <figure key={view} className="overflow-hidden rounded-lg border">
                                        <img
                                            src={url}
                                            alt={`${model.name}, ${view.replace('_', ' ')} view`}
                                            className="aspect-square w-full object-cover"
                                        />
                                        <figcaption className="text-muted-foreground px-2 py-1 text-xs capitalize">
                                            {view.replace('_', ' ')}
                                        </figcaption>
                                    </figure>
                                ))}
                            </div>
                        </Section>
                    )}
                    {model.prompt && (
                        <Section title="CGTrader prompt used">
                            <p className="text-sm leading-relaxed">{model.prompt}</p>
                        </Section>
                    )}
                </div>
                <div className="space-y-6">
                    <Section title="Phone budget" description={model.inspection?.optimised ? 'After automatic optimisation.' : undefined}>
                        <div className="space-y-4">
                            <BudgetMeter label="Triangles" value={model.triangles} limit={50000} />
                            <BudgetMeter label="Largest texture" value={model.max_texture} limit={1024} format={(n) => (n ? `${n}px` : 'none')} />
                            <BudgetMeter
                                label="File size"
                                value={model.optimised_bytes ?? model.original_bytes}
                                limit={3 * 1024 * 1024}
                                format={bytes}
                            />
                        </div>
                        {model.inspection?.optimised && (
                            <p className="text-muted-foreground mt-4 text-xs">
                                Original: {model.inspection.original.triangles.toLocaleString('en-IN')} triangles,{' '}
                                {model.inspection.original.max_texture}px texture, {bytes(model.inspection.original.bytes)}.
                            </p>
                        )}
                        {violations.length > 0 && (
                            <ul className="mt-4 space-y-1 text-sm text-rose-700">
                                {violations.map((v) => (
                                    <li key={v.rule} className="flex items-start gap-1.5">
                                        <AlertTriangle className="mt-0.5 size-4 shrink-0" /> {RULES[v.rule] ?? v.rule}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {model.error && <p className="mt-3 text-sm text-rose-700">{model.error}</p>}
                    </Section>

                    {model.look_check && <LookCheck check={model.look_check} />}

                    <Section title="Named parts" description="Parts the scene builder can label, highlight or animate.">
                        {model.parts.length ? (
                            <ul className="flex flex-wrap gap-2 text-sm">
                                {model.parts.map((p) => (
                                    <li key={p} className="bg-muted rounded-md px-2 py-1">
                                        {p}
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="text-muted-foreground text-sm">No named parts. Ask CGTrader for separate parts if labels are needed.</p>
                        )}
                    </Section>

                    {model.used_in.length > 0 && (
                        <Section title="Used in lessons">
                            <ul className="list-disc space-y-1 pl-5 text-sm">
                                {model.used_in.map((u) => (
                                    <li key={u}>{u}</li>
                                ))}
                            </ul>
                        </Section>
                    )}

                    <Licence model={model} canEdit={canReview} />

                    <Section
                        title="Decision"
                        description={model.high_risk ? 'Anatomy or fine detail: a subject expert must approve this model.' : undefined}
                    >
                        {model.reviewed_at && (
                            <p className="mb-3 text-sm">
                                {model.status === 'approved' ? 'Approved' : 'Rejected'} by {model.reviewer} on {model.reviewed_at}
                                {model.review_note && <span className="text-muted-foreground"> — “{model.review_note}”</span>}
                            </p>
                        )}
                        {canReview && model.status !== 'processing' ? (
                            <div className="space-y-3">
                                <Textarea
                                    placeholder="Note (needed to reject — what looks wrong?)"
                                    value={note}
                                    onChange={(e) => setNote(e.target.value)}
                                />
                                {(errors.note || errors.model || errors.licence) && (
                                    <p className="text-sm text-rose-600">{errors.note ?? errors.model ?? errors.licence}</p>
                                )}
                                <div className="flex gap-2">
                                    <Button
                                        className="bg-emerald-600 hover:bg-emerald-700"
                                        disabled={model.status === 'needs_fix'}
                                        onClick={() => decide('approve')}
                                    >
                                        Approve for lessons
                                    </Button>
                                    <Button variant="outline" className="text-rose-700" onClick={() => decide('reject')}>
                                        Reject
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            !model.reviewed_at && (
                                <p className="text-muted-foreground text-sm">Waiting for a reviewer of {model.subject ?? 'this subject'}.</p>
                            )
                        )}
                    </Section>
                </div>
            </div>
        </Page>
    );
}
