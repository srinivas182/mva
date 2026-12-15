import { Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Link, router } from '@inertiajs/react';

type Alert = { id: number; student_id: number; name: string; reason: string; since: string; detail: string | null };

/**
 * Sprint 15B: early warnings for a mentor or lecturer. A short, kind check-in; the student never
 * sees the alert. It closes by itself when the student studies again.
 */
export function CheckIn({ alerts, base, link }: { alerts: Alert[]; base: string; link: (studentId: number) => string }) {
    return (
        <Section
            title="Check in today"
            description="These students have gone quiet or slowed down. A short, kind message often brings them back. Each one closes by itself when the student studies again."
        >
            <div className="grid gap-2">
                {alerts.map((a) => (
                    <div key={a.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border p-3">
                        <span className="flex flex-wrap items-center gap-2">
                            <Link href={link(a.student_id)} className="font-semibold hover:underline">
                                {a.name}
                            </Link>
                            <Badge variant="outline">{a.reason}</Badge>
                            <span className="text-muted-foreground text-sm">
                                since {a.since}
                                {a.detail ? `, ${a.detail}` : ''}
                            </span>
                        </span>
                        <Button size="sm" variant="outline" onClick={() => router.post(`${base}/alerts/${a.id}/done`, {}, { preserveScroll: true })}>
                            I checked in
                        </Button>
                    </div>
                ))}
            </div>
        </Section>
    );
}
