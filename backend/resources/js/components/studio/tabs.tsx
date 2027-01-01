import { cn } from '@/lib/utils';
import { type ReactNode, useState } from 'react';

/** Sprint 28A: tabs that remember the open tab in the address (?tab=), so links and the back button work. */
export function useTab<T extends string>(keys: readonly T[], fallback: T): [T, (t: T) => void] {
    const initial = typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('tab') as T | null) : null;
    const [tab, setTab] = useState<T>(initial && keys.includes(initial) ? initial : fallback);
    const change = (t: T) => {
        setTab(t);
        const url = new URL(window.location.href);
        url.searchParams.set('tab', t);
        window.history.replaceState(window.history.state, '', url);
    };
    return [tab, change];
}

export function Tabs<T extends string>({ tabs, value, onChange }: { tabs: { key: T; label: ReactNode }[]; value: T; onChange: (t: T) => void }) {
    return (
        <div role="tablist" className="flex gap-1 overflow-x-auto border-b">
            {tabs.map((t) => (
                <button
                    key={t.key}
                    role="tab"
                    type="button"
                    aria-selected={value === t.key}
                    onClick={() => onChange(t.key)}
                    className={cn(
                        '-mb-px inline-flex items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-semibold whitespace-nowrap transition-colors',
                        value === t.key
                            ? 'border-[#0e6b73] text-[var(--brand-ink)]'
                            : 'text-muted-foreground hover:text-foreground border-transparent',
                    )}
                >
                    {t.label}
                </button>
            ))}
        </div>
    );
}
