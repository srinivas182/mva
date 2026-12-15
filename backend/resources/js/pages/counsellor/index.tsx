import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Link, router } from '@inertiajs/react';
import { useEffect } from 'react';

type Flag = {
    id: number;
    student_id: number;
    name: string;
    level: string;
    source: string;
    status: string;
    by: string | null;
    mine: boolean;
    waiting: string;
    overdue: boolean;
    due: string | null;
};
type Props = {
    me: { on_duty: boolean; overnight: boolean };
    in_hours: boolean;
    settings: { response_minutes: number; hours_start: string; hours_end: string; overnight: boolean };
    flags: Flag[];
    referrals: { id: number; student_id: number; name: string; reason: string; from: string; college: string; status: string; at: string }[];
    follow_ups: { student_id: number; on: string; by: string | null }[];
    sessions: { id: number; when: string; mode: string; name: string; student_id: number; video_url: string | null }[];
};

const source: Record<string, string> = {
    saathi: 'Saathi',
    checkin: 'Check-in',
    mayura: 'Ask Mayura',
    callback: 'Asked for a call',
    session: 'Session chat',
};

export default function CounsellorHome(p: Props) {
    // The queue refreshes itself every 30 seconds.
    useEffect(() => {
        const t = setInterval(() => router.reload({ only: ['flags', 'referrals'] }), 30000);
        return () => clearInterval(t);
    }, []);
    const duty = (on_duty: boolean, overnight: boolean) => router.post('/counsellor/duty', { on_duty, overnight }, { preserveScroll: true });
    return (
        <Page
            title="Counsellor"
            breadcrumbs={[{ title: 'Counsellor', href: '/counsellor' }]}
            description={`Call-back hours ${p.settings.hours_start}–${p.settings.hours_end}. A crisis is answered within ${p.settings.response_minutes} minutes. Students always see Tele-MANAS 14416 and 112.`}
        >
            <div className="flex flex-wrap items-center gap-3 rounded-xl border p-3 text-sm">
                <Badge variant={p.me.on_duty ? 'default' : 'outline'}>{p.me.on_duty ? 'On duty' : 'Off duty'}</Badge>
                <Button size="sm" variant={p.me.on_duty ? 'outline' : 'default'} onClick={() => duty(!p.me.on_duty, p.me.overnight)}>
                    {p.me.on_duty ? 'Go off duty' : 'Go on duty'}
                </Button>
                {p.settings.overnight ? (
                    <label className="flex items-center gap-1">
                        <input type="checkbox" checked={p.me.overnight} onChange={(e) => duty(p.me.on_duty, e.target.checked)} /> Overnight on-call
                    </label>
                ) : null}
                {!p.in_hours ? <span className="text-muted-foreground">Outside call-back hours.</span> : null}
                <Link className="text-primary ml-auto underline" href="/counsellor/availability">
                    My weekly hours for bookings
                </Link>
            </div>
            <Section
                title="Needs a call now"
                description="Crisis first, then call-back requests. Take one, call, write a note, and close it with the outcome."
            >
                {p.flags.length === 0 ? (
                    <Empty>No one is waiting.</Empty>
                ) : (
                    p.flags.map((f) => (
                        <div
                            key={f.id}
                            className={`flex flex-wrap items-center gap-2 rounded-xl border p-3 text-sm ${f.level === 'crisis' ? 'border-red-300 bg-red-50' : ''}`}
                        >
                            <Badge variant={f.level === 'crisis' ? 'destructive' : 'outline'}>{f.level === 'crisis' ? 'Crisis' : 'Call-back'}</Badge>
                            <span className="font-semibold">{f.name}</span>
                            <span className="text-muted-foreground">
                                {source[f.source] ?? f.source} · waiting {f.waiting}
                                {f.status === 'acknowledged' ? ` · with ${f.by}` : f.due ? ` · answer by ${f.due}` : ''}
                            </span>
                            {f.overdue ? <Badge variant="destructive">Overdue</Badge> : null}
                            <span className="ml-auto">
                                {f.status === 'open' ? (
                                    <Button size="sm" onClick={() => router.post(`/counsellor/flags/${f.id}/acknowledge`)}>
                                        I will call now
                                    </Button>
                                ) : (
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={`/counsellor/students/${f.student_id}`}>Open</Link>
                                    </Button>
                                )}
                            </span>
                        </div>
                    ))
                )}
            </Section>
            <Section title="Today's and tomorrow's sessions">
                {p.sessions.length === 0 ? (
                    <Empty>No sessions booked.</Empty>
                ) : (
                    p.sessions.map((s) => (
                        <Link
                            key={s.id}
                            href={`/counsellor/sessions/${s.id}`}
                            className="hover:bg-muted/50 flex flex-wrap gap-2 rounded-lg border p-2 text-sm"
                        >
                            <span className="font-medium">{s.when}</span>
                            <span>{s.name}</span>
                            <Badge variant="outline">{s.mode}</Badge>
                        </Link>
                    ))
                )}
            </Section>
            <Section
                title="Referrals from mentors and lecturers"
                description="Only the reason they chose. Reach out kindly; nothing you learn goes back to them."
            >
                {p.referrals.length === 0 ? (
                    <Empty>No referrals.</Empty>
                ) : (
                    p.referrals.map((r) => (
                        <div key={r.id} className="flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm">
                            <span className="font-medium">{r.name}</span>
                            <span>{r.reason}</span>
                            <span className="text-muted-foreground">
                                {r.from}, {r.college}, {r.at}
                            </span>
                            <span className="ml-auto flex gap-2">
                                {r.status === 'open' ? (
                                    <Button size="sm" onClick={() => router.post(`/counsellor/referrals/${r.id}`, { status: 'picked_up' })}>
                                        Pick up
                                    </Button>
                                ) : (
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={`/counsellor/students/${r.student_id}`}>Open</Link>
                                    </Button>
                                )}
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => router.post(`/counsellor/referrals/${r.id}`, { status: 'closed' }, { preserveScroll: true })}
                                >
                                    Close
                                </Button>
                            </span>
                        </div>
                    ))
                )}
            </Section>
            {p.follow_ups.length ? (
                <Section title="Follow-ups due">
                    {p.follow_ups.map((f) => (
                        <Link key={f.student_id} className="text-primary block text-sm underline" href={`/counsellor/students/${f.student_id}`}>
                            Follow up set for {f.on} by {f.by}
                        </Link>
                    ))}
                </Section>
            ) : null}
        </Page>
    );
}
