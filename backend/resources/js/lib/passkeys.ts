/** Sprint 26B: helpers for passkeys (WebAuthn) in the portals. */

export const passkeysSupported = (): boolean => typeof window !== 'undefined' && !!window.PublicKeyCredential && !!navigator.credentials;

export function toBuffer(b64url: string): ArrayBuffer {
    const b64 = b64url.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((b64url.length + 3) % 4);
    const bin = atob(b64);
    const out = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out.buffer;
}

export function fromBuffer(buf: ArrayBuffer): string {
    const bytes = new Uint8Array(buf);
    let bin = '';
    for (const b of bytes) bin += String.fromCharCode(b);
    return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function xsrf(): string {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

/** POSTs JSON with Laravel's CSRF header; throws Error(message) on a validation error. */
export async function postJson<T>(url: string, body: unknown = {}): Promise<T> {
    const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(body),
    });
    const json = (await res.json().catch(() => ({}))) as { message?: string; errors?: Record<string, string[]> } & T;
    if (!res.ok) {
        const first = json.errors ? Object.values(json.errors)[0]?.[0] : undefined;
        throw new Error(first ?? json.message ?? 'Something went wrong. Please try again.');
    }
    return json;
}

type CreateArgs = {
    publicKey: Omit<PublicKeyCredentialCreationOptions, 'challenge' | 'user' | 'excludeCredentials'> & {
        challenge: string;
        user: { id: string; name: string; displayName: string };
        excludeCredentials?: { id: string; type: 'public-key'; transports?: AuthenticatorTransport[] }[];
    };
};
type GetArgs = {
    publicKey: Omit<PublicKeyCredentialRequestOptions, 'challenge' | 'allowCredentials'> & {
        challenge: string;
        allowCredentials?: { id: string; type: 'public-key'; transports?: AuthenticatorTransport[] }[];
    };
};

export async function createPasskey(args: CreateArgs): Promise<{ clientDataJSON: string; attestationObject: string }> {
    const pk = args.publicKey;
    const cred = (await navigator.credentials.create({
        publicKey: {
            ...pk,
            challenge: toBuffer(pk.challenge),
            user: { ...pk.user, id: toBuffer(pk.user.id) },
            excludeCredentials: (pk.excludeCredentials ?? []).map((c) => ({ ...c, id: toBuffer(c.id) })),
        },
    })) as PublicKeyCredential | null;
    if (!cred) throw new Error('No passkey was created.');
    const r = cred.response as AuthenticatorAttestationResponse;
    return { clientDataJSON: fromBuffer(r.clientDataJSON), attestationObject: fromBuffer(r.attestationObject) };
}

export async function getPasskey(args: GetArgs): Promise<{ id: string; clientDataJSON: string; authenticatorData: string; signature: string }> {
    const pk = args.publicKey;
    const cred = (await navigator.credentials.get({
        publicKey: {
            ...pk,
            challenge: toBuffer(pk.challenge),
            allowCredentials: (pk.allowCredentials ?? []).map((c) => ({ ...c, id: toBuffer(c.id) })),
        },
    })) as PublicKeyCredential | null;
    if (!cred) throw new Error('No passkey was chosen.');
    const r = cred.response as AuthenticatorAssertionResponse;
    return {
        id: fromBuffer(cred.rawId),
        clientDataJSON: fromBuffer(r.clientDataJSON),
        authenticatorData: fromBuffer(r.authenticatorData),
        signature: fromBuffer(r.signature),
    };
}
