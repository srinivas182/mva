import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type Props = {
    sponsorships: {
        id: number;
        sponsor: string;
        college: string | null;
        request: string | null;
        course: string;
        year: string;
        status: string;
        est: number;
        waiting: number;
        orders: { id: number; seats: number; amount: number; status: string }[];
    }[];
    colleges: {
        id: number;
        name: string;
        district: string | null;
        state: string | null;
        government: boolean;
        seeking: boolean;
        strength: number | null;
        active: boolean;
    }[];
};

export default function HqSponsors({ sponsorships, colleges }: Props) {
    const [link, setLink] = useState<Record<number, number>>({});
    const [utr, setUtr] = useState<Record<number, string>>({});
    const save = (c: Props['colleges'][number], patch: Partial<Props['colleges'][number]>) => {
        const n = { ...c, ...patch };
        router.put(
            `/hq/sponsors/colleges/${c.id}`,
            { is_government: n.government, seeking_sponsor: n.seeking, strength: n.strength, district: n.district },
            { preserveScroll: true },
        );
    };
    return (
        <Page
            title="Sponsors"
            breadcrumbs={[{ title: 'Sponsors', href: '/hq/sponsors' }]}
            description="Sponsors pay for every student a college confirms. Approve sponsors under Referrals and partners (kind: Sponsor). Confirm bank payments here to start the students."
        >
            <Section title="Sponsorships">
                {sponsorships.length === 0 ? <Empty>No sponsorships yet.</Empty> : null}
                {sponsorships.map((s) => (
                    <div key={s.id} className="grid gap-2 rounded-xl border p-3 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                            <b>{s.sponsor}</b> → <span>{s.college ?? `“${s.request}” (not on MVA yet)`}</span>
                            <Badge variant="outline">{s.status}</Badge>
                            <span className="text-muted-foreground">
                                {s.course} · {s.year} · estimate {s.est}
                                {s.waiting ? ` · ${s.waiting} waiting` : ''}
                            </span>
                        </div>
                        {s.status === 'requested' && !s.college ? (
                            <div className="flex flex-wrap gap-2">
                                <select
                                    className="border-input bg-background h-8 rounded-md border px-2"
                                    value={link[s.id] ?? ''}
                                    onChange={(e) => setLink({ ...link, [s.id]: Number(e.target.value) })}
                                    aria-label="College"
                                >
                                    <option value="">Link to a college on MVA…</option>
                                    {colleges.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                                <Button
                                    size="sm"
                                    disabled={!link[s.id]}
                                    onClick={() => router.post(`/hq/sponsors/${s.id}/link`, { college_id: link[s.id] }, { preserveScroll: true })}
                                >
                                    Link and send proforma
                                </Button>
                            </div>
                        ) : null}
                        {s.orders.map((o) => (
                            <div key={o.id} className="flex flex-wrap items-center gap-2">
                                Order {o.id}: {o.seats} places, ₹{o.amount.toLocaleString('en-IN')} <Badge variant="outline">{o.status}</Badge>
                                {o.status === 'awaiting_payment' ? (
                                    <>
                                        <Input
                                            className="h-8 w-48"
                                            placeholder="Bank UTR"
                                            value={utr[o.id] ?? ''}
                                            onChange={(e) => setUtr({ ...utr, [o.id]: e.target.value })}
                                        />
                                        <Button
                                            size="sm"
                                            disabled={(utr[o.id] ?? '').length < 6}
                                            onClick={() => router.post(`/hq/seats/${o.id}/paid`, { utr: utr[o.id] }, { preserveScroll: true })}
                                        >
                                            Mark paid
                                        </Button>
                                    </>
                                ) : null}
                            </div>
                        ))}
                        {['requested', 'invoiced'].includes(s.status) ? (
                            <div>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    className="text-red-700"
                                    onClick={() => router.post(`/hq/sponsors/${s.id}/cancel`, {}, { preserveScroll: true })}
                                >
                                    Cancel
                                </Button>
                            </div>
                        ) : null}
                    </div>
                ))}
            </Section>
            <Section title="Colleges" description="Mark government colleges and those looking for a sponsor; they are listed first for sponsors.">
                {colleges.length === 0 ? <Empty>No colleges yet. Approve them under Referrals and partners.</Empty> : null}
                {colleges.map((c) => (
                    <div key={c.id} className="flex flex-wrap items-center gap-3 rounded-lg border p-2 text-sm">
                        <span className="min-w-48 font-medium">{c.name}</span>
                        <label className="flex items-center gap-1">
                            <input type="checkbox" checked={c.government} onChange={(e) => save(c, { government: e.target.checked })} /> Government
                        </label>
                        <label className="flex items-center gap-1">
                            <input type="checkbox" checked={c.seeking} onChange={(e) => save(c, { seeking: e.target.checked })} /> Looking for a
                            sponsor
                        </label>
                        <Input
                            className="h-8 w-28"
                            type="number"
                            placeholder="Students"
                            defaultValue={c.strength ?? ''}
                            onBlur={(e) => save(c, { strength: e.target.value ? Number(e.target.value) : null })}
                            aria-label="Students"
                        />
                        <Input
                            className="h-8 w-40"
                            placeholder="District"
                            defaultValue={c.district ?? ''}
                            onBlur={(e) => save(c, { district: e.target.value || null })}
                        />
                    </div>
                ))}
            </Section>
        </Page>
    );
}
