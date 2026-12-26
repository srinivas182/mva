import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';

type Props = {
    settings: { on: boolean; day: number; hour: number; contact: string; tips_whatsapp: boolean; daily_practice: boolean };
    practice_cost: number;
    whatsapp: boolean;
    webhook: string;
    templates: { name: string; category: string; text: string }[];
    counts: { parents: number; stopped: number; sent_week: number };
    preview: { parent: string; student: string; days: string; tests: string; stronger: string; next: string } | null;
    log: { id: number; at: string | null; direction: 'in' | 'out'; kind: string; status: string; phone: string | null }[];
};

const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
const KIND: Record<string, string> = {
    weekly: 'Weekly summary',
    plan: 'PLAN',
    help: 'HELP',
    stop: 'STOP',
    start: 'START',
    other: 'Something else (answered with HELP)',
};
const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

export default function Parents({ settings, whatsapp, webhook, templates, counts, preview, log, practice_cost }: Props) {
    const form = useForm(settings);
    const d = form.data;
    return (
        <Page
            title="Parents on WhatsApp"
            breadcrumbs={[{ title: 'Parents on WhatsApp', href: '/hq/parents' }]}
            description="Parents who gave consent get a short Sunday summary of effort: days studied, the weekly test, chapters getting stronger and what comes next. Never wellbeing, never rank, and marks only when the student shares them. Parents can reply PLAN, HELP, STOP or START."
        >
            <Section title="When it goes">
                <div className="grid gap-3 sm:grid-cols-3">
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={d.on} onChange={(e) => form.setData('on', e.target.checked)} /> Send the weekly summary
                    </label>
                    <div className="grid gap-1.5">
                        <Label htmlFor="day">Day</Label>
                        <select id="day" className={select} value={d.day} onChange={(e) => form.setData('day', Number(e.target.value))}>
                            {DAYS.map((x, i) => (
                                <option key={x} value={i}>
                                    {x}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="hour">From (IST)</Label>
                        <select id="hour" className={select} value={d.hour} onChange={(e) => form.setData('hour', Number(e.target.value))}>
                            {Array.from({ length: 16 }, (_, i) => i + 6).map((h) => (
                                <option key={h} value={h}>
                                    {h > 12 ? `${h - 12} pm` : h === 12 ? '12 noon' : `${h} am`}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5 sm:col-span-3">
                        <Label htmlFor="contact">Where parents can write for anything else (shown in HELP)</Label>
                        <Input
                            id="contact"
                            placeholder="support@… or a phone number"
                            value={d.contact}
                            onChange={(e) => form.setData('contact', e.target.value)}
                        />
                    </div>
                    <label className="flex items-start gap-2 text-sm sm:col-span-3">
                        <input
                            className="mt-1"
                            type="checkbox"
                            checked={d.tips_whatsapp}
                            onChange={(e) => form.setData('tips_whatsapp', e.target.checked)}
                        />
                        <span>
                            Also send students' morning and night tips on WhatsApp
                            <span className="text-muted-foreground block text-xs">
                                Off by default: app notifications are free, WhatsApp costs about ₹0.12 a message (about ₹7 a student a month for two
                                tips a day).
                            </span>
                        </span>
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={d.daily_practice} onChange={(e) => form.setData('daily_practice', e.target.checked)} /> Let
                        students opt in to 5 questions a day on WhatsApp (about ₹{practice_cost} per student a month: one template a day; their
                        replies within 24 hours are free)
                    </label>
                </div>
                <div className="mt-3">
                    <Button size="sm" onClick={() => form.post('/hq/parents', { preserveScroll: true })} disabled={form.processing}>
                        Save
                    </Button>
                </div>
            </Section>

            <Section title="Setup in Meta">
                {!whatsapp ? (
                    <p className="mb-2 text-sm text-amber-700">WhatsApp is not connected yet (HQ → Integrations). Until then nothing is sent.</p>
                ) : null}
                <p className="text-muted-foreground text-sm">
                    In WhatsApp Manager, create these templates (language English). Put their names in HQ → Integrations → WhatsApp. For replies, add
                    this webhook URL in your Meta app, subscribe to <b>messages</b>, and save the same verify token and the app secret in HQ →
                    Integrations.
                </p>
                <p className="mt-2 text-sm">
                    Webhook URL: <code>{webhook}</code>
                </p>
                <div className="mt-3 grid gap-3">
                    {templates.map((t) => (
                        <div key={t.name} className="rounded-lg border p-3">
                            <div className="mb-1 flex gap-2">
                                <code className="text-sm font-semibold">{t.name}</code>
                                <Badge variant="outline">{t.category}</Badge>
                            </div>
                            <p className="text-sm">{t.text}</p>
                        </div>
                    ))}
                </div>
            </Section>

            <Section title="This week">
                <div className="flex flex-wrap gap-2">
                    <Badge variant="secondary">{counts.parents} parents with consent</Badge>
                    <Badge variant="secondary">{counts.stopped} replied STOP</Badge>
                    <Badge variant="secondary">{counts.sent_week} summaries in the last 7 days</Badge>
                </div>
                {preview ? (
                    <div className="bg-muted mt-4 max-w-xl rounded-xl p-4 text-sm">
                        <p className="text-muted-foreground mb-1 text-xs font-semibold">Preview for one parent (as it would go now)</p>
                        <p>
                            Namaste {preview.parent}, here is {preview.student}'s week at Mayura Virtual Academy. Days studied: {preview.days}. Tests:{' '}
                            {preview.tests}. Getting stronger in: {preview.stronger}. Next week: {preview.next}. Reply PLAN for this week's plan, HELP
                            for help, or STOP to stop these messages.
                        </p>
                    </div>
                ) : (
                    <p className="text-muted-foreground mt-3 text-sm">No parent has given consent yet.</p>
                )}
            </Section>

            <Section title="Messages" description="Parents' own words are never stored: only which reply they chose.">
                {log.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No messages yet.</p>
                ) : (
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr>
                                <th className="py-1">When</th>
                                <th>Parent</th>
                                <th>Direction</th>
                                <th>What</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {log.map((m) => (
                                <tr key={m.id} className="border-t">
                                    <td className="py-1.5">{m.at}</td>
                                    <td>{m.phone}</td>
                                    <td>{m.direction === 'in' ? 'From parent' : 'To parent'}</td>
                                    <td>{KIND[m.kind] ?? m.kind}</td>
                                    <td>{m.direction === 'in' ? '' : m.status}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>
        </Page>
    );
}
