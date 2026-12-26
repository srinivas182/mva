import { Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';

type CostLine = { key: string; label: string; estimate: number; measured: number | null; value: number; source: 'measured' | 'estimate' };
type Breakdown = {
    category: string;
    purpose: string;
    provider: string;
    unit: string;
    quantity_30d: number;
    rupees_30d: number | null;
    quantity_year: number;
    rupees_year: number | null;
};
type Result = {
    price: number;
    gst: number;
    net: number;
    refunds: number;
    gateway: number;
    costs: CostLine[];
    cost_total: number;
    margin: number;
    margin_pct: number;
    target: number;
    max_commission_pct: number;
    examples: { pct: number; commission: number; left: number; left_pct: number }[];
    measured: { active: number; used: boolean; min_active: number; production_year: number; breakdown: Breakdown[] };
    model: string;
};
type Rates = {
    usd_inr: number;
    ai: Record<string, { in: number; out: number }>;
    message: { whatsapp_auth: number; whatsapp_utility: number; sms: number };
    voice_per_million_chars: number | null;
    presenter_per_minute: number | null;
    render_per_hour: number | null;
};
type Props = { assumptions: Record<string, number>; result: Result; rates: Rates };

const rs = (n: number) => `₹${n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const GROUPS: { title: string; fields: [string, string][] }[] = [
    {
        title: 'Package',
        fields: [
            ['price_inr', 'Price per month, including GST (₹)'],
            ['gst_pct', 'GST (%) — confirm with your CA'],
            ['gateway_pct', 'Payment gateway fee (%)'],
            ['refunds_pct', 'Refunds (% of net)'],
            ['target_margin_pct', 'Target margin MVA keeps (% of net)'],
        ],
    },
    {
        title: 'Scale',
        fields: [
            ['expected_students', 'Paying students expected'],
            ['production_months', 'Spread content production over (months)'],
            ['servers_inr_month', 'Servers and storage per month (₹)'],
            ['team_inr_month', 'Support team per month (₹)'],
        ],
    },
    {
        title: 'Estimates per student per month (until measured)',
        fields: [
            ['ai_tokens_in', 'AI tokens in'],
            ['ai_tokens_out', 'AI tokens out'],
            ['whatsapp_auth', 'WhatsApp sign-in codes'],
            ['whatsapp_utility', 'WhatsApp reports and links'],
            ['sms', 'SMS'],
            ['video_gb', 'Video data (GB)'],
            ['video_inr_per_gb', 'Video cost per GB (₹)'],
        ],
    },
];

type PlanYear = {
    year: number;
    students: number;
    price_inr: number;
    per_student: Record<string, number>;
    per_student_total: number;
    month_bill: number;
    month_income: number;
    month_gap: number;
    year_gap: number;
};

const inr = (n: number) => `₹${n.toLocaleString('en-IN')}`;

/** Sprint 25D: what years 1–3 cost and what fees bring in, from the rates and estimates on this page. */
function PlanSection({ plan }: { plan: { assumptions: { ai_large_share: number; paying_share: number }; years: PlanYear[] } }) {
    return (
        <Section
            title="Running costs, years 1 to 3"
            description={`Year 1 free for target colleges, year 2 a minimal fee, year 3 an increase. AI: ${Math.round(plan.assumptions.ai_large_share * 100)}% of tokens on the large model (doubts), the rest on the small one (tips, routine). Paying share in years 2–3: ${Math.round(plan.assumptions.paying_share * 100)}%.`}
        >
            <table className="w-full text-sm">
                <thead>
                    <tr className="text-muted-foreground text-left">
                        <th className="py-1">Year</th>
                        <th>Students</th>
                        <th>Fee / month</th>
                        <th>Cost / student / month</th>
                        <th>Monthly bill</th>
                        <th>Fees in (net)</th>
                        <th>HQ funds / year</th>
                    </tr>
                </thead>
                <tbody>
                    {plan.years.map((y) => (
                        <tr key={y.year} className="border-t">
                            <td className="py-1">{y.year}</td>
                            <td>{y.students.toLocaleString('en-IN')}</td>
                            <td>{y.price_inr ? inr(y.price_inr) : 'Free'}</td>
                            <td
                                title={Object.entries(y.per_student)
                                    .map(([k, v]) => `${k} ₹${v}`)
                                    .join(', ')}
                            >
                                {inr(y.per_student_total)}
                            </td>
                            <td>{inr(y.month_bill)}</td>
                            <td>{inr(y.month_income)}</td>
                            <td>{y.year_gap > 0 ? inr(y.year_gap) : `Surplus ${inr(-y.year_gap)}`}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </Section>
    );
}

export default function Economics({ assumptions, result: r, rates, plan }: Props & { plan: Parameters<typeof PlanSection>[0]['plan'] }) {
    const form = useForm<Record<string, number>>(assumptions);
    const rateForm = useForm<Rates>(rates);
    const below50 = r.examples.find((e) => e.pct === 50);

    return (
        <Page
            title="Unit economics"
            breadcrumbs={[{ title: 'Unit economics', href: '/hq/economics' }]}
            description="What one student costs each month, what MVA keeps from a package, and the highest partner commission that still leaves your target margin. Commission is a share of net revenue (after GST and refunds)."
        >
            <div className="grid gap-6 lg:grid-cols-[1.25fr_1fr]">
                <Section
                    title="Per student, per month"
                    description={`AI model: ${r.model}. ${r.measured.used ? `Measured from ${r.measured.active} active students in the last 30 days where available.` : `Estimates until at least ${r.measured.min_active} students are active (now ${r.measured.active}).`}`}
                >
                    <table className="w-full text-sm">
                        <tbody>
                            <tr className="border-b">
                                <td className="py-2">Price paid by the student</td>
                                <td className="py-2 text-right font-semibold tabular-nums">{rs(r.price)}</td>
                            </tr>
                            <tr className="border-b">
                                <td className="text-muted-foreground py-2">less GST</td>
                                <td className="py-2 text-right tabular-nums">−{rs(r.gst)}</td>
                            </tr>
                            <tr className="border-b bg-[var(--brand-ink)]/[0.03]">
                                <td className="py-2 font-semibold">Net revenue</td>
                                <td className="py-2 text-right font-semibold tabular-nums">{rs(r.net)}</td>
                            </tr>
                            <tr className="border-b">
                                <td className="text-muted-foreground py-2">less refunds</td>
                                <td className="py-2 text-right tabular-nums">−{rs(r.refunds)}</td>
                            </tr>
                            <tr className="border-b">
                                <td className="text-muted-foreground py-2">less payment gateway</td>
                                <td className="py-2 text-right tabular-nums">−{rs(r.gateway)}</td>
                            </tr>
                            {r.costs.map((c) => (
                                <tr key={c.key} className="border-b">
                                    <td className="text-muted-foreground py-2">
                                        {c.label}
                                        <span
                                            className={`ml-2 rounded px-1.5 py-0.5 text-[11px] font-semibold ${c.source === 'measured' ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600'}`}
                                        >
                                            {c.source}
                                        </span>
                                    </td>
                                    <td className="py-2 text-right tabular-nums">−{rs(c.value)}</td>
                                </tr>
                            ))}
                            <tr className="bg-[var(--brand-ink)]/[0.03]">
                                <td className="py-2.5 font-semibold">Margin before commission</td>
                                <td className={`py-2.5 text-right font-bold tabular-nums ${r.margin < 0 ? 'text-rose-700' : ''}`}>
                                    {rs(r.margin)} <span className="text-muted-foreground text-xs font-normal">({r.margin_pct}% of net)</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </Section>

                <div className="flex flex-col gap-6">
                    <Section title="Highest sustainable commission">
                        <div className="text-[44px] leading-none font-bold text-[var(--brand-ink)] tabular-nums">{r.max_commission_pct}%</div>
                        <p className="text-muted-foreground mt-2 text-sm">
                            of net revenue, keeping your target of {rs(r.target)} per student a month ({form.data.target_margin_pct}% of net).
                        </p>
                        <table className="mt-5 w-full text-sm">
                            <thead className="text-muted-foreground text-left text-xs">
                                <tr className="border-b">
                                    <th className="py-2 font-medium">Commission</th>
                                    <th className="py-2 text-right font-medium">Partner gets</th>
                                    <th className="py-2 text-right font-medium">MVA keeps</th>
                                </tr>
                            </thead>
                            <tbody>
                                {r.examples.map((e) => (
                                    <tr key={e.pct} className="border-b last:border-0">
                                        <td className="py-2">{e.pct}%</td>
                                        <td className="py-2 text-right tabular-nums">{rs(e.commission)}</td>
                                        <td
                                            className={`py-2 text-right tabular-nums ${e.pct > r.max_commission_pct ? 'font-semibold text-rose-700' : ''}`}
                                        >
                                            {rs(e.left)} ({e.left_pct}%)
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {below50 && below50.pct > r.max_commission_pct && (
                            <p className="mt-4 flex items-start gap-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
                                <AlertTriangle className="mt-0.5 size-4 shrink-0" />A flat 50% leaves MVA {rs(below50.left)} a student a month (
                                {below50.left_pct}% of net), below your target.
                            </p>
                        )}
                    </Section>
                </div>
            </div>

            <Section
                title="Assumptions"
                description="Change any number and recalculate. Measured figures replace estimates automatically once students are active."
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/hq/economics/assumptions', { preserveScroll: true });
                    }}
                    className="grid gap-6"
                >
                    {GROUPS.map((g) => (
                        <fieldset key={g.title} className="grid gap-3">
                            <legend className="mb-1 text-sm font-semibold">{g.title}</legend>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                {g.fields.map(([k, l]) => (
                                    <div key={k} className="grid gap-1">
                                        <Label htmlFor={k} className="text-xs">
                                            {l}
                                        </Label>
                                        <Input
                                            id={k}
                                            type="number"
                                            step="any"
                                            min={0}
                                            value={form.data[k]}
                                            onChange={(e) => form.setData(k, Number(e.target.value))}
                                        />
                                        {form.errors[k] && <span className="text-xs text-rose-700">{form.errors[k]}</span>}
                                    </div>
                                ))}
                            </div>
                        </fieldset>
                    ))}
                    <div>
                        <Button disabled={form.processing}>Recalculate</Button>
                    </div>
                </form>
            </Section>

            <PlanSection plan={plan} />
            <Section title="Measured usage" description="Counted automatically: AI tokens, messages, video data, voice, presenter and rendering.">
                {r.measured.breakdown.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Nothing measured yet. Usage appears here as soon as services are used.</p>
                ) : (
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr className="border-b">
                                {['What', 'For', 'Last 30 days', '₹ last 30 days', 'Last 12 months', '₹ last 12 months'].map((h) => (
                                    <th key={h} className="py-2 pr-3 font-medium">
                                        {h}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {r.measured.breakdown.map((b, i) => (
                                <tr key={i} className="border-b last:border-0">
                                    <td className="py-2 pr-3 capitalize">
                                        {b.category} · {b.provider} · {b.unit.replaceAll('_', ' ')}
                                    </td>
                                    <td className="py-2 pr-3">{b.purpose === 'student' ? 'Students' : 'Content production'}</td>
                                    <td className="py-2 pr-3 tabular-nums">{b.quantity_30d.toLocaleString('en-IN')}</td>
                                    <td className="py-2 pr-3 tabular-nums">{b.rupees_30d == null ? 'Set rate' : rs(b.rupees_30d)}</td>
                                    <td className="py-2 pr-3 tabular-nums">{b.quantity_year.toLocaleString('en-IN')}</td>
                                    <td className="py-2 pr-3 tabular-nums">{b.rupees_year == null ? 'Set rate' : rs(b.rupees_year)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>

            <Section title="Rates" description="Prices checked on 13 Dec 2026. Update them from your invoices; every report uses them.">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        rateForm.post('/hq/economics/rates', { preserveScroll: true });
                    }}
                    className="grid gap-4"
                >
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="grid gap-1">
                            <Label htmlFor="usd_inr" className="text-xs">
                                ₹ per US dollar
                            </Label>
                            <Input
                                id="usd_inr"
                                type="number"
                                step="any"
                                value={rateForm.data.usd_inr}
                                onChange={(e) => rateForm.setData('usd_inr', Number(e.target.value))}
                            />
                        </div>
                        {Object.entries(rateForm.data.ai).map(([model, p]) => (
                            <div key={model} className="grid gap-1">
                                <Label className="text-xs">{model}: $ per million tokens in / out</Label>
                                <div className="flex gap-2">
                                    {(['in', 'out'] as const).map((d) => (
                                        <Input
                                            key={d}
                                            aria-label={`${model} ${d}`}
                                            type="number"
                                            step="any"
                                            value={p[d]}
                                            onChange={(e) =>
                                                rateForm.setData('ai', { ...rateForm.data.ai, [model]: { ...p, [d]: Number(e.target.value) } })
                                            }
                                        />
                                    ))}
                                </div>
                            </div>
                        ))}
                        {(
                            [
                                ['whatsapp_auth', 'WhatsApp sign-in code (₹)'],
                                ['whatsapp_utility', 'WhatsApp report or link (₹)'],
                                ['sms', 'SMS (₹)'],
                            ] as const
                        ).map(([k, l]) => (
                            <div key={k} className="grid gap-1">
                                <Label htmlFor={k} className="text-xs">
                                    {l}
                                </Label>
                                <Input
                                    id={k}
                                    type="number"
                                    step="any"
                                    value={rateForm.data.message[k]}
                                    onChange={(e) => rateForm.setData('message', { ...rateForm.data.message, [k]: Number(e.target.value) })}
                                />
                            </div>
                        ))}
                        {(
                            [
                                ['voice_per_million_chars', 'Voice: ₹ per million characters'],
                                ['presenter_per_minute', 'Presenter: ₹ per minute'],
                                ['render_per_hour', 'Rendering server: ₹ per hour'],
                            ] as const
                        ).map(([k, l]) => (
                            <div key={k} className="grid gap-1">
                                <Label htmlFor={k} className="text-xs">
                                    {l}
                                </Label>
                                <Input
                                    id={k}
                                    type="number"
                                    step="any"
                                    placeholder="From your invoice"
                                    value={rateForm.data[k] ?? ''}
                                    onChange={(e) => rateForm.setData(k, e.target.value === '' ? null : Number(e.target.value))}
                                />
                            </div>
                        ))}
                    </div>
                    <div>
                        <Button variant="outline" disabled={rateForm.processing}>
                            Save rates
                        </Button>
                    </div>
                </form>
            </Section>
        </Page>
    );
}
