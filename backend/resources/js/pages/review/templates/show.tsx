import { LEVELS, Page, Section, Textarea } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

type Variable = {
    name: string;
    min?: number | null;
    max?: number | null;
    step?: number | null;
    decimals?: number | null;
    choices?: (number | string)[] | null;
};
type Body = {
    stem: string;
    variables: Variable[];
    derived?: { name: string; expr: string }[];
    constraints?: string[];
    answer: { expr: string; decimals?: number | null; unit?: string };
    distractors?: { expr: string; why_tempting: string }[];
    hints?: string[];
    solution?: string[];
    tolerance?: number | null;
    offline?: boolean;
};
type Variant = {
    stem: string;
    options: { label: string; text: string; is_correct: boolean; why_tempting: string | null }[] | null;
    numerical_answer: number | null;
    solution_steps: string[];
};
type Props = {
    template: {
        id: number;
        status: string;
        level: number;
        answer_type: string;
        origin: string;
        body: Body;
        where: string;
        pattern: string | null;
        source: { id: number; stem: string } | null;
        variants: number;
    };
    problems: string[];
    preview: Variant[];
};

const lines = (v?: string[]) => (v ?? []).join('\n');
const split = (v: string) =>
    v
        .split('\n')
        .map((x) => x.trim())
        .filter(Boolean);
const num = (v: string) => (v.trim() === '' ? null : Number(v));

/** Sprint 16A: check and approve one template. */
export default function TemplateShow({ template: t, problems, preview }: Props) {
    const form = useForm<{ body: Body }>({ body: { derived: [], constraints: [], distractors: [], hints: [], solution: [], ...t.body } });
    const b = form.data.body;
    const set = (patch: Partial<Body>) => form.setData('body', { ...b, ...patch });
    const [count, setCount] = useState(20);
    const choice = t.answer_type === 'single';

    return (
        <Page
            title={`Template #${t.id}`}
            breadcrumbs={[
                { title: 'Templates', href: '/review/templates' },
                { title: `#${t.id}`, href: `/review/templates/${t.id}` },
            ]}
            description={
                <span className="flex flex-wrap items-center gap-2">
                    {t.where} · {LEVELS[t.level]} · {t.pattern ?? 'Question'} · {t.variants} variants made
                    <Badge variant={t.status === 'approved' ? 'default' : 'secondary'}>{t.status}</Badge>
                    {t.origin === 'ai' ? <Badge variant="outline">Proposed by AI</Badge> : null}
                </span>
            }
            actions={
                <div className="flex gap-2">
                    {t.status === 'approved' ? (
                        <>
                            <Input
                                aria-label="How many variants"
                                type="number"
                                min={1}
                                max={50}
                                value={count}
                                className="w-20"
                                onChange={(e) => setCount(Number(e.target.value))}
                            />
                            <Button onClick={() => router.post(`/review/templates/${t.id}/generate`, { count }, { preserveScroll: true })}>
                                Make variants
                            </Button>
                            <Button variant="outline" onClick={() => router.post(`/review/templates/${t.id}/retire`, {}, { preserveScroll: true })}>
                                Retire
                            </Button>
                        </>
                    ) : (
                        <Button
                            disabled={problems.length > 0 || form.isDirty}
                            title={form.isDirty ? 'Save first' : problems[0]}
                            onClick={() => router.post(`/review/templates/${t.id}/approve`, {}, { preserveScroll: true })}
                        >
                            Approve
                        </Button>
                    )}
                </div>
            }
        >
            {b.offline ? (
                <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
                    The AI service is in offline mode, so this is only a starting point: the numbers became variables, but the formulas and wrong
                    options are samples. Write them before approving.
                </p>
            ) : null}
            {t.source ? (
                <p className="text-muted-foreground text-sm">
                    Made from{' '}
                    <Link href={`/review/questions/${t.source.id}`} className="underline">
                        question #{t.source.id}
                    </Link>
                    .
                </p>
            ) : null}
            {problems.length ? (
                <ul className="text-destructive list-disc pl-5 text-sm">
                    {problems.map((p) => (
                        <li key={p}>{p}</li>
                    ))}
                </ul>
            ) : null}

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(`/review/templates/${t.id}`, { preserveScroll: true });
                }}
                className="space-y-4"
            >
                <Section
                    title="Question text"
                    description="Use {name} for a variable and {=formula} for a worked-out value, e.g. {=2*g*h} or {=sqrt(2*g*h):1} for one decimal."
                >
                    <Textarea value={b.stem} onChange={(e) => set({ stem: e.target.value })} rows={4} />
                </Section>

                <Section
                    title="Variables"
                    description="Ranges must stay realistic and keep the same difficulty. Use a list of choices for words or fixed values (e.g. g = 9.8 or 10)."
                >
                    <div className="space-y-2">
                        {b.variables.map((v, i) => (
                            <div key={i} className="grid grid-cols-2 items-end gap-2 sm:grid-cols-7">
                                <div>
                                    <Label>Name</Label>
                                    <Input
                                        value={v.name}
                                        onChange={(e) =>
                                            set({ variables: b.variables.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)) })
                                        }
                                    />
                                </div>
                                {(['min', 'max', 'step', 'decimals'] as const).map((k) => (
                                    <div key={k}>
                                        <Label>{{ min: 'Lowest', max: 'Highest', step: 'Step', decimals: 'Decimals' }[k]}</Label>
                                        <Input
                                            type="number"
                                            step="any"
                                            value={v[k] ?? ''}
                                            onChange={(e) =>
                                                set({ variables: b.variables.map((x, j) => (j === i ? { ...x, [k]: num(e.target.value) } : x)) })
                                            }
                                        />
                                    </div>
                                ))}
                                <div>
                                    <Label>Or choices</Label>
                                    <Input
                                        placeholder="9.8, 10"
                                        value={(v.choices ?? []).join(', ')}
                                        onChange={(e) => {
                                            const c = e.target.value
                                                .split(',')
                                                .map((x) => x.trim())
                                                .filter(Boolean)
                                                .map((x) => (Number.isNaN(Number(x)) ? x : Number(x)));
                                            set({ variables: b.variables.map((x, j) => (j === i ? { ...x, choices: c.length ? c : null } : x)) });
                                        }}
                                    />
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    aria-label="Remove variable"
                                    onClick={() => set({ variables: b.variables.filter((_, j) => j !== i) })}
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        ))}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => set({ variables: [...b.variables, { name: `x${b.variables.length + 1}`, min: 1, max: 10, step: 1 }] })}
                        >
                            <Plus className="size-4" /> Variable
                        </Button>
                    </div>
                </Section>

                <Section title="Answer" description="The formula for the right answer. MVA works it out for every variant.">
                    <div className="grid gap-2 sm:grid-cols-4">
                        <div className="sm:col-span-2">
                            <Label>Formula</Label>
                            <Input value={b.answer.expr} onChange={(e) => set({ answer: { ...b.answer, expr: e.target.value } })} />
                        </div>
                        <div>
                            <Label>Decimals</Label>
                            <Input
                                type="number"
                                value={b.answer.decimals ?? ''}
                                onChange={(e) => set({ answer: { ...b.answer, decimals: num(e.target.value) } })}
                            />
                        </div>
                        <div>
                            <Label>Unit</Label>
                            <Input value={b.answer.unit ?? ''} onChange={(e) => set({ answer: { ...b.answer, unit: e.target.value } })} />
                        </div>
                        {!choice ? (
                            <div>
                                <Label>Allowed error (±)</Label>
                                <Input type="number" step="any" value={b.tolerance ?? ''} onChange={(e) => set({ tolerance: num(e.target.value) })} />
                            </div>
                        ) : null}
                    </div>
                    <div className="mt-3">
                        <Label>Conditions every variant must meet (one per line, e.g. u {'>'} f)</Label>
                        <Textarea value={lines(b.constraints)} onChange={(e) => set({ constraints: split(e.target.value) })} rows={2} />
                    </div>
                </Section>

                {choice ? (
                    <Section
                        title="Wrong options"
                        description="Each wrong option is the formula of one real mistake, with why it tempts students. This is what the “why not B?” feedback teaches."
                    >
                        <div className="space-y-2">
                            {(b.distractors ?? []).map((d, i) => (
                                <div key={i} className="grid gap-2 sm:grid-cols-5">
                                    <Input
                                        className="sm:col-span-2"
                                        aria-label={`Wrong option ${i + 1} formula`}
                                        value={d.expr}
                                        onChange={(e) =>
                                            set({ distractors: (b.distractors ?? []).map((x, j) => (j === i ? { ...x, expr: e.target.value } : x)) })
                                        }
                                    />
                                    <Input
                                        className="sm:col-span-3"
                                        aria-label={`Wrong option ${i + 1}: why it tempts`}
                                        placeholder="Why it tempts"
                                        value={d.why_tempting}
                                        onChange={(e) =>
                                            set({
                                                distractors: (b.distractors ?? []).map((x, j) =>
                                                    j === i ? { ...x, why_tempting: e.target.value } : x,
                                                ),
                                            })
                                        }
                                    />
                                </div>
                            ))}
                            {(b.distractors ?? []).length < 3 ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => set({ distractors: [...(b.distractors ?? []), { expr: '', why_tempting: '' }] })}
                                >
                                    <Plus className="size-4" /> Wrong option
                                </Button>
                            ) : null}
                        </div>
                    </Section>
                ) : null}

                <Section title="Hints and solution" description="One per line; placeholders work here too, so they stay right for every variant.">
                    <Label>Hints</Label>
                    <Textarea value={lines(b.hints)} onChange={(e) => set({ hints: split(e.target.value) })} rows={2} />
                    <Label className="mt-3 block">Solution steps</Label>
                    <Textarea value={lines(b.solution)} onChange={(e) => set({ solution: split(e.target.value) })} rows={4} />
                </Section>

                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing || !form.isDirty}>
                        Save
                    </Button>
                    {Object.values(form.errors)[0] ? <p className="text-destructive text-sm">{Object.values(form.errors)[0]}</p> : null}
                </div>
            </form>

            <Section
                title="Ten variants"
                description="What students would see. Check that every one reads well, is realistic and keeps the same difficulty."
            >
                {preview.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No clean variant yet: fix the problems above.</p>
                ) : (
                    <ol className="grid gap-3">
                        {preview.map((v, i) => (
                            <li key={i} className="rounded-lg border p-3 text-sm">
                                <p className="font-medium">{v.stem}</p>
                                {v.options ? (
                                    <ul className="mt-2 grid gap-1 sm:grid-cols-2">
                                        {v.options.map((o) => (
                                            <li key={o.label} className={o.is_correct ? 'font-semibold text-emerald-700' : ''}>
                                                {o.label}. {o.text}
                                                {o.why_tempting ? (
                                                    <span className="text-muted-foreground block text-xs">{o.why_tempting}</span>
                                                ) : null}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="mt-1 font-semibold text-emerald-700">Answer: {v.numerical_answer}</p>
                                )}
                                {v.solution_steps.length ? (
                                    <p className="text-muted-foreground mt-2 text-xs">{v.solution_steps.join(' → ')}</p>
                                ) : null}
                            </li>
                        ))}
                    </ol>
                )}
            </Section>
        </Page>
    );
}
