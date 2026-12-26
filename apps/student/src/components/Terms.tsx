import { colors, type GlossaryWord, radius } from '@mva/shared';
import { createContext, type ReactNode, useContext, useEffect, useMemo, useState } from 'react';
import { Modal, Pressable, StyleSheet, Text } from 'react-native';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { buildMatcher, splitTerms } from '@/lib/terms';
import { fonts } from '@/lib/theme';

type Ctx = { on: boolean; words: GlossaryWord[]; matcher: RegExp | null; open: (w: GlossaryWord) => void };
const TermsCtx = createContext<Ctx>({ on: false, words: [], matcher: null, open: () => undefined });

/**
 * Sprint 24B: tap any science word for its Kannada meaning and the English word printed on the
 * paper. On when the app is in Kannada; the word list loads once and is shared by every screen.
 */
export function TermsProvider({ children }: { children: ReactNode }) {
  const { api, lang, student } = useSession();
  const [words, setWords] = useState<GlossaryWord[]>([]);
  const [shown, setShown] = useState<GlossaryWord | null>(null);
  const on = lang === 'kn' && !!student;
  useEffect(() => {
    if (!on || words.length) return;
    api.glossaryTerms().then(
      (r) => setWords(r.terms),
      () => undefined,
    );
  }, [on, api, words.length]);
  const matcher = useMemo(() => buildMatcher(words), [words]);
  return (
    <TermsCtx.Provider value={{ on, words, matcher, open: setShown }}>
      {children}
      <Modal visible={!!shown} transparent animationType="fade" onRequestClose={() => setShown(null)}>
        <Pressable style={styles.backdrop} onPress={() => setShown(null)} accessibilityRole="button" accessibilityLabel={t.terms.close}>
          {shown ? (
            <Pressable style={styles.sheet} onPress={() => undefined} accessible={false}>
              <Text style={styles.kn} accessibilityLanguage="kn">
                {shown.term_kn}
              </Text>
              {shown.meaning_kn ? (
                <Text style={styles.meaningKn} accessibilityLanguage="kn">
                  {shown.meaning_kn}
                </Text>
              ) : null}
              <Text style={styles.exam}>{t.terms.inExam(shown.term_en)}</Text>
              {shown.meaning_en ? <Text style={styles.meaningEn}>{shown.meaning_en}</Text> : null}
              <Pressable accessibilityRole="button" onPress={() => setShown(null)} style={styles.close}>
                <Text style={styles.closeText}>{t.terms.close}</Text>
              </Pressable>
            </Pressable>
          ) : null}
        </Pressable>
      </Modal>
    </TermsCtx.Provider>
  );
}

/** Text whose glossary words can be tapped (plain text when Kannada help is off). Use inside a <Text>. */
export function TermText({ text }: { text: string }) {
  const { on, words, matcher, open } = useContext(TermsCtx);
  const parts = useMemo(() => (on && matcher ? splitTerms(text, words, matcher) : [{ text }]), [on, matcher, words, text]);
  if (parts.length === 1 && !parts[0].term) return <>{text}</>;
  return (
    <>
      {parts.map((p, i) => {
        const w = p.term ? words.find((x) => x.id === p.term) : undefined;
        return w ? (
          <Text key={i} accessibilityRole="button" accessibilityLabel={t.terms.a11y(p.text)} onPress={() => open(w)} style={styles.term}>
            {p.text}
          </Text>
        ) : (
          <Text key={i}>{p.text}</Text>
        );
      })}
    </>
  );
}

const styles = StyleSheet.create({
  term: { textDecorationLine: 'underline', textDecorationStyle: 'dotted', textDecorationColor: colors.primary, color: colors.primary },
  backdrop: { flex: 1, backgroundColor: 'rgba(6,24,32,0.55)', justifyContent: 'flex-end' },
  sheet: { backgroundColor: '#fff', borderTopLeftRadius: radius.lg, borderTopRightRadius: radius.lg, padding: 24, gap: 10 },
  kn: { color: colors.primaryDeep, fontFamily: fonts.display, fontSize: 26 },
  meaningKn: { color: colors.primaryDeep, fontFamily: fonts.body, fontSize: 17, lineHeight: 28 },
  exam: { color: colors.primary, fontFamily: fonts.strong, fontSize: 15, marginTop: 6 },
  meaningEn: { color: '#5B6B73', fontFamily: fonts.body, fontSize: 14, lineHeight: 21 },
  close: { alignSelf: 'flex-end', minHeight: 44, justifyContent: 'center', paddingHorizontal: 16 },
  closeText: { color: colors.primary, fontFamily: fonts.strong, fontSize: 16 },
});
