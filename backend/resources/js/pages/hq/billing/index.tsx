import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { postJson } from '@/lib/post-json';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Economics = { price: number; gst: number; gateway: number; refunds: number; cost: number; margin: number; margin_pct: number };
type Pkg = {
    id: number;
    name: string;
    summary: string | null;
    exams: string[];
    billing: 'monthly' | 'one_time';
    months: number;
    price_inr: number;
    was_inr: number | null;
    active: boolean;
    placeholder: boolean;
    sort: number;
    economics: Economics;
    students: number;
};
type Settings = {
    trial_days: number;
    enforce: boolean;
    autopay: boolean;
    yearly_only: boolean;
    bank: string;
    invoice_prefix: string;
    seller: { legal_name: string; trade_name: string; address: string; gstin: string; state: string; email: string };
};
type Batch = { batch: string | null; package: string | null; days: number; codes: number; used: number; seats: number; expires_at: string | null };
type PaymentRow = {
    id: number;
    student: string | null;
    package: string | null;
    amount: number;
    status: string;
    method: string | null;
    at: string | null;
    invoice: string | null;
    invoice_url: string | null;
};
type Props = {
    ready: { razorpay: boolean; mode: 'live' | 'test' | null; gstin: boolean; open: boolean; enforced: boolean; webhook: string };
    settings: Settings;
    states: string[];
    sac: string;
    packages: Pkg[];
    target_margin_pct: number;
    batches: Batch[];
    payments: PaymentRow[];
    totals: { month_inr: number; paying: number; renewing: number; trial: number };
};

const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
const rupees = (n: number) => `₹${n.toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;
const EXAMS: Record<string, string> = { neet: 'NEET', jee: 'JEE' };
const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

function Check({ ok, label, help }: { ok: boolean; label: string; help: string }) {
    return (
        <div className="flex gap-3 rounded-lg border p-3">
            <span className={`mt-0.5 size-3 shrink-0 rounded-full ${ok ? 'bg-emerald-500' : 'bg-amber-400'}`} />
            <div>
                <p className="text-sm font-semibold">{label}</p>
                <p className="text-muted-foreground text-xs">{help}</p>
            </div>
        </div>
    );
}

function Margin({ e, target }: { e: Economics; target: number }) {
    const tone = e.margin_pct >= target ? 'text-emerald-700' : e.margin_pct >= 0 ? 'text-amber-700' : 'text-red-700';
    return (
        <div className="grid grid-cols-2 gap-x-4 gap-y-0.5 text-xs sm:grid-cols-6">
            <span>Price/month {rupees(e.price)}</span>
            <span>GST {rupees(e.gst)}</span>
            <span>Gateway {rupees(e.gateway)}</span>
            <span>Refunds {rupees(e.refunds)}</span>
            <span>Running cost {rupees(e.cost)}</span>
            <span className={`font-semibold ${tone}`}>
                Left {rupees(e.margin)} ({e.margin_pct}%)
            </span>
        </div>
    );
}

function PackageForm({ pkg, target, onDone }: { pkg?: Pkg; target: number; onDone?: () => void }) {
    const form = useForm({
        name: pkg?.name ?? '',
        summary: pkg?.summary ?? '',
        exams: pkg?.exams ?? ['neet'],
        billing: pkg?.billing ?? 'monthly',
        months: pkg?.months ?? 1,
        price_inr: pkg?.price_inr ?? 500,
        was_inr: pkg?.was_inr ?? null,
        active: pkg?.active ?? true,
        sort: pkg?.sort ?? 0,
    });
    const d = form.data;
    const [preview, setPreview] = useState<Economics | null>(pkg?.economics ?? null);
    useEffect(() => {
        const t = setTimeout(() => {
            if (d.price_inr > 0)
                postJson<Economics>('/hq/billing/preview', { price_inr: d.price_inr, months: d.months, billing: d.billing }).then(
                    setPreview,
                    () => undefined,
                );
        }, 300);
        return () => clearTimeout(t);
    }, [d.price_inr, d.months, d.billing]);
    const toggleExam = (e: string) => form.setData('exams', d.exams.includes(e) ? d.exams.filter((x) => x !== e) : [...d.exams, e]);
    const submit = () =>
        form.post(pkg ? `/hq/billing/packages/${pkg.id}` : '/hq/billing/packages', { preserveScroll: true, onSuccess: () => onDone?.() });

    return (
        <div className="grid gap-3">
            <div className="grid gap-3 sm:grid-cols-[2fr_1fr_1fr_1fr]">
                <div className="grid gap-1.5">
                    <Label htmlFor={`n${pkg?.id ?? 'new'}`}>Name students see</Label>
                    <Input id={`n${pkg?.id ?? 'new'}`} value={d.name} onChange={(e) => form.setData('name', e.target.value)} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor={`b${pkg?.id ?? 'new'}`}>How they pay</Label>
                    <select
                        id={`b${pkg?.id ?? 'new'}`}
                        className={select}
                        value={d.billing}
                        onChange={(e) => form.setData('billing', e.target.value as Pkg['billing'])}
                    >
                        <option value="monthly">Monthly (UPI AutoPay or card)</option>
                        <option value="one_time">Pay once</option>
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor={`m${pkg?.id ?? 'new'}`}>Months</Label>
                    <Input
                        id={`m${pkg?.id ?? 'new'}`}
                        type="number"
                        min={1}
                        disabled={d.billing === 'monthly'}
                        value={d.billing === 'monthly' ? 1 : d.months}
                        onChange={(e) => form.setData('months', Number(e.target.value))}
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor={`p${pkg?.id ?? 'new'}`}>Price incl. GST (₹)</Label>
                    <Input
                        id={`p${pkg?.id ?? 'new'}`}
                        type="number"
                        min={1}
                        value={d.price_inr}
                        onChange={(e) => form.setData('price_inr', Number(e.target.value))}
                    />
                </div>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={`s${pkg?.id ?? 'new'}`}>One line for students</Label>
                <Input id={`s${pkg?.id ?? 'new'}`} value={d.summary} onChange={(e) => form.setData('summary', e.target.value)} />
            </div>
            <div className="flex flex-wrap items-center gap-4 text-sm">
                <span className="font-medium">Exams:</span>
                {Object.entries(EXAMS).map(([k, label]) => (
                    <label key={k} className="flex items-center gap-1.5">
                        <input type="checkbox" checked={d.exams.includes(k)} onChange={() => toggleExam(k)} /> {label}
                    </label>
                ))}
                <label className="flex items-center gap-1.5">
                    <input type="checkbox" checked={d.active} onChange={(e) => form.setData('active', e.target.checked)} /> On sale
                </label>
                <span className="flex items-center gap-1.5">
                    Order
                    <Input className="h-8 w-16" type="number" value={d.sort} onChange={(e) => form.setData('sort', Number(e.target.value))} />
                </span>
            </div>
            {preview ? <Margin e={preview} target={target} /> : null}
            {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
            <div>
                <Button size="sm" onClick={submit} disabled={form.processing}>
                    {pkg ? 'Save package' : 'Add package'}
                </Button>
            </div>
        </div>
    );
}

function SettingsForm({ settings, states, sac }: { settings: Settings; states: string[]; sac: string }) {
    const form = useForm<Settings>(settings);
    const d = form.data;
    const seller = (k: keyof Settings['seller'], v: string) => form.setData('seller', { ...d.seller, [k]: v });
    return (
        <div className="grid gap-3">
            <div className="grid gap-3 sm:grid-cols-2">
                <div className="grid gap-1.5">
                    <Label htmlFor="legal">Legal name</Label>
                    <Input id="legal" value={d.seller.legal_name} onChange={(e) => seller('legal_name', e.target.value)} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="trade">Trading as</Label>
                    <Input id="trade" value={d.seller.trade_name} onChange={(e) => seller('trade_name', e.target.value)} />
                </div>
                <div className="grid gap-1.5 sm:col-span-2">
                    <Label htmlFor="addr">Registered address (printed on invoices)</Label>
                    <Input id="addr" value={d.seller.address} onChange={(e) => seller('address', e.target.value)} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="gstin">GSTIN</Label>
                    <Input
                        id="gstin"
                        placeholder="29ABCDE1234F1Z5"
                        value={d.seller.gstin}
                        onChange={(e) => seller('gstin', e.target.value.toUpperCase())}
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="state">State of registration</Label>
                    <select id="state" className={select} value={d.seller.state} onChange={(e) => seller('state', e.target.value)}>
                        {states.map((s) => (
                            <option key={s}>{s}</option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="email">Billing email (optional)</Label>
                    <Input id="email" value={d.seller.email} onChange={(e) => seller('email', e.target.value)} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="prefix">Invoice number prefix</Label>
                    <Input id="prefix" value={d.invoice_prefix} onChange={(e) => form.setData('invoice_prefix', e.target.value.toUpperCase())} />
                    <p className="text-muted-foreground text-xs">
                        Numbers look like {d.invoice_prefix}/2026-27/000001 and restart each April. SAC {sac}, 18% GST.
                    </p>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="trial">Free trial (days, no payment details)</Label>
                    <Input
                        id="trial"
                        type="number"
                        min={0}
                        value={d.trial_days}
                        onChange={(e) => form.setData('trial_days', Number(e.target.value))}
                    />
                </div>
                <label className="flex items-start gap-2 text-sm">
                    <input className="mt-1" type="checkbox" checked={d.enforce} onChange={(e) => form.setData('enforce', e.target.checked)} />
                    <span>
                        Lock lessons, practice, tests and Ask after the trial
                        <span className="text-muted-foreground block text-xs">
                            Only takes effect once Razorpay is connected and the GSTIN is saved. Plans, tips and progress always stay open.
                        </span>
                    </span>
                </label>
                <div className="grid gap-1.5 sm:col-span-2">
                    <Label htmlFor="bank">Bank details for partners paying by transfer (shown on proforma invoices)</Label>
                    <textarea
                        id="bank"
                        rows={4}
                        className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                        placeholder={'Account name, bank, account number, IFSC, branch\nUPI ID (optional)'}
                        value={d.bank ?? ''}
                        onChange={(e) => form.setData('bank', e.target.value)}
                    />
                </div>
                <label className="flex items-start gap-2 text-sm">
                    <input className="mt-1" type="checkbox" checked={d.yearly_only} onChange={(e) => form.setData('yearly_only', e.target.checked)} />
                    <span>
                        Yearly plans only
                        <span className="text-muted-foreground block text-xs">
                            One yearly fee per course (NEET or JEE), plus the NEET + JEE bundle at a discount. Untick to offer the shorter one-time
                            plans you have switched on above.
                        </span>
                    </span>
                </label>
                <label className="flex items-start gap-2 text-sm">
                    <input className="mt-1" type="checkbox" checked={d.autopay} onChange={(e) => form.setData('autopay', e.target.checked)} />
                    <span>
                        Offer monthly autopay plans
                        <span className="text-muted-foreground block text-xs">
                            Razorpay charges an extra subscription fee on every autopay charge. Off: students see one-time plans only (1, 3, 6 or 12
                            months) and get a WhatsApp reminder with a pay link before their plan ends.
                        </span>
                    </span>
                </label>
            </div>
            {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
            <div>
                <Button size="sm" onClick={() => form.post('/hq/billing/settings', { preserveScroll: true })} disabled={form.processing}>
                    Save payment settings
                </Button>
            </div>
        </div>
    );
}

function CodesForm({ packages }: { packages: Pkg[] }) {
    const [d, setD] = useState({ package_id: packages[0]?.id ?? 0, count: 50, days: 30, max_uses: 1, batch: '', expires_on: '' });
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const set = (k: keyof typeof d, v: string | number) => setD({ ...d, [k]: v });
    const make = async () => {
        setBusy(true);
        setError(null);
        try {
            const r = await postJson<{ codes: string[]; batch: string; days: number; file: string }>('/hq/billing/codes', {
                ...d,
                expires_on: d.expires_on || null,
            });
            const csv = ['Code,Batch,Days', ...r.codes.map((c) => `${c},"${r.batch.replace(/"/g, '""')}",${r.days}`)].join('\n');
            const a = document.createElement('a');
            a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
            a.download = r.file;
            a.click();
            router.reload({ only: ['batches'] });
        } catch {
            setError('Could not make the codes. Check the fields and try again.');
        } finally {
            setBusy(false);
        }
    };
    return (
        <div className="grid gap-3 sm:grid-cols-3">
            <div className="grid gap-1.5">
                <Label htmlFor="cb">Batch name</Label>
                <Input id="cb" placeholder="Govt PU College, Chintamani" value={d.batch} onChange={(e) => set('batch', e.target.value)} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="cp">Package</Label>
                <select id="cp" className={select} value={d.package_id} onChange={(e) => set('package_id', Number(e.target.value))}>
                    {packages.map((p) => (
                        <option key={p.id} value={p.id}>
                            {p.name}
                        </option>
                    ))}
                </select>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="cd">Days of access</Label>
                <Input id="cd" type="number" min={1} value={d.days} onChange={(e) => set('days', Number(e.target.value))} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="cc">How many codes</Label>
                <Input id="cc" type="number" min={1} max={2000} value={d.count} onChange={(e) => set('count', Number(e.target.value))} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="cu">Students per code</Label>
                <Input id="cu" type="number" min={1} value={d.max_uses} onChange={(e) => set('max_uses', Number(e.target.value))} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ce">Use by (optional)</Label>
                <Input id="ce" type="date" value={d.expires_on} onChange={(e) => set('expires_on', e.target.value)} />
            </div>
            <div className="sm:col-span-3">
                {error ? <p className="mb-2 text-sm text-red-600">{error}</p> : null}
                <Button size="sm" onClick={make} disabled={busy || !d.batch || packages.length === 0}>
                    Make codes and download
                </Button>
            </div>
        </div>
    );
}

export default function Billing(props: Props) {
    const { ready, settings, states, sac, packages, target_margin_pct: target, batches, payments, totals } = props;
    const [adding, setAdding] = useState(false);
    return (
        <Page
            title="Payments and packages"
            breadcrumbs={[{ title: 'Payments and packages', href: '/hq/billing' }]}
            description="Plans students can buy, the free trial, GST invoices from MCSpoorthi IT Solutions Pvt Ltd, codes for schools and partners, and every payment."
        >
            <Section title="Ready to take payments?">
                <div className="grid gap-2 sm:grid-cols-3">
                    <Check
                        ok={ready.razorpay}
                        label={ready.razorpay ? `Razorpay connected (${ready.mode} mode)` : 'Razorpay not connected'}
                        help="Add the key ID, key secret and webhook secret on HQ → Integrations."
                    />
                    <Check
                        ok={ready.gstin}
                        label={ready.gstin ? 'GSTIN saved' : 'GSTIN needed'}
                        help="Every payment gets a GST tax invoice, so payments open only once the GSTIN is saved below."
                    />
                    <Check
                        ok={ready.open}
                        label={
                            ready.enforced
                                ? 'Live: access locks after the trial'
                                : ready.open
                                  ? 'Payments open, nothing locks'
                                  : 'Everything open (demo)'
                        }
                        help="Until payments open, every student can use everything and sees their free days."
                    />
                </div>
                <p className="text-muted-foreground mt-3 text-xs">
                    Razorpay webhook URL: <code className="text-foreground">{ready.webhook}</code>. Events: payment.captured, payment.failed,
                    subscription.charged, subscription.halted, subscription.cancelled, refund.processed.
                </p>
                <div className="mt-3 flex flex-wrap gap-2 text-sm">
                    <Badge variant="secondary">This month {rupees(totals.month_inr)}</Badge>
                    <Badge variant="secondary">{plural(totals.paying, 'student', 'students')} on a plan or code</Badge>
                    <Badge variant="secondary">{totals.renewing} auto-renewing</Badge>
                    <Badge variant="secondary">{totals.trial} in the free trial</Badge>
                </div>
            </Section>

            <Section
                title="Packages"
                description={`Prices include 18% GST. Each line shows, per student per month, what is left after GST, the gateway fee (2% + GST, plus 0.9% + GST for auto-renew), refunds and running costs from Unit economics. Target margin: ${target}%.`}
                actions={
                    <Button size="sm" variant="outline" onClick={() => setAdding((a) => !a)}>
                        {adding ? 'Close' : 'Add a package'}
                    </Button>
                }
            >
                <div className="grid gap-4">
                    {adding ? (
                        <div className="rounded-xl border border-dashed p-4">
                            <PackageForm target={target} onDone={() => setAdding(false)} />
                        </div>
                    ) : null}
                    {packages.map((p) => (
                        <div key={p.id} className="rounded-xl border p-4">
                            <div className="mb-3 flex flex-wrap items-center gap-2">
                                <span className="font-semibold">{p.name}</span>
                                {p.exams.map((e) => (
                                    <Badge key={e} variant="outline">
                                        {EXAMS[e]}
                                    </Badge>
                                ))}
                                {!p.active ? <Badge variant="secondary">Not on sale</Badge> : null}
                                {p.placeholder ? <Badge className="bg-amber-100 text-amber-900">Placeholder price</Badge> : null}
                                <span className="text-muted-foreground text-xs">{plural(p.students, 'student', 'students')} now</span>
                            </div>
                            <PackageForm pkg={p} target={target} />
                        </div>
                    ))}
                </div>
            </Section>

            <Section title="Seller, GST and trial">
                <SettingsForm settings={settings} states={states} sac={sac} />
            </Section>

            <Section
                title="Codes for schools, partners and scholarships"
                description="Each code gives a package for a number of days, added after any time the student already has. Codes avoid 0/O and 1/I/L so they are easy to read out."
            >
                <CodesForm packages={packages} />
                {batches.length ? (
                    <table className="mt-4 w-full text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr>
                                <th className="py-1">Batch</th>
                                <th>Package</th>
                                <th>Days</th>
                                <th>Used</th>
                                <th>Use by</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {batches.map((b, i) => (
                                <tr key={i} className="border-t">
                                    <td className="py-1.5">{b.batch}</td>
                                    <td>{b.package}</td>
                                    <td>{b.days}</td>
                                    <td>
                                        {b.used} of {b.seats}
                                    </td>
                                    <td>{b.expires_at ? new Date(b.expires_at).toLocaleDateString('en-IN') : '—'}</td>
                                    <td>
                                        <a
                                            className="text-primary underline"
                                            href={`/hq/billing/codes.csv?batch=${encodeURIComponent(b.batch ?? '')}`}
                                        >
                                            Download
                                        </a>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                ) : null}
            </Section>

            <Section title="Payments">
                {payments.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No payments yet.</p>
                ) : (
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr>
                                <th className="py-1">When</th>
                                <th>Student</th>
                                <th>Package</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Invoice</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {payments.map((p) => (
                                <tr key={p.id} className="border-t">
                                    <td className="py-1.5">{p.at}</td>
                                    <td>{p.student}</td>
                                    <td>{p.package}</td>
                                    <td>
                                        {rupees(p.amount)} {p.method ? <span className="text-muted-foreground text-xs">{p.method}</span> : null}
                                    </td>
                                    <td>{p.status}</td>
                                    <td>
                                        {p.invoice_url ? (
                                            <a className="text-primary underline" href={p.invoice_url} target="_blank" rel="noreferrer">
                                                {p.invoice}
                                            </a>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td>
                                        {p.status === 'paid' ? (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                    if (window.confirm(`Refund ${rupees(p.amount)} to ${p.student ?? 'this student'}?`))
                                                        router.post(`/hq/billing/payments/${p.id}/refund`, {}, { preserveScroll: true });
                                                }}
                                            >
                                                Refund
                                            </Button>
                                        ) : null}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>
        </Page>
    );
}
