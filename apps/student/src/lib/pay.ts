import * as WebBrowser from 'expo-web-browser';
import { Linking, Platform } from 'react-native';

/** Where the checkout page sends the student back to. */
export function returnAddress(): string {
  if (Platform.OS === 'web' && typeof window !== 'undefined') return `${window.location.origin}/plans`;
  return 'mayura://plans';
}

/**
 * Opens the secure checkout page. In the app it opens in the phone's browser and closes itself
 * when payment is done; on the web it replaces this page and comes back to /plans.
 */
export async function openCheckout(url: string): Promise<void> {
  if (Platform.OS === 'web') {
    window.location.assign(url);
    return;
  }
  await WebBrowser.openAuthSessionAsync(url, 'mayura://plans');
}

/** Opens an invoice PDF (a 10-minute link) in the browser. */
export async function openLink(url: string): Promise<void> {
  if (Platform.OS === 'web') {
    window.open(url, '_blank', 'noopener');
    return;
  }
  await Linking.openURL(url);
}
