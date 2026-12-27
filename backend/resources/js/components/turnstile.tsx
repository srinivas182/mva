import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

type TurnstileApi = { render: (el: HTMLElement, opts: Record<string, unknown>) => string; remove: (id: string) => void };
declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

let loading: Promise<void> | null = null;
function load(): Promise<void> {
    if (window.turnstile) return Promise.resolve();
    loading ??= new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        s.async = true;
        s.onload = () => resolve();
        s.onerror = () => reject(new Error('turnstile'));
        document.head.appendChild(s);
    });
    return loading;
}

/**
 * Sprint 26A: Cloudflare Turnstile, the quiet human check on sign-in and reset forms.
 * Shows nothing when HQ has not connected Turnstile. Calls onToken with the token (or '' when it expires).
 */
export function Turnstile({ onToken }: { onToken: (token: string) => void }) {
    const siteKey = usePage<{ turnstileSiteKey?: string | null }>().props.turnstileSiteKey;
    const box = useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (!siteKey || !box.current) return;
        let id: string | null = null;
        let gone = false;
        load()
            .then(() => {
                if (gone || !box.current || !window.turnstile) return;
                id = window.turnstile.render(box.current, {
                    sitekey: siteKey,
                    callback: (t: string) => onToken(t),
                    'expired-callback': () => onToken(''),
                    'error-callback': () => onToken(''),
                });
            })
            .catch(() => onToken(''));
        return () => {
            gone = true;
            if (id && window.turnstile) window.turnstile.remove(id);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [siteKey]);
    if (!siteKey) return null;
    return <div ref={box} className="min-h-[65px]" />;
}
