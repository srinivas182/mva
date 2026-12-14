import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Settings = {
    day: number;
    min_inr: number;
    second_approver_above_inr: number;
    no_pan_tds_pct: number;
    gst_pct: number;
    tds_pct: number;
    tds_threshold_inr: number;
};
type KycRow = {
    id: number;
    name: string;
    kyc: {
        status: string;
        note: string | null;
        pan_full: string | null;
        pan_name: string | null;
        gstin: string | null;
        type: string | null;
        holder: string | null;
        account_full: string | null;
        ifsc: string | null;
        upi: string | null;
        document: boolean;
    };
    match: number | null;
    submitted: string | null;
    checking: boolean;
    held: string | null;
};
type Item = {
    id: number;
    partner: string;
    commission: number;
    gst: number;
    tds: number;
    tds_pct: number;
    net: number;
    status: 'pending' | 'held' | 'paid' | 'failed';
    reason: string | null;
    reference: string | null;
    invoice: string | null;
    gst_registered: boolean;
    sent: boolean;
    pay_to: string;
};
type Run = {
    id: number;
    month: string;
    status: 'review' | 'approved' | 'paid';
    total: number;
    approved_by: number | null;
    second_approved_by: number | null;
    needs_two: boolean;
    items: Item[];
};
type Props = {
    settings: Settings;
    razorpayx: boolean;
    me: number;
    kyc: KycRow[];
    run: Run | null;
    runs: { id: number; month: string; status: string; total: number }[];
    quarters: string[];
};

const inr = (n: number) => `₹${n.toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;

function KycCard({ p, x }: { p: KycRow; x: boolean }) {
    const [note, setNote] = useState('');
    const [reason, setReason] = useState('');
    const k = p.kyc;
    return (
        <div className="grid gap-2 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <span className="font-semibold">{p.name}</span>
                <Badge variant="outline">{k.status === 'submitted' ? 'To check' : k.status === 'rejected' ? 'Sent back' : k.status}</Badge>
                {p.held ? <Badge className="bg-red-100 text-red-900">Payouts on hold: {p.held}</Badge> : null}
                <span className="text-muted-foreground text-xs">{p.submitted ? `sent ${p.submitted}` : ''}</span>
            </div>
            {k.pan_full ? (
                <p>
                    PAN <b>{k.pan_full}</b> ({k.pan_name}){k.gstin ? ` · GSTIN ${k.gstin}` : ''} · pay to{' '}
                    <b>{k.type === 'upi' ? k.upi : `${k.holder}, ${k.account_full}, ${k.ifsc}`}</b>
                </p>
            ) : null}
            {k.note ? <p className="text-muted-foreground">{k.note}</p> : null}
            {p.match !== null ? <p>Bank name match: {p.match}%</p> : null}
            <div className="flex flex-wrap items-center gap-2">
                {k.document ? (
                    <Button size="sm" variant="outline" asChild>
                        <a href={`/hq/payouts/partners/${p.id}/document`} target="_blank" rel="noreferrer">
                            Open cheque / bank letter
                        </a>
                    </Button>
                ) : null}
                {x && k.status === 'submitted' ? (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.post(`/hq/payouts/partners/${p.id}/check`, {}, { preserveScroll: true })}
                    >
                        {p.checking ? 'Check again' : 'Run bank check'}
                    </Button>
                ) : null}
                {k.status === 'submitted' ? (
                    <>
                        <Input
                            className="w-64"
                            placeholder="Note (for reject: what to correct)"
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                        />
                        <Button size="sm" onClick={() => router.post(`/hq/payouts/partners/${p.id}/verify`, { note }, { preserveScroll: true })}>
                            Verified
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            className="text-red-700"
                            onClick={() => router.post(`/hq/payouts/partners/${p.id}/reject`, { note }, { preserveScroll: true })}
                        >
                            Send back
                        </Button>
                    </>
                ) : null}
                {p.held ? (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.post(`/hq/payouts/partners/${p.id}/hold`, { reason: '' }, { preserveScroll: true })}
                    >
                        Release payouts
                    </Button>
                ) : (
                    <>
                        <Input className="w-48" placeholder="Hold reason" value={reason} onChange={(e) => setReason(e.target.value)} />
                        <Button
                            size="sm"
                            variant="ghost"
                            disabled={!reason}
                            onClick={() => router.post(`/hq/payouts/partners/${p.id}/hold`, { reason }, { preserveScroll: true })}
                        >
                            Hold payouts
                        </Button>
                    </>
                )}
            </div>
        </div>
    );
}

function ItemRow({ i, run }: { i: Item; run: Run }) {
    const form = useForm({ utr: '', invoice: i.invoice ?? '', reason: '' });
    const post = (action: string) => {
        form.transform((d) => ({ ...d, action }));
        form.post(`/hq/payouts/items/${i.id}`, { preserveScroll: true });
    };
    return (
        <tr className="border-b align-top last:border-0">
            <td className={td}>
                <span className="font-medium">{i.partner}</span>
                <span className="text-muted-foreground block text-xs">{i.pay_to}</span>
            </td>
            <td className={td}>{inr(i.commission)}</td>
            <td className={td}>{i.gst ? inr(i.gst) : '—'}</td>
            <td className={td}>{i.tds ? `${inr(i.tds)} (${i.tds_pct}%)` : '—'}</td>
            <td className={`${td} font-semibold`}>{inr(i.net)}</td>
            <td className={td}>
                {i.status === 'paid' ? (
                    <Badge className="bg-emerald-100 text-emerald-900">Paid · {i.reference}</Badge>
                ) : i.status === 'held' || i.status === 'failed' ? (
                    <span className="grid gap-1">
                        <Badge variant="outline">{i.status === 'held' ? 'Held' : 'Not paid'}</Badge>
                        <span className="text-muted-foreground text-xs">{i.reason}</span>
                        {run.status === 'review' && i.status === 'held' ? (
                            <Button size="sm" variant="outline" onClick={() => post('release')}>
                                Put back
                            </Button>
                        ) : null}
                    </span>
                ) : (
                    <span className="grid gap-1">
                        {i.reason ? <span className="text-xs text-amber-800">{i.reason}</span> : null}
                        {i.gst_registered ? (
                            <span className="flex gap-1">
                                <Input
                                    className="h-8 w-36"
                                    placeholder="Partner's GST invoice no."
                                    value={form.data.invoice}
                                    onChange={(e) => form.setData('invoice', e.target.value)}
                                />
                                <Button size="sm" variant="outline" onClick={() => post('invoice')}>
                                    Save
                                </Button>
                            </span>
                        ) : null}
                        {run.status === 'approved' && !i.sent ? (
                            <span className="flex gap-1">
                                <Input
                                    className="h-8 w-40"
                                    placeholder="UTR after paying"
                                    value={form.data.utr}
                                    onChange={(e) => form.setData('utr', e.target.value)}
                                />
                                <Button size="sm" onClick={() => post('paid')}>
                                    Paid
                                </Button>
                            </span>
                        ) : i.sent ? (
                            <Badge variant="secondary">Sent to RazorpayX</Badge>
                        ) : (
                            <span className="flex gap-1">
                                <Input
                                    className="h-8 w-40"
                                    placeholder="Hold reason"
                                    value={form.data.reason}
                                    onChange={(e) => form.setData('reason', e.target.value)}
                                />
                                <Button size="sm" variant="ghost" disabled={!form.data.reason} onClick={() => post('hold')}>
                                    Hold
                                </Button>
                            </span>
                        )}
                        {Object.values(form.errors).length ? <span className="text-xs text-red-600">{Object.values(form.errors)[0]}</span> : null}
                    </span>
                )}
            </td>
        </tr>
    );
}

export default function HqPayouts({ settings, razorpayx, me, kyc, run, runs, quarters }: Props) {
    const form = useForm({
        day: settings.day,
        min_inr: settings.min_inr,
        second_approver_above_inr: settings.second_approver_above_inr,
        no_pan_tds_pct: settings.no_pan_tds_pct,
        gst_pct: settings.gst_pct,
    });
    const approveLabel = !run
        ? ''
        : !run.approved_by
          ? 'Approve'
          : run.needs_two && !run.second_approved_by
            ? run.approved_by === me
                ? 'Waiting for a second HQ person'
                : 'Second approval'
            : '';
    return (
        <Page
            title="Partner payouts"
            breadcrumbs={[{ title: 'Partner payouts', href: '/hq/payouts' }]}
            description={`Every month on the ${settings.day}th a run lists partners with at least ${inr(settings.min_inr)} available. Partners without verified KYC or on hold are held with the reason. Runs above ${inr(settings.second_approver_above_inr)} need two HQ approvals. ${razorpayx ? 'RazorpayX is connected: bank checks and payouts can run through it.' : 'RazorpayX is not connected: check KYC documents by hand and pay by bank transfer, typing the UTR.'}`}
        >
            <Section title={`KYC to check (${kyc.length})`}>
                {kyc.length === 0 ? <Empty>Nothing to check.</Empty> : kyc.map((p) => <KycCard key={p.id} p={p} x={razorpayx} />)}
            </Section>
            <Section
                title={run ? `Run ${run.month}` : 'No payout run yet'}
                description={run ? `Status: ${run.status}. Total to pay: ${inr(run.total)} (net of TDS, including GST).` : undefined}
                actions={
                    <Button size="sm" variant="outline" onClick={() => router.post('/hq/payouts/runs', {}, { preserveScroll: true })}>
                        Make this month's run now
                    </Button>
                }
            >
                {run ? (
                    <>
                        {run.items.length === 0 ? (
                            <Empty>No partner has enough available this month.</Empty>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr>
                                            <th className={th}>Partner</th>
                                            <th className={th}>Commission</th>
                                            <th className={th}>GST</th>
                                            <th className={th}>TDS</th>
                                            <th className={th}>To pay</th>
                                            <th className={th}>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {run.items.map((i) => (
                                            <ItemRow key={i.id} i={i} run={run} />
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <div className="flex flex-wrap gap-2">
                            {run.status === 'review' && approveLabel ? (
                                <Button
                                    disabled={approveLabel.startsWith('Waiting')}
                                    onClick={() => router.post(`/hq/payouts/runs/${run.id}/approve`, {}, { preserveScroll: true })}
                                >
                                    {approveLabel}
                                </Button>
                            ) : null}
                            {run.status === 'approved' && razorpayx ? (
                                <Button
                                    variant="outline"
                                    onClick={() => router.post(`/hq/payouts/runs/${run.id}/razorpayx`, {}, { preserveScroll: true })}
                                >
                                    Pay through RazorpayX
                                </Button>
                            ) : null}
                        </div>
                    </>
                ) : null}
                {runs.length > 1 ? (
                    <p className="text-muted-foreground text-xs">
                        Earlier:{' '}
                        {runs
                            .slice(1)
                            .map((r) => `${r.month} ${r.status} ${inr(r.total)}`)
                            .join(' · ')}
                    </p>
                ) : null}
            </Section>
            <Section
                title="TDS for the accountant"
                description="One line per paid payout: partner, PAN, section 393 (194H), date, commission, TDS and net. For the quarterly TDS return (Form 26Q) and Form 16A."
            >
                <div className="flex flex-wrap gap-2">
                    {quarters.map((q) => (
                        <Button key={q} size="sm" variant="outline" asChild>
                            <a href={`/hq/payouts/tds/${q}.csv`}>{q}</a>
                        </Button>
                    ))}
                </div>
            </Section>
            <Section
                title="Settings"
                description={`TDS rate (${settings.tds_pct}%) and yearly threshold (${inr(settings.tds_threshold_inr)}) are set under Referrals and partners. Confirm all of these with the accountant.`}
            >
                <div className="flex flex-wrap gap-4">
                    {(
                        [
                            ['day', 'Payout day of the month'],
                            ['min_inr', 'Smallest payout (₹)'],
                            ['second_approver_above_inr', 'Second approver above (₹)'],
                            ['no_pan_tds_pct', 'TDS without PAN (%)'],
                            ['gst_pct', 'GST on commission (%)'],
                        ] as const
                    ).map(([k, label]) => (
                        <div key={k} className="grid gap-1">
                            <Label htmlFor={k}>{label}</Label>
                            <Input
                                id={k}
                                className="w-36"
                                type="number"
                                value={form.data[k]}
                                onChange={(e) => form.setData(k, Number(e.target.value))}
                            />
                        </div>
                    ))}
                </div>
                {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
                <div>
                    <Button size="sm" disabled={form.processing} onClick={() => form.post('/hq/payouts/settings', { preserveScroll: true })}>
                        Save payout settings
                    </Button>
                </div>
            </Section>
        </Page>
    );
}
