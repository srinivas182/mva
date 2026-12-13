import { Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type Row = {
    id: number;
    at: string | null;
    action: string;
    who: string;
    subject: string | null;
    meta: Record<string, unknown> | null;
    ip: string | null;
};
type Props = { filters: { who: string | null; what: string | null }; staff: { id: number; name: string }[]; rows: Row[] };

const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

export default function Audit({ filters, staff, rows }: Props) {
    const [who, setWho] = useState(filters.who ?? '');
    const [what, setWhat] = useState(filters.what ?? '');
    return (
        <Page
            title="Audit log"
            breadcrumbs={[{ title: 'Audit log', href: '/hq/audit' }]}
            description="Every change made by HQ, reviewers and experts, and every sign-in, two-step event and student consent event. It cannot be edited. Secrets and payout details are never stored, only that they changed."
        >
            <Section>
                <div className="mb-4 flex flex-wrap gap-2">
                    <select aria-label="Who" className={select} value={who} onChange={(e) => setWho(e.target.value)}>
                        <option value="">Everyone</option>
                        {staff.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </select>
                    <Input
                        aria-label="What"
                        className="w-64"
                        placeholder="e.g. refund, site, payout, signed_in"
                        value={what}
                        onChange={(e) => setWhat(e.target.value)}
                    />
                    <Button
                        size="sm"
                        onClick={() => router.get('/hq/audit', { who: who || undefined, what: what || undefined }, { preserveState: true })}
                    >
                        Filter
                    </Button>
                </div>
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground text-left text-xs">
                        <tr>
                            <th className="py-1">When</th>
                            <th>Who</th>
                            <th>What</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((r) => (
                            <tr key={r.id} className="border-t align-top">
                                <td className="py-1.5 whitespace-nowrap">{r.at}</td>
                                <td className="whitespace-nowrap">{r.who}</td>
                                <td className="font-mono text-xs">{r.action}</td>
                                <td className="text-muted-foreground max-w-xl text-xs break-words">
                                    {r.subject ? `${r.subject} · ` : ''}
                                    {r.meta ? JSON.stringify(r.meta) : ''}
                                    {r.ip ? ` · ${r.ip}` : ''}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {rows.length === 0 ? <p className="text-muted-foreground text-sm">Nothing matches.</p> : null}
            </Section>
        </Page>
    );
}
