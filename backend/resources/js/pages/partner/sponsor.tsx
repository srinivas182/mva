import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';
import { useMemo } from 'react';

type Figures = {
    students: number;
    shown: boolean;
    active_week?: number;
    study_days_per_week?: number;
    hours?: number;
    questions?: number;
    right_pct?: number | null;
    tests?: number;
    test_pct_first?: number | null;
    test_pct_latest?: number | null;
};
type Order = { id: number; seats: number; amount: number; discount_pct: number; status: string; invoice: string | null; at: string };
type Sp = {
    id: number;
    college: string | null;
    linked: boolean;
    government: boolean;
    course: string;
    year: string;
    status: string;
    from: string;
    to: string;
    est: number;
    seats: number;
    covered: number;
    waiting: number;
    orders: Order[];
    can_top_up: boolean;
};
type Props = {
    sponsor: { name: string };
    thanks: { count: number; cards: { text: string; count: number }[] };
    impact: { min_group: number; total: Figures; colleges: (Figures & { college: string | null; year: string })[] };
    sponsorships: Sp[];
    money: boolean;
    packages: { id: number; name: string; price: number }[];
    colleges: {
        id: number;
        name: string;
        district: string | null;
        state: string | null;
        government: boolean;
        seeking: boolean;
        strength: number | null;
    }[];
    years: string[];
    tiers: [number, number][];
    min_seats: number;
    buyer: { name: string; state: string | null; gstin: string; address: string };
    states: string[];
};

const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';
const statusLabel: Record<string, string> = {
    requested: 'We are bringing the college on board',
    invoiced: 'Waiting for payment',
    active: 'Running',
    ended: 'Ended',
    cancelled: 'Cancelled',
};
const inr = (n: number) => '₹' + n.toLocaleString('en-IN');

function Numbers({ f, min }: { f: Figures; min: number }) {
    if (!f.shown)
        return (
            <p className="text-muted-foreground text-sm">
                {f.students} students learning. Learning figures appear once at least {min} sponsored students have started, so that no student can be
                identified.
            </p>
        );
    const tiles: [string, string][] = [
        ['Students learning', String(f.students)],
        ['Studied in the last 7 days', String(f.active_week)],
        ['Study days a week', String(f.study_days_per_week)],
        ['Hours of practice (4 weeks)', String(f.hours)],
        ['Questions answered (4 weeks)', (f.questions ?? 0).toLocaleString('en-IN')],
        ['Answers right', f.right_pct == null ? '—' : `${f.right_pct}%`],
    ];
    return (
        <div className="grid gap-3 sm:grid-cols-3">
            {tiles.map(([k, v]) => (
                <div key={k} className="rounded-xl border p-3">
                    <p className="text-muted-foreground text-xs">{k}</p>
                    <p className="text-2xl font-bold">{v}</p>
                </div>
            ))}
            {f.test_pct_first != null && f.test_pct_latest != null ? (
                <p className="text-sm sm:col-span-3">
                    Test scores moved from {f.test_pct_first}% to {f.test_pct_latest}% across {f.tests} tests.
                </p>
            ) : null}
        </div>
    );
}

export default function SponsorHome(p: Props) {
    const form = useForm({
        package_id: p.packages[0]?.id ?? 0,
        academic_year: p.years[0],
        college_id: '' as number | '',
        college_request: '',
        est_students: 100,
        buyer: p.buyer,
    });
    const pkg = p.packages.find((k) => k.id === form.data.package_id);
    const pct = useMemo(() => p.tiers.reduce((acc, [min, t]) => (form.data.est_students >= min ? t : acc), 0), [p.tiers, form.data.est_students]);
    const per = pkg ? Math.round(pkg.price * (1 - pct / 100)) : 0;
    const chosen = p.colleges.find((c) => c.id === form.data.college_id);
    return (
        <Page
            title={`Thank you, ${p.sponsor.name}`}
            breadcrumbs={[{ title: 'Sponsor', href: '/partner/sponsor' }]}
            description="Sponsor a whole college for a year: every student the college confirms learns free, with the same app, plan and teachers as everyone else. You see college totals, never names, ranks or wellbeing."
        >
            <Section title="Your impact (last 4 weeks)">
                <Numbers f={p.impact.total} min={p.impact.min_group} />
            </Section>
            {p.thanks.count ? (
                <Section
                    title={`Thank-you cards from students (${p.thanks.count})`}
                    description="Optional and anonymous: students choose a line if they want to."
                >
                    {p.thanks.cards.map((c) => (
                        <p key={c.text} className="text-sm">
                            “{c.text}” <span className="text-muted-foreground">× {c.count}</span>
                        </p>
                    ))}
                </Section>
            ) : null}
            <Section title="Colleges you sponsor">
                {p.sponsorships.length === 0 ? (
                    <Empty>No sponsorships yet. Start one below.</Empty>
                ) : (
                    <div className="grid gap-3">
                        {p.sponsorships.map((s) => (
                            <div key={s.id} className="grid gap-2 rounded-xl border p-4">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-semibold">{s.college}</span>
                                    {s.government ? <Badge variant="outline">Government college</Badge> : null}
                                    <Badge variant={s.status === 'active' ? 'default' : 'outline'}>{statusLabel[s.status] ?? s.status}</Badge>
                                    <span className="text-muted-foreground text-sm">
                                        {s.course} · {s.year} · {s.from} to {s.to}
                                    </span>
                                </div>
                                <p className="text-sm">
                                    {s.covered} students learning · {s.seats} places paid (estimate {s.est})
                                    {s.waiting ? ` · ${s.waiting} confirmed students waiting for a place` : ''}
                                </p>
                                {s.orders.map((o) => (
                                    <div key={o.id} className="flex flex-wrap items-center gap-2 text-sm">
                                        <span>
                                            {o.at}: {o.seats} places, {inr(o.amount)} ({o.discount_pct}% off)
                                        </span>
                                        <Badge variant="outline">
                                            {o.status === 'paid' ? 'Paid' : o.status === 'awaiting_payment' ? 'Awaiting payment' : o.status}
                                        </Badge>
                                        <a
                                            className="text-primary underline"
                                            href={`/partner/seats/orders/${o.id}/proforma`}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            Proforma
                                        </a>
                                        {o.invoice ? (
                                            <a className="text-primary underline" href={`/partner/seats/orders/${o.id}/invoice.pdf`}>
                                                Tax invoice {o.invoice}
                                            </a>
                                        ) : null}
                                    </div>
                                ))}
                                <div className="flex flex-wrap gap-2">
                                    {s.can_top_up ? (
                                        <Button
                                            size="sm"
                                            onClick={() => router.post(`/partner/sponsor/${s.id}/top-up`, {}, { preserveScroll: true })}
                                        >
                                            Pay for the {s.waiting} waiting students
                                        </Button>
                                    ) : null}
                                    {['active', 'ended'].includes(s.status) ? (
                                        <>
                                            <Button size="sm" variant="outline" asChild>
                                                <a href={`/partner/sponsor/${s.id}/report`}>Impact report (PDF)</a>
                                            </Button>
                                            <Button size="sm" variant="outline" asChild>
                                                <a href={`/partner/sponsor/${s.id}/report.csv`}>Month by month (CSV)</a>
                                            </Button>
                                            {p.money ? (
                                                <Button size="sm" variant="outline" asChild>
                                                    <a href={`/partner/sponsor/${s.id}/certificate`}>Utilisation certificate</a>
                                                </Button>
                                            ) : null}
                                        </>
                                    ) : null}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
                {p.impact.colleges.length > 1
                    ? p.impact.colleges.map((c) => (
                          <div key={c.college} className="grid gap-2">
                              <p className="font-semibold">{c.college}</p>
                              <Numbers f={c} min={p.impact.min_group} />
                          </div>
                      ))
                    : null}
            </Section>
            {p.money ? (
                <Section
                    title="Sponsor a college"
                    description="You pay for each student the college confirms, at the bulk price. We invoice for the college's estimated strength now and for any extra students later; places left unused stay open to the college's students until the end of the year."
                >
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1">
                            <Label>College</Label>
                            <select
                                className={select}
                                value={form.data.college_id}
                                onChange={(e) => form.setData('college_id', e.target.value ? Number(e.target.value) : '')}
                            >
                                <option value="">A college not on the list…</option>
                                {p.colleges.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                        {c.district ? `, ${c.district}` : ''}
                                        {c.government ? ' (government)' : ''}
                                        {c.seeking ? ' · looking for a sponsor' : ''}
                                    </option>
                                ))}
                            </select>
                            {form.data.college_id === '' ? (
                                <Input
                                    placeholder="College name, town and state"
                                    value={form.data.college_request}
                                    onChange={(e) => form.setData('college_request', e.target.value)}
                                />
                            ) : chosen?.strength ? (
                                <p className="text-muted-foreground text-xs">About {chosen.strength} Class 11–12 science students.</p>
                            ) : null}
                        </div>
                        <div className="grid gap-1">
                            <Label>Course</Label>
                            <select
                                className={select}
                                value={form.data.package_id}
                                onChange={(e) => form.setData('package_id', Number(e.target.value))}
                            >
                                {p.packages.map((k) => (
                                    <option key={k.id} value={k.id}>
                                        {k.name} ({inr(k.price)} a student)
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-1">
                            <Label>Academic year</Label>
                            <select
                                className={select}
                                value={form.data.academic_year}
                                onChange={(e) => form.setData('academic_year', e.target.value)}
                            >
                                {p.years.map((y) => (
                                    <option key={y}>{y}</option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-1">
                            <Label>Students (estimate)</Label>
                            <Input
                                type="number"
                                min={p.min_seats}
                                value={form.data.est_students}
                                onChange={(e) => form.setData('est_students', Number(e.target.value))}
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label>Invoice to (name)</Label>
                            <Input
                                value={form.data.buyer.name}
                                onChange={(e) => form.setData('buyer', { ...form.data.buyer, name: e.target.value })}
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label>State</Label>
                            <select
                                className={select}
                                value={form.data.buyer.state ?? ''}
                                onChange={(e) => form.setData('buyer', { ...form.data.buyer, state: e.target.value })}
                            >
                                <option value="">Choose…</option>
                                {p.states.map((x) => (
                                    <option key={x}>{x}</option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-1">
                            <Label>GSTIN (optional)</Label>
                            <Input
                                value={form.data.buyer.gstin}
                                onChange={(e) => form.setData('buyer', { ...form.data.buyer, gstin: e.target.value.toUpperCase() })}
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label>Billing address</Label>
                            <Input
                                value={form.data.buyer.address}
                                onChange={(e) => form.setData('buyer', { ...form.data.buyer, address: e.target.value })}
                            />
                        </div>
                    </div>
                    {pkg ? (
                        <p className="text-sm">
                            {inr(per)} a student ({pct}% bulk price) × {form.data.est_students} = <b>{inr(per * form.data.est_students)}</b> including
                            GST, paid by bank transfer.
                        </p>
                    ) : null}
                    {Object.values(form.errors)[0] ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
                    <div>
                        <Button disabled={form.processing} onClick={() => form.post('/partner/sponsor', { preserveScroll: true })}>
                            {form.data.college_id === '' ? 'Ask us to bring this college on board' : 'Sponsor this college'}
                        </Button>
                    </div>
                </Section>
            ) : null}
        </Page>
    );
}
