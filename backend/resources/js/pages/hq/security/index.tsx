import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router, useForm } from '@inertiajs/react';

type Protection = { key: string; title: string; state: 'on' | 'off' | 'setup' | 'down'; message: string };
type Event = { id: number; type: string; title: string; severity: 'info' | 'warn' | 'alert'; ip: string | null; subject: string | null; at: string };
type Settings = Record<string, number | boolean>;

/** Labels for every setting on the page (later parts of Sprint 26 add theirs). */
const FIELDS: { key: string; label: string; help: string; kind: 'number' | 'switch' }[] = [
    { key: 'ip_hour', label: 'Codes per network per hour', help: 'A college lab shares one address, so keep this generous.', kind: 'number' },
    { key: 'ip_day', label: 'Codes per network per day', help: 'Above this, that network waits until tomorrow.', kind: 'number' },
    {
        key: 'national_day',
        label: 'Codes per day, all of India',
        help: 'HQ is alerted at 80%. Above it, only numbers already registered get codes, so a bot cannot run up the SMS bill.',
        kind: 'number',
    },
    {
        key: 'integrity_enforced',
        label: 'Require the genuine Android app',
        help: 'Switch on once the Play build with the app check is live, or older app versions cannot sign in.',
        kind: 'switch',
    },
    {
        key: 'passkeys_required_hq',
        label: 'HQ admins must use their passkey',
        help: 'A passkey cannot be phished. HQ admins who have one can then no longer sign in with password and code.',
        kind: 'switch',
    },
    { key: 'ios_unattested', label: 'Allow iPhones without App Attest', help: 'Keep on until the iPhone app ships with App Attest.', kind: 'switch' },
    {
        key: 'ai_daily_inr',
        label: 'AI spend per student per day (₹)',
        help: 'Ask Mayura pauses for the day at this cost and says when it is back.',
        kind: 'number',
    },
    {
        key: 'payout_hold_hours',
        label: 'Payout hold after bank details change (hours)',
        help: 'The usual way payouts are stolen is a quiet change of bank details.',
        kind: 'number',
    },
];

const STATE: Record<Protection['state'], { label: string; cls: string }> = {
    on: { label: 'On', cls: 'bg-emerald-100 text-emerald-900' },
    off: { label: 'Off', cls: 'bg-amber-100 text-amber-900' },
    setup: { label: 'Needs setting up', cls: 'bg-amber-100 text-amber-900' },
    down: { label: 'Not working', cls: 'bg-red-100 text-red-900' },
};

const SEVERITY: Record<Event['severity'], string> = { info: 'Noted', warn: 'Blocked', alert: 'Alert' };

/** Sprint 26: HQ → Security. */
export default function Security({
    protections,
    settings,
    counts,
    events,
    types,
    type,
}: {
    protections: Protection[];
    settings: Settings;
    counts: { codes_24h: number; alerts_24h: number; blocked_24h: number };
    events: Event[];
    types: Record<string, string>;
    type: string;
}) {
    const form = useForm<Settings>(settings);
    const fields = FIELDS.filter((f) => f.key in settings);
    return (
        <Page
            title="Security"
            breadcrumbs={[{ title: 'Security', href: '/hq/security' }]}
            description="What protects MVA, what still needs setting up, and what was blocked. Serious events are emailed to every HQ admin, at most once an hour for each kind. No site can be made 100% safe: this page shows the layers that make attacks hard and catch them early."
        >
            <Section title="Last 24 hours">
                <div className="grid gap-3 sm:grid-cols-3">
                    <Stat label="Sign-in codes sent" value={counts.codes_24h} />
                    <Stat label="Requests blocked" value={counts.blocked_24h} />
                    <Stat label="Alerts" value={counts.alerts_24h} />
                </div>
            </Section>

            <Section title="Protections">
                <ul className="grid gap-2">
                    {protections.map((p) => (
                        <li key={p.key} className="flex flex-wrap items-start gap-3 rounded-lg border p-3 text-sm">
                            <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${STATE[p.state].cls}`}>{STATE[p.state].label}</span>
                            <div className="min-w-0 flex-1">
                                <div className="font-medium">{p.title}</div>
                                <div className="text-muted-foreground">{p.message}</div>
                            </div>
                        </li>
                    ))}
                </ul>
            </Section>

            <Section title="Limits and switches">
                <form
                    className="grid gap-4 md:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/hq/security', { preserveScroll: true });
                    }}
                >
                    {fields.map((f) => (
                        <label key={f.key} className="grid gap-1 text-sm">
                            <span className="font-medium">{f.label}</span>
                            {f.kind === 'number' ? (
                                <Input
                                    type="number"
                                    value={String(form.data[f.key] ?? '')}
                                    onChange={(e) => form.setData(f.key, Number(e.target.value))}
                                />
                            ) : (
                                <span className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(form.data[f.key])}
                                        onChange={(e) => form.setData(f.key, e.target.checked)}
                                    />
                                    {form.data[f.key] ? 'On' : 'Off'}
                                </span>
                            )}
                            <span className="text-muted-foreground text-xs">{f.help}</span>
                            {form.errors[f.key] && <span className="text-xs text-red-700">{form.errors[f.key]}</span>}
                        </label>
                    ))}
                    <div className="md:col-span-2">
                        <Button type="submit" disabled={form.processing}>
                            Save
                        </Button>
                    </div>
                </form>
            </Section>

            <Section title="Events (last 30 days)">
                <div className="mb-3 flex flex-wrap gap-2">
                    <select
                        aria-label="Show events of one kind"
                        className="rounded-md border px-2 py-1.5 text-sm"
                        value={type}
                        onChange={(e) => router.get('/hq/security', e.target.value ? { type: e.target.value } : {}, { preserveScroll: true })}
                    >
                        <option value="">Every kind</option>
                        {Object.entries(types).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </div>
                {events.length === 0 ? (
                    <Empty>Nothing in the last 30 days.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className={th}>When</th>
                                    <th className={th}>What</th>
                                    <th className={th}>About</th>
                                    <th className={th}>Network</th>
                                    <th className={th}>Level</th>
                                </tr>
                            </thead>
                            <tbody>
                                {events.map((e) => (
                                    <tr key={e.id} className="border-b last:border-0">
                                        <td className={td}>{new Date(e.at).toLocaleString('en-IN', { dateStyle: 'medium', timeStyle: 'short' })}</td>
                                        <td className={td}>{e.title}</td>
                                        <td className={td}>{e.subject ?? '–'}</td>
                                        <td className={td}>{e.ip ?? '–'}</td>
                                        <td className={td}>{SEVERITY[e.severity]}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>
        </Page>
    );
}

function Stat({ label, value }: { label: string; value: number }) {
    return (
        <div className="rounded-lg border p-4">
            <div className="text-muted-foreground text-xs">{label}</div>
            <div className="text-2xl font-bold">{value.toLocaleString('en-IN')}</div>
        </div>
    );
}
