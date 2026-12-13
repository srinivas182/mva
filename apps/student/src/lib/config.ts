import Constants from 'expo-constants';
import { Platform } from 'react-native';

/** API base URL from app config (set per environment in EAS build profiles). */
export const apiBaseUrl: string = (Constants.expoConfig?.extra?.apiBaseUrl as string | undefined) ?? 'http://localhost:8000';

/**
 * Sprint 9A (decided 14 Dec 2026): students pay on the website only. The phone apps never sell, show
 * prices or link to a checkout (Google Play allows sign-in-only apps); the student web app can.
 */
export const paymentsHere: boolean = Platform.OS === 'web';
