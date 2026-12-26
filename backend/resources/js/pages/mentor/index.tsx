import { CheckIn } from '@/components/check-in';
import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Link, router } from '@inertiajs/react';

type Row = { id: number; name: string; days: number; contacted: boolean };
type Alert = { id: number; student_id: number; name: string; reason: string; since: string; detail: string | null };
type Props = {
    alerts: Alert[];
    week: { attention: (Row & { why: string[]; card: string })[]; fine: Row[]; caseload: number; count: number };
    cards: Record<string, string>;
    alumniRequests: { id: number; name: string; district: string | null; exam: string | null; message: string | null; at: string }[];
};

export default function MentorHome({ week, cards, alerts, alumniRequests }: Props) {
    return (
        <Page
            title="Your students this week"
            breadcrumbs={[{ title: 'Mentor', href: '/mentor' }]}
            description={`${week.count} students (caseload up to ${week.caseload}). You see their learning, never how they feel. If you are worried about someone, use "Talk to the counsellor" on their page.`}
        >
            {alumniRequests.length > 0 ? (
                <Section
                    title="Students asking you to be their mentor"
                    description="From your district first. Everything stays inside Mayura: your notes are screened, and no phone numbers are shared."
                >
                    {alumniRequests.map((r) => (
                        <div key={r.id} className="flex flex-wrap items-center gap-2 rounded-lg border p-2 text-sm">
                            <span className="font-medium">{r.name}</span>
                            <span className="text-muted-foreground">
                                {[r.district, r.exam?.toUpperCase(), `asked ${r.at}`].filter(Boolean).join(' · ')}
                            </span>
                            {r.message ? <span className="w-full">“{r.message}”</span> : null}
                            <Button
                                size="sm"
                                onClick={() => router.post(`/mentor/alumni-requests/${r.id}`, { accept: true }, { preserveScroll: true })}
                            >
                                Accept
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => router.post(`/mentor/alumni-requests/${r.id}`, { accept: false }, { preserveScroll: true })}
                            >
                                Not now
                            </Button>
                        </div>
                    ))}
                </Section>
            ) : null}
            {alerts.length > 0 ? <CheckIn alerts={alerts} base="/mentor" link={(id) => `/mentor/students/${id}`} /> : null}
            <Section title="Needs you this week" description="Only students with a reason. A suggested cheer is ready on their page.">
                {week.attention.length === 0 ? (
                    <Empty>Everyone is moving. A quick cheer to the steady ones still helps.</Empty>
                ) : (
                    <div className="grid gap-2">
                        {week.attention.map((s) => (
                            <Link key={s.id} href={`/mentor/students/${s.id}`} className="hover:bg-muted/50 grid gap-1 rounded-xl border p-3">
                                <span className="flex flex-wrap items-center gap-2">
                                    <span className="font-semibold">{s.name}</span>
                                    {s.why.map((w) => (
                                        <Badge key={w} variant="outline">
                                            {w}
                                        </Badge>
                                    ))}
                                    {s.contacted ? <Badge variant="secondary">You reached out this week</Badge> : null}
                                </span>
                                <span className="text-muted-foreground text-sm">Suggested cheer: “{cards[s.card]}”</span>
                            </Link>
                        ))}
                    </div>
                )}
            </Section>
            <Section title="All fine">
                {week.fine.length === 0 ? (
                    <Empty>No one here yet.</Empty>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        {week.fine.map((s) => (
                            <Link key={s.id} href={`/mentor/students/${s.id}`} className="hover:bg-muted/50 rounded-full border px-3 py-1 text-sm">
                                {s.name} <span className="text-muted-foreground">· studied {s.days} of 7 days</span>
                            </Link>
                        ))}
                    </div>
                )}
            </Section>
        </Page>
    );
}
