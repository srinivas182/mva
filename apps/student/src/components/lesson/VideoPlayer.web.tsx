import { createElement } from 'react';

/** Sprint 24E: web: the host's player in an iframe. */
export function VideoPlayer({ url }: { url: string }) {
  return createElement('iframe', {
    src: url,
    title: 'Lesson video',
    allow: 'autoplay; encrypted-media; picture-in-picture; fullscreen',
    allowFullScreen: true,
    style: { border: 0, width: '100%', height: '100%', background: '#000' },
  });
}
