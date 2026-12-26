import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Counts = { not_started: number; applied: number; ready: number; not_needed: number };
type Item = { key: string; name: string; usual_days: number; link: string | null; counts: Counts };
type Override = { days?: number; link?: string; off?: boolean };
type Guide = { key: string; name: string; steps: { key: string; title: string }[] };
type Event = {
    id: number;
    guide: string;
    step: string;
    year: number;
    starts_on: string;
    ends_on: string | null;
    note: string | null;
    source_url: string | null;
    verified: boolean;
};

type Count = { counselling?: string; exam?: string; year: number; n: number; demo: number | boolean };

function ImportForm({ kind }: { kind: 'closing' | 'curves' }) {
    const form = useForm<{ counselling: string; exam: string; year: number; file: File | null }>({
        counselling: 'mcc',
        exam: 'neet',
        year: new Date().getFullYear() - 1,
        file: null,
    });
    return (
        <form
            className="bg-muted/30 grid gap-3 rounded-lg border p-3 sm:grid-cols-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/hq/admission/${kind}`, { preserveScroll: true, forceFormData: true, onSuccess: () => form.reset('file') });
            }}
        >
            {kind === 'closing' ? (
                <div className="grid gap-1">
                    <Label htmlFor="im-c">Counselling</Label>
                    <select
                        id="im-c"
                        className="bg-background h-9 rounded-md border px-2 text-sm"
                        value={form.data.counselling}
                        onChange={(e) => form.setData('counselling', e.target.value)}
                    >
                        <option value="kea">KEA</option>
                        <option value="mcc">MCC</option>
                        <option value="josaa">JoSAA</option>
                    </select>
                </div>
            ) : (
                <div className="grid gap-1">
                    <Label htmlFor="im-e">Exam</Label>
                    <select
                        id="im-e"
                        className="bg-background h-9 rounded-md border px-2 text-sm"
                        value={form.data.exam}
                        onChange={(e) => form.setData('exam', e.target.value)}
                    >
                        <option value="neet">NEET UG</option>
                        <option value="jee-main">JEE Main</option>
                        <option value="jee-advanced">JEE Advanced</option>
                    </select>
                </div>
            )}
            <div className="grid gap-1">
                <Label htmlFor={`im-y-${kind}`}>Year</Label>
                <Input id={`im-y-${kind}`} type="number" value={form.data.year} onChange={(e) => form.setData('year', Number(e.target.value))} />
            </div>
            <div className="grid gap-1 sm:col-span-2">
                <Label htmlFor={`im-f-${kind}`}>
                    {kind === 'closing'
                        ? 'CSV: institute, course, category, closing_rank (+ round, quota, gender, opening_rank)'
                        : 'CSV: marks, rank'}
                </Label>
                <Input id={`im-f-${kind}`} type="file" accept=".csv,text/csv" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                {form.errors.file ? <p className="text-destructive text-sm">{form.errors.file}</p> : null}
            </div>
            <div className="sm:col-span-4">
                <Button type="submit" size="sm" disabled={form.processing || !form.data.file}>
                    Import (replaces that year)
                </Button>
            </div>
        </form>
    );
}

type Rules = { states?: string[]; categories?: string[]; income?: string[]; tracks?: string[]; check?: string };
type Scholarship = {
    id: number;
    name: string;
    provider: string;
    link: string;
    who: string;
    amount: string | null;
    documents: string | null;
    rules: Rules | null;
    deadline: string | null;
    verified: boolean;
    active: boolean;
};
const RULE_OPTIONS: Record<'states' | 'categories' | 'income' | 'tracks', string[]> = {
    states: ['karnataka', 'other'],
    categories: ['gm', 'sc', 'st', 'cat1', '2a', '2b', '3a', '3b'],
    income: ['below_2_5', '2_5_to_8', '8_to_10', 'above_10'],
    tracks: ['neet', 'jee'],
};

function ScholarshipForm({ item, onDone }: { item?: Scholarship; onDone: () => void }) {
    const form = useForm({
        name: item?.name ?? '',
        provider: item?.provider ?? '',
        link: item?.link ?? '',
        who: item?.who ?? '',
        amount: item?.amount ?? '',
        documents: item?.documents ?? '',
        rules: { states: [], categories: [], income: [], tracks: [], check: '', ...(item?.rules ?? {}) } as Required<Rules>,
        deadline: item?.deadline ? item.deadline.slice(0, 10) : '',
        verified: item?.verified ?? false,
        active: item?.active ?? true,
    });
    const toggle = (k: keyof typeof RULE_OPTIONS, v: string) => {
        const list = form.data.rules[k];
        form.setData('rules', { ...form.data.rules, [k]: list.includes(v) ? list.filter((x) => x !== v) : [...list, v] });
    };
    return (
        <form
            className="bg-muted/30 grid gap-3 rounded-lg border p-3 sm:grid-cols-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({ ...d, deadline: d.deadline || null }));
                form.post(item ? `/hq/admission/scholarships/${item.id}` : '/hq/admission/scholarships', { preserveScroll: true, onSuccess: onDone });
            }}
        >
            {(['name', 'provider', 'link', 'amount'] as const).map((f) => (
                <div key={f} className="grid gap-1">
                    <Label htmlFor={`sc-${f}-${item?.id ?? 'new'}`}>
                        {f === 'link' ? 'Official portal (.gov.in, .nic.in, .ac.in)' : f[0].toUpperCase() + f.slice(1)}
                    </Label>
                    <Input id={`sc-${f}-${item?.id ?? 'new'}`} value={form.data[f]} onChange={(e) => form.setData(f, e.target.value)} />
                    {form.errors[f] ? <p className="text-destructive text-sm">{form.errors[f]}</p> : null}
                </div>
            ))}
            <div className="grid gap-1 sm:col-span-2">
                <Label htmlFor={`sc-who-${item?.id ?? 'new'}`}>Who it is for</Label>
                <Input id={`sc-who-${item?.id ?? 'new'}`} value={form.data.who} onChange={(e) => form.setData('who', e.target.value)} />
            </div>
            <div className="grid gap-1 sm:col-span-2">
                <Label htmlFor={`sc-doc-${item?.id ?? 'new'}`}>Documents</Label>
                <Input id={`sc-doc-${item?.id ?? 'new'}`} value={form.data.documents} onChange={(e) => form.setData('documents', e.target.value)} />
            </div>
            {(Object.keys(RULE_OPTIONS) as (keyof typeof RULE_OPTIONS)[]).map((k) => (
                <div key={k} className="grid gap-1">
                    <span className="text-sm font-medium">Only for {k} (none ticked = everyone)</span>
                    <div className="flex flex-wrap gap-3 text-sm">
                        {RULE_OPTIONS[k].map((v) => (
                            <label key={v} className="flex items-center gap-1">
                                <input type="checkbox" checked={form.data.rules[k].includes(v)} onChange={() => toggle(k, v)} />
                                {v}
                            </label>
                        ))}
                    </div>
                </div>
            ))}
            <div className="grid gap-1 sm:col-span-2">
                <Label htmlFor={`sc-check-${item?.id ?? 'new'}`}>What students must check themselves (marks, gender, limits…)</Label>
                <Input
                    id={`sc-check-${item?.id ?? 'new'}`}
                    value={form.data.rules.check}
                    onChange={(e) => form.setData('rules', { ...form.data.rules, check: e.target.value })}
                />
            </div>
            <div className="grid gap-1">
                <Label htmlFor={`sc-dl-${item?.id ?? 'new'}`}>This year&apos;s deadline</Label>
                <Input
                    id={`sc-dl-${item?.id ?? 'new'}`}
                    type="date"
                    value={form.data.deadline}
                    onChange={(e) => form.setData('deadline', e.target.value)}
                />
            </div>
            <div className="flex items-center gap-4 text-sm">
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={form.data.verified} onChange={(e) => form.setData('verified', e.target.checked)} />
                    Checked on the portal
                </label>
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} />
                    Shown to students
                </label>
            </div>
            <div className="sm:col-span-2">
                <Button type="submit" size="sm" disabled={form.processing}>
                    Save scholarship
                </Button>
            </div>
        </form>
    );
}

function EventForm({ guides, event, onDone }: { guides: Guide[]; event?: Event; onDone: () => void }) {
    const form = useForm({
        guide: event?.guide ?? guides[0]?.key ?? 'kea',
        step: event?.step ?? guides[0]?.steps[0]?.key ?? '',
        year: event?.year ?? new Date().getFullYear() + 1,
        starts_on: event?.starts_on ?? '',
        ends_on: event?.ends_on ?? '',
        note: event?.note ?? '',
        source_url: event?.source_url ?? '',
        verified: event?.verified ?? true,
    });
    const steps = guides.find((g) => g.key === form.data.guide)?.steps ?? [];
    return (
        <form
            className="bg-muted/30 grid gap-3 rounded-lg border p-3 sm:grid-cols-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({ ...d, ends_on: d.ends_on || null, note: d.note || null, source_url: d.source_url || null }));
                form.post(event ? `/hq/admission/events/${event.id}` : '/hq/admission/events', { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <div className="grid gap-1">
                <Label htmlFor="ev-guide">Counselling</Label>
                <select
                    id="ev-guide"
                    className="bg-background h-9 rounded-md border px-2 text-sm"
                    value={form.data.guide}
                    onChange={(e) => {
                        const g = guides.find((x) => x.key === e.target.value);
                        form.setData({ ...form.data, guide: e.target.value, step: g?.steps[0]?.key ?? '' });
                    }}
                >
                    {guides.map((g) => (
                        <option key={g.key} value={g.key}>
                            {g.name}
                        </option>
                    ))}
                </select>
            </div>
            <div className="grid gap-1">
                <Label htmlFor="ev-step">Step</Label>
                <select
                    id="ev-step"
                    className="bg-background h-9 rounded-md border px-2 text-sm"
                    value={form.data.step}
                    onChange={(e) => form.setData('step', e.target.value)}
                >
                    {steps.map((s) => (
                        <option key={s.key} value={s.key}>
                            {s.title}
                        </option>
                    ))}
                </select>
            </div>
            <div className="grid gap-1">
                <Label htmlFor="ev-year">Season (exam year)</Label>
                <Input id="ev-year" type="number" value={form.data.year} onChange={(e) => form.setData('year', Number(e.target.value))} />
            </div>
            <div className="grid gap-1">
                <Label htmlFor="ev-start">Opens</Label>
                <Input id="ev-start" type="date" value={form.data.starts_on} onChange={(e) => form.setData('starts_on', e.target.value)} />
                {form.errors.starts_on ? <p className="text-destructive text-sm">{form.errors.starts_on}</p> : null}
            </div>
            <div className="grid gap-1">
                <Label htmlFor="ev-end">Closes (optional)</Label>
                <Input id="ev-end" type="date" value={form.data.ends_on} onChange={(e) => form.setData('ends_on', e.target.value)} />
                {form.errors.ends_on ? <p className="text-destructive text-sm">{form.errors.ends_on}</p> : null}
            </div>
            <div className="grid gap-1 sm:col-span-3">
                <Label htmlFor="ev-note">Note (e.g. fee)</Label>
                <Input id="ev-note" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
            </div>
            <div className="grid gap-1 sm:col-span-3">
                <Label htmlFor="ev-src">Official notice (.gov.in, .nic.in or .ac.in)</Label>
                <Input id="ev-src" value={form.data.source_url} onChange={(e) => form.setData('source_url', e.target.value)} />
                {form.errors.source_url ? <p className="text-destructive text-sm">{form.errors.source_url}</p> : null}
            </div>
            <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" checked={form.data.verified} onChange={(e) => form.setData('verified', e.target.checked)} />
                Checked against the official notice
            </label>
            <div className="sm:col-span-4">
                <Button type="submit" size="sm" disabled={form.processing}>
                    Save date
                </Button>
            </div>
        </form>
    );
}

function ItemForm({ item, override, onDone }: { item: Item; override?: Override; onDone: () => void }) {
    const form = useForm({ days: override?.days ?? item.usual_days, link: override?.link ?? item.link ?? '', off: override?.off ?? false });
    return (
        <form
            className="bg-muted/30 grid gap-3 rounded-lg border p-3 sm:grid-cols-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({ ...d, link: d.link || null }));
                form.post(`/hq/admission/certificates/${item.key}`, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <div className="grid gap-1">
                <Label htmlFor={`d-${item.key}`}>Usual days</Label>
                <Input
                    id={`d-${item.key}`}
                    type="number"
                    min={0}
                    max={180}
                    value={form.data.days}
                    onChange={(e) => form.setData('days', Number(e.target.value))}
                />
            </div>
            <div className="grid gap-1 sm:col-span-3">
                <Label htmlFor={`l-${item.key}`}>Official link (.gov.in or .nic.in)</Label>
                <Input id={`l-${item.key}`} value={form.data.link} onChange={(e) => form.setData('link', e.target.value)} />
                {form.errors.link ? <p className="text-destructive text-sm">{form.errors.link}</p> : null}
            </div>
            <label className="flex items-center gap-2 text-sm sm:col-span-3">
                <input type="checkbox" checked={form.data.off} onChange={(e) => form.setData('off', e.target.checked)} />
                Hide this certificate from students (for example when a counselling stops asking for it)
            </label>
            <div>
                <Button type="submit" size="sm" disabled={form.processing}>
                    Save
                </Button>
            </div>
        </form>
    );
}

export default function Admission({
    certificates,
    overrides,
    guides,
    events,
    closing,
    curves,
    scholarships,
}: {
    certificates: { students_answered: number; items: Item[] };
    overrides: Record<string, Override>;
    guides: Guide[];
    events: Event[];
    closing: Count[];
    curves: Count[];
    scholarships: Scholarship[];
}) {
    const [schol, setSchol] = useState<number | 'new' | null>(null);
    const [open, setOpen] = useState<string | null>(null);
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const stepTitle = (g: string, s: string) => guides.find((x) => x.key === g)?.steps.find((y) => y.key === s)?.title ?? s;
    return (
        <Page
            title="Admission"
            breadcrumbs={[{ title: 'Admission', href: '/hq/admission' }]}
            description="Sprint 22: from exam to college seat. Students see their own certificate list from seven questions; reminders go monthly from Class 12 term 1 and weekly before results, to the student and (with consent) to the parent in Kannada. Only statuses are stored, never certificate or RD numbers."
        >
            <Section
                title="Certificates ready early"
                description={`${certificates.students_answered} students have answered the questions. Counts are across all students.`}
            >
                <div className="grid gap-2">
                    {certificates.items.map((i) => (
                        <div key={i.key} className="rounded-xl border p-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-medium">{i.name}</span>
                                {overrides[i.key]?.off ? <Badge variant="destructive">Hidden</Badge> : null}
                                <span className="text-muted-foreground text-sm">usually {i.usual_days} days</span>
                                <Badge variant="default">{i.counts.ready} ready</Badge>
                                <Badge variant="secondary">{i.counts.applied} applied</Badge>
                                <Badge variant="outline">{i.counts.not_started} not started</Badge>
                                <Badge variant="outline">{i.counts.not_needed} not needed</Badge>
                                <Button size="sm" variant="ghost" className="ml-auto" onClick={() => setOpen(open === i.key ? null : i.key)}>
                                    {open === i.key ? 'Close' : 'Edit'}
                                </Button>
                            </div>
                            {i.link ? (
                                <a className="text-muted-foreground mt-1 block text-sm underline" href={i.link} target="_blank" rel="noreferrer">
                                    {i.link}
                                </a>
                            ) : null}
                            {open === i.key ? (
                                <div className="mt-2">
                                    <ItemForm item={i} override={overrides[i.key]} onDone={() => setOpen(null)} />
                                </div>
                            ) : null}
                        </div>
                    ))}
                </div>
            </Section>
            <Section
                title="Counselling dates"
                description="Students see this season's dates in their guide and calendar, with a reminder the day before a step opens and on its last day. Until this season's are in, last season's show labelled 'last year'. Unchecked dates show 'from news reports; check the official notice'."
            >
                <div className="mb-3">
                    <Button size="sm" onClick={() => setEditing(editing === 'new' ? null : 'new')}>
                        {editing === 'new' ? 'Close' : 'Add a date'}
                    </Button>
                </div>
                {editing === 'new' ? <EventForm guides={guides} onDone={() => setEditing(null)} /> : null}
                <div className="mt-2 grid gap-2">
                    {events.map((e) => (
                        <div key={e.id} className="rounded-xl border p-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge variant="outline">{e.year}</Badge>
                                <Badge variant="secondary">{e.guide.toUpperCase()}</Badge>
                                <span className="font-medium">{stepTitle(e.guide, e.step)}</span>
                                <span className="text-muted-foreground text-sm">
                                    {e.starts_on}
                                    {e.ends_on && e.ends_on !== e.starts_on ? ` to ${e.ends_on}` : ''}
                                </span>
                                {e.verified ? <Badge>Checked</Badge> : <Badge variant="destructive">Not checked</Badge>}
                                <Button size="sm" variant="ghost" className="ml-auto" onClick={() => setEditing(editing === e.id ? null : e.id)}>
                                    {editing === e.id ? 'Close' : 'Edit'}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => {
                                        if (window.confirm('Remove this date?'))
                                            router.delete(`/hq/admission/events/${e.id}`, { preserveScroll: true });
                                    }}
                                >
                                    Remove
                                </Button>
                            </div>
                            {e.note ? <p className="text-muted-foreground mt-1 text-sm">{e.note}</p> : null}
                            {editing === e.id ? (
                                <div className="mt-2">
                                    <EventForm guides={guides} event={e} onDone={() => setEditing(null)} />
                                </div>
                            ) : null}
                        </div>
                    ))}
                </div>
            </Section>
            <Section
                title="College predictor data"
                description="Students' predictor uses the latest year of closing ranks you import here, from the official counselling files. Before results, their rank is estimated from their latest full mock using the marks-to-rank curve. Demo rows are made-up colleges for testing."
            >
                <div className="mb-2 flex flex-wrap gap-2 text-sm">
                    {closing.map((c) => (
                        <Badge key={`${c.counselling}-${c.year}`} variant={c.demo ? 'destructive' : 'secondary'}>
                            {c.counselling?.toUpperCase()} {c.year}: {c.n} rows{c.demo ? ' (demo)' : ''}
                        </Badge>
                    ))}
                    {curves.map((c) => (
                        <Badge key={`${c.exam}-${c.year}`} variant={c.demo ? 'destructive' : 'outline'}>
                            {c.exam} {c.year} curve: {c.n} points{c.demo ? ' (demo)' : ''}
                        </Badge>
                    ))}
                </div>
                <div className="grid gap-3">
                    <ImportForm kind="closing" />
                    <ImportForm kind="curves" />
                </div>
            </Section>
            <Section
                title="Scholarships"
                description="Students see the ones that may fit from their answers (state, category, income, exams), and ones to check. With a deadline set, reminders go 14 and 3 days before, to the student and (with consent) the parent in Kannada."
            >
                <div className="mb-3">
                    <Button size="sm" onClick={() => setSchol(schol === 'new' ? null : 'new')}>
                        {schol === 'new' ? 'Close' : 'Add a scholarship'}
                    </Button>
                </div>
                {schol === 'new' ? <ScholarshipForm onDone={() => setSchol(null)} /> : null}
                <div className="mt-2 grid gap-2">
                    {scholarships.map((s) => (
                        <div key={s.id} className="rounded-xl border p-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-medium">{s.name}</span>
                                {s.verified ? <Badge>Checked</Badge> : <Badge variant="destructive">Not checked</Badge>}
                                {!s.active ? <Badge variant="outline">Hidden</Badge> : null}
                                {s.deadline ? <span className="text-muted-foreground text-sm">closes {s.deadline.slice(0, 10)}</span> : null}
                                <Button size="sm" variant="ghost" className="ml-auto" onClick={() => setSchol(schol === s.id ? null : s.id)}>
                                    {schol === s.id ? 'Close' : 'Edit'}
                                </Button>
                            </div>
                            <p className="text-muted-foreground mt-1 text-sm">{s.provider}</p>
                            {schol === s.id ? (
                                <div className="mt-2">
                                    <ScholarshipForm item={s} onDone={() => setSchol(null)} />
                                </div>
                            ) : null}
                        </div>
                    ))}
                </div>
            </Section>
        </Page>
    );
}
