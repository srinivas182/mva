import { AskPill } from '@/components/AskPill';
import { type ReactNode } from 'react';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  type TextInputProps,
  useWindowDimensions,
  View,
  type ViewStyle,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { colors, radius, spacing, typeScale } from '@mva/shared';
import { fonts } from '@/lib/theme';
import { Wordmark } from './brand';

/** Content width: a phone column, wider on laptops and desktops (Sprint 20 desktop preview). */
export function useColumn(): ViewStyle[] {
  const { width } = useWindowDimensions();
  const wide = width >= 1200 ? 880 : width >= 900 ? 760 : 520;
  return [styles.column, { maxWidth: wide }];
}

/**
 * Building blocks for the student screens: large touch targets (at least 48 px), high
 * contrast and short lines, for low-cost phones in bright light.
 */
export function Screen({
  children,
  footer,
  hero,
  action,
  tabbed,
}: {
  children: ReactNode;
  footer?: ReactNode;
  hero?: ReactNode;
  action?: ReactNode;
  /** On a tab: shows Ask Mayura at the top (Sprint 20). */
  tabbed?: boolean;
}) {
  const col = useColumn();
  return (
    <SafeAreaView style={styles.safe} edges={['top', 'bottom']}>
      <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <View style={styles.brand}>
          <View style={col}>
            <View style={styles.headerBar}>
              <Wordmark />
              {action ?? (tabbed ? <AskPill /> : null)}
            </View>
            {hero ? <View style={styles.hero}>{hero}</View> : null}
          </View>
        </View>
        <ScrollView contentContainerStyle={[styles.body, tabbed && styles.tabbed]} keyboardShouldPersistTaps="handled">
          <View style={col}>{children}</View>
        </ScrollView>
        {footer && (
          <View style={styles.footer}>
            <View style={col}>{footer}</View>
          </View>
        )}
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

/**
 * Page shell for screens built to the approved mock-ups: an optional deep-ink band with rounded
 * bottom corners, a scrolling body on mist (or on ink for the welcome screen), and a footer
 * that sits on the page colour.
 */
export function Page({
  children,
  footer,
  band,
  dark,
  tabbed,
}: {
  children?: ReactNode;
  footer?: ReactNode;
  band?: ReactNode;
  dark?: boolean;
  tabbed?: boolean;
}) {
  const col = useColumn();
  return (
    <SafeAreaView style={[styles.safe, dark && styles.dark]} edges={['top', 'bottom']}>
      <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={[styles.pageScroll, tabbed && styles.tabbed]} keyboardShouldPersistTaps="handled">
          {band ? (
            <View style={styles.band}>
              <View style={col}>{band}</View>
            </View>
          ) : null}
          <View style={styles.pageBody}>
            <View style={[...col, styles.grow]}>{children}</View>
          </View>
        </ScrollView>
        {footer ? (
          <View style={styles.pageFooter}>
            <View style={col}>{footer}</View>
          </View>
        ) : null}
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

export function Title({ children }: { children: ReactNode }) {
  return (
    <Text accessibilityRole="header" style={styles.title}>
      {children}
    </Text>
  );
}

/** Large white heading inside the deep-ink header band. */
export function HeroTitle({ children }: { children: ReactNode }) {
  return (
    <Text accessibilityRole="header" style={styles.heroTitle}>
      {children}
    </Text>
  );
}

export function HeroLead({ children }: { children: ReactNode }) {
  return <Text style={styles.heroLead}>{children}</Text>;
}

export function Lead({ children, muted }: { children: ReactNode; muted?: boolean }) {
  return <Text style={[styles.lead, muted && styles.muted]}>{children}</Text>;
}

export function Label({ children }: { children: ReactNode }) {
  return <Text style={styles.label}>{children}</Text>;
}

export function Field(props: TextInputProps & { label: string; error?: string | null }) {
  const { label, error, style, ...rest } = props;
  return (
    <View style={styles.field}>
      <Label>{label}</Label>
      <TextInput
        accessibilityLabel={label}
        placeholderTextColor={colors.textMuted}
        style={[styles.input, error ? styles.inputError : null, style]}
        {...rest}
      />
      {error ? <ErrorText>{error}</ErrorText> : null}
    </View>
  );
}

export function ErrorText({ children }: { children: ReactNode }) {
  return (
    <Text accessibilityLiveRegion="polite" style={styles.error}>
      {children}
    </Text>
  );
}

export function Button({
  title,
  onPress,
  disabled,
  busy,
  kind = 'primary',
}: {
  title: string;
  onPress: () => void;
  disabled?: boolean;
  busy?: boolean;
  kind?: 'primary' | 'secondary' | 'link';
}) {
  const off = disabled || busy;
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled: !!off, busy: !!busy }}
      onPress={off ? undefined : onPress}
      style={({ pressed }) => [
        styles.button,
        kind === 'secondary' && styles.secondary,
        kind === 'link' && styles.link,
        off && styles.disabled,
        pressed && !off && styles.pressed,
      ]}
    >
      {busy ? (
        <ActivityIndicator color={kind === 'primary' ? colors.primaryDeep : colors.primary} />
      ) : (
        <Text style={[styles.buttonText, kind !== 'primary' && styles.buttonTextAlt]}>{title}</Text>
      )}
    </Pressable>
  );
}

export function Chip({ label, selected, onPress, wide }: { label: string; selected: boolean; onPress: () => void; wide?: boolean }) {
  return (
    <Pressable
      accessibilityRole="radio"
      accessibilityState={{ selected }}
      onPress={onPress}
      style={[styles.chip, wide && styles.chipWide, selected && styles.chipOn]}
    >
      <Text style={[styles.chipText, selected && styles.chipTextOn]}>{label}</Text>
    </Pressable>
  );
}

export function Chips({ children }: { children: ReactNode }) {
  return (
    <View accessibilityRole="radiogroup" style={styles.chips}>
      {children}
    </View>
  );
}

export function Card({ children, style }: { children: ReactNode; style?: ViewStyle }) {
  return <View style={[styles.card, style]}>{children}</View>;
}

export function Progress({ value, label }: { value: number; label?: string }) {
  const pct = Math.max(0, Math.min(1, value));
  return (
    <View accessibilityRole="progressbar" accessibilityValue={{ min: 0, max: 100, now: Math.round(pct * 100) }}>
      {label ? <Text style={styles.progressLabel}>{label}</Text> : null}
      <View style={styles.track}>
        <View style={[styles.bar, { width: `${pct * 100}%` }]} />
      </View>
    </View>
  );
}

export function Loading() {
  return (
    <View style={[styles.safe, styles.center]}>
      <ActivityIndicator size="large" color={colors.primary} />
    </View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  dark: { backgroundColor: colors.primaryDeep },
  grow: { flexGrow: 1 },
  pageScroll: { flexGrow: 1 },
  tabbed: { paddingBottom: 24 },
  band: {
    backgroundColor: colors.primaryDeep,
    paddingHorizontal: 22,
    paddingTop: spacing.lg,
    paddingBottom: 24,
    borderBottomLeftRadius: 32,
    borderBottomRightRadius: 32,
    alignItems: 'center',
  },
  pageBody: { flexGrow: 1, paddingHorizontal: 22, paddingTop: 22, paddingBottom: spacing.lg, alignItems: 'center' },
  pageFooter: { paddingHorizontal: 22, paddingTop: spacing.md, paddingBottom: spacing.xl, alignItems: 'center' },
  flex: { flex: 1 },
  center: { alignItems: 'center', justifyContent: 'center' },
  brand: {
    paddingHorizontal: spacing.xl,
    paddingTop: spacing.md,
    paddingBottom: spacing.xl,
    backgroundColor: colors.primaryDeep,
    alignItems: 'center',
    borderBottomLeftRadius: 32,
    borderBottomRightRadius: 32,
  },
  headerBar: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', width: '100%' },
  hero: { paddingTop: spacing.lg, paddingBottom: spacing.md, gap: spacing.sm },
  heroTitle: {
    color: colors.surface,
    fontFamily: fonts.display,
    fontSize: 32,
    lineHeight: 37,
    letterSpacing: -1,
  },
  heroLead: {
    color: '#B9D0D2',
    fontFamily: fonts.body,
    fontSize: typeScale.bodyLarge,
    lineHeight: 25,
  },
  body: {
    padding: spacing.xl,
    paddingBottom: spacing.xxl * 2,
    alignItems: 'center',
  },
  column: { width: '100%', maxWidth: 520, gap: spacing.lg },
  footer: {
    padding: spacing.lg,
    backgroundColor: colors.background,
    alignItems: 'center',
  },
  title: {
    color: colors.text,
    fontSize: typeScale.headline + 2,
    fontFamily: fonts.display,
    lineHeight: 33,
    letterSpacing: -0.8,
  },
  lead: {
    color: colors.text,
    fontFamily: fonts.body,
    fontSize: typeScale.bodyLarge,
    lineHeight: 26,
  },
  muted: { color: colors.textMuted, fontSize: typeScale.body, lineHeight: 22 },
  label: {
    color: colors.text,
    fontSize: typeScale.body + 1,
    fontFamily: fonts.strong,
  },
  field: { gap: spacing.sm },
  input: {
    minHeight: 52,
    minWidth: 0,
    borderWidth: 1.5,
    borderColor: colors.border,
    borderRadius: radius.md,
    paddingHorizontal: spacing.lg,
    fontFamily: fonts.bodyBold,
    fontSize: typeScale.bodyLarge,
    color: colors.text,
    backgroundColor: colors.surface,
  },
  inputError: { borderColor: colors.danger },
  error: {
    color: colors.danger,
    fontFamily: fonts.bodyBold,
    fontSize: typeScale.body,
  },
  button: {
    minHeight: 56,
    borderRadius: radius.pill,
    backgroundColor: colors.gold,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: spacing.lg,
  },
  secondary: { backgroundColor: colors.surface },
  link: { backgroundColor: 'transparent', minHeight: 48 },
  disabled: { opacity: 0.45 },
  pressed: { opacity: 0.85 },
  buttonText: {
    color: colors.primaryDeep,
    fontSize: typeScale.bodyLarge,
    fontFamily: fonts.heading,
  },
  buttonTextAlt: { color: colors.primary },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  chip: {
    minHeight: 50,
    paddingHorizontal: spacing.xl,
    borderRadius: radius.pill,
    borderWidth: 1.5,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    justifyContent: 'center',
  },
  chipWide: { width: '100%', borderRadius: radius.md },
  chipOn: { backgroundColor: colors.primary, borderColor: colors.primary },
  chipText: {
    color: colors.text,
    fontSize: typeScale.body + 1,
    fontFamily: fonts.strong,
  },
  chipTextOn: { color: colors.surface },
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    padding: spacing.xl,
    gap: spacing.sm,
    shadowColor: colors.primaryDeep,
    shadowOpacity: 0.07,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 6 },
    elevation: 2,
  },
  progressLabel: {
    color: colors.textMuted,
    fontFamily: fonts.strong,
    fontSize: typeScale.caption,
    marginBottom: spacing.xs,
  },
  track: {
    height: 8,
    borderRadius: radius.pill,
    backgroundColor: colors.border,
    overflow: 'hidden',
  },
  bar: { height: 8, borderRadius: radius.pill, backgroundColor: colors.gold },
});
