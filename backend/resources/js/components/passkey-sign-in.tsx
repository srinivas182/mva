import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { getPasskey, passkeysSupported, postJson } from '@/lib/passkeys';
import { useState } from 'react';

/** Sprint 26B: "Sign in with a passkey" (fingerprint, face, phone or security key). */
export function PasskeySignIn() {
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    if (!passkeysSupported()) return null;

    async function go() {
        setBusy(true);
        setError(null);
        try {
            const options = await postJson<Parameters<typeof getPasskey>[0]>('/passkey/options');
            const used = await getPasskey(options);
            const { redirect } = await postJson<{ redirect: string }>('/passkey/login', used);
            window.location.assign(redirect);
        } catch (e) {
            setError(
                e instanceof Error && e.name !== 'NotAllowedError' ? e.message : 'No passkey was used. Try again, or sign in with your password.',
            );
            setBusy(false);
        }
    }

    return (
        <div className="mt-4 grid gap-2">
            <div className="text-muted-foreground text-center text-xs">or</div>
            <Button type="button" variant="outline" className="w-full" onClick={go} disabled={busy}>
                Sign in with a passkey
            </Button>
            <InputError message={error ?? undefined} />
        </div>
    );
}
