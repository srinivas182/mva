import Constants from 'expo-constants';
import { Platform } from 'react-native';

/** API base URL from app config (set per environment in EAS build profiles). */
export const apiBaseUrl: string = (Constants.expoConfig?.extra?.apiBaseUrl as string | undefined) ?? 'http://localhost:8000';

/**
 * Sprint 8E: whether plans can be bought here. Always on the website; in the phone apps only when the
 * build turns it on (IN_APP_PAYMENTS=on), because store rules decide how in-app purchases are paid.
 */
export const paymentsHere: boolean = Platform.OS === 'web' || Constants.expoConfig?.extra?.inAppPayments === true;
