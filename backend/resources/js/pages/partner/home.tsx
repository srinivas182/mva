import { Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Link } from '@inertiajs/react';

type Money = { available: number; pending: number; earned: number; paid: number; next_payout: string; hold: string | null };
type Props = {
    partner: { name: string; code: string; commission_pct: number; commission_months: number };
    summary: { joined: number; started: number; paid: number; sharing: number; money: Money | null; code_paused: boolean };
    link: string;
};

const rupees = (paise: number) => `₹${(paise / 100).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;
const day = (iso: string) => new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });

function Stat({ label, value, note }: { label: string; value: string | number; note?: string }) {
    return (
        <div className="rounded-xl border p-4">
            <p className="text-muted-foreground text-sm">{label}</p>
            <p className="mt-1 text-3xl font-bold tabular-nums">{value}</p>
            {note ? <p className="text-muted-foreground mt-1 text-xs">{note}</p> : null}
        </div>
    );
}

export default function PartnerHome({ partner, summary, link }: Props) {
    const m = summary.money;
    return (
        <Page
            title={partner.name}
            breadcrumbs={[{ title: 'Home', href: '/partner' }]}
            description={`Your code is ${partner.code}. Students enter it in the app, or open your link.`}
        >
            <Section title="Your students">
                <div className="grid gap-3 sm:grid-cols-4">
                    <Stat label="Joined with your code" value={summary.joined} />
                    <Stat label="Started studying" value={summary.started} />
                    <Stat label="Have a paid plan" value={summary.paid} />
                    <Stat label="Share study days with you" value={summary.sharing} note="Each student chooses; under-18s with a parent's yes." />
                </div>
                <div>
                    <Button asChild size="sm" variant="outline">
                        <Link href="/partner/students">See students</Link>
                    </Button>
                </div>
            </Section>
            {m ? (
                <Section
                    title="Earnings"
                    description={`${partner.commission_pct}% of what each student pays (after GST and refunds), for ${partner.commission_months} months from their first payment.`}
                >
                    {m.hold ? <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm">{m.hold}</p> : null}
                    <div className="grid gap-3 sm:grid-cols-4">
                        <Stat label="Available" value={rupees(m.available)} note={`Next payout run: ${day(m.next_payout)}`} />
                        <Stat label="Waiting" value={rupees(m.pending)} note="Counted once the refund window and our checks pass." />
                        <Stat label="Earned so far" value={rupees(m.earned)} />
                        <Stat label="Paid to you" value={rupees(m.paid)} note="Including TDS deducted for you." />
                    </div>
                </Section>
            ) : null}
            <Section title="Share your code">
                {summary.code_paused ? (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm">
                        Your code is paused while we check something. Students who already joined are not affected. We will contact you.
                    </p>
                ) : null}
                <p className="text-sm">
                    Link: <span className="font-mono break-all">{link}</span>
                </p>
                <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" onClick={() => navigator.clipboard?.writeText(link)}>
                        Copy link
                    </Button>
                    <Button asChild size="sm">
                        <Link href="/partner/codes">Code, QR and poster</Link>
                    </Button>
                </div>
            </Section>
        </Page>
    );
}
