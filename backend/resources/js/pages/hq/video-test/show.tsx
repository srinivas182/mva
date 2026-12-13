import { Page, Section, Textarea } from '@/components/content/ui';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';
import { AlertTriangle, Copy, Lock, MessageCircle, Unlock } from 'lucide-react';
import { useState } from 'react';

type Summary = {
    sessions: number;
    failed_pct: number | null;
    start_median_s: number | null;
    start_p90_s: number | null;
    stall_pct: number | null;
    stalls_per_min: number | null;
    no_stall_pct: number | null;
    readable_pct: number | null;
    smooth_avg: number | null;
    avg_height: number | null;
};
type Round = { video_id: number; provider: string; title: string; ready: boolean; status: string };
type Session = {
    id: number;
    tester: string;
    place: string | null;
    network: string;
    phone: string | null;
    provider: string;
    startup_ms: number | null;
    stalls: number;
    stall_ms: number;
    watched: number;
    height: number | null;
    failed: boolean;
    error: string | null;
    readable: boolean | null;
    smooth: number | null;
    comment: string | null;
    at: string;
    connection: { type?: string; downlink?: number } | null;
};
type CostRow = { students: number; gb: number; bunny: number; vdocipher: number; bunny_per_student: number; vdocipher_per_student: number };
type Props = {
    test: { id: number; title: string; link: string; is_open: boolean; watch_seconds: number; providers: string[] };
    providerLabels: Record<string, string>;
    networkLabels: Record<string, string>;
    rounds: Round[];
    report: {
        providers: Record<string, Summary>;
        networks: Record<string, Record<string, Summary>>;
        testers: number;
        places: string[];
        sessions: number;
    };
    recent: Session[];
    costInputs: Record<string, number>;
    costs: CostRow[];
    decision: { provider: string; reason: string; by: string; at: string } | null;
};

const dash = (v: number | null | undefined, unit = '') => (v == null ? '—' : `${v}${unit}`);
const rupees = (n: number) => `₹${n.toLocaleString('en-IN')}`;

/** Which provider is best on a metric (lower or higher is better). */
function best(report: Record<string, Summary>, key: keyof Summary, lower: boolean): string | null {
    const vals = Object.entries(report).filter(([, s]) => s[key] != null && s.sessions > 0) as [string, Summary][];
    if (vals.length < 2) return null;
    return vals.sort((a, b) => ((a[1][key] as number) - (b[1][key] as number)) * (lower ? 1 : -1))[0][0];
}

const METRICS: { key: keyof Summary; label: string; unit: string; lower: boolean; help: string }[] = [
    { key: 'start_median_s', label: 'Start time (median)', unit: ' s', lower: true, help: 'Tap play → first picture' },
    { key: 'start_p90_s', label: 'Start time (slowest 10%)', unit: ' s', lower: true, help: 'What the unluckiest students see' },
    { key: 'stall_pct', label: 'Time spent buffering', unit: '%', lower: true, help: 'Share of watch time stuck on the spinner' },
    { key: 'no_stall_pct', label: 'Plays with no buffering', unit: '%', lower: false, help: '' },
    { key: 'failed_pct', label: 'Did not play', unit: '%', lower: true, help: '' },
    { key: 'readable_pct', label: 'Could read labels and formulas', unit: '%', lower: false, help: 'Testers’ answer' },
    { key: 'smooth_avg', label: 'Smoothness (1–5)', unit: '', lower: false, help: 'Testers’ answer' },
    { key: 'avg_height', label: 'Average picture height', unit: 'p', lower: false, help: 'Not available inside the VdoCipher player' },
];

const COST_FIELDS: { key: string; label: string; step?: string }[] = [
    { key: 'minutes_per_student', label: 'Minutes watched per student per month' },
    { key: 'avg_kbps', label: 'Average data rate (kbps)' },
    { key: 'library_gb', label: 'Video library size (GB, all qualities)' },
    { key: 'plays_per_student', label: 'Plays per student per month' },
    { key: 'bunny_per_gb', label: 'Bunny delivery $/GB', step: '0.001' },
    { key: 'bunny_storage_per_gb', label: 'Bunny storage $/GB-month', step: '0.001' },
    { key: 'bunny_drm_per_play', label: 'Bunny DRM $/play (0 = off)', step: '0.001' },
    { key: 'vdocipher_per_gb', label: 'VdoCipher $/GB (plan ÷ GB)', step: '0.001' },
    { key: 'vdocipher_storage_per_gb', label: 'VdoCipher storage $/GB-month', step: '0.001' },
    { key: 'usd_inr', label: '₹ per $' },
];

export default function VideoTestShow({ test, providerLabels, networkLabels, rounds, report, recent, costInputs, costs, decision }: Props) {
    const [copied, setCopied] = useState(false);
    const notReady = rounds.filter((r) => !r.ready);
    const costForm = useForm<Record<string, number>>(costInputs);
    const decide = useForm({ provider: decision?.provider ?? 'bunny', reason: decision?.reason ?? '' });
    const shown = test.providers;
    const wa = `https://wa.me/?text=${encodeURIComponent(`Please help test MVA lesson videos on your phone (about 10 minutes, use mobile data): ${test.link}`)}`;

    return (
        <Page
            title={test.title}
            breadcrumbs={[
                { title: 'Video provider test', href: '/hq/video-test' },
                { title: test.title, href: `/hq/video-test/tests/${test.id}` },
            ]}
            description={`${report.sessions} results from ${report.testers} testers${report.places.length ? ` in ${report.places.join(', ')}` : ''}. Each video is watched for ${test.watch_seconds} seconds.`}
            actions={
                <Button variant="outline" onClick={() => router.post(`/hq/video-test/tests/${test.id}/toggle`, {}, { preserveScroll: true })}>
                    {test.is_open ? <Lock className="size-4" /> : <Unlock className="size-4" />} {test.is_open ? 'Close link' : 'Open link'}
                </Button>
            }
        >
            <Section title="Tester link" description="Send it on WhatsApp. Testers open it on their own phone, on mobile data.">
                <div className="flex flex-wrap items-center gap-2">
                    <code className="bg-muted rounded px-3 py-2 text-sm break-all">{test.link}</code>
                    <Button
                        variant="outline"
                        onClick={() => {
                            void navigator.clipboard.writeText(test.link);
                            setCopied(true);
                        }}
                    >
                        <Copy className="size-4" /> {copied ? 'Copied' : 'Copy'}
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={wa} target="_blank" rel="noreferrer">
                            <MessageCircle className="size-4" /> Share on WhatsApp
                        </a>
                    </Button>
                </div>
                {notReady.length > 0 && (
                    <p className="mt-4 flex items-start gap-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        Not ready yet: {notReady.map((r) => `${r.title} on ${providerLabels[r.provider]} (${r.status})`).join('; ')}. Testers will be
                        asked to skip these.
                    </p>
                )}
            </Section>

            <Section
                title="Comparison"
                description="Best value in each row is highlighted. Wait for at least 10 results per provider before deciding."
            >
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr className="border-b">
                                <th className="py-2 pr-4 font-medium">Measure</th>
                                {shown.map((p) => (
                                    <th key={p} className="py-2 pr-4 font-medium">
                                        {providerLabels[p]} <span className="font-normal">({report.providers[p]?.sessions ?? 0})</span>
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {METRICS.map((m) => {
                                const winner = best(report.providers, m.key, m.lower);
                                return (
                                    <tr key={m.key} className="border-b last:border-0">
                                        <td className="py-2.5 pr-4">
                                            {m.label}
                                            {m.help && <div className="text-muted-foreground text-xs">{m.help}</div>}
                                        </td>
                                        {shown.map((p) => (
                                            <td
                                                key={p}
                                                className={`py-2.5 pr-4 tabular-nums ${winner === p ? 'font-semibold text-emerald-800' : ''}`}
                                            >
                                                {dash(report.providers[p]?.[m.key] as number | null, m.unit)}
                                            </td>
                                        ))}
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </Section>

            {Object.keys(report.networks).length > 0 && (
                <Section title="By network" description="Median start time · time spent buffering · results">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left text-xs">
                                <tr className="border-b">
                                    <th className="py-2 pr-4 font-medium">Network</th>
                                    {shown.map((p) => (
                                        <th key={p} className="py-2 pr-4 font-medium">
                                            {providerLabels[p]}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {Object.entries(report.networks).map(([net, byP]) => (
                                    <tr key={net} className="border-b last:border-0">
                                        <td className="py-2.5 pr-4 font-medium">{networkLabels[net] ?? net}</td>
                                        {shown.map((p) => (
                                            <td key={p} className="py-2.5 pr-4 tabular-nums">
                                                {byP[p]?.sessions
                                                    ? `${dash(byP[p].start_median_s, ' s')} · ${dash(byP[p].stall_pct, '%')} · ${byP[p].sessions}`
                                                    : '—'}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Section>
            )}

            <Section title="Latest results">
                {recent.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No results yet. Share the link with the testers.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left text-xs">
                                <tr className="border-b">
                                    {['When', 'Tester', 'Network', 'Provider', 'Start', 'Buffering', 'Picture', 'Readable', 'Smooth', 'Comment'].map(
                                        (h) => (
                                            <th key={h} className="py-2 pr-3 font-medium">
                                                {h}
                                            </th>
                                        ),
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {recent.map((s) => (
                                    <tr key={s.id} className="border-b align-top last:border-0">
                                        <td className="py-2 pr-3 whitespace-nowrap">{s.at}</td>
                                        <td className="py-2 pr-3">
                                            {s.tester}
                                            <div className="text-muted-foreground text-xs">{[s.place, s.phone].filter(Boolean).join(' · ')}</div>
                                        </td>
                                        <td className="py-2 pr-3">
                                            {networkLabels[s.network] ?? s.network}
                                            {s.connection?.type && <div className="text-muted-foreground text-xs">{s.connection.type}</div>}
                                        </td>
                                        <td className="py-2 pr-3">{providerLabels[s.provider]}</td>
                                        <td className="py-2 pr-3 tabular-nums">
                                            {s.failed ? (
                                                <span className="text-rose-700">{s.error ?? 'Failed'}</span>
                                            ) : (
                                                dash(s.startup_ms != null ? Math.round(s.startup_ms / 100) / 10 : null, ' s')
                                            )}
                                        </td>
                                        <td className="py-2 pr-3 tabular-nums">
                                            {s.failed ? '—' : `${s.stalls}× · ${Math.round(s.stall_ms / 100) / 10} s`}
                                        </td>
                                        <td className="py-2 pr-3 tabular-nums">{dash(s.height, 'p')}</td>
                                        <td className="py-2 pr-3">{s.readable == null ? '—' : s.readable ? 'Yes' : 'No'}</td>
                                        <td className="py-2 pr-3 tabular-nums">{dash(s.smooth)}</td>
                                        <td className="text-muted-foreground max-w-64 py-2 pr-3">{s.comment}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>

            <Section
                title="Cost at scale"
                description="Monthly, in rupees. Starting prices were checked on 13 Dec 2026 — confirm them on each provider’s pricing page and edit. VdoCipher includes 18% GST; add GST to Bunny invoices if it applies."
            >
                <div className="grid gap-6 lg:grid-cols-[1fr_1.2fr]">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            costForm.post('/hq/video-test/costs', { preserveScroll: true });
                        }}
                        className="grid grid-cols-2 gap-3"
                    >
                        {COST_FIELDS.map((f) => (
                            <div key={f.key} className="grid gap-1">
                                <Label htmlFor={`c-${f.key}`} className="text-xs">
                                    {f.label}
                                </Label>
                                <Input
                                    id={`c-${f.key}`}
                                    type="number"
                                    step={f.step ?? '1'}
                                    min={0}
                                    value={costForm.data[f.key]}
                                    onChange={(e) => costForm.setData(f.key, Number(e.target.value))}
                                />
                            </div>
                        ))}
                        <div className="col-span-2">
                            <Button variant="outline" disabled={costForm.processing}>
                                Recalculate
                            </Button>
                        </div>
                    </form>
                    <table className="h-fit w-full text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr className="border-b">
                                <th className="py-2 pr-3 font-medium">Students</th>
                                <th className="py-2 pr-3 font-medium">Data / month</th>
                                <th className="py-2 pr-3 font-medium">Bunny Stream</th>
                                <th className="py-2 pr-3 font-medium">VdoCipher</th>
                            </tr>
                        </thead>
                        <tbody>
                            {costs.map((c) => (
                                <tr key={c.students} className="border-b last:border-0">
                                    <td className="py-2.5 pr-3 tabular-nums">{c.students.toLocaleString('en-IN')}</td>
                                    <td className="py-2.5 pr-3 tabular-nums">{c.gb.toLocaleString('en-IN')} GB</td>
                                    <td className="py-2.5 pr-3 tabular-nums">
                                        {rupees(c.bunny)}
                                        <div className="text-muted-foreground text-xs">₹{c.bunny_per_student} per student</div>
                                    </td>
                                    <td className="py-2.5 pr-3 tabular-nums">
                                        {rupees(c.vdocipher)}
                                        <div className="text-muted-foreground text-xs">₹{c.vdocipher_per_student} per student</div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Section>

            <Section
                title="Decision"
                description="Saved in HQ (the team copies it into ADR 0004). The student app and video publishing will use the chosen provider."
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        decide.post('/hq/video-test/decision', { preserveScroll: true });
                    }}
                    className="grid max-w-2xl gap-3"
                >
                    <div className="flex gap-4">
                        {['bunny', 'vdocipher'].map((p) => (
                            <label key={p} className="flex items-center gap-2 text-sm">
                                <input
                                    type="radio"
                                    name="provider"
                                    checked={decide.data.provider === p}
                                    onChange={() => decide.setData('provider', p)}
                                />
                                {providerLabels[p]}
                            </label>
                        ))}
                    </div>
                    <Label htmlFor="reason">Why</Label>
                    <Textarea
                        id="reason"
                        rows={3}
                        value={decide.data.reason}
                        onChange={(e) => decide.setData('reason', e.target.value)}
                        placeholder="e.g. Starts 2 s faster on BSNL and Vi, same readability, one fifth of the cost at 10,000 students."
                    />
                    <InputError message={decide.errors.reason} />
                    <div>
                        <Button disabled={decide.processing}>{decision ? 'Update decision' : 'Record decision'}</Button>
                    </div>
                    {decision && (
                        <p className="text-muted-foreground text-sm">
                            Current: {providerLabels[decision.provider]} ({decision.by}, {decision.at})
                        </p>
                    )}
                </form>
            </Section>
        </Page>
    );
}
