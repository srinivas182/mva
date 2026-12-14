import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';

type Referral = {
    id: number;
    student: string;
    phone: string | null;
    reason: string;
    by: string | null;
    role: string;
    college: string;
    status: string;
    at: string;
};

const label: Record<string, string> = { open: 'New', picked_up: 'Picked up', closed: 'Closed' };

export default function CounsellorReferrals({ referrals }: { referrals: Referral[] }) {
    const act = (id: number, status: string) => router.post(`/hq/counsellor-referrals/${id}`, { status }, { preserveScroll: true });
    return (
        <Page
            title="Counsellor referrals"
            breadcrumbs={[{ title: 'Counsellor referrals', href: '/hq/counsellor-referrals' }]}
            description="Mentors and lecturers who are worried about a student send the reason only. Reach out to the student; nothing you learn goes back to the college. From Sprint 11 these go to the counsellor portal."
        >
            <Section title="Referrals">
                {referrals.length === 0 ? (
                    <Empty>No referrals.</Empty>
                ) : (
                    <div className="grid gap-2">
                        {referrals.map((r) => (
                            <div key={r.id} className="flex flex-wrap items-center gap-2 rounded-xl border p-3 text-sm">
                                <Badge variant={r.status === 'open' ? 'default' : 'outline'}>{label[r.status] ?? r.status}</Badge>
                                <span className="font-semibold">{r.student}</span>
                                <span className="text-muted-foreground">{r.phone}</span>
                                <span>{r.reason}</span>
                                <span className="text-muted-foreground">
                                    From {r.by} ({r.role}, {r.college}), {r.at}
                                </span>
                                <span className="ml-auto flex gap-2">
                                    {r.status === 'open' ? (
                                        <Button size="sm" variant="outline" onClick={() => act(r.id, 'picked_up')}>
                                            Picked up
                                        </Button>
                                    ) : null}
                                    {r.status !== 'closed' ? (
                                        <Button size="sm" variant="ghost" onClick={() => act(r.id, 'closed')}>
                                            Close
                                        </Button>
                                    ) : null}
                                </span>
                            </div>
                        ))}
                    </div>
                )}
            </Section>
        </Page>
    );
}
