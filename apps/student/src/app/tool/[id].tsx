import { colors, radius, spacing } from '@mva/shared';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { AccessibilityInfo, Animated, Easing, StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, Card, HeroTitle, Lead, Screen } from '@/components/ui';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';

type Tool = { title: string; steps?: string[]; [k: string]: unknown };

/** Sprint 12A: wellbeing tools that work offline. Nothing written here is saved or sent. */
export default function ToolScreen() {
  const id = String(useLocalSearchParams<{ id: string }>().id);
  const tool = (t.tool[id] ?? t.tool.breathing) as Tool;
  return (
    <Screen
      hero={<HeroTitle>{tool.title}</HeroTitle>}
      footer={
        <Button
          title={t.groups.back}
          kind="secondary"
          onPress={() => (router.canGoBack() ? router.back() : router.replace('/wellbeing'))}
        />
      }
    >
      {id === 'breathing' ? (
        <Breathing tool={tool} />
      ) : id === 'grounding' ? (
        <Steps tool={tool} oneByOne />
      ) : id === 'worry_box' ? (
        <WorryBox tool={tool} />
      ) : (
        <Steps tool={tool} />
      )}
    </Screen>
  );
}

function Breathing({ tool }: { tool: Tool }) {
  const [scale] = useState(() => new Animated.Value(0.6));
  const [phase, setPhase] = useState<'idle' | 'in' | 'out' | 'done'>('idle');
  const [reduce, setReduce] = useState(false);
  useEffect(() => {
    AccessibilityInfo.isReduceMotionEnabled().then(setReduce, () => undefined);
  }, []);
  function start() {
    let cycles = 0;
    const run = () => {
      if (cycles >= 7) {
        setPhase('done');
        return;
      }
      cycles++;
      setPhase('in');
      Animated.timing(scale, { toValue: 1, duration: reduce ? 1 : 4000, easing: Easing.inOut(Easing.ease), useNativeDriver: true }).start(
        () => {
          setPhase('out');
          Animated.timing(scale, {
            toValue: 0.6,
            duration: reduce ? 1 : 4500,
            easing: Easing.inOut(Easing.ease),
            useNativeDriver: true,
          }).start(() => (reduce ? setTimeout(run, 4000) : run()));
        },
      );
    };
    run();
  }
  return (
    <>
      {(tool.steps ?? []).map((s) => (
        <Lead key={s}>{s}</Lead>
      ))}
      <View style={styles.circleWrap}>
        <Animated.View style={[styles.circle, { transform: [{ scale }] }]}>
          <Text style={styles.circleText} accessibilityLiveRegion="polite">
            {phase === 'in' ? String(tool.in) : phase === 'out' ? String(tool.out) : ''}
          </Text>
        </Animated.View>
      </View>
      {phase === 'idle' ? <Button title={String(tool.start)} onPress={start} /> : null}
      {phase === 'done' ? <Lead>{String(tool.done)}</Lead> : null}
    </>
  );
}

function Steps({ tool, oneByOne = false }: { tool: Tool; oneByOne?: boolean }) {
  const steps = tool.steps ?? [];
  const [i, setI] = useState(0);
  if (!oneByOne) {
    return (
      <Card>
        {steps.map((s, k) => (
          <Text key={s} style={styles.step}>
            {k + 1}. {s}
          </Text>
        ))}
      </Card>
    );
  }
  return (
    <Card>
      {i < steps.length ? <Text style={styles.big}>{steps[i]}</Text> : <Lead>{String(tool.done)}</Lead>}
      {i < steps.length ? <Button title={String(tool.next)} onPress={() => setI(i + 1)} /> : null}
    </Card>
  );
}

function WorryBox({ tool }: { tool: Tool }) {
  const [text, setText] = useState('');
  const [closed, setClosed] = useState(false);
  return (
    <Card>
      <Lead muted>{String(tool.lead)}</Lead>
      {closed ? (
        <Lead>{String(tool.closed)}</Lead>
      ) : (
        <>
          <TextInput
            style={styles.input}
            value={text}
            onChangeText={setText}
            multiline
            placeholder={String(tool.placeholder)}
            placeholderTextColor={colors.textMuted}
            accessibilityLabel={String(tool.placeholder)}
          />
          <Button
            title={String(tool.close)}
            disabled={!text.trim()}
            onPress={() => {
              setText('');
              setClosed(true);
            }}
          />
        </>
      )}
    </Card>
  );
}

const styles = StyleSheet.create({
  circleWrap: { alignItems: 'center', justifyContent: 'center', height: 260 },
  circle: { width: 220, height: 220, borderRadius: 110, backgroundColor: '#9FC9CB', alignItems: 'center', justifyContent: 'center' },
  circleText: { fontFamily: fonts.heading, fontSize: 20, color: colors.primaryDeep },
  step: { fontFamily: fonts.body, fontSize: 16, color: colors.text, lineHeight: 24, marginBottom: spacing.sm },
  big: { fontFamily: fonts.heading, fontSize: 20, color: colors.text, lineHeight: 28 },
  input: {
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.sm,
    padding: spacing.sm,
    minHeight: 120,
    color: colors.text,
    fontFamily: fonts.body,
    textAlignVertical: 'top',
  },
});
