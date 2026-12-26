/**
 * Sprint 24E: the page that plays a lesson video from its host. Bunny's player picks the lowest
 * rung (240p/360p) on a weak signal, so a low-end phone or a thin data pack still gets the lesson.
 */
export function videoPage(v: Record<string, unknown> | null | undefined): string | null {
  if (!v) return null;
  if (v.type === 'vdocipher' && typeof v.otp === 'string' && typeof v.playbackInfo === 'string') {
    return `https://player.vdocipher.com/v2/?otp=${encodeURIComponent(v.otp)}&playbackInfo=${encodeURIComponent(v.playbackInfo)}`;
  }
  if (typeof v.embed === 'string' && v.embed.startsWith('https://')) return v.embed;
  return null;
}
