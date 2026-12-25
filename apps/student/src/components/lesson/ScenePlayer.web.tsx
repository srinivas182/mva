import { useEffect, useImperativeHandle, useMemo, useRef } from 'react';
import { parseEvent, sceneHtml, type ScenePlayerProps } from './sceneHtml';

/** Web: the same 3D engine, inside a sandboxed iframe. */
export function ScenePlayer({ onEvent, ref }: ScenePlayerProps) {
  const frame = useRef<HTMLIFrameElement | null>(null);
  const html = useMemo(() => sceneHtml(), []);
  const handler = useRef(onEvent);
  useEffect(() => {
    handler.current = onEvent;
  }, [onEvent]);
  useImperativeHandle(ref, () => ({
    send: (cmd) => frame.current?.contentWindow?.postMessage(JSON.stringify(cmd), '*'),
  }));
  useEffect(() => {
    const listen = (e: MessageEvent) => {
      if (e.source !== frame.current?.contentWindow) return;
      const ev = parseEvent(e.data);
      if (ev) handler.current(ev);
    };
    window.addEventListener('message', listen);
    return () => window.removeEventListener('message', listen);
  }, []);
  return (
    <iframe
      ref={frame}
      srcDoc={html}
      title="3D lesson scene"
      sandbox="allow-scripts"
      style={{ border: 0, width: '100%', height: '100%', display: 'block', background: '#0B2F3A' }}
    />
  );
}
