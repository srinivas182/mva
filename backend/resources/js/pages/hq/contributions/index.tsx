import { Empty, LEVELS, Page, Section, StatusBadge, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, useForm } from '@inertiajs/react';

type Item = {
    id: number;
    kind: string;
    status: string;
    by: string | null;
    what: string;
    where: string | null;
    type: string | null;
    level: number | null;
    fills_gap: boolean;
    passed: boolean;
    copied: boolean;
    at: string;
};
type Settings = {
    lecturers: boolean;
    target_per_cell: number;
    trust_after: number;
    honorarium_question: number;
    honorarium_note: number;
    honorarium_past_paper: number;
    honorarium_model: number;
    signals_min_answers: number;
};
type Contributor = {
    id: number;
    name: string;
    role: string | null;
    credit: string | null;
    paused: boolean;
    sent: number;
    approved: number;
    waiting: number;
    students: number;
    right_percent: number | null;
    reports_open: number;
    honorarium_owed: number;
    honorarium_paid: number;
    trusted: boolean;
};

const KIND: Record<string, string> = { question: 'Question', note: 'Notes', past_paper: 'Past paper', model: '3D model' };
const TABS: [string, string][] = [
    ['waiting', 'Waiting'],
    ['changes_requested', 'Sent back'],
    ['approved', 'Approved'],
    ['rejected', 'Rejected'],
];

export default function Contributions({
    status,
    items,
    canManage,
    settings,
    contributors,
}: {
    status: string;
    items: Item[];
    canManage: boolean;
    settings: Settings | null;
    contributors: Contributor[];
}) {
    return (
        <Page
            title="Contributions"
            breadcrumbs={[{ title: 'Contributions', href: '/hq/contributions' }]}
            description="Everything subject experts and college lecturers send, with its quality report. Items that fill a gap on the wanted board come first. Approving makes it live with no hand work: hints, worked solution and “why not B?” notes are already written; lesson and video builds still wait for their Build button."
        >
            <div className="flex flex-wrap gap-2" role="tablist">
                {TABS.map(([key, label]) => (
                    <Button
                        key={key}
                        role="tab"
                        aria-selected={status === key}
                        size="sm"
                        variant={status === key ? 'default' : 'outline'}
                        onClick={() => router.get('/hq/contributions', { status: key }, { preserveScroll: true })}
                    >
                        {label}
                    </Button>
                ))}
            </div>

            <Section title={`${TABS.find(([k]) => k === status)?.[1] ?? status} (${items.length})`}>
                {items.length === 0 ? (
                    <Empty>Nothing here.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className={th}>Item</th>
                                    <th className={th}>From</th>
                                    <th className={th}>Report</th>
                                    <th className={th}>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((i) => (
                                    <tr key={i.id} className="border-b last:border-0">
                                        <td className={td}>
                                            <Link
                                                href={`/hq/contributions/${i.id}`}
                                                className="line-clamp-2 max-w-xl font-medium underline-offset-2 hover:underline"
                                            >
                                                {i.what || 'Open'}
                                            </Link>
                                            <div className="text-muted-foreground text-xs">
                                                {KIND[i.kind]} {i.where ? `· ${i.where}` : ''} {i.type ? `· ${i.type}` : ''}{' '}
                                                {i.level ? `· ${LEVELS[i.level]}` : ''}
                                            </div>
                                        </td>
                                        <td className={td}>
                                            <div>{i.by}</div>
                                            <div className="text-muted-foreground text-xs">{i.at}</div>
                                        </td>
                                        <td className={td}>
                                            <div className="flex flex-wrap gap-1">
                                                {i.fills_gap ? <Badge>Fills a gap</Badge> : null}
                                                {i.passed ? (
                                                    <Badge variant="secondary">All checks passed</Badge>
                                                ) : (
                                                    <Badge variant="destructive">Needs a look</Badge>
                                                )}
                                                {i.copied ? <Badge variant="destructive">Looks copied</Badge> : null}
                                            </div>
                                        </td>
                                        <td className={td}>
                                            <StatusBadge status={i.status} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>

            {canManage && settings ? <Rules settings={settings} /> : null}
            {canManage ? <People contributors={contributors} /> : null}
        </Page>
    );
}

function Rules({ settings }: { settings: Settings }) {
    const form = useForm(settings);
    const num = (k: keyof Settings, label: string, help: string) => (
        <div className="grid gap-1.5">
            <Label htmlFor={k}>{label}</Label>
            <Input id={k} type="number" min={0} value={Number(form.data[k])} onChange={(e) => form.setData(k, Number(e.target.value) as never)} />
            <p className="text-muted-foreground text-xs">{help}</p>
            {form.errors[k] ? <p className="text-destructive text-xs">{form.errors[k]}</p> : null}
        </div>
    );
    return (
        <Section
            title="Rules"
            description="Who contributes, how much the wanted board asks for, when a contributor's questions go live without waiting, and the optional honorarium (0 = credit only)."
        >
            <form
                className="grid gap-5 md:grid-cols-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/hq/contributions/settings', { preserveScroll: true });
                }}
            >
                <label className="flex items-start gap-2 text-sm md:col-span-3">
                    <input
                        type="checkbox"
                        className="mt-1 size-4"
                        checked={form.data.lecturers}
                        onChange={(e) => form.setData('lecturers', e.target.checked)}
                    />
                    <span>Partner college lecturers can contribute (subject experts always can)</span>
                </label>
                {num('target_per_cell', 'Live questions wanted per type and level', 'The wanted board asks until a cell has this many. Default 3.')}
                {num('trust_after', 'Approved items before questions go live at once', 'Until then every item waits for HQ. Default 10.')}
                {num('signals_min_answers', 'Answers before signals show', 'Default 30.')}
                {num('honorarium_question', 'Honorarium per question (₹)', 'Per approved question.')}
                {num('honorarium_note', 'Per set of notes (₹)', 'Per approved set.')}
                {num('honorarium_past_paper', 'Per past paper (₹)', 'Per approved paper.')}
                {num('honorarium_model', 'Per 3D model (₹)', 'Per approved model.')}
                <div className="md:col-span-3">
                    <Button type="submit" disabled={form.processing}>
                        Save rules
                    </Button>
                </div>
            </form>
        </Section>
    );
}

function People({ contributors }: { contributors: Contributor[] }) {
    return (
        <Section
            title="Contributors"
            description="Pause someone's uploads (what they already sent stays), and record honorarium payments after you transfer the money."
        >
            {contributors.length === 0 ? (
                <Empty>No contributions yet.</Empty>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Person</th>
                                <th className={th}>Sent / approved / waiting</th>
                                <th className={th}>Students · right</th>
                                <th className={th}>Open reports</th>
                                <th className={th}>Honorarium owed</th>
                                <th className={th} />
                            </tr>
                        </thead>
                        <tbody>
                            {contributors.map((c) => (
                                <tr key={c.id} className="border-b last:border-0">
                                    <td className={td}>
                                        <div className="font-medium">{c.name}</div>
                                        <div className="text-muted-foreground text-xs">
                                            {c.role} · credit “{c.credit}” {c.trusted ? '· trusted' : ''}
                                        </div>
                                        {c.paused ? <Badge variant="destructive">Paused</Badge> : null}
                                    </td>
                                    <td className={td}>
                                        {c.sent} / {c.approved} / {c.waiting}
                                    </td>
                                    <td className={td}>
                                        {c.students} · {c.right_percent === null ? '—' : `${c.right_percent}%`}
                                    </td>
                                    <td className={td}>{c.reports_open}</td>
                                    <td className={td}>₹{c.honorarium_owed.toLocaleString('en-IN')}</td>
                                    <td className={td}>
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                    if (c.paused) {
                                                        router.post(
                                                            `/hq/contributions/contributors/${c.id}`,
                                                            { action: 'resume' },
                                                            { preserveScroll: true },
                                                        );
                                                        return;
                                                    }
                                                    const reason = window.prompt(`Why pause ${c.name}'s uploads? (shown in the audit log)`) ?? '';
                                                    router.post(
                                                        `/hq/contributions/contributors/${c.id}`,
                                                        { action: 'pause', reason },
                                                        { preserveScroll: true },
                                                    );
                                                }}
                                            >
                                                {c.paused ? 'Resume' : 'Pause'}
                                            </Button>
                                            {c.honorarium_owed > 0 ? (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => {
                                                        const reference = window.prompt('Payment reference (UTR or cheque number)');
                                                        if (reference)
                                                            router.post(
                                                                `/hq/contributions/contributors/${c.id}`,
                                                                { action: 'paid', reference },
                                                                { preserveScroll: true },
                                                            );
                                                    }}
                                                >
                                                    Record payment
                                                </Button>
                                            ) : null}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </Section>
    );
}
