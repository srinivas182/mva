import { type SceneDoc, SceneEngine } from '@mva/scene-engine';
import { useEffect, useRef, useState } from 'react';

/**
 * Live 3D view of a lesson scene, drawn by the shared scene engine (the same one that renders
 * the video and runs in the student app).
 */
export function SceneView({
    doc,
    time,
    modelUrl,
    selected,
    onPick,
    onReady,
    freeCamera,
}: {
    doc: SceneDoc;
    time: number;
    modelUrl: (id: number) => string;
    selected?: string | null;
    onPick?: (id: string | null) => void;
    onReady?: (engine: SceneEngine) => void;
    freeCamera?: boolean;
}) {
    const canvas = useRef<HTMLCanvasElement>(null);
    const box = useRef<HTMLDivElement>(null);
    const engine = useRef<SceneEngine | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const docKey = JSON.stringify(doc);

    useEffect(() => {
        if (!canvas.current || !box.current) return;
        let e: SceneEngine;
        try {
            e = new SceneEngine({
                canvas: canvas.current,
                width: box.current.clientWidth,
                height: box.current.clientHeight,
                pixelRatio: Math.min(window.devicePixelRatio, 2),
                modelUrl,
                interactive: true,
            });
        } catch {
            setError('3D is not available in this browser.');
            return;
        }
        engine.current = e;
        onReady?.(e);
        const observer = new ResizeObserver(([entry]) => e.resize(entry.contentRect.width, entry.contentRect.height));
        observer.observe(box.current);
        let frame = 0;
        const loop = () => {
            e.render();
            frame = requestAnimationFrame(loop);
        };
        frame = requestAnimationFrame(loop);
        return () => {
            cancelAnimationFrame(frame);
            observer.disconnect();
            e.dispose();
            engine.current = null;
        };
        // the engine is created once; scene changes are applied below
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        const e = engine.current;
        if (!e) return;
        let active = true;
        setLoading(true);
        e.load(JSON.parse(docKey) as SceneDoc)
            .then(() => {
                if (!active) return;
                e.setTime(time);
                e.select(selected ?? null);
            })
            .finally(() => active && setLoading(false));
        return () => {
            active = false;
        };
        // reload only when the scene itself changes
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [docKey]);

    useEffect(() => {
        engine.current?.setTime(time);
    }, [time]);

    useEffect(() => {
        engine.current?.select(selected ?? null);
    }, [selected]);

    useEffect(() => {
        if (engine.current && !freeCamera) {
            engine.current.followTimeline();
            engine.current.setTime(time);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [freeCamera]);

    return (
        <div ref={box} className="relative h-[460px] w-full overflow-hidden rounded-xl border bg-[#eef3f4]">
            <canvas
                ref={canvas}
                className="block h-full w-full"
                onClick={(ev) => {
                    if (!onPick || !engine.current) return;
                    const r = ev.currentTarget.getBoundingClientRect();
                    onPick(engine.current.pick((ev.clientX - r.left) / r.width, (ev.clientY - r.top) / r.height));
                }}
            />
            {(loading || error) && (
                <div className="text-muted-foreground absolute inset-0 flex items-center justify-center text-sm">{error ?? 'Loading scene…'}</div>
            )}
        </div>
    );
}
