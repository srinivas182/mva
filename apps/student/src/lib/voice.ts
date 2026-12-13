import { ExpoSpeechRecognitionModule, useSpeechRecognitionEvent } from 'expo-speech-recognition';
import { useState } from 'react';

/**
 * Asking by voice (Sprint 7B). The phone's own speech recognition turns speech into text (free,
 * Indian English). The student sees the words and can fix them before asking. Nothing is
 * recorded or sent until they tap Ask.
 */
export function useVoice(onText: (text: string, final: boolean) => void) {
  const [listening, setListening] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useSpeechRecognitionEvent('start', () => setListening(true));
  useSpeechRecognitionEvent('end', () => setListening(false));
  useSpeechRecognitionEvent('result', (e) => onText(e.results[0]?.transcript ?? '', e.isFinal));
  useSpeechRecognitionEvent('error', (e) => {
    setListening(false);
    setError(e.error === 'no-speech' || e.error === 'aborted' ? null : e.error);
  });

  async function start(): Promise<boolean> {
    setError(null);
    let available = false;
    try {
      available = ExpoSpeechRecognitionModule.isRecognitionAvailable();
    } catch {
      available = false;
    }
    if (!available) {
      setError('unavailable');
      return false;
    }
    const p = await ExpoSpeechRecognitionModule.requestPermissionsAsync();
    if (!p.granted) {
      setError('not-allowed');
      return false;
    }
    ExpoSpeechRecognitionModule.start({ lang: 'en-IN', interimResults: true, addsPunctuation: true, continuous: false });
    return true;
  }

  function stop() {
    try {
      ExpoSpeechRecognitionModule.stop();
    } catch {
      setListening(false);
    }
  }

  return { listening, error, start, stop };
}
