import { useEffect, useState } from 'react';

/** Rotate-and-zoom preview of a GLB using Google's <model-viewer> (loaded only on pages that need it). */
export function ModelPreview({ src, alt, label }: { src: string; alt: string; label: string }) {
    const [ready, setReady] = useState(false);
    useEffect(() => {
        let active = true;
        import('@google/model-viewer').then(() => active && setReady(true));
        return () => {
            active = false;
        };
    }, []);

    return (
        <figure className="relative overflow-hidden rounded-xl border bg-[radial-gradient(circle_at_50%_40%,#ffffff,#e3eef0)]">
            {ready ? (
                <model-viewer
                    src={src}
                    alt={alt}
                    camera-controls
                    auto-rotate
                    shadow-intensity="0.6"
                    exposure="1"
                    style={{ width: '100%', height: '420px', background: 'transparent' }}
                />
            ) : (
                <div className="text-muted-foreground flex h-[420px] items-center justify-center text-sm">Loading 3D preview</div>
            )}
            <figcaption className="absolute bottom-3 left-3 rounded-full bg-white/90 px-3 py-1 text-xs font-semibold text-[var(--brand-ink)] ring-1 ring-[var(--border)]">
                {label}
            </figcaption>
        </figure>
    );
}
