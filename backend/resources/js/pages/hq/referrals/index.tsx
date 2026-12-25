import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

type Settings = {
    on: boolean;
    friend_days: number;
    mode: 'days' | 'cashback' | 'both';
    referrer_days: number;
    cashback_inr: number;
    monthly_cap: number;
    hold_days: number;
    join_window_days: number;
    tds_pct: number;
    tds_threshold_inr: number;
};
type Balance = { available: number; pending: number; earned: number; paid: number };
type PartnerRow = {
    id: number;
    name: string;
    kind: string;
    contact_name: string | null;
    phone: string | null;
    email: string | null;
    state: string | null;
    commission_pct: number;
    commission_months: number;
    active: boolean;
    require_college_id: boolean;
    code: string;
    over_floor: boolean;
    has_payout: boolean;
    students: number;
    balance: Balance;
    people: { id: number; name: string; email: string; role: string }[];
    terms: string | null;
};
type Application = {
    id: number;
    organisation: string;
    kind: string;
    contact_name: string;
    phone: string;
    email: string;
    place: string;
    students: number | null;
    message: string | null;
    at: string;
};
type Props = {
    settings: Settings;
    modes: Record<string, string>;
    kinds: Record<string, string>;
    max_pct: number;
    counts: { joined: number; paid: number; rewarded: number; days: number; cashback_inr: number };
    partners: PartnerRow[];
    applications: Application[];
    link: { name: string; url: string; partner: string } | null;
    seat_settings: SeatSettings;
    seat_orders: SeatOrderRow[];
};
type SeatSettings = { tiers: [number, number][]; min_seats: number; max_seats: number; expiry_months: number; takeback_days: number };
type SeatOrderRow = {
    id: number;
    partner: string;
    package: string;
    seats: number;
    discount_pct: number;
    amount: number;
    status: string;
    method: string;
    utr: string | null;
    invoice: string | null;
    at: string;
    gstin: string | null;
};

const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';
const rupees = (paise: number) => `₹${(paise / 100).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;

function Num({ id, label, value, onChange, help }: { id: string; label: string; value: number; onChange: (n: number) => void; help?: string }) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <Input id={id} type="number" value={value} onChange={(e) => onChange(Number(e.target.value))} />
            {help ? <p className="text-muted-foreground text-xs">{help}</p> : null}
        </div>
    );
}

function PartnerForm({ p, kinds, max, onDone }: { p?: PartnerRow; kinds: Record<string, string>; max: number; onDone?: () => void }) {
    const form = useForm({
        name: p?.name ?? '',
        kind: p?.kind ?? 'school',
        contact_name: p?.contact_name ?? '',
        phone: p?.phone ?? '',
        email: p?.email ?? '',
        commission_pct: p?.commission_pct ?? Math.min(10, max),
        commission_months: p?.commission_months ?? 12,
        active: p?.active ?? true,
        require_college_id: p?.require_college_id ?? false,
        pan: '',
        upi: '',
        bank_account: '',
        ifsc: '',
    });
    const d = form.data;
    const k = p?.id ?? 'new';
    return (
        <div className="grid gap-3">
            <div className="grid gap-3 sm:grid-cols-3">
                <div className="grid gap-1.5">
                    <Label htmlFor={`pn${k}`}>Name</Label>
                    <Input id={`pn${k}`} value={d.name} onChange={(e) => form.setData('name', e.target.value)} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor={`pk${k}`}>Kind</Label>
                    <select id={`pk${k}`} className={select} value={d.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                        {Object.entries(kinds).map(([v, l]) => (
                            <option key={v} value={v}>
                                {l}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor={`pc${k}`}>Contact person</Label>
                    <Input id={`pc${k}`} value={d.contact_name} onChange={(e) => form.setData('contact_name', e.target.value)} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor={`pp${k}`}>Phone</Label>
                    <Input id={`pp${k}`} value={d.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor={`pe${k}`}>Email</Label>
                    <Input id={`pe${k}`} value={d.email} onChange={(e) => form.setData('email', e.target.value)} />
                </div>
                <Num
                    id={`pr${k}`}
                    label={`Commission % of net revenue (at most ${max}%)`}
                    value={d.commission_pct}
                    onChange={(n) => form.setData('commission_pct', n)}
                />
                <Num
                    id={`pm${k}`}
                    label="For how many months of each student's payments"
                    value={d.commission_months}
                    onChange={(n) => form.setData('commission_months', n)}
                />
                <div className="grid gap-1.5">
                    <Label htmlFor={`pan${k}`}>PAN {p?.has_payout ? '(saved; enter to replace)' : ''}</Label>
                    <Input id={`pan${k}`} value={d.pan} onChange={(e) => form.setData('pan', e.target.value.toUpperCase())} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor={`upi${k}`}>UPI ID, or bank account and IFSC</Label>
                    <div className="flex gap-2">
                        <Input id={`upi${k}`} placeholder="UPI ID" value={d.upi} onChange={(e) => form.setData('upi', e.target.value)} />
                        <Input
                            aria-label="Bank account"
                            placeholder="Account"
                            value={d.bank_account}
                            onChange={(e) => form.setData('bank_account', e.target.value)}
                        />
                        <Input
                            aria-label="IFSC"
                            placeholder="IFSC"
                            value={d.ifsc}
                            onChange={(e) => form.setData('ifsc', e.target.value.toUpperCase())}
                        />
                    </div>
                </div>
            </div>
            <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" checked={d.active} onChange={(e) => form.setData('active', e.target.checked)} /> Code active
            </label>
            <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" checked={d.require_college_id} onChange={(e) => form.setData('require_college_id', e.target.checked)} />{' '}
                Students enter their college ID when they join (one ID, one account)
            </label>
            {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
            <div>
                <Button
                    size="sm"
                    disabled={form.processing}
                    onClick={() =>
                        form.post(p ? `/hq/referrals/partners/${p.id}` : '/hq/referrals/partners', { preserveScroll: true, onSuccess: onDone })
                    }
                >
                    {p ? 'Save partner' : 'Add partner'}
                </Button>
            </div>
        </div>
    );
}

function Payout({ p }: { p: PartnerRow }) {
    const form = useForm({ amount_inr: p.balance.available / 100, reference: '' });
    if (p.balance.available <= 0) return null;
    return (
        <div className="flex flex-wrap items-end gap-2">
            <div className="grid gap-1">
                <Label htmlFor={`pa${p.id}`}>Pay (₹)</Label>
                <Input
                    id={`pa${p.id}`}
                    className="w-28"
                    type="number"
                    value={form.data.amount_inr}
                    onChange={(e) => form.setData('amount_inr', Number(e.target.value))}
                />
            </div>
            <div className="grid gap-1">
                <Label htmlFor={`pu${p.id}`}>Bank or UPI reference</Label>
                <Input id={`pu${p.id}`} className="w-48" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} />
            </div>
            <Button
                size="sm"
                variant="outline"
                disabled={!form.data.reference || form.processing}
                onClick={() => form.post(`/hq/referrals/partners/${p.id}/payout`, { preserveScroll: true })}
            >
                Record payout
            </Button>
            {(form.errors as Record<string, string>).amount ? (
                <p className="text-sm text-red-600">{(form.errors as Record<string, string>).amount}</p>
            ) : null}
        </div>
    );
}

function ApplicationCard({ a, kinds, max }: { a: Application; kinds: Record<string, string>; max: number }) {
    const form = useForm({ commission_pct: Math.min(10, max), commission_months: 12 });
    const decline = useForm({ note: '' });
    return (
        <div className="grid gap-3 rounded-xl border p-4">
            <div className="flex flex-wrap items-center gap-2">
                <span className="font-semibold">{a.organisation}</span>
                <Badge variant="outline">{kinds[a.kind] ?? a.kind}</Badge>
                <span className="text-muted-foreground text-xs">
                    {a.place} · applied {a.at}
                    {a.students ? ` · reaches about ${a.students} students` : ''}
                </span>
            </div>
            <p className="text-sm">
                {a.contact_name} · {a.phone} · {a.email}
            </p>
            {a.message ? <p className="text-muted-foreground text-sm whitespace-pre-line">{a.message}</p> : null}
            <p className="text-muted-foreground text-xs">
                Call them before approving. Approving creates the partner, its code and a sign-in for {a.contact_name}.
            </p>
            <div className="flex flex-wrap items-end gap-3">
                <div className="grid gap-1">
                    <Label htmlFor={`pct${a.id}`}>Commission % (at most {max})</Label>
                    <Input
                        id={`pct${a.id}`}
                        type="number"
                        step="0.5"
                        className="w-32"
                        value={form.data.commission_pct}
                        onChange={(e) => form.setData('commission_pct', Number(e.target.value))}
                    />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor={`m${a.id}`}>For months</Label>
                    <Input
                        id={`m${a.id}`}
                        type="number"
                        className="w-24"
                        value={form.data.commission_months}
                        onChange={(e) => form.setData('commission_months', Number(e.target.value))}
                    />
                </div>
                <Button
                    size="sm"
                    disabled={form.processing}
                    onClick={() => form.post(`/hq/referrals/applications/${a.id}/approve`, { preserveScroll: true })}
                >
                    Approve
                </Button>
                <Input
                    className="w-56"
                    placeholder="Reason (optional, kept here)"
                    value={decline.data.note}
                    onChange={(e) => decline.setData('note', e.target.value)}
                />
                <Button
                    size="sm"
                    variant="ghost"
                    className="text-red-700"
                    onClick={() => decline.post(`/hq/referrals/applications/${a.id}/decline`, { preserveScroll: true })}
                >
                    Decline
                </Button>
            </div>
            {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
        </div>
    );
}

function SeatOrderCard({ o }: { o: SeatOrderRow }) {
    const form = useForm({ utr: '' });
    return (
        <div className="flex flex-wrap items-center gap-2 rounded-xl border p-3 text-sm">
            <span className="font-semibold">Order {o.id}</span>
            <span>
                {o.partner}: {o.seats} × {o.package} · ₹{o.amount.toLocaleString('en-IN')} ({o.discount_pct}% off) ·{' '}
                {o.method === 'bank' ? 'bank transfer' : 'online'} · {o.at}
                {o.gstin ? ` · GSTIN ${o.gstin}` : ''}
            </span>
            {o.status === 'paid' ? (
                <Badge className="bg-emerald-100 text-emerald-900">
                    Paid{o.utr ? ` (UTR ${o.utr})` : ''}
                    {o.invoice ? ` · ${o.invoice}` : ''}
                </Badge>
            ) : o.status === 'cancelled' ? (
                <Badge variant="outline">Cancelled</Badge>
            ) : (
                <span className="ml-auto flex flex-wrap items-center gap-2">
                    <Input
                        className="w-44"
                        placeholder="UTR of the transfer"
                        value={form.data.utr}
                        onChange={(e) => form.setData('utr', e.target.value)}
                    />
                    <Button size="sm" disabled={form.processing} onClick={() => form.post(`/hq/seats/${o.id}/paid`, { preserveScroll: true })}>
                        Money received
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        className="text-red-700"
                        onClick={() => window.confirm(`Cancel order ${o.id}?`) && form.post(`/hq/seats/${o.id}/cancel`, { preserveScroll: true })}
                    >
                        Cancel
                    </Button>
                </span>
            )}
            {form.errors.utr ? <p className="w-full text-sm text-red-600">{form.errors.utr}</p> : null}
        </div>
    );
}

function SeatSettingsForm({ s, max }: { s: SeatSettings; max: number }) {
    const form = useForm<SeatSettings>(s);
    const d = form.data;
    const tier = (i: number, k: 0 | 1, v: number) =>
        form.setData('tiers', d.tiers.map((t, j) => (j === i ? (k === 0 ? [v, t[1]] : [t[0], v]) : t)) as [number, number][]);
    return (
        <div className="grid gap-3">
            <div className="flex flex-wrap gap-4">
                {d.tiers.map((t, i) => (
                    <div key={i} className="flex items-end gap-2">
                        <div className="grid gap-1">
                            <Label>From seats</Label>
                            <Input className="w-24" type="number" value={t[0]} onChange={(e) => tier(i, 0, Number(e.target.value))} />
                        </div>
                        <div className="grid gap-1">
                            <Label>% off (at most {max})</Label>
                            <Input className="w-24" type="number" step="0.5" value={t[1]} onChange={(e) => tier(i, 1, Number(e.target.value))} />
                        </div>
                    </div>
                ))}
            </div>
            <div className="flex flex-wrap gap-4">
                <div className="grid gap-1">
                    <Label>Fewest seats per order</Label>
                    <Input className="w-24" type="number" value={d.min_seats} onChange={(e) => form.setData('min_seats', Number(e.target.value))} />
                </div>
                <div className="grid gap-1">
                    <Label>Unused seats lapse after (months)</Label>
                    <Input
                        className="w-24"
                        type="number"
                        value={d.expiry_months}
                        onChange={(e) => form.setData('expiry_months', Number(e.target.value))}
                    />
                </div>
                <div className="grid gap-1">
                    <Label>Take back unused seats after (days)</Label>
                    <Input
                        className="w-24"
                        type="number"
                        value={d.takeback_days}
                        onChange={(e) => form.setData('takeback_days', Number(e.target.value))}
                    />
                </div>
            </div>
            {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
            <div>
                <Button size="sm" disabled={form.processing} onClick={() => form.post('/hq/seats/settings', { preserveScroll: true })}>
                    Save seat settings
                </Button>
            </div>
        </div>
    );
}

function OwnerSignIn({ p }: { p: PartnerRow }) {
    const form = useForm({ name: p.contact_name ?? '', email: p.email ?? '' });
    const owner = p.people.find((x) => x.role === 'Partner owner');
    if (owner) {
        return (
            <div className="flex flex-wrap items-center gap-2 text-sm">
                <span>Signs in: {p.people.map((x) => `${x.name} (${x.role.replace('Partner ', '')})`).join(', ')}</span>
                <span className="text-muted-foreground text-xs">{p.terms ? `Terms accepted ${p.terms}` : 'Terms not accepted yet'}</span>
                <Button size="sm" variant="outline" onClick={() => form.post(`/hq/referrals/partners/${p.id}/owner`, { preserveScroll: true })}>
                    New set-password link for {owner.name}
                </Button>
            </div>
        );
    }
    return (
        <div className="flex flex-wrap items-end gap-2">
            <div className="grid gap-1">
                <Label htmlFor={`on${p.id}`}>Portal sign-in: name</Label>
                <Input id={`on${p.id}`} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
            </div>
            <div className="grid gap-1">
                <Label htmlFor={`oe${p.id}`}>Email</Label>
                <Input id={`oe${p.id}`} type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
            </div>
            <Button size="sm" variant="outline" onClick={() => form.post(`/hq/referrals/partners/${p.id}/owner`, { preserveScroll: true })}>
                Give portal sign-in
            </Button>
            {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
        </div>
    );
}

export default function Referrals({ settings, modes, kinds, max_pct: max, counts, partners, applications, link, seat_settings, seat_orders }: Props) {
    const form = useForm<Settings>(settings);
    const d = form.data;
    const [adding, setAdding] = useState(false);
    const days = d.mode !== 'cashback';
    const cash = d.mode !== 'days';
    return (
        <Page
            title="Referrals and partners"
            breadcrumbs={[{ title: 'Referrals and partners', href: '/hq/referrals' }]}
            description="Students invite friends and get free days, cashback or both. Partners (schools, coaching centres, teachers, NGOs) earn a commission that never goes below the margin floor."
        >
            {link ? (
                <div className="rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm">
                    <p className="font-semibold">
                        Set-password link for {link.name} ({link.partner})
                    </p>
                    <p className="mt-1 font-mono text-xs break-all">{link.url}</p>
                    <Button className="mt-2" size="sm" variant="outline" onClick={() => navigator.clipboard?.writeText(link.url)}>
                        Copy link
                    </Button>
                    <p className="text-muted-foreground mt-2 text-xs">
                        Send it directly (WhatsApp or email). It works once, for 60 minutes. They set a password, turn on two-step sign-in and accept
                        the partner terms.
                    </p>
                </div>
            ) : null}
            {applications.length ? (
                <Section title={`Partner applications (${applications.length})`} description="From the Partner with us page on the website.">
                    <div className="grid gap-3">
                        {applications.map((a) => (
                            <ApplicationCard key={a.id} a={a} kinds={kinds} max={max} />
                        ))}
                    </div>
                </Section>
            ) : null}
            <Section title="Student invites">
                <div className="mb-3 flex flex-wrap gap-2">
                    <Badge variant="secondary">{counts.joined} friends joined</Badge>
                    <Badge variant="secondary">{counts.paid} went on to pay</Badge>
                    <Badge variant="secondary">{counts.days} free days given</Badge>
                    <Badge variant="secondary">₹{counts.cashback_inr} cashback given</Badge>
                </div>
                <div className="grid gap-3 sm:grid-cols-3">
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={d.on} onChange={(e) => form.setData('on', e.target.checked)} /> Invites on
                    </label>
                    <Num id="fd" label="Friend gets (extra free days)" value={d.friend_days} onChange={(n) => form.setData('friend_days', n)} />
                    <div className="grid gap-1.5">
                        <Label htmlFor="mode">The student who invited gets</Label>
                        <select
                            id="mode"
                            className={select}
                            value={d.mode}
                            onChange={(e) => form.setData('mode', e.target.value as Settings['mode'])}
                        >
                            {Object.entries(modes).map(([v, l]) => (
                                <option key={v} value={v}>
                                    {l}
                                </option>
                            ))}
                        </select>
                    </div>
                    {days ? (
                        <Num
                            id="rd"
                            label="Free days per friend who pays"
                            value={d.referrer_days}
                            onChange={(n) => form.setData('referrer_days', n)}
                        />
                    ) : null}
                    {cash ? (
                        <Num
                            id="cb"
                            label="Cashback per friend who pays (₹)"
                            value={d.cashback_inr}
                            onChange={(n) => form.setData('cashback_inr', n)}
                            help={`Goes back to whatever paid for the student's own plan (usually a parent's UPI), with a credit note. Capped at ${max}% of the friend's first payment after GST.`}
                        />
                    ) : null}
                    <Num
                        id="cap"
                        label="Rewards per student per month (more wait for next month)"
                        value={d.monthly_cap}
                        onChange={(n) => form.setData('monthly_cap', n)}
                    />
                    <Num
                        id="hold"
                        label="Wait after the friend pays (refund window, days)"
                        value={d.hold_days}
                        onChange={(n) => form.setData('hold_days', n)}
                    />
                    <Num
                        id="jw"
                        label="A new student can enter a code within (days)"
                        value={d.join_window_days}
                        onChange={(n) => form.setData('join_window_days', n)}
                    />
                    <Num
                        id="tds"
                        label="Partner TDS % (194H; confirm with accountant)"
                        value={d.tds_pct}
                        onChange={(n) => form.setData('tds_pct', n)}
                    />
                    <Num
                        id="tdt"
                        label="TDS once a partner's year passes (₹)"
                        value={d.tds_threshold_inr}
                        onChange={(n) => form.setData('tds_threshold_inr', n)}
                    />
                </div>
                <div className="mt-3">
                    <Button size="sm" onClick={() => form.post('/hq/referrals/settings', { preserveScroll: true })} disabled={form.processing}>
                        Save invite settings
                    </Button>
                </div>
            </Section>

            <Section
                title="Partners"
                description={`Commission is a share of net revenue (after GST, less refunds) from each student the partner brings, for the months set. The margin floor allows at most ${max}% today (from Unit economics). Earnings count after the refund window; payouts are recorded here after you transfer the money.`}
                actions={
                    <Button size="sm" variant="outline" onClick={() => setAdding((a) => !a)}>
                        {adding ? 'Close' : 'Add a partner'}
                    </Button>
                }
            >
                <div className="grid gap-4">
                    {adding ? (
                        <div className="rounded-xl border border-dashed p-4">
                            <PartnerForm kinds={kinds} max={max} onDone={() => setAdding(false)} />
                        </div>
                    ) : null}
                    {partners.length === 0 && !adding ? <p className="text-muted-foreground text-sm">No partners yet.</p> : null}
                    {partners.map((p) => (
                        <div key={p.id} className="grid gap-3 rounded-xl border p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-semibold">{p.name}</span>
                                <Badge variant="outline">{kinds[p.kind]}</Badge>
                                <code className="bg-muted rounded px-2 py-0.5 text-sm">{p.code}</code>
                                {!p.active ? <Badge variant="secondary">Code off</Badge> : null}
                                {p.over_floor ? <Badge className="bg-red-100 text-red-900">Above today's margin floor ({max}%)</Badge> : null}
                                <span className="text-muted-foreground text-xs">
                                    {p.students} students · earned {rupees(p.balance.earned)} · waiting {rupees(p.balance.pending)} · to pay{' '}
                                    {rupees(p.balance.available)} · paid {rupees(p.balance.paid)}
                                </span>
                                <a className="text-primary text-xs underline" href={`/hq/referrals/partners/${p.id}/statement.csv`}>
                                    Statement
                                </a>
                            </div>
                            <OwnerSignIn p={p} />
                            <Payout p={p} />
                            <details>
                                <summary className="text-primary cursor-pointer text-sm">Edit</summary>
                                <div className="mt-3">
                                    <PartnerForm p={p} kinds={kinds} max={max} />
                                </div>
                            </details>
                        </div>
                    ))}
                </div>
            </Section>
            <Section
                title="Seats"
                description="Partners buy seats for their students at a partner price. Bank transfers: check the money arrived, then type the UTR. Online payments confirm themselves. Each paid order issues a GST tax invoice (with the partner's GSTIN when given)."
            >
                <div className="grid gap-2">
                    {seat_orders.length === 0 ? <p className="text-muted-foreground text-sm">No seat orders yet.</p> : null}
                    {seat_orders.map((o) => (
                        <SeatOrderCard key={o.id} o={o} />
                    ))}
                </div>
                <details>
                    <summary className="text-primary cursor-pointer text-sm">Partner price and seat rules</summary>
                    <div className="mt-3">
                        <SeatSettingsForm s={seat_settings} max={max} />
                    </div>
                </details>
            </Section>
        </Page>
    );
}
