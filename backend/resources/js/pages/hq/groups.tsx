import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router, useForm } from '@inertiajs/react';

type Props = {
    open: { id: number; name: string; active: boolean; size: number }[];
    totals: { college: number; friends: number };
    max: number;
    reports: { id: number; group: string; kind: string; count: number; reasons: string[]; member: string; item: string | null; hidden: boolean }[];
    hidden: { id: number; group: string; name: string; nickname: string | null }[];
};

const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

export default function HqGroups({ open, totals, max, reports, hidden }: Props) {
    const form = useForm({ exam_choice: 'neet', exam_year: new Date().getFullYear() + 1, state: '', subject: '' });
    return (
        <Page
            title="Study groups"
            breadcrumbs={[{ title: 'Study groups', href: '/hq/groups' }]}
            description={`${totals.college} college groups and ${totals.friends} friends groups run themselves. Open groups are run by MVA (nicknames only, up to ${max} members). There is no free-text chat unless switched on for friends groups.`}
        >
            <Section title="Reports" description="Items or members reported by students. Enough reports hide them until you decide.">
                {reports.length === 0 ? (
                    <Empty>No open reports.</Empty>
                ) : (
                    <div className="grid gap-2">
                        {reports.map((r) => (
                            <div key={r.id} className="flex flex-wrap items-center gap-2 rounded-xl border p-3 text-sm">
                                <Badge variant="outline">{r.kind}</Badge>
                                <span className="font-semibold">{r.group}</span>
                                <span>{r.item ? `“${r.item}” by ${r.member}` : `Member: ${r.member}`}</span>
                                <span className="text-muted-foreground">
                                    {r.count} report{r.count > 1 ? 's' : ''}: {r.reasons.join(', ')}
                                </span>
                                {r.hidden ? <Badge>Hidden</Badge> : null}
                                <span className="ml-auto flex gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(`/hq/groups/reports/${r.id}`, { action: 'keep' }, { preserveScroll: true })}
                                    >
                                        Keep
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        className="text-red-700"
                                        onClick={() => router.post(`/hq/groups/reports/${r.id}`, { action: 'remove' }, { preserveScroll: true })}
                                    >
                                        {r.item ? 'Remove item' : 'Remove from group'}
                                    </Button>
                                </span>
                            </div>
                        ))}
                    </div>
                )}
            </Section>
            {hidden.length ? (
                <Section title="Hidden members">
                    {hidden.map((m) => (
                        <div key={m.id} className="flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm">
                            {m.name} {m.nickname ? `(“${m.nickname}”)` : ''} in {m.group}
                            <Button
                                size="sm"
                                variant="outline"
                                className="ml-auto"
                                onClick={() => router.post(`/hq/groups/members/${m.id}/unhide`, {}, { preserveScroll: true })}
                            >
                                Show again
                            </Button>
                        </div>
                    ))}
                </Section>
            ) : null}
            <Section title="Open groups">
                <div className="flex flex-wrap items-end gap-2">
                    <select
                        className={select}
                        value={form.data.exam_choice}
                        onChange={(e) => form.setData('exam_choice', e.target.value)}
                        aria-label="Exam"
                    >
                        <option value="neet">NEET</option>
                        <option value="jee">JEE</option>
                    </select>
                    <Input
                        className="w-24"
                        type="number"
                        value={form.data.exam_year}
                        onChange={(e) => form.setData('exam_year', Number(e.target.value))}
                        aria-label="Exam year"
                    />
                    <Input
                        className="w-44"
                        placeholder="State (optional)"
                        value={form.data.state}
                        onChange={(e) => form.setData('state', e.target.value)}
                    />
                    <Input
                        className="w-44"
                        placeholder="Subject (optional)"
                        value={form.data.subject}
                        onChange={(e) => form.setData('subject', e.target.value)}
                    />
                    <Button
                        disabled={form.processing}
                        onClick={() => form.post('/hq/groups', { preserveScroll: true, onSuccess: () => form.reset('state', 'subject') })}
                    >
                        Create open group
                    </Button>
                </div>
                {open.length === 0 ? (
                    <Empty>No open groups yet.</Empty>
                ) : (
                    <div className="grid gap-1">
                        {open.map((g) => (
                            <div key={g.id} className="flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm">
                                <span className="font-medium">{g.name}</span>
                                <span className="text-muted-foreground">
                                    {g.size} of {max}
                                </span>
                                {!g.active ? <Badge variant="outline">Closed</Badge> : null}
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="ml-auto"
                                    onClick={() => router.put(`/hq/groups/${g.id}`, { active: !g.active }, { preserveScroll: true })}
                                >
                                    {g.active ? 'Close' : 'Reopen'}
                                </Button>
                            </div>
                        ))}
                    </div>
                )}
            </Section>
        </Page>
    );
}
