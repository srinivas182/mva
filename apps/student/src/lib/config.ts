import Constants from 'expo-constants';

/** API base URL from app config (set per environment in EAS build profiles). */
export const apiBaseUrl: string =
  (Constants.expoConfig?.extra?.apiBaseUrl as string | undefined) ?? 'http://localhost:8000';
