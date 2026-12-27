import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';

type Props = { enabled: boolean; required: boolean; setup: { qr: string; secret: string } | null; recovery_left: number; codes: string[] | null };

/** Sprint 8C: Settings → Two-step sign-in. */
export default function TwoFactor({ enabled, required, setup, recovery_left, codes }: Props) {
    const confirm = useForm({ code: '' });
    const pw = useForm({ password: '' });
    const { flash } = usePage<SharedData & { flash?: { error?: string; success?: string } }>().props;

    return (
        <AppLayout breadcrumbs={[{ title: 'Two-step sign-in', href: '/settings/two-factor' }]}>
            <Head title="Two-step sign-in" />
            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title="Two-step sign-in"
                        description="After your password, enter a 6-digit code from an authenticator app on your phone. Even if someone learns your password, they cannot get in."
                    />
                    {flash?.error ? <p className="rounded-md bg-amber-50 p-3 text-sm text-amber-900">{flash.error}</p> : null}
                    {required && !enabled ? <p className="text-sm">HQ and expert accounts need this turned on.</p> : null}

                    {codes ? (
                        <div className="rounded-lg border border-emerald-300 bg-emerald-50 p-4">
                            <p className="mb-2 text-sm font-semibold">Your recovery codes. Save them now; they are shown only once.</p>
                            <div className="grid grid-cols-2 gap-1 font-mono text-sm">
                                {codes.map((c) => (
                                    <span key={c}>{c}</span>
                                ))}
                            </div>
                            <p className="text-muted-foreground mt-2 text-xs">Each works once, if you lose your phone.</p>
                        </div>
                    ) : null}

                    {enabled ? (
                        <div className="space-y-4">
                            <p className="text-sm">
                                <b>On.</b> {recovery_left} recovery codes left.
                            </p>
                            <div className="grid max-w-sm gap-2">
                                <Label htmlFor="password">Your password, to change anything here</Label>
                                <Input
                                    id="password"
                                    type="password"
                                    value={pw.data.password}
                                    onChange={(e) => pw.setData('password', e.target.value)}
                                />
                                <InputError message={pw.errors.password} />
                            </div>
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    disabled={!pw.data.password}
                                    onClick={() => pw.post('/settings/two-factor/recovery-codes', { onFinish: () => pw.reset() })}
                                >
                                    New recovery codes
                                </Button>
                                <Button
                                    variant="destructive"
                                    disabled={!pw.data.password}
                                    onClick={() => pw.delete('/settings/two-factor', { onFinish: () => pw.reset() })}
                                >
                                    Turn off
                                </Button>
                            </div>
                        </div>
                    ) : setup ? (
                        <div className="space-y-4">
                            <ol className="list-decimal space-y-1 pl-5 text-sm">
                                <li>Install an authenticator app (Google Authenticator or Microsoft Authenticator).</li>
                                <li>Scan this code with it, or type the key.</li>
                                <li>Enter the 6-digit code the app shows.</li>
                            </ol>
                            {/* nosemgrep: react-dangerous-html -- the QR code SVG is drawn on the server by the 2FA library */}
                            <div
                                className="w-[218px] rounded-md border bg-white p-2 [&_svg]:h-auto [&_svg]:w-full"
                                dangerouslySetInnerHTML={{ __html: setup.qr }}
                            />
                            <p className="font-mono text-xs break-all">{setup.secret}</p>
                            <div className="grid max-w-xs gap-2">
                                <Label htmlFor="code">Code from the app</Label>
                                <Input
                                    id="code"
                                    inputMode="numeric"
                                    maxLength={6}
                                    value={confirm.data.code}
                                    onChange={(e) => confirm.setData('code', e.target.value.replace(/\D/g, ''))}
                                />
                                <InputError message={confirm.errors.code} />
                                <Button
                                    disabled={confirm.data.code.length !== 6 || confirm.processing}
                                    onClick={() => confirm.post('/settings/two-factor/confirm')}
                                >
                                    Turn on
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <Button onClick={() => router.post('/settings/two-factor')}>Set up two-step sign-in</Button>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
