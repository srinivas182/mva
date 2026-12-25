import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';

const SPOTS = [
  { top: '8%', left: '6%' },
  { top: '70%', left: '40%' },
  { top: '35%', left: '55%' },
  { top: '80%', left: '5%' },
] as const;

/** The student's masked number, moving every 20 seconds, so a filmed screen can be traced. */
export function Watermark({ text }: { text: string | null }) {
  const [i, setI] = useState(0);
  useEffect(() => {
    const id = setInterval(() => setI((n) => (n + 1) % SPOTS.length), 20000);
    return () => clearInterval(id);
  }, []);
  if (!text) return null;
  return (
    <View pointerEvents="none" style={[StyleSheet.absoluteFill]}>
      <Text style={[styles.mark, SPOTS[i]]}>{text}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  mark: { position: 'absolute', color: 'rgba(255,255,255,0.28)', fontSize: 12, fontWeight: '700' },
});
