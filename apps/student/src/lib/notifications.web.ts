import type { ApiClient } from '@mva/shared';

/** The web app shows tips on the Today screen and in the tips feed; it does not send notifications. */
export async function registerForTips(_api: ApiClient): Promise<boolean> {
  return false;
}

export function listenForTipTaps(): () => void {
  return () => undefined;
}
