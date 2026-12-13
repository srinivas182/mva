import type { ConfigContext, ExpoConfig } from 'expo/config';

/**
 * Sprint 8E: the app's server address comes from the build, never from the code.
 * Development uses this computer; staging and production builds must set API_BASE_URL
 * (an EAS environment variable), or the build stops here instead of shipping a wrong address.
 */
export default ({ config }: ConfigContext): ExpoConfig => {
  const appEnv = process.env.APP_ENV ?? 'development';
  const apiBaseUrl = process.env.API_BASE_URL ?? (appEnv === 'development' ? 'http://localhost:8000' : undefined);
  if (!apiBaseUrl) {
    throw new Error(`Set API_BASE_URL for the ${appEnv} build (eas env:create --environment ${appEnv} --name API_BASE_URL).`);
  }
  if (appEnv !== 'development' && !apiBaseUrl.startsWith('https://')) {
    throw new Error('Staging and production builds must use an https:// API_BASE_URL.');
  }

  // Google Play requires Play billing (or, in India, user choice billing alongside it) for digital
  // plans bought inside the app. Until that is decided, store builds show no buying in the app at all.
  const inAppPayments = (process.env.IN_APP_PAYMENTS ?? (appEnv === 'development' ? 'on' : 'off')) === 'on';

  return {
    ...(config as ExpoConfig),
    extra: { ...config.extra, apiBaseUrl, appEnv, inAppPayments },
  };
};
