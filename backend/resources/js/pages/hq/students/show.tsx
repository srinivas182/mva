import { Page, Section, Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { CONSENT } from './index';

type Device = {
    id: number;
    kind: string;
    platform: string;
    model: string | null;
    app_version: string | null;
    bound_at: string;
    last_seen: string | null;
    revoked_at: string | null;
    revoked_reason: string | null;
};
type ConsentRow = {
    id: number;
    given_by: string;
    status: string;
    notice: string;
    method: string;
    parent: string | null;
    parent_name: string | null;
    relation: string | null;
    granted_at: string | null;
    withdrawn_at: string | null;
};
type Props = {
    student: {
        id: number;
        name: string | null;
        phone: string;
        status: string;
        consent_state: string;
        minor: boolean | null;
        joined: string;
        last_seen: string | null;
        switches_left: number;
    };
    devices: Device[];
    consents: ConsentRow[];
    audit: { id: number; action: string; actor: string; meta: Record<string, unknown> | null; at: string }[];
};

const REASON: Record<string, string> = {
    switched: 'Moved to a new phone',
    hq_reset: 'Unlocked by HQ',
    signed_out: 'Signed out',
    replaced: 'Replaced by another browser',
};
const ACTION: Record<string, string> = {
    'student.registered': 'Joined',
    'student.signed_in': 'Signed in',
    'student.signed_out': 'Signed out',
    'student.signed_out_everywhere': 'Signed out everywhere',
    'device.switched': 'Moved to a new phone',
    'device.hq_unlocked': 'HQ unlocked a new phone',
    'consent.student_granted': 'Student consented',
    'consent.parent_requested': 'Parent consent link sent',
    'consent.parent_granted': 'Parent consented',
    'consent.parent_declined': 'Parent declined',
    'consent.withdrawn': 'Consent withdrawn',
    'student.suspended': 'Account paused',
    'student.resumed': 'Account resumed',
};

export default function StudentShow({ student, devices, consents, audit }: Props) {
    const [reason, setReason] = useState('');
    const post = (url: string, data: Record<string, string | boolean> = {}) =>
        router.post(`/hq/students/${student.id}/${url}`, data, { preserveScroll: true });
    const paused = student.status === 'suspended';

    return (
        <Page
            title={student.name ?? 'Name not given yet'}
            breadcrumbs={[
                { title: 'Students', href: '/hq/students' },
                { title: student.name ?? student.phone, href: `/hq/students/${student.id}` },
            ]}
            description={
                <span>
                    {student.phone} · joined {student.joined} · last seen {student.last_seen ?? 'never'} ·{' '}
                    <span className={`font-medium ${CONSENT[student.consent_state]?.tone}`}>{CONSENT[student.consent_state]?.label}</span>
                    {student.minor && ' · under 18'}
                    {paused && <b className="ml-1 text-rose-700">· Paused</b>}
                </span>
            }
            actions={
                <>
                    <Button variant="outline" onClick={() => post('unlock-phone')}>
                        Unlock a new phone
                    </Button>
                    <Button variant="outline" onClick={() => post('sign-out')}>
                        Sign out everywhere
                    </Button>
                </>
            }
        >
            <Section
                title="Devices"
                description={`One active phone plus one browser. Self-service phone moves left this month: ${student.switches_left}.`}
            >
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground text-left text-xs">
                        <tr className="border-b">
                            {['Device', 'Since', 'Last seen', 'State'].map((h) => (
                                <th key={h} className="py-2 pr-3 font-medium">
                                    {h}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {devices.length === 0 && (
                            <tr>
                                <td colSpan={4} className="text-muted-foreground py-4">
                                    No devices yet.
                                </td>
                            </tr>
                        )}
                        {devices.map((d) => (
                            <tr key={d.id} className="border-b last:border-0">
                                <td className="py-2.5 pr-3">
                                    {d.model ?? (d.kind === 'web' ? 'Web browser' : 'Phone')}
                                    <div className="text-muted-foreground text-xs capitalize">
                                        {d.platform}
                                        {d.app_version && ` · app ${d.app_version}`}
                                    </div>
                                </td>
                                <td className="py-2.5 pr-3">{d.bound_at}</td>
                                <td className="py-2.5 pr-3">{d.last_seen ?? '—'}</td>
                                <td className="py-2.5">
                                    {d.revoked_at ? (
                                        <span className="text-muted-foreground">
                                            {REASON[d.revoked_reason ?? ''] ?? d.revoked_reason} · {d.revoked_at}
                                        </span>
                                    ) : (
                                        <span className="font-medium text-emerald-700">Active</span>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Section>

            <Section title="Consent records" description="Kept as evidence: who agreed, to which notice, when and how.">
                <ul className="divide-y text-sm">
                    {consents.length === 0 && <li className="text-muted-foreground py-3">No consent yet.</li>}
                    {consents.map((c) => (
                        <li key={c.id} className="flex flex-wrap justify-between gap-2 py-3">
                            <span>
                                <b>{c.given_by === 'parent' ? `Parent${c.relation ? ` (${c.relation})` : ''}` : 'Student'}</b>
                                {c.parent && ` · ${c.parent_name ? `${c.parent_name}, ` : ''}${c.parent}`} · notice {c.notice} ·{' '}
                                {c.method.replaceAll('_', ' ')}
                            </span>
                            <span className="capitalize">
                                {c.status}
                                {c.granted_at && ` ${c.granted_at}`}
                                {c.withdrawn_at && ` · withdrawn ${c.withdrawn_at}`}
                            </span>
                        </li>
                    ))}
                </ul>
            </Section>

            <Section title="Activity">
                <ul className="divide-y text-sm">
                    {audit.map((a) => (
                        <li key={a.id} className="flex justify-between gap-3 py-2">
                            <span>
                                {ACTION[a.action] ?? a.action}
                                {a.actor === 'user' && <span className="text-muted-foreground"> · by HQ</span>}
                                {a.meta && 'reason' in a.meta && <span className="text-muted-foreground"> · {String(a.meta.reason)}</span>}
                            </span>
                            <span className="text-muted-foreground tabular-nums">{a.at}</span>
                        </li>
                    ))}
                </ul>
            </Section>

            <Section
                title={paused ? 'Resume account' : 'Pause account'}
                description="Pausing signs the student out and blocks sign-in until resumed. Use for misuse or on request."
            >
                {paused ? (
                    <Button onClick={() => post('suspend', { pause: false })}>Resume account</Button>
                ) : (
                    <div className="grid max-w-xl gap-2">
                        <Textarea
                            rows={2}
                            placeholder="Reason (recorded)"
                            aria-label="Reason for pausing"
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                        />
                        <div>
                            <Button
                                variant="destructive"
                                disabled={reason.trim().length < 3}
                                onClick={() => post('suspend', { pause: true, reason })}
                            >
                                Pause account
                            </Button>
                        </div>
                    </div>
                )}
            </Section>
        </Page>
    );
}
