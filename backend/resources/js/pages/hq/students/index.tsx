import { Page, Section } from '@/components/content/ui';
import { Input } from '@/components/ui/input';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

type Row = { id: number; name: string | null; phone: string; status: string; consent_state: string; joined: string; last_seen: string | null };
type Props = {
    q: string;
    students: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    counts: { total: number; active_7d: number; parent_pending: number };
};

export const CONSENT: Record<string, { label: string; tone: string }> = {
    needed: { label: 'Consent needed', tone: 'text-slate-600' },
    parent_pending: { label: 'Waiting for parent', tone: 'text-amber-700' },
    granted: { label: 'Consent complete', tone: 'text-emerald-700' },
    withdrawn: { label: 'Consent withdrawn', tone: 'text-rose-700' },
};

export default function StudentsIndex({ q, students, counts }: Props) {
    const [search, setSearch] = useState(q);

    return (
        <Page
            title="Students"
            breadcrumbs={[{ title: 'Students', href: '/hq/students' }]}
            description="Support view: sign-in, devices and consent. Learning progress is shown in the student and parent reports, not here."
        >
            <dl className="grid gap-4 sm:grid-cols-3">
                {[
                    ['Students', counts.total],
                    ['Active in the last 7 days', counts.active_7d],
                    ['Waiting for parent consent', counts.parent_pending],
                ].map(([k, v]) => (
                    <div key={k} className="bg-card rounded-xl border px-5 py-4">
                        <dt className="text-muted-foreground text-sm">{k}</dt>
                        <dd className="text-2xl font-bold tabular-nums">{Number(v).toLocaleString('en-IN')}</dd>
                    </div>
                ))}
            </dl>
            <Section>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get('/hq/students', { q: search }, { preserveState: true });
                    }}
                    className="mb-4 max-w-md"
                >
                    <Input
                        placeholder="Search by name or mobile number"
                        aria-label="Search students"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                </form>
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground text-left text-xs">
                        <tr className="border-b">
                            <th className="py-2 pr-3 font-medium">Student</th>
                            <th className="py-2 pr-3 font-medium">Consent</th>
                            <th className="py-2 pr-3 font-medium">Joined</th>
                            <th className="py-2 font-medium">Last seen</th>
                        </tr>
                    </thead>
                    <tbody>
                        {students.data.length === 0 && (
                            <tr>
                                <td colSpan={4} className="text-muted-foreground py-6">
                                    {q ? 'No student matches that search.' : 'No students yet. They appear here after their first sign-in.'}
                                </td>
                            </tr>
                        )}
                        {students.data.map((s) => (
                            <tr key={s.id} className="border-b last:border-0">
                                <td className="py-2.5 pr-3">
                                    <Link href={`/hq/students/${s.id}`} className="font-medium hover:underline">
                                        {s.name ?? 'Name not given yet'}
                                    </Link>
                                    <div className="text-muted-foreground text-xs tabular-nums">
                                        {s.phone}
                                        {s.status === 'suspended' && <span className="ml-2 font-semibold text-rose-700">Paused</span>}
                                    </div>
                                </td>
                                <td className={`py-2.5 pr-3 font-medium ${CONSENT[s.consent_state]?.tone}`}>{CONSENT[s.consent_state]?.label}</td>
                                <td className="py-2.5 pr-3">{s.joined}</td>
                                <td className="py-2.5">{s.last_seen ?? '—'}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {students.links.length > 3 && (
                    <nav className="mt-4 flex flex-wrap gap-1" aria-label="Pages">
                        {students.links.map((l, i) =>
                            l.url ? (
                                <Link
                                    key={i}
                                    href={l.url}
                                    className={`rounded px-3 py-1 text-sm ${l.active ? 'bg-[var(--primary)] text-white' : 'border'}`}
                                >
                                    {/* nosemgrep: react-dangerous-html -- Laravel's own pagination labels (&laquo; Previous), never user text */}
                                    <span dangerouslySetInnerHTML={{ __html: l.label }} />
                                </Link>
                            ) : null,
                        )}
                    </nav>
                )}
            </Section>
        </Page>
    );
}
