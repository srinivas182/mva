import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';

type Settings = {
    saathi_on: boolean;
    response_minutes: number;
    hours_start: string;
    hours_end: string;
    overnight: boolean;
    sessions_per_month: number;
    saathi_daily_limit: number;
    keep_days: number;
    keep_flagged_days: number;
};
type Props = {
    counsellors: {
        id: number;
        name: string;
        email: string;
        qualification: string | null;
        registration_no: string | null;
        languages: string[];
        has_phone: boolean;
        verified: string | null;
        on_duty: boolean;
        overnight: boolean;
    }[];
    settings: Settings;
    stats: { open: number; overdue: number; month: number };
    link: { name: string; url: string } | null;
};

export default function HqCounsellors({ counsellors, settings, stats, link }: Props) {
    const add = useForm({ name: '', email: '', qualification: '', registration_no: '', languages: 'English, Hindi, Kannada', phone: '' });
    const s = useForm<Settings>(settings);
    const num = (k: keyof Settings, label: string, min: number, max: number) => (
        <div className="grid gap-1">
            <Label>{label}</Label>
            <Input type="number" min={min} max={max} value={s.data[k] as number} onChange={(e) => s.setData(k, Number(e.target.value))} />
        </div>
    );
    return (
        <Page
            title="Counsellors and wellbeing"
            breadcrumbs={[{ title: 'Counsellors', href: '/hq/counsellors' }]}
            description={`${stats.open} students waiting for or with a counsellor now${stats.overdue ? `, ${stats.overdue} past the response time` : ''}; ${stats.month} this month. Counsellors see students only after you check their qualification.`}
        >
            {link ? (
                <div className="rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm">
                    <p className="font-semibold">Set-password link for {link.name}</p>
                    <p className="mt-1 font-mono text-xs break-all">{link.url}</p>
                </div>
            ) : null}
            <Section title="Counsellors">
                {counsellors.length === 0 ? <Empty>No counsellors yet.</Empty> : null}
                {counsellors.map((c) => (
                    <div key={c.id} className="flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm">
                        <span className="font-medium">{c.name}</span>
                        <span className="text-muted-foreground">
                            {c.qualification}
                            {c.registration_no ? ` · reg. ${c.registration_no}` : ''} · {c.languages.join(', ')}
                        </span>
                        {c.verified ? <Badge>Checked {c.verified}</Badge> : <Badge variant="destructive">Not checked</Badge>}
                        {c.on_duty ? <Badge variant="outline">On duty</Badge> : null}
                        {!c.has_phone ? <Badge variant="outline">No phone for alerts</Badge> : null}
                        <span className="ml-auto flex gap-2">
                            {!c.verified ? (
                                <Button size="sm" onClick={() => router.post(`/hq/counsellors/${c.id}/verify`, {}, { preserveScroll: true })}>
                                    Qualification checked
                                </Button>
                            ) : null}
                            <Button
                                size="sm"
                                variant="ghost"
                                className="text-red-700"
                                onClick={() =>
                                    window.confirm(`Remove ${c.name}?`) && router.delete(`/hq/counsellors/${c.id}`, { preserveScroll: true })
                                }
                            >
                                Remove
                            </Button>
                        </span>
                    </div>
                ))}
                <div className="grid gap-2 sm:grid-cols-3">
                    <Input placeholder="Name" value={add.data.name} onChange={(e) => add.setData('name', e.target.value)} />
                    <Input placeholder="Email" value={add.data.email} onChange={(e) => add.setData('email', e.target.value)} />
                    <Input
                        placeholder="Phone (for crisis alerts and masked calls)"
                        value={add.data.phone}
                        onChange={(e) => add.setData('phone', e.target.value)}
                    />
                    <Input
                        placeholder="Qualification (e.g. M.Phil Clinical Psychology)"
                        value={add.data.qualification}
                        onChange={(e) => add.setData('qualification', e.target.value)}
                    />
                    <Input
                        placeholder="RCI registration no. (if any)"
                        value={add.data.registration_no}
                        onChange={(e) => add.setData('registration_no', e.target.value)}
                    />
                    <Input placeholder="Languages" value={add.data.languages} onChange={(e) => add.setData('languages', e.target.value)} />
                </div>
                {Object.values(add.errors)[0] ? <p className="text-sm text-red-600">{Object.values(add.errors)[0]}</p> : null}
                <div>
                    <Button
                        disabled={add.processing}
                        onClick={() => add.post('/hq/counsellors', { preserveScroll: true, onSuccess: () => add.reset() })}
                    >
                        Add counsellor
                    </Button>
                </div>
            </Section>
            <Section title="Wellbeing settings">
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={s.data.saathi_on} onChange={(e) => s.setData('saathi_on', e.target.checked)} /> Saathi (AI
                    companion) is on
                </label>
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={s.data.overnight} onChange={(e) => s.setData('overnight', e.target.checked)} /> Overnight on-call
                    counsellors (agreed: from the pilot)
                </label>
                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="grid gap-1">
                        <Label>Call-back hours from</Label>
                        <Input type="time" value={s.data.hours_start} onChange={(e) => s.setData('hours_start', e.target.value)} />
                    </div>
                    <div className="grid gap-1">
                        <Label>to</Label>
                        <Input type="time" value={s.data.hours_end} onChange={(e) => s.setData('hours_end', e.target.value)} />
                    </div>
                    {num('response_minutes', 'Crisis response time (minutes)', 5, 120)}
                    {num('sessions_per_month', 'Booked sessions included a month', 0, 10)}
                    {num('saathi_daily_limit', 'Saathi messages a day (most)', 10, 200)}
                    {num('keep_days', 'Keep Saathi conversations (days, at most 30)', 7, 30)}
                    {num('keep_flagged_days', 'Keep flagged messages (days, at most 90)', 30, 90)}
                </div>
                {Object.values(s.errors)[0] ? <p className="text-sm text-red-600">{Object.values(s.errors)[0]}</p> : null}
                <div>
                    <Button disabled={s.processing} onClick={() => s.post('/hq/counsellors/settings', { preserveScroll: true })}>
                        Save settings
                    </Button>
                </div>
            </Section>
        </Page>
    );
}
