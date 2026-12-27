import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { createPasskey, passkeysSupported, postJson } from '@/lib/passkeys';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Passkey = { id: number; name: string; added: string; used: string | null };

const day = (iso: string | null): string | null =>
    iso ? new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : null;

/** Sprint 26B: Settings → Passkeys. */
export default function Passkeys({ passkeys, required }: { passkeys: Passkey[]; required: boolean }) {
    const { flash } = usePage<SharedData & { flash?: { error?: string; success?: string } }>().props;
    const [name, setName] = useState('');
    const [password, setPassword] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const supported = passkeysSupported();

    async function add() {
        setBusy(true);
        setError(null);
        try {
            const options = await postJson<Parameters<typeof createPasskey>[0]>('/settings/passkeys/options', { password });
            const made = await createPasskey(options);
            router.post(
                '/settings/passkeys',
                { ...made, name: name || 'Passkey' },
                { preserveScroll: true, onError: (e) => setError(Object.values(e)[0] ?? null) },
            );
            setPassword('');
            setName('');
        } catch (e) {
            setError(e instanceof Error && e.name !== 'NotAllowedError' ? e.message : 'The passkey was not added. Try again when you are ready.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <AppLayout breadcrumbs={[{ title: 'Passkeys', href: '/settings/passkeys' }]}>
            <Head title="Passkeys" />
            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title="Passkeys"
                        description="Log in with your fingerprint, face, phone screen lock or a security key instead of a password and code. A passkey only works on MVA's own site, so a fake login page cannot steal it."
                    />
                    {flash?.success ? <p className="rounded-md bg-emerald-50 p-3 text-sm text-emerald-900">{flash.success}</p> : null}
                    {required ? (
                        <p className="rounded-md bg-teal-50 p-3 text-sm">
                            Your account logs in with a passkey. Keep at least two, for example your laptop and your phone.
                        </p>
                    ) : null}

                    {passkeys.length ? (
                        <ul className="divide-y rounded-lg border">
                            {passkeys.map((p) => (
                                <li key={p.id} className="flex flex-wrap items-center gap-3 p-3 text-sm">
                                    <div className="min-w-0 flex-1">
                                        <div className="font-medium">{p.name}</div>
                                        <div className="text-muted-foreground text-xs">
                                            Added {day(p.added)} · {p.used ? `last used ${day(p.used)}` : 'not used yet'}
                                        </div>
                                    </div>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => {
                                            const pw = window.prompt('Enter your password to remove this passkey');
                                            if (pw) router.delete(`/settings/passkeys/${p.id}`, { data: { password: pw }, preserveScroll: true });
                                        }}
                                    >
                                        Remove
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-muted-foreground text-sm">No passkeys yet.</p>
                    )}

                    {supported ? (
                        <div className="grid gap-3 rounded-lg border p-4">
                            <div className="text-sm font-semibold">Add a passkey</div>
                            <div className="grid gap-2">
                                <Label htmlFor="pk-name">Name it so you know which device it is</Label>
                                <Input id="pk-name" value={name} placeholder="Office laptop" onChange={(e) => setName(e.target.value)} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="pk-pw">Your password</Label>
                                <Input
                                    id="pk-pw"
                                    type="password"
                                    value={password}
                                    autoComplete="current-password"
                                    onChange={(e) => setPassword(e.target.value)}
                                />
                            </div>
                            <InputError message={error ?? undefined} />
                            <div>
                                <Button onClick={add} disabled={busy || !password}>
                                    Add passkey
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <p className="text-sm">This browser cannot use passkeys. Try an up-to-date Chrome, Edge, Safari or Firefox.</p>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
