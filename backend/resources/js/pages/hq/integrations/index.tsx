import { Page, Section } from '@/components/content/ui';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { postJson } from '@/lib/post-json';
import { Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, CircleDashed, Lock, Sparkles, XCircle } from 'lucide-react';
import { type FormEvent, useState } from 'react';

type Field = { name: string; label: string; secret?: boolean; options?: Record<string, string>; placeholder?: string; value: string; saved: boolean };
type Health = { id: number; is_active: boolean; key: string | null; checked_at: string | null; ok: boolean | null; message: string | null } | null;
type FormDef = { key: string; title: string; about: string; fields: Field[]; health: Health; test_needs_phone: boolean };
type Feature = { key: string; title: string; needs: string[]; ok: boolean; state: 'on' | 'sample' | 'locked'; fallback: string | null };
type Props = {
    forms: FormDef[];
    linked: { title: string; href: string; services: { provider: string; active: boolean; ok: boolean | null }[] }[];
    later: { title: string; sprint: string; about: string }[];
    features: Feature[];
    sampleMode: boolean;
    videoPlan: { bundle_gb: number | null; price_usd: number | null; started_on: string | null };
    lowBalance: number;
};

const select = 'border-input h-9 w-full rounded-md border bg-transparent px-2 text-sm';

function Status({ h }: { h: Health }) {
    if (!h) return <span className="text-muted-foreground text-sm">Not connected</span>;
    if (!h.is_active) return <span className="text-muted-foreground text-sm">Switched off</span>;
    if (h.ok == null) return <span className="text-muted-foreground text-sm">Saved, not tested</span>;
    return (
        <span className={`flex items-start gap-1.5 text-sm ${h.ok ? 'text-emerald-700' : 'text-rose-700'}`}>
            {h.ok ? <CheckCircle2 className="mt-0.5 size-4 shrink-0" /> : <XCircle className="mt-0.5 size-4 shrink-0" />}
            <span>
                {h.message} <span className="text-muted-foreground">({h.checked_at})</span>
            </span>
        </span>
    );
}

function ServiceCard({ f }: { f: FormDef }) {
    const form = useForm<Record<string, string>>({ service: f.key, ...Object.fromEntries(f.fields.map((x) => [x.name, x.value ?? ''])) });
    const [phone, setPhone] = useState('');
    const [testing, setTesting] = useState(false);
    const [result, setResult] = useState<{ ok: boolean; message: string } | null>(null);

    const save = (e: FormEvent) => {
        e.preventDefault();
        form.post('/hq/integrations', {
            preserveScroll: true,
            onSuccess: () => f.fields.filter((x) => x.secret).forEach((x) => form.setData(x.name, '')),
        });
    };
    const test = async () => {
        if (!f.health) return;
        setTesting(true);
        setResult(null);
        try {
            setResult(await postJson<{ ok: boolean; message: string }>(`/hq/integrations/${f.health.id}/test`, f.test_needs_phone ? { phone } : {}));
            router.reload({ only: ['forms', 'features'] });
        } catch {
            setResult({ ok: false, message: f.test_needs_phone ? 'Enter a valid 10-digit mobile number.' : 'Test failed.' });
        } finally {
            setTesting(false);
        }
    };

    return (
        <form onSubmit={save} className="flex flex-col gap-4 rounded-lg border p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="max-w-md">
                    <h3 className="font-semibold">{f.title}</h3>
                    <p className="text-muted-foreground text-sm">{f.about}</p>
                </div>
                <Status h={f.health} />
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                {f.fields.map((x) => (
                    <div key={x.name} className="grid gap-1.5">
                        <Label htmlFor={`${f.key}-${x.name}`}>{x.label}</Label>
                        {x.options ? (
                            <select
                                id={`${f.key}-${x.name}`}
                                className={select}
                                value={form.data[x.name]}
                                onChange={(e) => form.setData(x.name, e.target.value)}
                            >
                                <option value="">Choose…</option>
                                {Object.entries(x.options).map(([v, l]) => (
                                    <option key={v} value={v}>
                                        {l}
                                    </option>
                                ))}
                            </select>
                        ) : (
                            <Input
                                id={`${f.key}-${x.name}`}
                                type={x.secret ? 'password' : 'text'}
                                autoComplete="off"
                                value={form.data[x.name]}
                                onChange={(e) => form.setData(x.name, e.target.value)}
                                placeholder={
                                    x.secret && x.saved ? `Saved${f.health?.key ? ` (${f.health.key})` : ''} — leave blank to keep` : x.placeholder
                                }
                            />
                        )}
                        <InputError message={form.errors[x.name]} />
                    </div>
                ))}
            </div>
            <div className="flex flex-wrap items-end gap-2">
                <Button disabled={form.processing}>{f.health ? 'Save' : 'Connect'}</Button>
                {f.health && (
                    <>
                        {f.test_needs_phone && (
                            <div className="grid gap-1">
                                <Label htmlFor={`${f.key}-phone`} className="text-xs">
                                    Your mobile number, for a test code
                                </Label>
                                <Input
                                    id={`${f.key}-phone`}
                                    className="w-48"
                                    value={phone}
                                    onChange={(e) => setPhone(e.target.value)}
                                    inputMode="numeric"
                                />
                            </div>
                        )}
                        <Button type="button" variant="outline" disabled={testing} onClick={test}>
                            {testing ? 'Testing…' : f.test_needs_phone ? 'Send test code' : 'Test'}
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => router.post(`/hq/integrations/${f.health!.id}/toggle`, {}, { preserveScroll: true })}
                        >
                            {f.health.is_active ? 'Switch off' : 'Switch on'}
                        </Button>
                    </>
                )}
            </div>
            {result && <p className={`text-sm ${result.ok ? 'text-emerald-700' : 'text-rose-700'}`}>{result.message}</p>}
        </form>
    );
}

const STATE = {
    on: { icon: CheckCircle2, text: 'On', tone: 'text-emerald-700' },
    sample: { icon: Sparkles, text: 'Sample mode', tone: 'text-amber-700' },
    locked: { icon: Lock, text: 'Locked', tone: 'text-rose-700' },
};

export default function Integrations({ forms, linked, later, features, sampleMode, videoPlan, lowBalance }: Props) {
    const plan = useForm({
        bundle_gb: videoPlan.bundle_gb ?? '',
        price_usd: videoPlan.price_usd ?? '',
        started_on: videoPlan.started_on ?? '',
        low_balance_inr: lowBalance,
    });

    return (
        <Page
            title="Integrations"
            breadcrumbs={[{ title: 'Integrations', href: '/hq/integrations' }]}
            description="Every outside service MVA uses, in one place. Keys are stored encrypted and never shown again. Features that need a missing service are locked or fall back to sample content."
        >
            <Section
                title="What is switched on"
                description={
                    sampleMode
                        ? 'Sample mode is on: AI content and videos fall back to clearly marked samples when their service is missing. Turn it off before launch.'
                        : 'Sample mode is off: AI content and narrated videos need their services.'
                }
                actions={
                    <Button
                        variant="outline"
                        onClick={() => router.post('/hq/integrations/sample-mode', { on: !sampleMode }, { preserveScroll: true })}
                    >
                        {sampleMode ? 'Turn sample mode off' : 'Turn sample mode on'}
                    </Button>
                }
            >
                <ul className="divide-y">
                    {features.map((f) => {
                        const s = STATE[f.state];
                        return (
                            <li key={f.key} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                                <span>
                                    {f.title}
                                    <span className="text-muted-foreground"> · needs {f.needs.join(' and ')}</span>
                                    {f.state === 'sample' && f.fallback && (
                                        <span className="text-muted-foreground"> · now: {f.fallback.toLowerCase()}</span>
                                    )}
                                </span>
                                <span className={`flex items-center gap-1.5 font-semibold ${s.tone}`}>
                                    <s.icon className="size-4" /> {s.text}
                                </span>
                            </li>
                        );
                    })}
                </ul>
            </Section>

            <Section title="Connect here">
                <div className="grid gap-4 xl:grid-cols-2">
                    {forms.map((f) => (
                        <ServiceCard key={f.key} f={f} />
                    ))}
                </div>
            </Section>

            <Section title="Connected on their own pages">
                <ul className="divide-y">
                    {linked.map((l) => (
                        <li key={l.title} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                            <span>
                                <Link href={l.href} className="font-medium hover:underline">
                                    {l.title}
                                </Link>
                                <span className="text-muted-foreground">
                                    {' '}
                                    ·{' '}
                                    {l.services.length
                                        ? l.services
                                              .map((s) => `${s.provider}${s.active ? '' : ' (off)'}${s.ok === false ? ' (failing)' : ''}`)
                                              .join(', ')
                                        : 'not connected'}
                                </span>
                            </span>
                            {l.services.some((s) => s.active && s.ok !== false) ? (
                                <CheckCircle2 className="size-4 text-emerald-700" aria-label="Connected" />
                            ) : (
                                <CircleDashed className="text-muted-foreground size-4" aria-label="Not connected" />
                            )}
                        </li>
                    ))}
                </ul>
            </Section>

            <Section
                title="Video plan and alerts"
                description="For the dashboard video cost card. VdoCipher is a prepaid yearly bundle; Bunny is pay as you go."
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        plan.post('/hq/integrations/video-plan', { preserveScroll: true });
                    }}
                    className="flex flex-wrap items-end gap-3"
                >
                    {(
                        [
                            ['bundle_gb', 'VdoCipher bundle (GB)', 'number'],
                            ['price_usd', 'Bundle price (USD)', 'number'],
                            ['started_on', 'Bundle start date', 'date'],
                            ['low_balance_inr', 'Warn when Bunny balance is below (₹)', 'number'],
                        ] as const
                    ).map(([k, l, t]) => (
                        <div key={k} className="grid gap-1">
                            <Label htmlFor={k} className="text-xs">
                                {l}
                            </Label>
                            <Input id={k} type={t} className="w-52" value={plan.data[k]} onChange={(e) => plan.setData(k, e.target.value)} />
                            <InputError message={plan.errors[k]} />
                        </div>
                    ))}
                    <Button variant="outline" disabled={plan.processing}>
                        Save
                    </Button>
                </form>
            </Section>

            <Section title="Coming later">
                <ul className="divide-y text-sm">
                    {later.map((l) => (
                        <li key={l.title} className="flex flex-wrap justify-between gap-2 py-2.5">
                            <span>
                                <span className="font-medium">{l.title}</span> <span className="text-muted-foreground">· {l.about}</span>
                            </span>
                            <span className="text-muted-foreground">{l.sprint}</span>
                        </li>
                    ))}
                </ul>
            </Section>
        </Page>
    );
}
