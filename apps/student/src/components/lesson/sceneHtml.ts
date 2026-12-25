import { SCENE_PLAYER_JS } from '@/generated/scenePlayer';

/** The page that hosts the 3D engine (WebView on phones, iframe on the web). Works offline. */
export function sceneHtml(): string {
  const js = SCENE_PLAYER_JS.replace(/<\/script/gi, '<\\/script');
  return `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no"><style>html,body{margin:0;height:100%;overflow:hidden;background:#eef3f4;touch-action:none}canvas{display:block;width:100vw;height:100vh}</style></head><body><canvas id="c"></canvas><script>${js}</script></body></html>`;
}

export type PlayerEvent =
  | { type: 'boot' }
  | { type: 'ready'; duration: number }
  | { type: 'time'; t: number; duration: number }
  | { type: 'end' }
  | { type: 'nogl' }
  | { type: 'error'; message: string }
  | { type: 'quality'; value: 'low' }
  | { type: 'view'; camera: number[] | null; target: number[] | null; t: number; image: string | null };

export type PlayerCommand =
  | { type: 'load'; doc: unknown; models: Record<string, string>; autoplay?: boolean; quality?: 'low' | 'normal' }
  | { type: 'play' }
  | { type: 'pause' }
  | { type: 'seek'; t: number }
  | { type: 'rays'; id: string; objectDistance: number }
  | { type: 'camera' }
  | { type: 'view' }
  | { type: 'rate'; value: number };

export interface ScenePlayerHandle {
  send: (cmd: PlayerCommand) => void;
}

export interface ScenePlayerProps {
  onEvent: (e: PlayerEvent) => void;
  ref?: React.Ref<ScenePlayerHandle>;
}

export function parseEvent(data: unknown): PlayerEvent | null {
  try {
    const e = typeof data === 'string' ? JSON.parse(data) : data;
    return e && typeof e === 'object' && 'type' in e ? (e as PlayerEvent) : null;
  } catch {
    return null;
  }
}
