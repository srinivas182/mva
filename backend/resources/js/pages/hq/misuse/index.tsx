import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router, useForm } from '@inertiajs/react';

type Alert = {
    id: number;
    rule: string;
    title: string;
    severity: 'high' | 'medium' | 'low';
    partner: string | null;
    partner_id: number | null;
    summary: string;
    evidence: Record<string, unknown>;
    status: string;
    auto_held: boolean;
    held: boolean;
    code_paused: boolean;
    action: string | null;
    note: string | null;
    at: string;
    resolved: string | null;
};
type Props = { open: Alert[]; closed: Alert[]; rules: { rule: string; severity: string; title: string; auto: boolean }[] };

const sev: Record<Alert['severity'], string> = {
    high: 'bg-red-100 text-red-900',
    medium: 'bg-amber-100 text-amber-900',
    low: 'bg-sky-100 text-sky-900',
};
const actionLabel: Record<string, string> = {
    hold: 'Earnings held',
    release: 'Released',
    pause_code: 'Code paused',
    take_back_seats: 'Seats taken back',
    dismiss: 'Dismissed',
};

function AlertCard({ a }: { a: Alert }) {
    const form = useForm({ action: '', note: '' });
    const go = (action: string) => {
        form.transform((d) => ({ ...d, action }));
        form.post(`/hq/misuse/${a.id}`, { preserveScroll: true });
    };
    return (
        <div className="grid gap-2 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <Badge className={sev[a.severity]}>{a.severity}</Badge>
                <span className="font-semibold">{a.title}</span>
                <span>· {a.partner ?? 'Unknown partner'}</span>
                {a.auto_held ? (
                    <Badge variant="outline">Earnings held automatically</Badge>
                ) : a.held ? (
                    <Badge variant="outline">Earnings on hold</Badge>
                ) : null}
                {a.code_paused ? <Badge variant="outline">Code paused</Badge> : null}
                <span className="text-muted-foreground ml-auto text-xs">{a.at}</span>
            </div>
            <p>{a.summary}</p>
            <details>
                <summary className="text-primary cursor-pointer text-xs">Evidence</summary>
                <pre className="bg-muted mt-2 overflow-x-auto rounded p-2 text-xs">{JSON.stringify(a.evidence, null, 2)}</pre>
            </details>
            <div className="flex flex-wrap items-center gap-2">
                <Input
                    className="w-72"
                    placeholder="Note (needed to dismiss)"
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
                {!a.held ? (
                    <Button size="sm" variant="outline" onClick={() => go('hold')}>
                        Hold earnings
                    </Button>
                ) : (
                    <Button size="sm" variant="outline" onClick={() => go('release')}>
                        Release earnings and close
                    </Button>
                )}
                {!a.code_paused ? (
                    <Button size="sm" variant="outline" onClick={() => go('pause_code')}>
                        Pause code
                    </Button>
                ) : null}
                {a.rule === 'unused_seats' ? (
                    <Button size="sm" variant="outline" onClick={() => go('take_back_seats')}>
                        Take back these seats
                    </Button>
                ) : null}
                <Button size="sm" variant="ghost" onClick={() => go('dismiss')}>
                    Dismiss
                </Button>
            </div>
            {Object.values(form.errors).length ? <p className="text-red-600">{Object.values(form.errors)[0]}</p> : null}
        </div>
    );
}

export default function Misuse({ open, closed, rules }: Props) {
    return (
        <Page
            title="Misuse alerts"
            breadcrumbs={[{ title: 'Misuse alerts', href: '/hq/misuse' }]}
            description="Checked every night. Alerts pause money or codes, never students: a student keeps learning whatever happens. Only the clear cases hold earnings automatically; partners are told only that some earnings are being checked, and we contact them within 7 days."
        >
            <Section
                title={`Open (${open.length})`}
                actions={
                    <Button size="sm" variant="outline" onClick={() => router.post('/hq/misuse/run', {}, { preserveScroll: true })}>
                        Check now
                    </Button>
                }
            >
                {open.length === 0 ? <Empty>Nothing to look at.</Empty> : open.map((a) => <AlertCard key={a.id} a={a} />)}
            </Section>
            <Section title="What is checked">
                <ul className="grid gap-1 text-sm">
                    {rules.map((r) => (
                        <li key={r.rule}>
                            <Badge className={sev[r.severity as Alert['severity']]}>{r.severity}</Badge> {r.title}
                            {r.auto ? <span className="text-muted-foreground"> (holds earnings automatically)</span> : null}
                        </li>
                    ))}
                </ul>
            </Section>
            {closed.length ? (
                <Section title="Closed">
                    <div className="grid gap-1 text-sm">
                        {closed.map((a) => (
                            <p key={a.id}>
                                {a.resolved} · {a.title} · {a.partner} · <b>{actionLabel[a.action ?? ''] ?? a.action}</b>
                                {a.note ? ` · ${a.note}` : ''}
                            </p>
                        ))}
                    </div>
                </Section>
            ) : null}
        </Page>
    );
}
