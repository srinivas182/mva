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
    code: string;
    over_floor: boolean;
    has_payout: boolean;
    students: number;
    balance: Balance;
};
type Props = {
    settings: Settings;
    modes: Record<string, string>;
    kinds: Record<string, string>;
    max_pct: number;
    counts: { joined: number; paid: number; rewarded: number; days: number; cashback_inr: number };
    partners: PartnerRow[];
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

export default function Referrals({ settings, modes, kinds, max_pct: max, counts, partners }: Props) {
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
        </Page>
    );
}
