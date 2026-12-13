import Hls from 'hls.js';
import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react';

export type PlayerHandle = { time: () => number; seek: (t: number) => void };

/**
 * Plays a lesson's HLS ladder (audio-only, 240p … 720p) with captions. The player starts low
 * and steps up as the connection allows — the same behaviour students get on weak networks.
 */
export const VideoPlayer = forwardRef<PlayerHandle, { master: string; captions?: string | null; mp4?: string | null }>(function VideoPlayer(
    { master, captions, mp4 },
    ref,
) {
    const video = useRef<HTMLVideoElement>(null);
    const [level, setLevel] = useState<string>('');

    useImperativeHandle(ref, () => ({
        time: () => video.current?.currentTime ?? 0,
        seek: (t: number) => {
            if (video.current) {
                video.current.currentTime = t;
                void video.current.play().catch(() => undefined);
            }
        },
    }));

    useEffect(() => {
        const el = video.current;
        if (!el) return;
        if (Hls.isSupported()) {
            const hls = new Hls({ startLevel: 0, capLevelToPlayerSize: true });
            hls.loadSource(master);
            hls.attachMedia(el);
            hls.on(Hls.Events.LEVEL_SWITCHED, (_e, data) => {
                const l = hls.levels[data.level];
                setLevel(l?.height ? `${l.height}p` : 'audio');
            });
            return () => hls.destroy();
        }
        if (el.canPlayType('application/vnd.apple.mpegurl')) el.src = master;
        else if (mp4) el.src = mp4;
    }, [master, mp4]);

    return (
        <div className="relative overflow-hidden rounded-xl border bg-black">
            <video ref={video} controls playsInline crossOrigin="use-credentials" className="aspect-video w-full">
                {captions && <track kind="captions" src={captions} srcLang="en" label="English" default />}
            </video>
            {level && <span className="absolute top-2 right-2 rounded bg-black/60 px-2 py-0.5 text-xs text-white">{level}</span>}
        </div>
    );
});
