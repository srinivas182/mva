import { useEffect, useRef } from 'react';

type TurnstileApi = { render: (el: HTMLElement, opts: Record<string, unknown>) => string; remove: (id: string) => void };
type WithTurnstile = typeof globalThis & { turnstile?: TurnstileApi };

let loading: Promise<void> | null = null;
function load(): Promise<void> {
  const w = globalThis as WithTurnstile;
  if (w.turnstile) return Promise.resolve();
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
 * Sprint 26A: Cloudflare Turnstile on the web sign-in. Most people see only a small tick; a puzzle
 * appears only when Cloudflare is unsure. Nothing shows when HQ has not connected Turnstile.
 */
export function TurnstileBox({ siteKey, onToken }: { siteKey: string | null; onToken: (token: string) => void }) {
  const box = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (!siteKey || !box.current) return;
    let id: string | null = null;
    let gone = false;
    load()
      .then(() => {
        const w = globalThis as WithTurnstile;
        if (gone || !box.current || !w.turnstile) return;
        id = w.turnstile.render(box.current, {
          sitekey: siteKey,
          theme: 'dark',
          callback: (t: string) => onToken(t),
          'expired-callback': () => onToken(''),
          'error-callback': () => onToken(''),
        });
      })
      .catch(() => onToken(''));
    return () => {
      gone = true;
      const w = globalThis as WithTurnstile;
      if (id && w.turnstile) w.turnstile.remove(id);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [siteKey]);
  if (!siteKey) return null;
  return <div ref={box} style={{ minHeight: 65, display: 'flex', justifyContent: 'center' }} />;
}
