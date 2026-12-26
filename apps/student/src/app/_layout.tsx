import { Manrope_500Medium, Manrope_600SemiBold, Manrope_700Bold } from '@expo-google-fonts/manrope';
import { Sora_700Bold, Sora_800ExtraBold } from '@expo-google-fonts/sora';
import { useFonts } from 'expo-font';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { colors } from '@mva/shared';
import { useEffect } from 'react';
import { ErrorBoundary } from '@/components/ErrorBoundary';
import { registerOvernight } from '@/lib/background';
import { deviceTier } from '@/lib/device';
import { saveCrash, takeCrashes } from '@/lib/offline';
import { setDeviceTier, startReporting } from '@/lib/reporting';
import { listenForTipTaps } from '@/lib/notifications';
import { SessionProvider } from '@/lib/session';
import { useKannadaFont } from '@/lib/kannadaFont';
import { TermsProvider } from '@/components/Terms';

export default function RootLayout() {
  useKannadaFont();
  // If the font cannot load (offline first run), the app carries on with the system font.
  useEffect(() => {
    registerOvernight();
    // Sprint 15A: crash and error reports; crashes saved before the last close go first.
    startReporting(takeCrashes(), saveCrash);
    deviceTier().then(setDeviceTier, () => undefined);
    return listenForTipTaps();
  }, []);
  const [loaded, error] = useFonts({
    Sora_700Bold,
    Sora_800ExtraBold,
    Manrope_500Medium,
    Manrope_600SemiBold,
    Manrope_700Bold,
  });
  if (!loaded && !error) return null;

  return (
    <SafeAreaProvider>
      <SessionProvider>
        <StatusBar style="light" />
        <ErrorBoundary>
          <TermsProvider>
            <Stack
              screenOptions={{
                headerShown: false,
                contentStyle: { backgroundColor: colors.background },
                animation: 'fade',
              }}
            />
          </TermsProvider>
        </ErrorBoundary>
      </SessionProvider>
    </SafeAreaProvider>
  );
}
