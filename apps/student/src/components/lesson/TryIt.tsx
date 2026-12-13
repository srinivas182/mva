import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { colors, radius, spacing } from '@mva/shared';
import { Button, Card, Chip, Chips, Label, Lead } from '@/components/ui';
import { t } from '@/i18n/en';
import { fonts } from '@/lib/theme';
import { nextLevel, tryStep, type LensOptic } from '@/lib/tryit';

/**
 * "Now you try": the student moves the object, sees the rays change, then answers a question
 * that gets harder with every right answer.
 */
export function TryIt({
  optic,
  f,
  level,
  onMove,
  onAnswer,
}: {
  optic: LensOptic;
  f: number;
  level: number;
  onMove: (d: number) => void;
  onAnswer: (correct: boolean, next: number) => void;
}) {
  const step = tryStep(optic, f, level);
  const [picked, setPicked] = useState<string | null>(null);
  const F = Math.abs(f);
  const spots: [string, number][] = [
    ['f/2', F / 2],
    ['f', F],
    ['1.5f', 1.5 * F],
    ['2f', 2 * F],
    ['3f', 3 * F],
  ];
  const chosen = step.options.find((o) => o.id === picked);
  return (
    <Card>
      <View style={styles.head}>
        <Label>{t.lesson.tryTitle}</Label>
        <Text style={styles.level}>{t.lesson.level(step.level)}</Text>
      </View>
      <Lead muted>{t.lesson.tryLead}</Lead>
      <Text style={styles.small}>{t.lesson.moveTo}</Text>
      <Chips>
        {spots.map(([label, d]) => (
          <Chip key={label} label={label} selected={false} onPress={() => onMove(d)} />
        ))}
      </Chips>
      <Lead>{step.question}</Lead>
      <View style={styles.options}>
        {step.options.map((o) => (
          <Chip
            key={o.id}
            wide
            label={o.text}
            selected={picked === o.id}
            onPress={() => {
              if (picked) return;
              setPicked(o.id);
              onMove(step.objectDistance);
            }}
          />
        ))}
      </View>
      {chosen ? (
        <View style={[styles.result, chosen.correct ? styles.right : styles.wrong]}>
          <Text style={styles.resultText}>{chosen.correct ? t.lesson.right : t.lesson.wrong}</Text>
          {!chosen.correct ? <Text style={styles.hint}>{step.hint}</Text> : null}
          <Button
            title={t.lesson.tryAgain}
            kind="secondary"
            onPress={() => {
              const next = nextLevel(step.level, chosen.correct);
              setPicked(null);
              onAnswer(chosen.correct, next);
            }}
          />
        </View>
      ) : null}
    </Card>
  );
}

const styles = StyleSheet.create({
  head: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  level: { color: colors.primary, fontFamily: fonts.strong, fontSize: 13 },
  small: { color: colors.textMuted, fontFamily: fonts.strong, fontSize: 13 },
  options: { gap: spacing.sm },
  result: { borderRadius: radius.md, padding: spacing.lg, gap: spacing.sm },
  right: { backgroundColor: '#E8F7EE' },
  wrong: { backgroundColor: '#FFF4D9' },
  resultText: { color: colors.text, fontFamily: fonts.heading, fontSize: 16 },
  hint: { color: colors.text, fontFamily: fonts.body, fontSize: 15, lineHeight: 22 },
});
