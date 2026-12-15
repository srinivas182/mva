import { Empty, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type Check = { key: string; title: string; state: 'ok' | 'warn' | 'down'; message: string };
type IssueRow = {
    id: number;
    source: string;
    kind: string;
    title: string;
    count: number;
    first_seen: string;
    last_seen: string;
    where: string | null;
    platform: string | null;
    release: string | null;
    median_ms: number | null;
    detail: string | null;
    in_sentry: boolean;
};
type BackupRow = {
    id: number;
    at: string;
    driver: string;
    size_mb: number;
    status: string;
    note: string | null;
    verified_at: string | null;
    verify_ok: boolean | null;
    verify_note: string | null;
};

const STATE: Record<Check['state'], { label: string; variant: 'default' | 'secondary' | 'destructive' }> = {
    ok: { label: 'OK', variant: 'default' },
    warn: { label: 'Check', variant: 'secondary' },
    down: { label: 'Needs action', variant: 'destructive' },
};
const KIND: Record<string, string> = { error: 'Error', crash: 'Crash', slow: 'Slow screen', sync: 'Offline sync' };
const when = (iso: string) => new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

/** Sprint 15A: HQ → System health. */
export default function System({ checks, issues, backups }: { checks: Check[]; issues: IssueRow[]; backups: BackupRow[] }) {
    const [open, setOpen] = useState<number | null>(null);
    return (
        <Page
            title="System health"
            breadcrumbs={[{ title: 'System health', href: '/hq/system' }]}
            description="Is everything running, what is going wrong for students, and can we restore from a backup? Server errors, app crashes, slow screens and offline items that could not be sent are grouped by problem, with personal details removed."
        >
            <Section title="Checks">
                <div className="grid gap-3 md:grid-cols-2">
                    {checks.map((c) => (
                        <div key={c.key} className="rounded-lg border p-4">
                            <div className="flex items-center justify-between gap-2">
                                <span className="font-medium">{c.title}</span>
                                <Badge variant={STATE[c.state].variant}>{STATE[c.state].label}</Badge>
                            </div>
                            <p className="text-muted-foreground mt-1 text-sm">{c.message}</p>
                        </div>
                    ))}
                </div>
            </Section>

            <Section title="Open problems">
                {issues.length === 0 ? (
                    <Empty>Nothing open. New problems appear here the first time they happen.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className={th}>Problem</th>
                                    <th className={th}>Where</th>
                                    <th className={th}>Times</th>
                                    <th className={th}>Last seen</th>
                                    <th className={th} />
                                </tr>
                            </thead>
                            <tbody>
                                {issues.map((i) => (
                                    <tr key={i.id} className="border-b align-top last:border-0">
                                        <td className={td}>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge variant={i.kind === 'slow' ? 'secondary' : 'destructive'}>{KIND[i.kind] ?? i.kind}</Badge>
                                                <span className="text-muted-foreground text-xs">
                                                    {i.source}
                                                    {i.platform ? `, ${i.platform}` : ''}
                                                    {i.release ? `, v${i.release}` : ''}
                                                    {i.in_sentry ? ', in Sentry' : ''}
                                                </span>
                                            </div>
                                            <button type="button" className="mt-1 text-left" onClick={() => setOpen(open === i.id ? null : i.id)}>
                                                {i.title}
                                            </button>
                                            {open === i.id && i.detail ? (
                                                <pre className="bg-muted mt-2 max-w-2xl overflow-x-auto rounded p-2 text-xs whitespace-pre-wrap">
                                                    {i.detail}
                                                </pre>
                                            ) : null}
                                        </td>
                                        <td className={td}>
                                            {i.where}
                                            {i.median_ms !== null ? (
                                                <div className="text-muted-foreground text-xs">median {(i.median_ms / 1000).toFixed(1)} s</div>
                                            ) : null}
                                        </td>
                                        <td className={td}>{i.count}</td>
                                        <td className={td}>
                                            {when(i.last_seen)}
                                            <div className="text-muted-foreground text-xs">first {when(i.first_seen)}</div>
                                        </td>
                                        <td className={td}>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => router.post(`/hq/system/issues/${i.id}/resolve`, {}, { preserveScroll: true })}
                                            >
                                                Mark fixed
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>

            <Section
                title="Backups"
                actions={
                    <Button variant="outline" onClick={() => router.post('/hq/system/backups', {}, { preserveScroll: true })}>
                        Back up now
                    </Button>
                }
            >
                <p className="text-muted-foreground mb-3 text-sm">
                    Every night at 2:10 am, on top of the managed database's own backups. Every Sunday the restore drill reads the latest backup back
                    and checks every table. The step-by-step restore guide is in docs/setup/backup-and-restore.md.
                </p>
                {backups.length === 0 ? (
                    <Empty>No backups yet.</Empty>
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Made</th>
                                <th className={th}>Size</th>
                                <th className={th}>Restore drill</th>
                                <th className={th} />
                            </tr>
                        </thead>
                        <tbody>
                            {backups.map((b) => (
                                <tr key={b.id} className="border-b last:border-0">
                                    <td className={td}>
                                        {when(b.at)} {b.status !== 'ok' ? <Badge variant="destructive">Failed</Badge> : null}
                                        {b.note ? <div className="text-muted-foreground text-xs">{b.note}</div> : null}
                                    </td>
                                    <td className={td}>{b.size_mb} MB</td>
                                    <td className={td}>
                                        {b.verified_at ? (
                                            <>
                                                <Badge variant={b.verify_ok ? 'default' : 'destructive'}>{b.verify_ok ? 'Passed' : 'Failed'}</Badge>{' '}
                                                <span className="text-muted-foreground text-xs">{when(b.verified_at)}</span>
                                                <div className="text-muted-foreground text-xs">{b.verify_note}</div>
                                            </>
                                        ) : (
                                            <span className="text-muted-foreground">Not checked</span>
                                        )}
                                    </td>
                                    <td className={td}>
                                        {b.status === 'ok' ? (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => router.post(`/hq/system/backups/${b.id}/verify`, {}, { preserveScroll: true })}
                                            >
                                                Run restore drill
                                            </Button>
                                        ) : null}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>
        </Page>
    );
}
