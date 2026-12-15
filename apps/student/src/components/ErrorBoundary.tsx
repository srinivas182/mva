import { colors } from '@mva/shared';
import { Component, type ReactNode } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { report } from '@/lib/reporting';
import { fonts } from '@/lib/theme';

/**
 * Sprint 15A: if a screen fails to draw, the student sees a calm message with a way back
 * instead of a blank screen, and the problem is reported (no personal details).
 */
export class ErrorBoundary extends Component<{ children: ReactNode }, { failed: boolean }> {
  state = { failed: false };

  static getDerivedStateFromError() {
    return { failed: true };
  }

  componentDidCatch(error: Error, info: { componentStack?: string | null }) {
    report({ kind: 'crash', message: error.message, stack: `${error.stack ?? ''}\n${info.componentStack ?? ''}` });
  }

  render() {
    if (!this.state.failed) return this.props.children;
    return (
      <View style={styles.wrap} accessibilityRole="alert">
        <Text style={styles.title}>{t.oops.title}</Text>
        <Text style={styles.body}>{t.oops.body}</Text>
        <Pressable accessibilityRole="button" onPress={() => this.setState({ failed: false })} style={styles.button}>
          <Text style={styles.buttonText}>{t.oops.retry}</Text>
        </Pressable>
      </View>
    );
  }
}

const styles = StyleSheet.create({
  wrap: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 12, padding: 24, backgroundColor: colors.background },
  title: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 22, textAlign: 'center' },
  body: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 15, lineHeight: 22, textAlign: 'center' },
  button: { minHeight: 48, paddingHorizontal: 24, borderRadius: 12, backgroundColor: colors.primaryDeep, justifyContent: 'center' },
  buttonText: { color: '#fff', fontFamily: fonts.strong, fontSize: 15 },
});
