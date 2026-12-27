import { Platform } from 'react-native';
import { CryptoDigestAlgorithm, digestStringAsync } from 'expo-crypto';
import type { SecurityConfig, SignInProof } from '@mva/shared';

/** Sprint 26A: the hash the server checks, so an app-check token is good for this number and install only. */
export function proofInput(phone10: string, uid: string): string {
  return `+91${phone10}|${uid}`;
}

let prepared: string | null = null;

/**
 * Sprint 26A: on Android, asks Google Play Integrity to vouch that this request comes from the MVA app
 * installed from Play. Anything going wrong returns no token: the server decides (and never blocks
 * when the check is switched off).
 */
export async function signInProof(config: SecurityConfig | null, phone10: string, uid: string): Promise<SignInProof> {
  if (Platform.OS !== 'android' || !config?.integrity?.cloud_project_number) return {};
  try {
    const AppIntegrity = await import('@expo/app-integrity');
    if (prepared !== config.integrity.cloud_project_number) {
      await AppIntegrity.prepareIntegrityTokenProviderAsync(config.integrity.cloud_project_number);
      prepared = config.integrity.cloud_project_number;
    }
    const hash = await digestStringAsync(CryptoDigestAlgorithm.SHA256, proofInput(phone10, uid));
    return { integrityToken: await AppIntegrity.requestIntegrityCheckAsync(hash) };
  } catch {
    return {};
  }
}
