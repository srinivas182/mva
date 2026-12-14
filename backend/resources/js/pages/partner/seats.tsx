import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type SeatRow = {
    id: number;
    code: string;
    status: 'assigned' | 'used';
    phone: string | null;
    label: string | null;
    given: string | null;
    used: string | null;
    student: string | null;
    can_take_back: boolean;
};
type Order = {
    id: number;
    package: string;
    seats: number;
    discount_pct: number;
    amount: number;
    status: 'awaiting_payment' | 'paid' | 'cancelled';
    method: 'bank' | 'razorpay';
    pay_url: string | null;
    at: string;
    expires: string | null;
    invoice: string | null;
};
type Pkg = { id: number; name: string; price: number; months: number };
type Props = {
    counts: { available: number; printed: number; assigned: number; used: number; expired: number };
    seats: SeatRow[];
    orders: Order[] | null;
    packages: Pkg[] | null;
    tiers: [number, number][];
    min_seats: number;
    max_pct: number | null;
    takeback_days: number;
    expiry_months: number;
    buyer: { name: string; state: string | null; gstin: string; address: string };
    states: string[];
    batches: { id: number; name: string }[];
};
type Quote = { seats: number; list_price_inr: number; discount_pct: number; per_seat_inr: number; total_inr: number };

const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';
const inr = (n: number) => `₹${n.toLocaleString('en-IN')}`;
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

function Buy({
    packages,
    tiers,
    min,
    max,
    buyer,
    states,
}: {
    packages: Pkg[];
    tiers: [number, number][];
    min: number;
    max: number | null;
    buyer: Props['buyer'];
    states: string[];
}) {
    const form = useForm({
        package_id: packages[0]?.id ?? 0,
        seats: Math.max(min, 25),
        method: 'bank' as 'bank' | 'razorpay',
        buyer: { ...buyer, state: buyer.state ?? '' },
    });
    const d = form.data;
    const [q, setQ] = useState<Quote | null>(null);
    useEffect(() => {
        if (!d.package_id || d.seats < 1) return;
        const t = setTimeout(() => {
            fetch('/partner/seats/quote', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ package_id: d.package_id, seats: d.seats }),
            })
                .then((r) => (r.ok ? r.json() : null))
                .then(setQ)
                .catch(() => setQ(null));
        }, 250);
        return () => clearTimeout(t);
    }, [d.package_id, d.seats]);
    const setBuyer = (k: keyof Props['buyer'], v: string) => form.setData('buyer', { ...d.buyer, [k]: v });
    return (
        <div className="grid gap-4">
            <p className="text-muted-foreground text-sm">
                Partner price: {tiers.map(([n, p]) => `${Math.min(p, max ?? p)}% off from ${n} seats`).join(', ')}. Seats are bought from {min} at a
                time. Each seat is one student's plan, starting the day they use it.
            </p>
            <div className="grid gap-3 sm:grid-cols-3">
                <div className="grid gap-1">
                    <Label htmlFor="pkg">Plan</Label>
                    <select id="pkg" className={select} value={d.package_id} onChange={(e) => form.setData('package_id', Number(e.target.value))}>
                        {packages.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name} ({inr(p.price)})
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="seats">Seats</Label>
                    <Input id="seats" type="number" min={min} value={d.seats} onChange={(e) => form.setData('seats', Number(e.target.value))} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="method">Pay by</Label>
                    <select
                        id="method"
                        className={select}
                        value={d.method}
                        onChange={(e) => form.setData('method', e.target.value as 'bank' | 'razorpay')}
                    >
                        <option value="bank">Bank transfer (no fee; proforma invoice)</option>
                        <option value="razorpay">Online now (UPI, card, net banking)</option>
                    </select>
                </div>
            </div>
            {q ? (
                <div className="bg-muted rounded-lg p-3 text-sm">
                    {q.seats} seats × {inr(q.per_seat_inr)} ({q.discount_pct}% off {inr(q.list_price_inr)}) = <b>{inr(q.total_inr)}</b>, including
                    GST.
                </div>
            ) : null}
            <div className="grid gap-3 sm:grid-cols-2">
                <div className="grid gap-1">
                    <Label htmlFor="bname">Name on the GST invoice</Label>
                    <Input id="bname" value={d.buyer.name} onChange={(e) => setBuyer('name', e.target.value)} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="bgstin">GSTIN (if registered)</Label>
                    <Input id="bgstin" value={d.buyer.gstin} onChange={(e) => setBuyer('gstin', e.target.value.toUpperCase())} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="baddr">Address</Label>
                    <Input id="baddr" value={d.buyer.address} onChange={(e) => setBuyer('address', e.target.value)} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="bstate">State</Label>
                    <select id="bstate" className={select} value={d.buyer.state} onChange={(e) => setBuyer('state', e.target.value)}>
                        <option value="">Choose…</option>
                        {states.map((s) => (
                            <option key={s}>{s}</option>
                        ))}
                    </select>
                </div>
            </div>
            {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
            <div>
                <Button disabled={form.processing} onClick={() => form.post('/partner/seats/orders', { preserveScroll: true })}>
                    {d.method === 'bank' ? 'Place order and get the proforma' : 'Continue to pay online'}
                </Button>
            </div>
        </div>
    );
}

export default function PartnerSeats(p: Props) {
    const give = useForm<{ lines: string; batch_id: number | '' }>({ lines: '', batch_id: '' });
    const [printCount, setPrintCount] = useState(30);
    const c = p.counts;
    return (
        <Page
            title="Seats"
            breadcrumbs={[{ title: 'Seats', href: '/partner/seats' }]}
            description={`Seats you buy for your students. Give them by mobile number (the student gets the code by WhatsApp or SMS) or print codes for a class. Unused seats lapse ${p.expiry_months} months after payment.`}
        >
            <Section title="Your seats">
                <div className="flex flex-wrap gap-2">
                    <Badge variant="secondary">{c.available} ready to give</Badge>
                    <Badge variant="secondary">{c.printed} printed, not used yet</Badge>
                    <Badge variant="secondary">{c.assigned} given, not used yet</Badge>
                    <Badge className="bg-emerald-100 text-emerald-900">{c.used} in use</Badge>
                    {c.expired ? <Badge variant="outline">{c.expired} expired</Badge> : null}
                </div>
            </Section>
            <Section
                title="Give seats by mobile number"
                description="One student per line: mobile number, then a name or class if you like. For example: 9845012345, Asha 12B"
            >
                <textarea
                    className="border-input bg-background min-h-32 w-full rounded-md border px-3 py-2 font-mono text-sm"
                    value={give.data.lines}
                    onChange={(e) => give.setData('lines', e.target.value)}
                    aria-label="Mobile numbers"
                />
                {p.batches.length ? (
                    <label className="flex flex-wrap items-center gap-2 text-sm">
                        For batch (the student is asked to join it too)
                        <select
                            className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                            value={give.data.batch_id}
                            onChange={(e) => give.setData('batch_id', e.target.value ? Number(e.target.value) : '')}
                        >
                            <option value="">No batch</option>
                            {p.batches.map((b) => (
                                <option key={b.id} value={b.id}>
                                    {b.name}
                                </option>
                            ))}
                        </select>
                    </label>
                ) : null}
                <div className="flex flex-wrap items-center gap-3">
                    <Button
                        disabled={!c.available || give.processing}
                        onClick={() => give.post('/partner/seats/assign', { preserveScroll: true, onSuccess: () => give.reset() })}
                    >
                        Give seats
                    </Button>
                    <form method="post" action="/partner/seats/print" target="_blank" className="flex items-center gap-2">
                        <input type="hidden" name="_token" value={csrf()} />
                        {give.data.batch_id ? <input type="hidden" name="batch_id" value={give.data.batch_id} /> : null}
                        <Label htmlFor="count">or print</Label>
                        <Input
                            id="count"
                            name="count"
                            type="number"
                            min={1}
                            max={200}
                            className="w-20"
                            value={printCount}
                            onChange={(e) => setPrintCount(Number(e.target.value))}
                        />
                        <Button type="submit" variant="outline" disabled={!c.available}>
                            Print seat codes
                        </Button>
                    </form>
                </div>
            </Section>
            <Section title="Given seats">
                {p.seats.length === 0 ? (
                    <Empty>No seats given yet.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className={th}>Code</th>
                                    <th className={th}>Given to</th>
                                    <th className={th}>Given</th>
                                    <th className={th}>Status</th>
                                    <th className={th} />
                                </tr>
                            </thead>
                            <tbody>
                                {p.seats.map((s) => (
                                    <tr key={s.id} className="border-b last:border-0">
                                        <td className={`${td} font-mono`}>{s.code}</td>
                                        <td className={td}>
                                            {s.student ?? s.label ?? '—'}
                                            {s.phone ? <span className="text-muted-foreground block text-xs">{s.phone}</span> : null}
                                        </td>
                                        <td className={td}>{s.given ?? '—'}</td>
                                        <td className={td}>
                                            {s.status === 'used' ? (
                                                <Badge className="bg-emerald-100 text-emerald-900">In use since {s.used}</Badge>
                                            ) : (
                                                <Badge variant="outline">Not used yet</Badge>
                                            )}
                                        </td>
                                        <td className={td}>
                                            {s.can_take_back ? (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => router.post(`/partner/seats/${s.id}/take-back`, {}, { preserveScroll: true })}
                                                >
                                                    Take back
                                                </Button>
                                            ) : null}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <p className="text-muted-foreground mt-2 text-xs">
                            A seat can be taken back within a day of giving it (to fix a wrong number) or after {p.takeback_days} days if it is still
                            unused.
                        </p>
                    </div>
                )}
            </Section>
            {p.orders && p.packages ? (
                <>
                    <Section title="Buy seats">
                        <Buy packages={p.packages} tiers={p.tiers} min={p.min_seats} max={p.max_pct} buyer={p.buyer} states={p.states} />
                    </Section>
                    <Section title="Orders">
                        {p.orders.length === 0 ? (
                            <Empty>No orders yet.</Empty>
                        ) : (
                            <div className="grid gap-2">
                                {p.orders.map((o) => (
                                    <div key={o.id} className="flex flex-wrap items-center gap-2 rounded-xl border p-3 text-sm">
                                        <span className="font-semibold">Order {o.id}</span>
                                        <span>
                                            {o.seats} × {o.package} · {inr(o.amount)} ({o.discount_pct}% off) · {o.at}
                                        </span>
                                        {o.status === 'paid' ? (
                                            <Badge className="bg-emerald-100 text-emerald-900">
                                                Paid{o.expires ? ` · unused seats lapse ${o.expires}` : ''}
                                            </Badge>
                                        ) : o.status === 'cancelled' ? (
                                            <Badge variant="outline">Cancelled</Badge>
                                        ) : (
                                            <Badge className="bg-amber-100 text-amber-900">Waiting for payment</Badge>
                                        )}
                                        <span className="ml-auto flex gap-2">
                                            {o.pay_url ? (
                                                <Button size="sm" asChild>
                                                    <a href={o.pay_url}>Pay online</a>
                                                </Button>
                                            ) : null}
                                            {o.status === 'awaiting_payment' && o.method === 'bank' ? (
                                                <Button size="sm" variant="outline" asChild>
                                                    <a href={`/partner/seats/orders/${o.id}/proforma`} target="_blank" rel="noreferrer">
                                                        Proforma invoice
                                                    </a>
                                                </Button>
                                            ) : null}
                                            {o.invoice ? (
                                                <Button size="sm" variant="outline" asChild>
                                                    <a href={`/partner/seats/orders/${o.id}/invoice.pdf`} target="_blank" rel="noreferrer">
                                                        Tax invoice {o.invoice}
                                                    </a>
                                                </Button>
                                            ) : null}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </Section>
                </>
            ) : null}
        </Page>
    );
}
