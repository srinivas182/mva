import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';

type Kyc = {
    status: 'none' | 'submitted' | 'verified' | 'rejected';
    note: string | null;
    pan: string | null;
    pan_name: string | null;
    gstin: string | null;
    type: 'bank' | 'upi' | null;
    holder: string | null;
    account: string | null;
    ifsc: string | null;
    upi: string | null;
    document: boolean;
    verified_at: string | null;
};
type Item = {
    id: number;
    month: string;
    commission: number;
    gst: number;
    tds: number;
    net: number;
    status: string;
    reason: string | null;
    reference: string | null;
    paid: string | null;
};
type Props = {
    kyc: Kyc;
    balance: { available: number; pending: number; earned: number; paid: number };
    hold: string | null;
    rules: { day: number; min_inr: number; tds_pct: number; tds_threshold_inr: number; gst_pct: number };
    payouts: Item[];
    years: number[];
};

const inr = (n: number) => `₹${n.toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;
const statusBadge: Record<Kyc['status'], [string, string]> = {
    none: ['Not given yet', 'bg-amber-100 text-amber-900'],
    submitted: ['Being checked', 'bg-sky-100 text-sky-900'],
    verified: ['Verified', 'bg-emerald-100 text-emerald-900'],
    rejected: ['Needs correcting', 'bg-red-100 text-red-900'],
};

function KycForm({ kyc }: { kyc: Kyc }) {
    const form = useForm<{
        pan: string;
        pan_name: string;
        gstin: string;
        type: 'bank' | 'upi';
        holder: string;
        bank_account: string;
        ifsc: string;
        upi: string;
        document: File | null;
        confirm: boolean;
    }>({
        pan: '',
        pan_name: kyc.pan_name ?? '',
        gstin: kyc.gstin ?? '',
        type: kyc.type ?? 'bank',
        holder: kyc.holder ?? '',
        bank_account: '',
        ifsc: kyc.ifsc ?? '',
        upi: kyc.upi ?? '',
        document: null,
        confirm: false,
    });
    const d = form.data;
    const field = (id: keyof typeof d, label: string, props: Record<string, unknown> = {}) => (
        <div className="grid gap-1">
            <Label htmlFor={id}>{label}</Label>
            <Input id={id} value={d[id] as string} onChange={(e) => form.setData(id, e.target.value as never)} {...props} />
        </div>
    );
    return (
        <div className="grid gap-4">
            <div className="grid gap-3 sm:grid-cols-3">
                {field('pan', 'PAN', { placeholder: kyc.pan ?? 'ABCDE1234F', autoCapitalize: 'characters' })}
                {field('pan_name', 'Name exactly as on the PAN')}
                {field('gstin', 'GSTIN (only if registered)')}
            </div>
            <div className="flex gap-4 text-sm">
                <label className="flex items-center gap-2">
                    <input type="radio" checked={d.type === 'bank'} onChange={() => form.setData('type', 'bank')} /> Bank account
                </label>
                <label className="flex items-center gap-2">
                    <input type="radio" checked={d.type === 'upi'} onChange={() => form.setData('type', 'upi')} /> UPI ID
                </label>
            </div>
            <div className="grid gap-3 sm:grid-cols-3">
                {field('holder', 'Account holder name')}
                {d.type === 'bank' ? (
                    <>
                        {field('bank_account', 'Account number', { inputMode: 'numeric', placeholder: kyc.account ?? '' })}
                        {field('ifsc', 'IFSC', { autoCapitalize: 'characters' })}
                    </>
                ) : (
                    field('upi', 'UPI ID', { placeholder: 'name@bank' })
                )}
            </div>
            <div className="grid gap-1">
                <Label htmlFor="document">Cancelled cheque or bank letter (PDF or photo, optional but speeds up checking)</Label>
                <input
                    id="document"
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png"
                    onChange={(e) => form.setData('document', e.target.files?.[0] ?? null)}
                />
            </div>
            <label className="flex items-start gap-2 text-sm">
                <input className="mt-1" type="checkbox" checked={d.confirm} onChange={(e) => form.setData('confirm', e.target.checked)} />
                <span>The account is in the partner's own name (the person or organisation on the PAN). We never ask for Aadhaar.</span>
            </label>
            {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
            <div>
                <Button disabled={form.processing} onClick={() => form.post('/partner/payouts/kyc', { forceFormData: true, preserveScroll: true })}>
                    {kyc.status === 'none' ? 'Send for checking' : 'Update and send for checking again'}
                </Button>
            </div>
        </div>
    );
}

export default function PartnerPayouts({ kyc, balance, hold, rules, payouts, years }: Props) {
    const [label, cls] = statusBadge[kyc.status];
    return (
        <Page
            title="Payouts"
            breadcrumbs={[{ title: 'Payouts', href: '/partner/payouts' }]}
            description={`We pay every month from the ${rules.day}th once at least ${inr(rules.min_inr)} is available and your details are verified. TDS: ${rules.tds_pct}% once your commission this financial year passes ${inr(rules.tds_threshold_inr)}. GST-registered partners are paid ${rules.gst_pct}% GST on top against their GST invoice.`}
        >
            <Section title="Your money">
                <div className="flex flex-wrap gap-2 text-sm">
                    <Badge variant="secondary">Available {inr(balance.available / 100)}</Badge>
                    <Badge variant="secondary">Waiting {inr(balance.pending / 100)}</Badge>
                    <Badge variant="secondary">Paid so far {inr(balance.paid / 100)}</Badge>
                </div>
                {hold ? <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm">{hold}</p> : null}
            </Section>
            <Section title="Your details for payouts" actions={<Badge className={cls}>{label}</Badge>}>
                {kyc.note ? <p className="text-sm">{kyc.note}</p> : null}
                {kyc.status === 'verified' ? (
                    <div className="grid gap-1 text-sm">
                        <p>
                            PAN {kyc.pan} ({kyc.pan_name}){kyc.gstin ? ` · GSTIN ${kyc.gstin}` : ''}
                        </p>
                        <p>Paid to: {kyc.type === 'upi' ? kyc.upi : `${kyc.holder}, account ${kyc.account}, ${kyc.ifsc}`}</p>
                        <p className="text-muted-foreground">
                            Verified on {kyc.verified_at}. Changing these details pauses payouts until they are checked again.
                        </p>
                        <details className="mt-2">
                            <summary className="text-primary cursor-pointer">Change details</summary>
                            <div className="mt-3">
                                <KycForm kyc={kyc} />
                            </div>
                        </details>
                    </div>
                ) : (
                    <KycForm kyc={kyc} />
                )}
            </Section>
            <Section title="Payouts">
                {payouts.length === 0 ? (
                    <Empty>No payouts yet.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className={th}>Month</th>
                                    <th className={th}>Commission</th>
                                    <th className={th}>GST</th>
                                    <th className={th}>TDS</th>
                                    <th className={th}>Paid to you</th>
                                    <th className={th}>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {payouts.map((p) => (
                                    <tr key={p.id} className="border-b last:border-0">
                                        <td className={td}>{p.month}</td>
                                        <td className={td}>{inr(p.commission)}</td>
                                        <td className={td}>{p.gst ? inr(p.gst) : '—'}</td>
                                        <td className={td}>{p.tds ? inr(p.tds) : '—'}</td>
                                        <td className={td}>{inr(p.net)}</td>
                                        <td className={td}>
                                            {p.status === 'paid'
                                                ? `Paid ${p.paid}${p.reference ? ` (UTR ${p.reference})` : ''}`
                                                : p.status === 'pending'
                                                  ? 'Being paid'
                                                  : (p.reason ?? p.status)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <div className="flex flex-wrap gap-2">
                    {years.map((y) => (
                        <Button key={y} size="sm" variant="outline" asChild>
                            <a href={`/partner/payouts/statement/${y}.csv`}>
                                Statement {y}–{String(y + 1).slice(2)}
                            </a>
                        </Button>
                    ))}
                </div>
                <p className="text-muted-foreground text-xs">
                    TDS we deduct is deposited with the Income Tax Department against your PAN and shows in your Form 26AS.
                </p>
            </Section>
        </Page>
    );
}
