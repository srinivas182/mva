import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

type FlagRow = {
    id: number;
    level: string;
    source: string;
    status: string;
    excerpt: string[];
    by: string | null;
    outcome: string | null;
    at: string;
    parent_contacted: string | null;
};
type Props = {
    student: { id: number; name: string; minor: boolean | null; phone: string; has_parent: boolean; exam: string | null; state: string | null };
    flags: FlagRow[];
    saathi: { role: string; text: string; at: string }[];
    checkins: { day: string; mood: number; energy: number; sleep: number | null }[] | null;
    notes: { text: string; by: string | null; at: string; follow_up: string | null }[];
    referrals: { id: number; reason: string; status: string }[];
    sessions: { id: number; when: string; mode: string; status: string; counsellor_full: string | null }[];
    outcomes: Record<string, string>;
    calls: boolean;
    revealed: { label: string; phone: string } | null;
};

const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';
const moods = ['', 'Very low', 'Low', 'Okay', 'Good', 'Great'];

export default function CounsellorStudent(p: Props) {
    const s = p.student;
    const { errors } = usePage().props as { errors: Record<string, string> };
    const note = useForm({ text: '', follow_up_on: '', crisis_flag_id: p.flags.find((f) => f.status !== 'closed')?.id ?? null });
    const open = p.flags.find((f) => f.status !== 'closed');
    const [outcome, setOutcome] = useState(Object.keys(p.outcomes)[0]);
    const parent = useForm<{ reason: string; imminent: boolean }>({ reason: '', imminent: false });
    return (
        <Page
            title={s.name}
            breadcrumbs={[
                { title: 'Counsellor', href: '/counsellor' },
                { title: s.name, href: `/counsellor/students/${s.id}` },
            ]}
            description={`${s.minor ? 'Under 18' : s.minor === false ? '18 or older' : 'Age not given'} · ${(s.exam ?? '').toUpperCase()} · ${s.state ?? ''}. Everything here is private to counsellors; opening this page is logged.`}
        >
            {p.revealed ? (
                <div className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm">
                    {p.revealed.label}: <b className="font-mono text-lg">{p.revealed.phone}</b>
                </div>
            ) : null}
            {errors.call || errors.imminent ? <p className="text-sm text-red-600">{errors.call ?? errors.imminent}</p> : null}
            <div className="flex flex-wrap gap-2">
                <Button onClick={() => router.post(`/counsellor/students/${s.id}/call`, {}, { preserveScroll: true })}>
                    {p.calls ? 'Call the student (masked number)' : `Show the student's number (${s.phone})`}
                </Button>
            </div>
            {open ? (
                <Section
                    title={open.level === 'crisis' ? 'Crisis: what was said' : 'Call-back request'}
                    description={`From ${open.source}, ${open.at}.`}
                >
                    {open.excerpt.length ? (
                        open.excerpt.map((e, i) => (
                            <p key={i} className="rounded-lg bg-red-50 p-2 text-sm">
                                “{e}”
                            </p>
                        ))
                    ) : (
                        <p className="text-muted-foreground text-sm">The student asked for a counsellor to call.</p>
                    )}
                    <div className="flex flex-wrap items-center gap-2">
                        <select className={select} value={outcome} onChange={(e) => setOutcome(e.target.value)} aria-label="Outcome">
                            {Object.entries(p.outcomes).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                        <Button
                            variant="outline"
                            onClick={() => router.post(`/counsellor/flags/${open.id}/close`, { outcome }, { preserveScroll: true })}
                        >
                            Close with this outcome
                        </Button>
                    </div>
                    {open.level === 'crisis' && s.has_parent ? (
                        <div className="grid gap-2 rounded-lg border border-red-200 p-3">
                            <Label>Safety emergency: contact a parent or guardian</Label>
                            <p className="text-muted-foreground text-xs">
                                Only when you believe the student is at immediate risk.{' '}
                                {s.minor === false
                                    ? 'This student is an adult: only if the risk is imminent.'
                                    : 'For students under 18, a parent or guardian is contacted.'}{' '}
                                The reason is recorded.
                            </p>
                            <Input
                                placeholder="Why (recorded)"
                                value={parent.data.reason}
                                onChange={(e) => parent.setData('reason', e.target.value)}
                            />
                            {s.minor === false ? (
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={parent.data.imminent}
                                        onChange={(e) => parent.setData('imminent', e.target.checked)}
                                    />{' '}
                                    The risk is imminent
                                </label>
                            ) : null}
                            <div>
                                <Button
                                    variant="destructive"
                                    disabled={parent.data.reason.length < 10}
                                    onClick={() => parent.post(`/counsellor/flags/${open.id}/parent`, { preserveScroll: true })}
                                >
                                    Show the parent's number
                                </Button>
                            </div>
                        </div>
                    ) : null}
                </Section>
            ) : null}
            <Section title="Notes" description="Encrypted. Only counsellors can read them.">
                <textarea
                    className="border-input bg-background min-h-24 w-full rounded-md border p-3 text-sm"
                    value={note.data.text}
                    onChange={(e) => note.setData('text', e.target.value)}
                    aria-label="Note"
                />
                <div className="flex flex-wrap items-center gap-2">
                    <Label htmlFor="fu">Follow up on</Label>
                    <Input
                        id="fu"
                        className="w-44"
                        type="date"
                        value={note.data.follow_up_on}
                        onChange={(e) => note.setData('follow_up_on', e.target.value)}
                    />
                    <Button
                        disabled={note.processing || !note.data.text.trim()}
                        onClick={() => note.post(`/counsellor/students/${s.id}/notes`, { preserveScroll: true, onSuccess: () => note.reset('text') })}
                    >
                        Save note
                    </Button>
                </div>
                {p.notes.map((n, i) => (
                    <div key={i} className="rounded-lg border p-2 text-sm">
                        <p className="text-muted-foreground text-xs">
                            {n.at} · {n.by}
                            {n.follow_up ? ` · follow up ${n.follow_up}` : ''}
                        </p>
                        <p className="whitespace-pre-wrap">{n.text}</p>
                    </div>
                ))}
            </Section>
            <Section title="Check-ins" description="Shown only if the student chose to share them with their counsellor.">
                {p.checkins === null ? (
                    <Empty>Not shared.</Empty>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        {p.checkins.map((c) => (
                            <span key={c.day} className="rounded-full border px-3 py-1 text-xs">
                                {c.day}: {moods[c.mood]}
                                {c.sleep != null ? `, slept ${c.sleep}h` : ''}
                            </span>
                        ))}
                    </div>
                )}
            </Section>
            <Section
                title="Flagged Saathi messages"
                description="Only messages that showed risk are kept (90 days); the rest of the conversation stays private."
            >
                {p.saathi.length === 0 ? (
                    <Empty>None.</Empty>
                ) : (
                    p.saathi.map((m, i) => (
                        <p key={i} className="text-sm">
                            <span className="text-muted-foreground">
                                {m.at} · {m.role === 'student' ? 'Student' : 'Saathi (AI)'}:{' '}
                            </span>
                            {m.text}
                        </p>
                    ))
                )}
            </Section>
            <Section title="History">
                {p.flags.map((f) => (
                    <p key={f.id} className="text-sm">
                        {f.at} · <Badge variant="outline">{f.level}</Badge> {f.source} · {f.status}
                        {f.outcome ? ` · ${f.outcome}` : ''}
                        {f.by ? ` · ${f.by}` : ''}
                        {f.parent_contacted ? ` · parent contacted ${f.parent_contacted}` : ''}
                    </p>
                ))}
                {p.referrals.map((r) => (
                    <p key={`r${r.id}`} className="text-sm">
                        Referral: {r.reason} · {r.status}
                    </p>
                ))}
                {p.sessions.map((x) => (
                    <p key={`s${x.id}`} className="text-sm">
                        Session {x.when} · {x.mode} · {x.status} · {x.counsellor_full}
                    </p>
                ))}
            </Section>
        </Page>
    );
}
